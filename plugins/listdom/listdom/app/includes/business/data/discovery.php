<?php

/** Quoted, user-scoped Business Data searches and selected draft imports. */
class LSD_Business_Data_Discovery
{
    public const PROVIDER = 'business-data';
    private const QUOTE_TTL = 1800;
    private const SEARCH_TTL = 86400;

    public function providers(): array
    {
        $error = $this->setup_error();

        return ['providers' => [[
            'id' => self::PROVIDER,
            'name' => 'Webilia Business Data',
            'available' => !$error,
            'status' => $error ? $error->get_error_code() : 'ready',
            'requirements' => __('Enable Webilia Connect and link the site to a Webilia account with credits.', 'listdom'),
            'search_fields' => ['categories', 'area.latitude', 'area.longitude', 'area.radius_km', 'limit'],
            'preview_fields' => ['id', 'name', 'address', 'latitude', 'longitude', 'distance_meters', 'phone', 'website', 'email', 'social_channels', 'category', 'category_hierarchy', 'alternate_categories'],
            'draft_fields' => ['title', 'address', 'latitude', 'longitude', 'phone', 'website', 'email', 'sc', 'listing_category', 'listing_categories', 'taxonomies'],
            'max_results' => LSD_Business_Data::MAX_RESULTS,
            'max_import' => LSD_Business_Data::MAX_IMPORT,
            'billing' => __('Each new search reserves one Webilia Credit per five requested results, rounded up. The final charge is based on results returned, with a minimum of one credit.', 'listdom'),
        ]]];
    }

    public function categories(array $input)
    {
        if ($error = $this->setup_error()) return $error;

        try
        {
            $data = LSD_Business_Data::categories([
                'q' => sanitize_text_field($input['keyword'] ?? ''),
                'parent' => $input['parent'] ?? '',
                'cursor' => $input['cursor'] ?? '',
                'limit' => $input['limit'] ?? 50,
            ]);
        }
        catch (Throwable $error)
        {
            return $this->provider_error($error);
        }

        $items = [];
        foreach ((array) ($data['categories'] ?? []) as $item)
        {
            $items[] = [
                'code' => sanitize_key($item['code']),
                'label' => sanitize_text_field($item['label']),
                'parent' => isset($item['parent_code']) ? sanitize_key($item['parent_code']) : null,
            ];
        }

        return [
            'categories' => $items,
            'taxonomy_version' => sanitize_text_field($data['taxonomy_version'] ?? ''),
            'next_cursor' => $data['next_cursor'] ?? null,
        ];
    }

    public function prepare(array $input)
    {
        $id = wp_generate_uuid4();
        $request = LSD_Business_Data::search_request($id, $input['categories'] ?? [], $input['area'] ?? [], $input['limit']);
        if (is_wp_error($request)) return $request;
        if ($error = $this->setup_error()) return $error;

        $required = (int) ceil($request['limit'] / LSD_Business_Data::RESULTS_PER_CREDIT);
        $balance = $this->balance();
        $affordable = $this->affordable_limit($balance);
        if ($affordable !== null && $request['limit'] > $affordable)
            return $this->insufficient_credits($required, $balance);

        $quote = [
            'quote_id' => $id,
            'expires_at' => time() + self::QUOTE_TTL,
            'scope' => [
                'provider' => self::PROVIDER,
                'categories' => $request['categories'],
                'area' => $request['area'],
                'limit' => $request['limit'],
            ],
            'max_credits' => $required,
            'credits_balance' => $balance,
        ];

        if (isset($input['area_label'])) $quote['scope']['area_label'] = sanitize_text_field($input['area_label']);

        if (!set_transient($this->key('quote', $id), $request, self::QUOTE_TTL))
            return self::error('quote_unavailable', __('The search quote could not be saved. Request a new quote.', 'listdom'), 503);

        return $quote;
    }

    public function search(array $input)
    {
        if (($input['approved'] ?? false) !== true)
            return self::error('approval_required', __('Get approval for this search and its maximum charge before running it.', 'listdom'), 403);

        $id = $input['quote_id'];
        $saved = get_transient($this->key('search', $id));
        if (is_array($saved)) return $this->preview($id, $saved, true);

        $request = get_transient($this->key('quote', $id));
        if (!is_array($request))
            return self::error('quote_expired', __('The search quote has expired or is unavailable. Request a new quote.', 'listdom'), 410);

        if ($error = $this->setup_error()) return $error;

        // Send the quoted limit even if the balance changed. Webilia handles reservations
        // and replays under the same idempotency key.
        try
        {
            $data = LSD_Webilia_Connect::overturePlacesSearch($request);
        }
        catch (Throwable $error)
        {
            if ($error->getCode() === 402)
                return $this->insufficient_credits((int) ceil($request['limit'] / LSD_Business_Data::RESULTS_PER_CREDIT), $this->balance());

            return $this->provider_error($error);
        }

        LSD_Business_Data_History::record_search($id, $request, $data, 'ability');
        $places = [];
        foreach (array_slice((array) ($data['places'] ?? []), 0, $request['limit']) as $place)
        {
            if (!is_array($place)) continue;
            $candidate = $this->candidate($place);
            if ($candidate['id'] === '' || $candidate['name'] === '') continue;
            $places[$candidate['id']] = $candidate;
        }

        $saved = ['places' => $places, 'meta' => (array) ($data['meta'] ?? []), 'expires_at' => time() + self::SEARCH_TTL];
        if (!set_transient($this->key('search', $id), $saved, self::SEARCH_TTL))
        {
            // An overlapping replay may already have saved the completed response.
            $existing = get_transient($this->key('search', $id));
            if (is_array($existing)) return $this->preview($id, $existing, true);

            return self::error('search_result_unavailable', __('The search completed but its results could not be saved. Retry the same quote to recover them.', 'listdom'), 503);
        }

        return $this->preview($id, $saved, !empty($saved['meta']['replayed']));
    }

    public function import(array $input)
    {
        $id = $input['search_id'];
        $saved = get_transient($this->key('search', $id));
        if (!is_array($saved))
            return self::error('search_expired', __('The saved search has expired or is unavailable. Run a new search before selecting businesses.', 'listdom'), 410);

        $results = [];
        $seen = [];
        foreach ($input['candidates'] as $selection)
        {
            $candidate_id = $selection['id'];
            if (isset($seen[$candidate_id])) continue;
            $seen[$candidate_id] = true;

            $place = $saved['places'][$candidate_id] ?? null;
            $results[] = $place
                ? $this->import_candidate($place, $selection, $saved['meta'])
                : ['id' => $candidate_id, 'status' => 'error', 'code' => 'candidate_not_found', 'message' => __('This business was not in the saved search.', 'listdom')];
        }

        LSD_Business_Data_History::record_import($id, array_map(static function (array $result): array
        {
            return array_intersect_key($result, array_flip(['id', 'status', 'code', 'message']));
        }, $results));

        return ['search_id' => $id, 'results' => $results];
    }

    private function setup_error(): ?WP_Error
    {
        if (!LSD_Webilia_Connect::enabled())
            return self::error('provider_disabled', __('Webilia Connect is disabled on this site.', 'listdom'), 503);
        if (!LSD_Webilia_Connect::hasConnection())
            return self::error('connection_required', __('Connect this site to Webilia before using Business Data.', 'listdom'), 503);

        return null;
    }

    private function balance(): ?string
    {
        try
        {
            $balance = LSD_Webilia_Connect::creditBalance();
            return isset($balance['credits_balance']) ? LSD_Business_Data::credit_balance($balance) : null;
        }
        catch (Throwable $error)
        {
            // The provider will make the authoritative balance check at execution.
            return null;
        }
    }

    private function affordable_limit(?string $balance): ?int
    {
        if ($balance === null) return null;

        $max_credits = (int) ceil(LSD_Business_Data::MAX_RESULTS / LSD_Business_Data::RESULTS_PER_CREDIT);
        $credits = min($max_credits, max(0, (int) $balance));
        return min(LSD_Business_Data::MAX_RESULTS, $credits * LSD_Business_Data::RESULTS_PER_CREDIT);
    }

    private function insufficient_credits(int $required, ?string $balance): WP_Error
    {
        $affordable = $this->affordable_limit($balance);
        if ($affordable > 0)
        {
            $message = sprintf(
                /* translators: 1: credits required, 2: maximum affordable number of results. */
                __('This search requires up to %1$d Webilia Credits. Request a new quote for %2$d results or fewer.', 'listdom'),
                $required,
                $affordable
            );
        }
        else if ($affordable === 0)
        {
            $message = __('Your balance cannot cover a Business Data search. Add Webilia Credits before requesting a new quote.', 'listdom');
        }
        else
        {
            $message = __('The requested limit needs more Webilia Credits. Quote a smaller search or add credits.', 'listdom');
        }

        return self::error('insufficient_credits', $message, 402, [
            'max_credits' => $required,
            'credits_balance' => $balance,
            'affordable_limit' => $affordable,
        ]);
    }

    private function provider_error(Throwable $error): WP_Error
    {
        $code = (int) ($error->getCode() ?: ($error->getPrevious() ? $error->getPrevious()->getCode() : 0));
        switch ($code)
        {
            case 401:
            case 403:
                return self::error('connection_required', __('Webilia rejected the site connection. Reconnect the site and try again.', 'listdom'), 503);
            case 409:
                return self::error('provider_conflict', __('Webilia could not replay this request. Check the search outcome before approving a new quote.', 'listdom'), 409);
            case 422:
                return self::error('provider_validation', __('Webilia rejected the filters or cursor. Refresh the category catalog and check the query.', 'listdom'), 422);
            case 429:
                return self::error('provider_rate_limit', __('Webilia’s search rate limit was reached. Wait before retrying the same quote.', 'listdom'), 429);
            default:
                return self::error('provider_unavailable', __('Webilia Business Data could not complete the request. Retry the same quote if a search was already approved.', 'listdom'), 503);
        }
    }

    private function key(string $kind, string $id): string
    {
        // Standard transients are blog-local, and the actor is part of the key.
        return 'lsd_business_' . $kind . '_' . hash('sha256', get_current_user_id() . ':' . $id);
    }

    private static function error(string $code, string $message, int $status, array $data = []): WP_Error
    {
        return new WP_Error('listdom_business_' . $code, $message, ['status' => $status] + $data);
    }

    private function candidate(array $place): array
    {
        $details = LSD_Business_Data::place_details($place);
        $candidate = [
            'id' => sanitize_text_field((string) ($place['id'] ?? '')),
            'name' => sanitize_text_field(LSD_Business_Data::decode_business_title((string) ($place['name'] ?? ''))),
            'address' => $details['address'],
            'phone' => $details['phones'][0] ?? '',
            'website' => $details['websites'][0] ?? '',
            'email' => $details['emails'][0] ?? '',
            'social_channels' => $details['social_channels'],
            'category' => $details['primary_category'] ?: $details['metadata']['category'],
            'alternate_categories' => $details['alternate_categories'],
            'category_hierarchy' => $details['metadata']['taxonomy'],
            'metadata' => $details['metadata'],
        ];
        if (isset($place['distance_meters'])) $candidate['distance_meters'] = (int) $place['distance_meters'];

        $latitude = $place['latitude'] ?? null;
        $longitude = $place['longitude'] ?? null;
        if (is_numeric($latitude) && $latitude >= -90 && $latitude <= 90 && is_numeric($longitude) && $longitude >= -180 && $longitude <= 180)
        {
            $candidate['latitude'] = (float) $latitude;
            $candidate['longitude'] = (float) $longitude;
        }

        return $candidate;
    }

    private function preview(string $id, array $saved, bool $replayed): array
    {
        $meta = $saved['meta'];
        $candidates = [];
        foreach ($saved['places'] as $place)
        {
            $place['duplicate'] = (new LSD_Business_Data_Matches())->find($place);
            unset($place['metadata']);
            $place['social_channels'] = (object) $place['social_channels'];
            $candidates[] = $place;
        }

        return [
            'search_id' => $id,
            'provider' => self::PROVIDER,
            'source' => sanitize_text_field((string) ($meta['source'] ?? '')),
            'attribution' => sanitize_text_field((string) ($meta['attribution'] ?? '')),
            'credits_charged' => isset($meta['credits_charged']) ? sanitize_text_field((string) $meta['credits_charged']) : null,
            'credits_balance' => isset($meta['credits_balance']) ? LSD_Business_Data::credit_balance($meta) : null,
            'expires_at' => $saved['expires_at'],
            'replayed' => $replayed,
            'candidates' => $candidates,
        ];
    }

    private function import_candidate(array $place, array $selection, array $source): array
    {
        $result = ['id' => $place['id']];
        $match = (new LSD_Business_Data_Matches())->find($place);
        if ($match['type'] === 'exact' || ($match['type'] === 'possible' && empty($selection['allow_possible_duplicate'])))
        {
            $message = $match['type'] === 'exact'
                ? __('This business already has a listing.', 'listdom')
                : __('A listing may already represent this business. Review the match before choosing to import it.', 'listdom');

            return $result + ['status' => 'skipped', 'code' => $match['type'] . '_duplicate', 'message' => $message, 'duplicate' => $match]
                + array_intersect_key($match, ['listing_id' => true, 'edit_url' => true]);
        }

        $fields = $selection['listing_fields'] ?? [];
        $category_codes = [];
        $primary_match = $place['category'] !== '' ? LSD_Business_Data::category_term($place['category']) : 0;
        if ($primary_match && !isset($fields['listing_category'])) $fields['listing_category'] = $primary_match;
        if (empty($fields['listing_category']))
            return $result + ['status' => 'error', 'code' => 'category_required', 'message' => __('Choose an existing Listdom category for this draft.', 'listdom')];
        if ($fields['listing_category'] === $primary_match) $category_codes[$primary_match] = $place['category'];

        if (!isset($fields['listing_categories']))
        {
            foreach ($place['alternate_categories'] as $code)
            {
                $term = LSD_Business_Data::category_term($code);
                if (!$term || $term === $fields['listing_category']) continue;
                $category_codes[$term] = $code;
                $fields['listing_categories'][] = $term;
            }

            if (isset($fields['listing_categories'])) $fields['listing_categories'] = array_values(array_unique($fields['listing_categories']));
        }

        $fields['title'] = $place['name'];
        $catalog = new LSD_Listings_Catalog();
        $membership = $this->resolve_membership($fields, $catalog);
        if (is_wp_error($membership))
        {
            return $result + [
                'status' => 'error',
                'code' => $membership->get_error_code(),
                'message' => $membership->get_error_message(),
                'fields' => $membership->get_error_data(),
            ];
        }

        $definitions = $catalog->definitions(['id' => 0, 'fields' => $fields]);
        $mapped = array_intersect_key($place, array_flip(['address', 'latitude', 'longitude', 'phone', 'website', 'email']));
        foreach ($mapped as $field => $value)
            if ($value !== '' && !array_key_exists($field, $fields) && !empty($definitions[$field]['writable'])) $fields[$field] = $value;

        $socials = array_intersect_key($place['social_channels'], $definitions['sc']['schema']['properties'] ?? []);
        if ($socials && !empty($definitions['sc']['writable']))
        {
            if (!isset($fields['sc'])) $fields['sc'] = $socials;
            else if ($fields['sc']) $fields['sc'] += $socials;
        }

        $metadata = [
            LSD_Business_Data::META_DETAILS => LSD_Business_Data::source_metadata($place['metadata'], $source, $category_codes),
            LSD_Business_Data::META_PLACE_ID => $place['id'],
        ];
        $draft = (new LSD_Listings_Workflow())->create_import_draft($fields, self::PROVIDER . ':' . $place['id'], $metadata);

        if (is_wp_error($draft))
        {
            $code = $draft->get_error_code();
            $data = (array) $draft->get_error_data();
            $listing_id = (int) ($data['id'] ?? 0);
            $duplicate = $code === 'listdom_business_already_imported';
            $message = $data['fields'][0]['message'] ?? __('The draft could not be confirmed. Check the listing or retry the same selection.', 'listdom');
            if ($duplicate) $message = __('This business already has a listing.', 'listdom');

            return $result + ['status' => $duplicate ? 'skipped' : 'error', 'code' => $code, 'message' => $message]
                + (isset($data['fields']) ? ['fields' => $data['fields']] : [])
                + (isset($data['outcome']) ? ['outcome' => $data['outcome']] : [])
                + LSD_Business_Data_Matches::listing_reference($listing_id);
        }

        return $result + ['status' => 'created', 'listing_id' => $draft['id'], 'edit_url' => $draft['edit_url']];
    }

    private function resolve_membership(array &$fields, LSD_Listings_Catalog $catalog)
    {
        $key = 'subscriptions.subscription_id';
        if (array_key_exists($key, $fields['extensions'] ?? [])) return true;

        $provider = $catalog->providers()['subscriptions'] ?? [];
        $definition = $provider['fields']['subscription_id'] ?? [];
        if (empty($definition['required']) || !current_user_can($definition['capability'])) return true;

        // Use the registered Membership provider and its validator, including
        // versions installed independently of the Business Data abilities.
        $choices = [];
        foreach (\LSDPACSUB\Subscriptions::active_memberships_by_user(get_current_user_id()) as $membership)
        {
            $value = (int) $membership->ID;
            $effective = $fields;
            $effective['extensions'][$key] = $value;
            if (call_user_func($provider['validate'], ['subscription_id' => $value], 0, $effective) !== true) continue;

            $package = (int) get_post_meta($value, 'lsd_package', true);
            $choices[] = ['value' => $value, 'label' => sanitize_text_field(get_the_title($package))];
        }

        if (count($choices) === 1)
        {
            $fields['extensions'][$key] = $choices[0]['value'];
            return true;
        }

        $message = $choices
            ? __('Choose an eligible listing membership and retry the selection.', 'listdom')
            : __('The importing account needs an active listing membership with capacity and access to the selected categories.', 'listdom');
        return new WP_Error('required_extension', $message, [
            ['field' => 'extensions.' . $key, 'message' => $message, 'choices' => array_slice($choices, 0, 20)],
        ]);
    }
}
