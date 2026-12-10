<?php

/** Webilia Business Data shared by the admin import and native abilities. */
class LSD_Business_Data
{
    public const META_PLACE_ID = 'lsd_business_data_place_id';
    public const META_DETAILS = 'lsd_business_data_metadata';
    // Keep in sync with the Overture API's credits_per_places setting.
    public const RESULTS_PER_CREDIT = 5;
    public const MAX_RESULTS = 100;
    public const MAX_CATEGORIES = 5;
    public const MAX_RADIUS_KM = 50;
    public const MAX_IMPORT = 20;
    public const LISTING_STATUSES = ['draft', 'pending', 'publish', 'future', 'private'];
    private const CATEGORY_CACHE_TTL = 604800;
    private const CATEGORY_VERSION_TRANSIENT = 'lsd_business_data_taxonomy_version_v2';
    private const CATEGORY_TRANSIENT_PREFIX = 'lsd_business_data_categories_v2_';

    public static function categories(array $query, bool $refresh = false): array
    {
        $query = array_filter($query, static fn($value): bool => $value !== '' && $value !== null);
        $version = (string) get_transient(self::CATEGORY_VERSION_TRANSIENT);
        $key = self::CATEGORY_TRANSIENT_PREFIX . md5($version . '|' . wp_json_encode($query));
        $cached = !$refresh && $version !== '' ? get_transient($key) : false;
        if (is_array($cached)) return $cached;

        $data = LSD_Webilia_Connect::overtureCategories($query);
        $version = sanitize_text_field((string) ($data['taxonomy_version'] ?? ''));
        if ($version !== '')
        {
            set_transient(self::CATEGORY_VERSION_TRANSIENT, $version, self::CATEGORY_CACHE_TTL);
            set_transient(self::CATEGORY_TRANSIENT_PREFIX . md5($version . '|' . wp_json_encode($query)), $data, self::CATEGORY_CACHE_TTL);
        }

        return $data;
    }

    public static function search_request(string $key, array $categories, array $area, int $limit)
    {
        $latitude = $area['latitude'] ?? null;
        $longitude = $area['longitude'] ?? null;
        $radius = $area['radius_km'] ?? null;

        if (!count($categories) || count($categories) > self::MAX_CATEGORIES || count(array_unique($categories)) !== count($categories)
            || !is_numeric($latitude) || !is_finite((float) $latitude) || $latitude < -90 || $latitude > 90
            || !is_numeric($longitude) || !is_finite((float) $longitude) || $longitude < -180 || $longitude > 180
            || !is_numeric($radius) || !is_finite((float) $radius) || $radius <= 0 || $radius > self::MAX_RADIUS_KM
            || $limit < 1 || $limit > self::MAX_RESULTS || !wp_is_uuid($key))
        {
            return self::invalid_search();
        }

        foreach ($categories as $code)
            if (!preg_match('/^[a-z0-9][a-z0-9_]{0,127}$/D', $code)) return self::invalid_search();

        return [
            'idempotency_key' => $key,
            'categories' => $categories,
            'area' => ['latitude' => (float) $latitude, 'longitude' => (float) $longitude, 'radius_km' => (float) $radius],
            'limit' => $limit,
        ];
    }

    private static function invalid_search(): WP_Error
    {
        return new WP_Error('listdom_invalid_business_search', __('Provide one to five valid category codes, a valid map area, and a result limit between 1 and 100.', 'listdom'), ['status' => 422]);
    }

    public static function source_metadata(array $details, array $source, array $category_codes): array
    {
        return array_merge($details, [
            'source' => sanitize_text_field((string) ($source['source'] ?? '')),
            'attribution' => sanitize_text_field((string) ($source['attribution'] ?? '')),
            'provider_release' => sanitize_text_field((string) ($source['provider_release'] ?? '')),
            'search_id' => sanitize_text_field((string) ($source['search_id'] ?? '')),
            'category_term_codes' => $category_codes,
            'last_checked_at' => gmdate('c'),
            'last_synced_at' => gmdate('c'),
        ]);
    }

    public static function credit_balance(array $balance): string
    {
        $value = (string) ($balance['credits_balance'] ?? '0');
        if (!preg_match('/^-?(?:0|[1-9][0-9]*)(?:\.([0-9]{1,3}))?$/D', $value, $parts)) return '0.000';

        return $value . (strpos($value, '.') !== false ? str_repeat('0', 3 - strlen($parts[1])) : '.000');
    }

    public static function existing_listing(string $place_id, int $except_id = 0, array $statuses = self::LISTING_STATUSES): int
    {
        $ids = get_posts([
            'post_type' => LSD_Base::PTYPE_LISTING,
            'post_status' => $statuses,
            'fields' => 'ids',
            'posts_per_page' => 1,
            'post__not_in' => $except_id ? [$except_id] : [],
            'meta_query' => [['key' => self::META_PLACE_ID, 'value' => $place_id, 'type' => 'BINARY']],
        ]);
        return isset($ids[0]) ? (int) $ids[0] : 0;
    }

    public static function place_details(array $place): array
    {
        $addresses = [];
        foreach ((array) ($place['addresses'] ?? []) as $address)
        {
            if (!is_array($address)) continue;
            $addresses[] = array_map('sanitize_text_field', [
                'freeform' => (string) ($address['freeform'] ?? ''), 'locality' => (string) ($address['locality'] ?? ''),
                'postcode' => (string) ($address['postcode'] ?? ''), 'region' => (string) ($address['region'] ?? ''),
                'country' => (string) ($address['country'] ?? ''),
            ]);
        }

        $parts = [];
        $firstAddress = $addresses[0] ?? [];
        foreach (['freeform', 'locality', 'region', 'postcode', 'country'] as $field)
        {
            $part = trim($firstAddress[$field] ?? '');
            if ($part === '') continue;
            foreach (explode(',', implode(', ', $parts)) as $existingPart)
            {
                if (strcasecmp(trim($existingPart), $part) === 0) continue 2;
            }
            $parts[] = $part;
        }

        $address = $parts ? implode(', ', $parts) : sanitize_text_field((string) ($place['address'] ?? ''));

        $phones = self::place_values($place['phones'] ?? [], 'sanitize_text_field', $place['phone'] ?? '');
        $websites = self::place_values($place['websites'] ?? [], 'esc_url_raw', $place['website'] ?? '');
        $emails = self::place_values($place['emails'] ?? [], 'sanitize_email', $place['email'] ?? '');
        $socials = self::place_values($place['socials'] ?? [], 'esc_url_raw');
        $taxonomy = self::place_values($place['taxonomy'] ?? [], 'sanitize_key');
        $alternates = self::place_values($place['alternate_categories'] ?? [], 'sanitize_key');
        $brand = is_array($place['brand'] ?? null) ? $place['brand'] : [];

        $socialChannels = [];
        foreach ($socials as $url)
        {
            $host = strtolower((string) parse_url($url, PHP_URL_HOST));
            foreach (['facebook' => ['facebook.com', 'fb.com'], 'twitter' => ['twitter.com', 'x.com'], 'instagram' => ['instagram.com'], 'linkedin' => ['linkedin.com'], 'youtube' => ['youtube.com', 'youtu.be'], 'tiktok' => ['tiktok.com']] as $network => $domains)
            {
                foreach ($domains as $domain)
                {
                    if (($host === $domain || substr($host, -strlen('.' . $domain)) === '.' . $domain) && !isset($socialChannels[$network])) $socialChannels[$network] = $url;
                }
            }
        }

        return [
            'address' => $address, 'phones' => $phones, 'websites' => $websites, 'emails' => $emails,
            'social_channels' => $socialChannels,
            'primary_category' => sanitize_key((string) ($place['primary_category'] ?? '')),
            'alternate_categories' => $alternates,
            'metadata' => [
                'category' => sanitize_key((string) ($place['category'] ?? '')),
                'primary_category' => sanitize_key((string) ($place['primary_category'] ?? '')),
                'taxonomy' => $taxonomy, 'alternate_categories' => $alternates,
                'addresses' => $addresses, 'phones' => $phones, 'websites' => $websites, 'emails' => $emails, 'socials' => $socials,
                'brand' => ['name' => sanitize_text_field((string) ($brand['name'] ?? '')), 'wikidata' => sanitize_text_field((string) ($brand['wikidata'] ?? ''))],
                'operating_status' => sanitize_key((string) ($place['operating_status'] ?? '')),
                'confidence' => isset($place['confidence']) && is_numeric($place['confidence']) ? (float) $place['confidence'] : null,
                'place_version' => isset($place['place_version']) ? absint($place['place_version']) : null,
            ],
        ];
    }

    private static function place_values($values, string $sanitize, $fallback = ''): array
    {
        $values = is_array($values) ? $values : [];
        if (!$values && is_scalar($fallback) && (string) $fallback !== '') $values = [$fallback];

        return array_values(array_unique(array_filter(array_map(static function ($value) use ($sanitize): string
        {
            return is_scalar($value) ? (string) $sanitize((string) $value) : '';
        }, $values), static fn(string $value): bool => $value !== '')));
    }

    public static function category_term(string $code, bool $create = false): int
    {
        $slug = sanitize_title($code);
        $term = get_term_by('slug', $slug, LSD_Base::TAX_CATEGORY);
        if ($term) return (int) $term->term_id;

        $words = explode('_', $code);
        $label = implode(' ', array_map(static function (string $word, int $index): string
        {
            if ($index > 0 && in_array($word, ['and', 'or', 'of', 'the'], true)) return $word;
            return $word === 'b2b' ? 'B2B' : ucfirst($word);
        }, $words, array_keys($words)));

        if (!$create)
        {
            $matches = get_terms(['taxonomy' => LSD_Base::TAX_CATEGORY, 'name' => $label, 'hide_empty' => false, 'number' => 2]);
            return !is_wp_error($matches) && count($matches) === 1 ? (int) $matches[0]->term_id : 0;
        }

        $term = get_term_by('name', $label, LSD_Base::TAX_CATEGORY);
        if ($term) return (int) $term->term_id;

        $created = wp_insert_term($label, LSD_Base::TAX_CATEGORY, ['slug' => $slug]);
        if (is_wp_error($created)) return 0;

        return (int) $created['term_id'];
    }

    public static function decode_business_title(string $title): string
    {
        return html_entity_decode($title, ENT_QUOTES | ENT_HTML5, 'UTF-8');
    }
}
