<?php

/** Native WordPress Abilities for business discovery and draft seeding. */
class LSD_Abilities_Business
{
    public function register(): void
    {
        $s = LSD_Abilities_Schema::class;
        $string = ['type' => 'string'];
        $nullable_string = ['type' => ['string', 'null']];
        $optional_input = ['type' => ['object', 'null']];
        $integer = ['type' => 'integer'];
        $bool = ['type' => 'boolean'];
        $code = ['type' => 'string', 'pattern' => '^[a-z0-9][a-z0-9_]{0,127}$'];
        $uuid = ['type' => 'string', 'format' => 'uuid'];
        $candidate_id = ['type' => 'string', 'minLength' => 1, 'maxLength' => 128];
        $categories = $s::list($code, LSD_Business_Data::MAX_CATEGORIES) + ['minItems' => 1, 'uniqueItems' => true];
        $provider = ['type' => 'string', 'enum' => [LSD_Business_Data_Discovery::PROVIDER]];
        $area = $s::object([
            'latitude' => ['type' => 'number', 'minimum' => -90, 'maximum' => 90],
            'longitude' => ['type' => 'number', 'minimum' => -180, 'maximum' => 180],
            'radius_km' => ['type' => 'number', 'minimum' => 0, 'exclusiveMinimum' => true, 'maximum' => LSD_Business_Data::MAX_RADIUS_KM],
        ], ['latitude', 'longitude', 'radius_km']);
        $scope = $s::object([
            'provider' => $provider,
            'categories' => $categories,
            'area' => $area,
            'area_label' => ['type' => 'string', 'maxLength' => 120],
            'limit' => ['type' => 'integer', 'minimum' => 1, 'maximum' => LSD_Business_Data::MAX_RESULTS],
        ], ['provider', 'area', 'limit']);

        $provider_result = $s::object([
            'id' => $provider,
            'name' => $string,
            'available' => $bool,
            'status' => $string,
            'requirements' => $string,
            'search_fields' => $s::list($string),
            'preview_fields' => $s::list($string),
            'draft_fields' => $s::list($string),
            'max_results' => $integer,
            'max_import' => $integer,
            'billing' => $string,
        ], ['id', 'name', 'available', 'status', 'requirements', 'search_fields', 'preview_fields', 'draft_fields', 'billing']);

        $category_result = $s::object([
            'categories' => $s::list($s::object(['code' => $code, 'label' => $string, 'parent' => $nullable_string], ['code', 'label', 'parent'])),
            'taxonomy_version' => $string,
            'next_cursor' => $nullable_string,
        ], ['categories', 'taxonomy_version', 'next_cursor']);

        $quote = $s::object([
            'quote_id' => $uuid,
            'expires_at' => $integer,
            'scope' => $scope,
            'max_credits' => $integer,
            'credits_balance' => $nullable_string,
        ], ['quote_id', 'expires_at', 'scope', 'max_credits', 'credits_balance']);

        $reference = ['listing_id' => ['type' => 'integer', 'minimum' => 1], 'edit_url' => $string];
        $duplicate = $s::object([
            'type' => ['type' => 'string', 'enum' => ['none', 'possible', 'exact']],
            'fields' => $s::list($string, 4),
        ] + $reference, ['type']);
        $candidate = $s::object([
            'id' => $candidate_id,
            'name' => $string,
            'address' => $string,
            'phone' => $string,
            'website' => $string,
            'email' => $string,
            'latitude' => ['type' => 'number'],
            'longitude' => ['type' => 'number'],
            'social_channels' => $s::object(array_fill_keys(['facebook', 'twitter', 'instagram', 'linkedin', 'youtube', 'tiktok'], $string)),
            'category' => $string,
            'alternate_categories' => $s::list($code),
            'category_hierarchy' => $s::list($code),
            'distance_meters' => ['type' => 'integer', 'minimum' => 0],
            'duplicate' => $duplicate,
        ], ['id', 'name', 'duplicate']);
        $search = $s::object([
            'search_id' => $uuid,
            'provider' => $provider,
            'source' => $string,
            'attribution' => $string,
            'credits_charged' => $nullable_string,
            'credits_balance' => $nullable_string,
            'expires_at' => $integer,
            'replayed' => $bool,
            'candidates' => $s::list($candidate, LSD_Business_Data::MAX_RESULTS),
        ], ['search_id', 'provider', 'source', 'attribution', 'expires_at', 'replayed', 'candidates']);

        $fields = (new LSD_Listings_Catalog())->input_properties();
        unset($fields['request_id'], $fields['title'], $fields['primary_category'], $fields['gallery_add'], $fields['gallery_remove']);
        // Add-ons can register after an MCP client initializes the ability catalog.
        // The managed draft workflow validates extension names and values at execution.
        $fields['extensions']['additionalProperties'] = true;
        $selection = $s::object([
            'id' => $candidate_id,
            'allow_possible_duplicate' => $bool,
            'listing_fields' => $s::object($fields),
        ], ['id']);
        $import_result = $s::object([
            'id' => $candidate_id,
            'status' => ['type' => 'string', 'enum' => ['created', 'skipped', 'error']],
            'code' => $string,
            'message' => $string,
            'outcome' => $string,
            'duplicate' => $duplicate,
            'fields' => $s::list($s::object([
                'field' => $string,
                'message' => $string,
                'choices' => $s::list($s::object(['value' => ['type' => ['integer', 'string']], 'label' => $string], ['value', 'label']), 20),
            ], ['field', 'message'])),
        ] + $reference, ['id', 'status']);

        $this->ability('list-business-providers', __('Check Webilia Business Data availability', 'listdom'),
            __('Report Webilia Business Data availability, configuration, supported fields, and credit limits.', 'listdom'),
            $optional_input + $s::object([]), $s::object(['providers' => $s::list($provider_result)], ['providers']), 'providers', true);
        $this->ability('list-business-data-categories', __('Find Webilia Business Data categories', 'listdom'),
            __('Resolve a business category keyword to Webilia category codes before quoting a search.', 'listdom'),
            $optional_input + $s::object([
                'keyword' => ['type' => 'string', 'minLength' => 2, 'maxLength' => 80],
                'parent' => $code,
                'cursor' => ['type' => 'string', 'maxLength' => 512],
                'limit' => ['type' => 'integer', 'minimum' => 1, 'maximum' => 100],
            ]), $category_result, 'categories', true);
        $this->ability('prepare-business-search', __('Quote a bounded business search', 'listdom'),
            __('Check search scope and maximum cost without running the metered search. Show the quote to the user before execution.', 'listdom'),
            $scope, $quote, 'prepare', false);
        $this->ability('search-businesses', __('Run an approved business search', 'listdom'),
            __('This operation can spend Webilia Credits. Pass the exact quote ID and set approved only after the user authorizes that scope and cost. Show candidates and ask which to import.', 'listdom'),
            $s::object(['quote_id' => $uuid, 'approved' => $bool], ['quote_id', 'approved']), $search, 'search', false, false, true);
        $this->ability('import-business-drafts', __('Create drafts from selected businesses', 'listdom'),
            __('Import only candidates explicitly selected by the user. Ask before overriding a possible duplicate. Review the drafts before requesting publication separately.', 'listdom'),
            $s::object(['search_id' => $uuid, 'candidates' => $s::list($selection, LSD_Business_Data::MAX_IMPORT) + ['minItems' => 1]], ['search_id', 'candidates']),
            $s::object(['search_id' => $uuid, 'results' => $s::list($import_result, LSD_Business_Data::MAX_IMPORT)], ['search_id', 'results']), 'import', false, true, true);
    }

    public function allowed(): bool
    {
        return get_current_user_id() > 0 && current_user_can('manage_options');
    }

    public function can_import(): bool
    {
        return $this->allowed() && (new LSD_Abilities_Listings())->can_create();
    }

    private function ability(string $name, string $label, string $description, array $input, array $output, string $method, bool $readonly, bool $import = false, bool $idempotent = false): void
    {
        LSD_Abilities_Schema::register(
            'listdom/' . $name, $label, $description, $input, $output,
            [$this, $import ? 'can_import' : 'allowed'],
            static function ($input) use ($method)
            {
                return (new LSD_Business_Data_Discovery())->$method(LSD_Abilities_Schema::input($input));
            },
            $readonly, false, true, [], $idempotent
        );
    }
}
