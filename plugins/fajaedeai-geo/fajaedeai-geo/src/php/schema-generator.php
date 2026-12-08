<?php
defined('ABSPATH') || exit;

class FajaedeAI_Geo_Schema_Generator {
    const BUSINESS_TYPES = ['Organization', 'OnlineBusiness', 'OnlineStore', 'LocalBusiness', 'ProfessionalService', 'Store', 'Restaurant', 'Place'];

    /** The first business-like entity of the post (or a site-wide one), or null. */
    public static function business_entity(int $post_id): ?array {
        foreach (FajaedeAI_Geo_Entity_Storage::get_entities_for_post($post_id) as $entity) {
            if (in_array($entity['type'] ?? '', self::BUSINESS_TYPES, true)) {
                return $entity;
            }
        }
        return null;
    }

    /** "52.37, 4.89" -> GeoCoordinates; anything else is left out (schema.org expects coordinates). */
    private static function geo(string $value): ?array {
        if (!preg_match('/^\s*(-?\d{1,2}(?:\.\d+)?)\s*[,;]\s*(-?\d{1,3}(?:\.\d+)?)\s*$/', $value, $m)) {
            return null;
        }
        return ['@type' => 'GeoCoordinates', 'latitude' => (float) $m[1], 'longitude' => (float) $m[2]];
    }

    public static function generate_for_post(int $post_id): ?array {
        $post = get_post($post_id);
        if (!$post) {
            return null;
        }
        $url = get_permalink($post);
        $description = has_excerpt($post) ? get_the_excerpt($post)
            : wp_trim_words(wp_strip_all_tags(strip_shortcodes($post->post_content)), 40, '…');
        $published = get_post_time('c', true, $post);
        $modified = get_post_modified_time('c', true, $post);
        $graph = [[
            '@type' => 'WebPage',
            '@id' => $url . '#webpage',
            'url' => $url,
            'name' => get_the_title($post),
            'description' => $description,
            'datePublished' => $published,
            'dateModified' => $modified,
            'mainEntity' => ['@id' => $url . '#article'],
        ], [
            '@type' => 'Article',
            '@id' => $url . '#article',
            'headline' => get_the_title($post),
            'description' => $description,
            'datePublished' => $published,
            'dateModified' => $modified,
            'mainEntityOfPage' => ['@id' => $url . '#webpage'],
        ]];

        $business = self::business_node($post_id);
        if ($business) {
            $graph[] = $business;
            $graph[1]['publisher'] = ['@id' => $business['@id']];
        }

        return ['@context' => 'https://schema.org', '@graph' => $graph];
    }

    /**
     * Only the business (address, phone, coordinates). Used when another SEO plugin already prints the
     * WebPage/Article schema: the local details still reach search engines, nothing is printed twice.
     */
    public static function generate_business_only(int $post_id): ?array {
        $business = self::business_node($post_id);
        return $business ? ['@context' => 'https://schema.org', '@graph' => [$business]] : null;
    }

    private static function business_node(int $post_id): ?array {
        $entity = self::business_entity($post_id);
        if (!$entity) {
            return null;
        }
        $props = (array) ($entity['properties'] ?? []);
        $base = empty($entity['post_id']) ? home_url('/') : (string) get_permalink((int) $entity['post_id']);
        return array_filter([
            '@type' => $entity['type'],
            // Site-wide entity: one @id for the whole site. A page's own entity (e.g. a branch) gets its own @id.
            '@id' => $base . '#' . strtolower($entity['type']),
            'name' => ($entity['name'] ?? '') !== '' ? $entity['name'] : get_bloginfo('name'),
            'url' => self::url((string) ($props['url'] ?? home_url('/'))),
            'telephone' => isset($props['phone']) ? self::phone((string) $props['phone'], self::country((string) ($props['country'] ?? ''))) : null,
            'email' => $props['email'] ?? null,
            'address' => self::address($props),
            'logo' => $props['logo'] ?? null,
            'geo' => isset($props['geo']) ? self::geo((string) $props['geo']) : null,
            'sameAs' => !empty($props['same_as']) ? array_values(array_filter(explode("\n", (string) $props['same_as']))) : null,
        ]);
    }

    /** PostalAddress from the separate fields (what Google and local SEO scanners read); the 0.1.0 single line as fallback. */
    private static function address(array $props) {
        $country = self::country((string) ($props['country'] ?? ''));
        $postal = array_filter([
            '@type' => 'PostalAddress',
            'streetAddress' => isset($props['street']) ? ucfirst(trim((string) $props['street'])) : null,
            'postalCode' => isset($props['postal_code']) ? self::postal_code((string) $props['postal_code']) : null,
            'addressLocality' => isset($props['city']) ? ucfirst(trim((string) $props['city'])) : null,
            'addressCountry' => $country !== '' ? $country : null,
        ]);
        if (count($postal) > 1) {
            return $postal;
        }
        return $props['address'] ?? null;
    }

    // --- Tidy what people type into what search engines expect. Only the output changes, never the saved values.

    /** Country names people type (Dutch, English, French, German) -> the two-letter code Google expects. */
    const COUNTRIES = [
        'nederland' => 'NL', 'netherlands' => 'NL', 'the netherlands' => 'NL', 'holland' => 'NL', 'pays-bas' => 'NL', 'niederlande' => 'NL',
        'belgie' => 'BE', 'belgië' => 'BE', 'belgium' => 'BE', 'belgique' => 'BE', 'belgien' => 'BE',
        'duitsland' => 'DE', 'germany' => 'DE', 'deutschland' => 'DE', 'allemagne' => 'DE',
        'frankrijk' => 'FR', 'france' => 'FR', 'frankreich' => 'FR',
        'luxemburg' => 'LU', 'luxembourg' => 'LU',
        'verenigd koninkrijk' => 'GB', 'united kingdom' => 'GB', 'engeland' => 'GB', 'england' => 'GB', 'uk' => 'GB',
        'oostenrijk' => 'AT', 'austria' => 'AT', 'österreich' => 'AT',
        'zwitserland' => 'CH', 'switzerland' => 'CH', 'schweiz' => 'CH', 'suisse' => 'CH',
        'spanje' => 'ES', 'spain' => 'ES', 'españa' => 'ES', 'italie' => 'IT', 'italië' => 'IT', 'italy' => 'IT',
        'suriname' => 'SR', 'curacao' => 'CW', 'curaçao' => 'CW', 'aruba' => 'AW',
        'verenigde staten' => 'US', 'united states' => 'US', 'usa' => 'US',
    ];

    /** Countries whose national numbers start with a 0 that is dropped after the country code. */
    const CALLING_CODES = ['NL' => '31', 'BE' => '32', 'DE' => '49', 'FR' => '33', 'GB' => '44', 'AT' => '43', 'CH' => '41'];

    /** "Nederland" -> "NL", "nl" -> "NL"; an unknown name stays as typed. */
    public static function country(string $value): string {
        $value = trim($value);
        if (preg_match('/^[A-Za-z]{2}$/', $value)) {
            $code = strtoupper($value);
            return $code === 'UK' ? 'GB' : $code;
        }
        $key = function_exists('mb_strtolower') ? mb_strtolower($value, 'UTF-8') : strtolower($value);
        return self::COUNTRIES[$key] ?? $value;
    }

    /** Dutch postcodes in their official form ("3061sj" -> "3061 SJ"); others only trimmed. */
    public static function postal_code(string $value): string {
        $value = trim((string) preg_replace('/\s+/', ' ', $value));
        return preg_match('/^(\d{4})\s?([A-Za-z]{2})$/', $value, $m) ? $m[1] . ' ' . strtoupper($m[2]) : $value;
    }

    /** International form for search engines ("0630354422" in NL -> "+31630354422"); left alone when unsure. */
    public static function phone(string $value, string $country): string {
        $value = trim($value);
        $digits = (string) preg_replace('/[\s\-\.\(\)\/]/', '', $value);
        if (preg_match('/^\+\d{7,15}$/', $digits)) {
            return $digits;
        }
        if (preg_match('/^00(\d{7,15})$/', $digits, $m)) {
            return '+' . $m[1];
        }
        if (isset(self::CALLING_CODES[$country]) && preg_match('/^0(\d{6,14})$/', $digits, $m)) {
            return '+' . self::CALLING_CODES[$country] . $m[1];
        }
        return $value;
    }

    /** The site's own address over https when the site itself runs on https. */
    public static function url(string $value): string {
        $home = home_url('/');
        if (stripos($value, 'http://') === 0 && stripos($home, 'https://') === 0
            && strtolower((string) wp_parse_url($value, PHP_URL_HOST)) === strtolower((string) wp_parse_url($home, PHP_URL_HOST))) {
            return 'https://' . substr($value, 7);
        }
        return $value;
    }

    /** JSON-LD that can never close its script tag: <, >, &, ' and " are written as \u escapes. */
    public static function to_json(array $schema): string {
        return (string) wp_json_encode($schema, JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT);
    }
}
