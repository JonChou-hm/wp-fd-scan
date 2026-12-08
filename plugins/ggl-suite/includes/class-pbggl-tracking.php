<?php
namespace PBGGL;

defined('ABSPATH') || exit;

final class Tracking {
    /** @var Settings */
    private $settings;

    public function __construct(Settings $settings) {
        $this->settings = $settings;
    }

    public function enqueue_frontend_assets(): void {
        $debug_active = $this->is_debug_active();
        if (!$this->is_data_layer_output_enabled() && !$debug_active) {
            return;
        }

        $frontend_path = PBGGL_PLUGIN_DIR . 'assets/js/pbggl-frontend.js';
        $frontend_ver = is_readable($frontend_path) ? (string)filemtime($frontend_path) : PBGGL_VERSION;
        wp_register_script('pbggl-frontend', PBGGL_PLUGIN_URL . 'assets/js/pbggl-frontend.js', [], $frontend_ver, false);
        wp_enqueue_script('pbggl-frontend');

        $consent_enabled = (int)$this->settings->get('consent_mode_enabled', 0) === 1 && $this->settings->has_legal_basis();
        $attribution_enabled = (int)$this->settings->get('attribution_enabled', 0) === 1 && $this->settings->has_legal_basis();
        $gtm_id = strtoupper(trim((string)$this->settings->get('gtm_id', '')));
        $page_view_recovery_delay = (int)apply_filters('pbggl_page_view_recovery_delay_ms', 1800, $this->settings);
        $page_view_recovery_delay = max(500, min(10000, $page_view_recovery_delay));

        $consent_integration = (string)$this->settings->get('consent_integration', 'off');
        $cookie_extender = [
            'enabled' => false,
            'days' => 90,
            'cookieNames' => [],
            'extendUtm' => false,
        ];
        $cookie_extender = (array)apply_filters('pbggl_cookie_extender_config', $cookie_extender, $this->settings);

        $conf = [
            'debug' => $debug_active,
            'debugParam' => (string)$this->settings->get('debug_param', 'pbggl_debug'),
            'isAdmin' => is_user_logged_in() && current_user_can('manage_options'),
            'dataLayer' => [
                'enabled' => $this->is_data_layer_output_enabled(),
                'scroll' => (int)$this->settings->get('event_scroll', 1) === 1,
                'formSubmit' => (int)$this->settings->get('event_form_submit', 1) === 1,
                'browser' => (int)$this->settings->get('event_browser_data', 1) === 1,
                'os' => (int)$this->settings->get('event_os_data', 1) === 1,
                'device' => (int)$this->settings->get('event_device_data', 1) === 1,
                'outbound' => (int)$this->settings->get('event_outbound_click', 1) === 1,
                'download' => (int)$this->settings->get('event_file_download', 1) === 1,
                'video' => (int)$this->settings->get('event_video_engagement', 1) === 1,
                'viewPromotion' => (int)$this->settings->get('event_view_promotion', 1) === 1,
                'selectPromotion' => (int)$this->settings->get('event_select_promotion', 1) === 1,
            ],
            'consentMode' => [
                'enabled' => $consent_enabled,
                'suppressUntilConsent' => $consent_enabled && (int)$this->settings->get('consent_event_suppression_enabled', 0) === 1,
                'defaults' => [
                    'ad_storage' => (string)$this->settings->get('consent_ad_storage', 'denied'),
                    'analytics_storage' => (string)$this->settings->get('consent_analytics_storage', 'denied'),
                    'ad_user_data' => (string)$this->settings->get('consent_ad_user_data', 'denied'),
                    'ad_personalization' => (string)$this->settings->get('consent_ad_personalization', 'denied'),
                    'functionality_storage' => (string)$this->settings->get('consent_functionality_storage', 'granted'),
                    'personalization_storage' => (string)$this->settings->get('consent_personalization_storage', 'denied'),
                    'security_storage' => (string)$this->settings->get('consent_security_storage', 'granted'),
                ],
                'acceptSelector' => (string)$this->settings->get('consent_accept_selector', ''),
                'rejectSelector' => (string)$this->settings->get('consent_reject_selector', ''),
            ],
            'pageViewRecovery' => [
                // Do not manufacture page views for dataLayer-only installations.
                'enabled' => $this->is_enabled() && (bool)preg_match('/^GTM-[A-Z0-9]+$/', $gtm_id),
                'delayMs' => $page_view_recovery_delay,
            ],
            'attribution' => [
                'enabled' => $attribution_enabled,
                'cookieDays' => Entitlements::can('reporting.advanced') ? (int)$this->settings->get('attribution_cookie_days', 90) : 90,
            ],
            'consentIntegration' => $consent_integration,
            'cookieExtender' => $cookie_extender,
            'conflictScan' => [
                'enabled' => (int)$this->settings->get('conflict_scan_enabled', 1) === 1,
                'reportUrl' => admin_url('admin-ajax.php'),
                'nonce' => wp_create_nonce('pbggl_conflict_report'),
            ],
            'observations' => [
                'enabled' => is_user_logged_in() && current_user_can('manage_options'),
                'url' => admin_url('admin-ajax.php'),
                'nonce' => wp_create_nonce('pbggl_browser_observation'),
            ],
        ];
        wp_add_inline_script('pbggl-frontend', 'window.PBGGL = window.PBGGL || {}; window.PBGGL.conf = ' . wp_json_encode($conf) . ';', 'before');

        if ($debug_active) {
            wp_enqueue_style('pbggl-debug', PBGGL_PLUGIN_URL . 'assets/css/pbggl-debug.css', [], PBGGL_VERSION);
        }
    }

    public function handle_browser_observation(): void {
        if (!current_user_can('manage_options')) {
            wp_send_json_error(['message' => 'Forbidden'], 403);
        }
        check_ajax_referer('pbggl_browser_observation', 'nonce');
        $allowed = [
            'view_item_list', 'select_item', 'view_item', 'add_to_cart', 'remove_from_cart',
            'view_cart', 'begin_checkout', 'add_shipping_info', 'add_payment_info', 'purchase',
            'refund', 'view_promotion', 'select_promotion', 'ggl_checkout_error',
            'drawer_surface', 'drawer_cart_click', 'drawer_checkout_click',
            'ggl_payment_failure', 'pbggl_consent_default', 'pbggl_consent_update',
        ];
        $event_name = isset($_POST['event_name']) ? sanitize_key(wp_unslash($_POST['event_name'])) : '';
        $event_id = isset($_POST['event_id']) ? sanitize_key(wp_unslash($_POST['event_id'])) : '';
        if (!in_array($event_name, $allowed, true) || $event_id === '') {
            wp_send_json_error(['message' => 'Invalid event'], 400);
        }
        $user_id = get_current_user_id();
        $rate_key = 'pbggl_browser_observe_' . $user_id;
        $count = (int)get_transient($rate_key);
        if ($count >= 250) {
            wp_send_json_error(['message' => 'Rate limit'], 429);
        }
        set_transient($rate_key, $count + 1, HOUR_IN_SECONDS);
        $recorded = Plugin::instance()->observations->record(
            $event_name,
            $event_id,
            'browser',
            'browser_confirmed'
        );
        wp_send_json_success(['recorded' => $recorded]);
    }

    public function render_page_context(): void {
        if (!$this->is_data_layer_output_enabled()) {
            return;
        }

        $events = [];
        $events['user_register'] = (int)$this->settings->get('event_user_register', 1) === 1;
        $events['user_login'] = (int)$this->settings->get('event_user_login', 1) === 1;

        if ($events['user_register'] && !empty($_COOKIE['pbggl_reg'])) {
            $this->print_datalayer_push(['event' => 'pbggl_user_register']);
            $this->clear_event_cookie('pbggl_reg');
        }

        if ($events['user_login'] && !empty($_COOKIE['pbggl_login'])) {
            $this->print_datalayer_push(['event' => 'pbggl_user_login']);
            $this->clear_event_cookie('pbggl_login');
        }

        $payload = ['event' => 'pbggl_page_meta'];
        $has_fields = false;

        if ((int)$this->settings->get('event_page_url', 1) === 1) {
            $payload['page_url'] = $this->get_current_url();
            $has_fields = true;
        }

        if ((int)$this->settings->get('event_post_id', 1) === 1 && is_singular()) {
            $payload['post_id'] = get_queried_object_id();
            $has_fields = true;
        }

        if ((int)$this->settings->get('event_post_title', 1) === 1) {
            $title = $this->get_page_title();
            if ($title !== '') {
                $payload['page_title'] = $title;
                $has_fields = true;
            }
        }

        if ((int)$this->settings->get('event_post_type', 1) === 1) {
            $post_type = $this->get_page_post_type();
            if ($post_type !== '') {
                $payload['post_type'] = $post_type;
                $has_fields = true;
            }
        }

        if ((int)$this->settings->get('event_post_author_id', 1) === 1 && is_singular()) {
            $author_id = (int)get_post_field('post_author', get_queried_object_id());
            if ($author_id > 0) {
                $payload['post_author_id'] = $author_id;
                $has_fields = true;
            }
        }

        if ((int)$this->settings->get('event_post_author_name', 1) === 1 && is_singular()) {
            $author_id = (int)get_post_field('post_author', get_queried_object_id());
            $author = $author_id > 0 ? get_userdata($author_id) : false;
            if ($author instanceof \WP_User) {
                $payload['post_author_name'] = $author->display_name;
                $has_fields = true;
            }
        }

        if ((int)$this->settings->get('event_post_date', 1) === 1 && is_singular()) {
            $date = get_the_date('c', get_queried_object_id());
            if ($date) {
                $payload['post_date'] = $date;
                $has_fields = true;
            }
        }

        if ((int)$this->settings->get('event_post_format', 1) === 1 && is_singular()) {
            $format = get_post_format(get_queried_object_id());
            $payload['post_format'] = $format ? (string)$format : 'standard';
            $has_fields = true;
        }

        if ((int)$this->settings->get('event_post_terms', 1) === 1 && is_singular()) {
            $terms = $this->get_post_terms_payload(get_queried_object_id());
            if (!empty($terms)) {
                $payload['post_terms'] = $terms;
                $has_fields = true;
            }
        }

        if ((int)$this->settings->get('event_post_tags', 1) === 1 && is_singular()) {
            $tags = $this->get_post_tags_payload(get_queried_object_id());
            if (!empty($tags)) {
                $payload['post_tags'] = $tags;
                $has_fields = true;
            }
        }

        if ((int)$this->settings->get('event_category_list', 1) === 1) {
            $categories = $this->get_category_list_payload();
            if (!empty($categories)) {
                $payload['category_list'] = $categories;
                $has_fields = true;
            }
        }

        if ((int)$this->settings->get('event_post_count', 1) === 1) {
            $count = $this->get_post_count_payload();
            if (!empty($count)) {
                $payload['post_count'] = $count['post_count'];
                $payload['found_posts'] = $count['found_posts'];
                $has_fields = true;
            }
        }

        if ((int)$this->settings->get('event_search_data', 1) === 1 && function_exists('is_search') && is_search()) {
            $payload['search_term'] = get_search_query();
            $payload['search_results'] = $this->get_search_results_count();
            $payload['search_referrer'] = wp_get_referer() ?: '';
            $has_fields = true;
        }

        if ((int)$this->settings->get('event_cloudflare_country', 1) === 1) {
            $cf = $this->detect_country_from_headers();
            if ($cf !== '') {
                $payload['geo_country'] = $cf;
                $payload['cloudflare_country'] = $cf;
                $has_fields = true;
            }
        }

        if ($has_fields) {
            $this->print_datalayer_push($payload);
        }
    }

    public function mark_user_registered(int $user_id): void {
        if (!$this->is_data_layer_output_enabled()) {
            return;
        }
        if ((int)$this->settings->get('event_user_register', 1) !== 1) {
            return;
        }
        $this->set_event_cookie('pbggl_reg');
    }

    public function mark_user_login(string $user_login, \WP_User $user): void {
        if (!$this->is_data_layer_output_enabled()) {
            return;
        }
        if ((int)$this->settings->get('event_user_login', 1) !== 1) {
            return;
        }
        $this->set_event_cookie('pbggl_login');
    }

    public function render_head_snippets(): void {
        if (!$this->is_enabled()) {
            return;
        }

        wp_register_script('pbggl-head-snippets', false, [], PBGGL_VERSION, false);
        wp_enqueue_script('pbggl-head-snippets');
        wp_add_inline_script('pbggl-head-snippets', 'window.dataLayer=window.dataLayer||[];', 'before');

        $gtm_id = trim((string)$this->settings->get('gtm_id', ''));
        if (empty($gtm_id)) {
            return;
        }

        if ((int)$this->settings->get('conflict_disable_gtm_injection', 0) === 1) {
            return;
        }

        $gtm_js_url = $this->get_gtm_js_url($gtm_id);
        $loader = "(function(w,d,s,l,i){w[l]=w[l]||[];w[l].push({'gtm.start':new Date().getTime(),event:'gtm.js'});var f=d.getElementsByTagName(s)[0],j=d.createElement(s),dl=l!='dataLayer'?'&l='+l:'';j.async=true;j.src=" . wp_json_encode($gtm_js_url) . "+dl;f.parentNode.insertBefore(j,f);})(window,document,'script','dataLayer'," . wp_json_encode($gtm_id) . ');';

        wp_add_inline_script('pbggl-head-snippets', $loader, 'after');
    }

    public function render_body_snippets(): void {
        if (!$this->is_enabled()) {
            return;
        }

        $gtm_id = trim((string)$this->settings->get('gtm_id', ''));
        if (empty($gtm_id)) {
            return;
        }

        if ((int)$this->settings->get('conflict_disable_gtm_injection', 0) === 1) {
            return;
        }

        // noscript iframe: match the chosen loader domain (or local proxy domain).
        $ns_url = $this->get_ns_url($gtm_id);

        echo '<noscript><iframe src="' . esc_url($ns_url) . '" height="0" width="0" style="display:none;visibility:hidden"></iframe></noscript>' . "\n";
    }

    public function register_shortcodes(): void {
        if ((int)$this->settings->get('custom_events_enabled', 0) !== 1) {
            return;
        }
        add_shortcode('pbggl_event', function ($atts) {
            $atts = shortcode_atts([
                'name' => '',
                'data' => '',
            ], $atts, 'pbggl_event');

            $name = trim((string)$atts['name']);
            if ($name === '') {
                return '';
            }
            $data = [];
            if (!empty($atts['data'])) {
                $decoded = json_decode((string)$atts['data'], true);
                if (is_array($decoded)) {
                    $data = $decoded;
                }
            }
            $payload = array_merge($data, ['event' => $name]);
            return wp_get_inline_script_tag('window.dataLayer=window.dataLayer||[];window.dataLayer.push(' . wp_json_encode($payload) . ');');
        });
    }

    private function get_gtm_js_url(string $gtm_id): string {
        $url = 'https://www.googletagmanager.com/gtm.js?id=' . rawurlencode($gtm_id);
        $server = trim((string)$this->settings->get('server_container_url', ''));
        if ((int)$this->settings->get('use_server_loader', 0) === 1 && $server !== '') {
            $url = rtrim($server, '/') . '/gtm.js?id=' . rawurlencode($gtm_id);
        }
        return (string)apply_filters('pbggl_gtm_js_url', $url, $gtm_id, $this->settings);
    }

    private function get_ns_url(string $gtm_id): string {
        $url = 'https://www.googletagmanager.com/ns.html?id=' . rawurlencode($gtm_id);
        $server = trim((string)$this->settings->get('server_container_url', ''));
        if ((int)$this->settings->get('use_server_loader', 0) === 1 && $server !== '') {
            $url = rtrim($server, '/') . '/ns.html?id=' . rawurlencode($gtm_id);
        }
        return (string)apply_filters('pbggl_gtm_ns_url', $url, $gtm_id, $this->settings);
    }

    private function is_enabled(): bool {
        return (int)$this->settings->get('enabled', 1) === 1;
    }

    private function is_data_layer_output_enabled(): bool {
        if ((int)$this->settings->get('data_layer_enabled', 1) !== 1) {
            return false;
        }

        return $this->is_enabled() || (int)$this->settings->get('data_layer_without_gtm_enabled', 0) === 1;
    }

    private function is_debug_active(): bool {
        if ((int)$this->settings->get('debug', 0) !== 1) {
            return false;
        }
        if (!is_user_logged_in() || !current_user_can('manage_options')) {
            return false;
        }
        $param = (string)$this->settings->get('debug_param', 'pbggl_debug');
        return isset($_GET[$param]) && sanitize_text_field(wp_unslash($_GET[$param])) === '1';
    }

    private function print_datalayer_push(array $payload): void {
        wp_print_inline_script_tag('window.dataLayer=window.dataLayer||[];(window.PBGGL&&window.PBGGL.push?window.PBGGL.push:function(p){window.dataLayer.push(p);})(' . wp_json_encode($payload) . ');');
    }

    private function detect_country_from_headers(): string {
        foreach (['HTTP_CF_IPCOUNTRY', 'HTTP_CLOUDFRONT_VIEWER_COUNTRY', 'HTTP_X_APPENGINE_COUNTRY', 'HTTP_X_VERCEL_IP_COUNTRY', 'HTTP_X_COUNTRY_CODE'] as $key) {
            if (!empty($_SERVER[$key])) {
                $header = sanitize_text_field(wp_unslash((string)$_SERVER[$key]));
                $country = strtoupper(substr(preg_replace('/[^A-Za-z]/', '', $header), 0, 2));
                if ($country !== '') {
                    return $country;
                }
            }
        }
        return '';
    }

    private function get_current_url(): string {
        $url = add_query_arg([]);
        if (empty($url)) {
            return home_url('/');
        }
        return esc_url_raw($url);
    }

    private function get_page_title(): string {
        if (is_singular()) {
            $title = get_the_title();
            return $title ? wp_strip_all_tags($title) : '';
        }
        $title = wp_get_document_title();
        return $title ? wp_strip_all_tags($title) : '';
    }

    private function get_page_post_type(): string {
        if (is_singular()) {
            $type = get_post_type();
            return $type ? (string)$type : '';
        }
        if (function_exists('is_post_type_archive') && is_post_type_archive()) {
            $pt = get_query_var('post_type');
            if (is_array($pt)) {
                return $pt[0] ?? '';
            }
            return $pt ? (string)$pt : '';
        }
        if (function_exists('is_home') && is_home()) {
            return 'post';
        }
        if (function_exists('is_search') && is_search()) {
            return 'search';
        }
        return '';
    }

    private function get_search_results_count(): int {
        global $wp_query;
        if ($wp_query && isset($wp_query->found_posts)) {
            return (int)$wp_query->found_posts;
        }
        return 0;
    }

    private function get_post_terms_payload(int $post_id): array {
        $taxonomies = get_object_taxonomies(get_post_type($post_id), 'objects');
        if (empty($taxonomies)) {
            return [];
        }

        $payload = [];
        foreach ($taxonomies as $taxonomy => $tax_object) {
            if (!empty($tax_object->public) || in_array($taxonomy, ['category', 'post_tag', 'product_cat', 'product_tag'], true)) {
                $terms = get_the_terms($post_id, $taxonomy);
                if (!is_array($terms) || empty($terms)) {
                    continue;
                }
                $payload[$taxonomy] = array_map(function ($term) {
                    return [
                        'id' => (int)$term->term_id,
                        'name' => (string)$term->name,
                        'slug' => (string)$term->slug,
                    ];
                }, $terms);
            }
        }

        return $payload;
    }

    private function get_post_tags_payload(int $post_id): array {
        $tags = get_the_terms($post_id, 'post_tag');
        if (!is_array($tags) || empty($tags)) {
            return [];
        }

        return array_map(function ($term) {
            return [
                'id' => (int)$term->term_id,
                'name' => (string)$term->name,
                'slug' => (string)$term->slug,
            ];
        }, $tags);
    }

    private function get_category_list_payload(): array {
        if (is_singular()) {
            $post_id = get_queried_object_id();
            $taxonomy = get_post_type($post_id) === 'product' ? 'product_cat' : 'category';
            $terms = get_the_terms($post_id, $taxonomy);
            if (!is_array($terms) || empty($terms)) {
                return [];
            }
            return array_map(function ($term) {
                return [
                    'id' => (int)$term->term_id,
                    'name' => (string)$term->name,
                    'slug' => (string)$term->slug,
                ];
            }, $terms);
        }

        $object = get_queried_object();
        if (!$object instanceof \WP_Term) {
            return [];
        }

        $terms = [];
        $ancestor_ids = array_reverse(get_ancestors((int)$object->term_id, (string)$object->taxonomy, 'taxonomy'));
        foreach ($ancestor_ids as $ancestor_id) {
            $ancestor = get_term((int)$ancestor_id, (string)$object->taxonomy);
            if ($ancestor instanceof \WP_Term) {
                $terms[] = $ancestor;
            }
        }
        $terms[] = $object;

        return array_map(function ($term) {
            return [
                'id' => (int)$term->term_id,
                'name' => (string)$term->name,
                'slug' => (string)$term->slug,
            ];
        }, $terms);
    }

    private function get_post_count_payload(): array {
        global $wp_query;
        if (!$wp_query) {
            return [];
        }

        return [
            'post_count' => isset($wp_query->post_count) ? (int)$wp_query->post_count : 0,
            'found_posts' => isset($wp_query->found_posts) ? (int)$wp_query->found_posts : 0,
        ];
    }

    private function set_event_cookie(string $name): void {
        $secure = is_ssl();
        $expires = time() + HOUR_IN_SECONDS;
        setcookie($name, '1', $expires, COOKIEPATH, COOKIE_DOMAIN, $secure, true);
        $_COOKIE[$name] = '1';
    }

    private function clear_event_cookie(string $name): void {
        $secure = is_ssl();
        setcookie($name, '', time() - HOUR_IN_SECONDS, COOKIEPATH, COOKIE_DOMAIN, $secure, true);
        unset($_COOKIE[$name]);
    }
}
