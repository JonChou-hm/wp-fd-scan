<?php
defined('ABSPATH') || exit;

class FajaedeAI_Geo_Audit {
    const LOCAL_TYPES = ['LocalBusiness', 'ProfessionalService', 'Store', 'Restaurant', 'Place'];
    const ONLINE_TYPES = ['OnlineBusiness', 'OnlineStore'];

    /**
     * Local SEO checks for one post: indexability, local business schema, NAP and a multilingual hint.
     *
     * @return array<int, array{check: string, status: string, message: string}>
     */
    public static function run_for_post(int $post_id): array {
        $report = [];

        if (!get_option('blog_public')) {
            $report[] = ['check' => 'indexability', 'status' => 'error',
                'message' => __('The site is set to "Discourage search engines from indexing this site" in Settings > Reading.', 'fajaedeai-geo')];
        }

        $entity = FajaedeAI_Geo_Schema_Generator::business_entity($post_id);
        $has_local = $entity && in_array($entity['type'], self::LOCAL_TYPES, true);
        $is_online = $entity && in_array($entity['type'], self::ONLINE_TYPES, true);
        if ($has_local) {
            $report[] = ['check' => 'local_schema', 'status' => 'ok',
                'message' => __('LocalBusiness schema detected.', 'fajaedeai-geo')];
        } elseif ($is_online) {   // declared online-only: a local type and a map do not apply
            $report[] = ['check' => 'local_schema', 'status' => 'ok',
                'message' => __('Online business: a local business type is not needed.', 'fajaedeai-geo')];
        } elseif ($entity) {   // plain Organization: suggest the most specific type
            $report[] = ['check' => 'local_schema', 'status' => 'info',
                'message' => __('Only online? Choose OnlineBusiness (or OnlineStore for a web shop). Do customers visit you, or do you serve a region? Then choose ProfessionalService, LocalBusiness, Store or Restaurant.', 'fajaedeai-geo')];
        } else {
            $report[] = ['check' => 'local_schema', 'status' => 'warning',
                'message' => __('No business yet: add an entity in the sidebar (for the whole site or this page).', 'fajaedeai-geo')];
        }

        $props = (array) ($entity['properties'] ?? []);
        if ($has_local) {
            // Local business: name, address and phone (NAP) are what local search matches on.
            $missing = array_keys(array_filter([
                __('name', 'fajaedeai-geo') => empty($entity['name']),
                __('street', 'fajaedeai-geo') => empty($props['street']) && empty($props['address']),
                __('postal code', 'fajaedeai-geo') => empty($props['postal_code']) && empty($props['address']),
                __('city', 'fajaedeai-geo') => empty($props['city']) && empty($props['address']),
                __('country', 'fajaedeai-geo') => empty($props['country']) && empty($props['address']),
                __('phone', 'fajaedeai-geo') => empty($props['phone']),
            ]));
            $report[] = $missing
                ? ['check' => 'nap', 'status' => 'warning',
                    /* translators: %s: missing fields, e.g. "address, phone" */
                    'message' => sprintf(__('Missing for local search: %s.', 'fajaedeai-geo'), implode(', ', $missing))]
                : ['check' => 'nap', 'status' => 'ok',
                    'message' => __('Name, address and phone (NAP) are present.', 'fajaedeai-geo')];
        } elseif ($entity) {
            // Online business: an address is optional; a way to reach you is enough.
            $has_contact = !empty($props['phone']) || !empty($props['email']) || !empty($props['url']);
            $report[] = $has_contact
                ? ['check' => 'contact', 'status' => 'ok',
                    'message' => __('Name and contact details are present.', 'fajaedeai-geo')]
                : ['check' => 'contact', 'status' => 'warning',
                    'message' => __('Add a phone number, email address or website to the entity.', 'fajaedeai-geo')];
        }

        $report[] = ['check' => 'hreflang', 'status' => 'info',
            'message' => __('If this is a multilingual site, check the hreflang tags.', 'fajaedeai-geo')];

        return $report;
    }
}
