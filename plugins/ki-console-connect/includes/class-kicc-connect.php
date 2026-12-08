<?php
if (!defined('ABSPATH')) {
    exit;
}

/**
 * Token-gated KI-Console bridge for plugin entitlements, llms.txt and badges.
 */
class KICC_Connect
{
    const ENTITLEMENTS_REFRESH_SECONDS = 21600;
    const LLMS_GRACE_SECONDS = 259200;

    /**
     * Registers frontend, rewrite and cron hooks.
     */
    public static function init()
    {
        // /llms.txt schon auf 'init' (Prioritaet 0) ausliefern, VOR
        // redirect_canonical (template_redirect). Sonst haengt WordPress bei
        // veralteten Rewrite-Regeln einen Slash an (/llms.txt -> /llms.txt/,
        // 301) und die virtuelle Route wird nie erreicht. Eine physische Datei
        // wuerde WordPress ebenfalls komplett umgehen - das ahmen wir hier nach.
        add_action('init', array(__CLASS__, 'maybe_serve_llms_early'), 0);
        add_action('init', array(__CLASS__, 'register_rewrite'));
        add_filter('query_vars', array(__CLASS__, 'register_query_vars'));
        add_action('template_redirect', array(__CLASS__, 'maybe_serve_llms'));
        add_shortcode('kicc_badge', array(__CLASS__, 'render_badge_shortcode'));
        add_action('wp_footer', array(__CLASS__, 'render_footer_badge'));
        add_action(KICC_CONNECT_CRON_HOOK, array(__CLASS__, 'refresh'));

        self::schedule_refresh();
    }

    /**
     * Activation hook.
     */
    public static function activate()
    {
        self::migrate_legacy_api_token();
        self::register_rewrite();
        flush_rewrite_rules(false);
        self::schedule_refresh();
        self::refresh();
    }

    /**
     * Deactivation hook.
     */
    public static function deactivate()
    {
        wp_clear_scheduled_hook(KICC_CONNECT_CRON_HOOK);
        flush_rewrite_rules(false);
    }

    /**
     * Ensures the twice-daily bridge refresh event exists.
     */
    public static function schedule_refresh()
    {
        if (!wp_next_scheduled(KICC_CONNECT_CRON_HOOK)) {
            wp_schedule_event(time() + (30 * MINUTE_IN_SECONDS), 'twicedaily', KICC_CONNECT_CRON_HOOK);
        }
    }

    /**
     * Registers the optional /llms.txt rewrite endpoint.
     */
    public static function register_rewrite()
    {
        if (self::physical_llms_exists()) {
            return;
        }

        add_rewrite_rule('^llms\.txt$', 'index.php?kicc_llms_txt=1', 'top');
    }

    /**
     * @param array<int,string> $vars Query vars.
     * @return array<int,string>
     */
    public static function register_query_vars($vars)
    {
        $vars[] = 'kicc_llms_txt';

        return $vars;
    }

    /**
     * Refreshes plugin entitlements and, when enabled, the local llms.txt cache.
     *
     * @param bool $force_llms Force llms refresh when delivery is enabled.
     * @return bool
     */
    public static function refresh($force_llms = false)
    {
        $settings = self::get_settings();
        $token = $settings['api_token'];

        if ('' === $token) {
            self::store_entitlements_error('missing_token', __('No API token is configured.', 'ki-console-connect'), 0, true);
            self::remove_physical_robots_if_not_entitled();

            return false;
        }

        $status_response = KICC_API::get_plugin_status($token);
        if (empty($status_response['ok'])) {
            self::handle_entitlement_error($status_response);
            self::remove_physical_robots_if_not_entitled();

            return false;
        }

        $data = isset($status_response['data']) && is_array($status_response['data']) ? $status_response['data'] : array();
        $entitlements = self::normalize_entitlements($data);

        if (!self::domains_match($entitlements['website_domain'], KICC_API::current_domain())) {
            self::store_entitlements_error(
                'domain_mismatch',
                __('The API token is valid, but no KI-Console website matches this WordPress domain.', 'ki-console-connect'),
                200,
                true
            );
            self::remove_physical_robots_if_not_entitled();

            return false;
        }

        self::store_entitlements($entitlements);
        self::sync_tracking_key_from_entitlements($settings, $entitlements);

        if (!empty($settings['llms_enabled'])) {
            if (!empty($entitlements['llms_available']) && !empty($entitlements['website_id'])) {
                self::refresh_llms($token, (int) $entitlements['website_id']);
            } else {
                self::mark_llms_unavailable('llms_unavailable', __('llms.txt is not available for this plan or website.', 'ki-console-connect'));
            }
        }

        return true;
    }

    /**
     * Throttled admin-side refresh.
     *
     * @param int $max_age Maximum accepted cache age in seconds.
     */
    public static function maybe_refresh_entitlements($max_age = 1800)
    {
        $settings = self::get_settings();
        if ('' === $settings['api_token']) {
            self::remove_physical_robots_if_not_entitled();
            return;
        }

        $entitlements = self::get_entitlements();
        $last = is_array($entitlements) && isset($entitlements['last_validated_ts']) ? (int) $entitlements['last_validated_ts'] : 0;

        if ($last <= 0 || time() - $last > max(60, (int) $max_age)) {
            self::refresh();
        } else {
            self::remove_physical_robots_if_not_entitled();
        }
    }

    /**
     * Clears cached bridge data.
     */
    public static function clear_cached_data()
    {
        delete_option(KICC_OPTION_ENTITLEMENTS);
        delete_option(KICC_OPTION_LLMS_CACHE);
    }

    /**
     * Moves legacy API tokens out of autoloaded settings.
     */
    public static function migrate_legacy_api_token()
    {
        $settings = get_option(KICC_OPTION_SETTINGS, array());
        if (!is_array($settings) || !array_key_exists('api_token', $settings)) {
            return;
        }

        $legacy_token = trim((string) $settings['api_token']);
        if ('' !== $legacy_token && '' === self::get_api_token()) {
            self::store_api_token($legacy_token);
        }

        unset($settings['api_token']);

        if (false === get_option(KICC_OPTION_SETTINGS, false)) {
            add_option(KICC_OPTION_SETTINGS, $settings, '', 'yes');
        } else {
            update_option(KICC_OPTION_SETTINGS, $settings);
        }
    }

    /**
     * @return string
     */
    public static function get_api_token()
    {
        $token = get_option(KICC_OPTION_API_TOKEN, '');

        return is_string($token) ? (string) $token : '';
    }

    /**
     * @param string $api_token Plain API token.
     */
    public static function store_api_token($api_token)
    {
        $api_token = trim((string) $api_token);

        if ('' === $api_token) {
            delete_option(KICC_OPTION_API_TOKEN);
            return;
        }

        if (false === get_option(KICC_OPTION_API_TOKEN, false)) {
            add_option(KICC_OPTION_API_TOKEN, $api_token, '', 'no');
        } else {
            update_option(KICC_OPTION_API_TOKEN, $api_token, 'no');
        }
    }

    /**
     * Fetches generated llms.txt content from KI-Console into the local cache.
     *
     * @param string $token Bearer token.
     * @param int    $website_id KI-Console website ID.
     * @return bool
     */
    public static function refresh_llms($token, $website_id)
    {
        $response = KICC_API::get_plugin_llms($token, $website_id);
        if (empty($response['ok'])) {
            if (self::is_network_error($response)) {
                self::mark_llms_network_error($response);
            } else {
                self::mark_llms_fail_closed($response);
            }

            return false;
        }

        $data = isset($response['data']) && is_array($response['data']) ? $response['data'] : array();
        $content = isset($data['content']) ? (string) $data['content'] : '';
        $content = str_replace("\0", '', $content);

        if ('' === trim($content) || strlen($content) > 1048576) {
            self::mark_llms_unavailable('invalid_llms', __('KI-Console returned no usable llms.txt content.', 'ki-console-connect'));

            return false;
        }

        $max_age = isset($data['max_age']) ? (int) $data['max_age'] : self::ENTITLEMENTS_REFRESH_SECONDS;
        $max_age = max(21600, min(43200, $max_age));
        $now = time();

        self::store_option(
            KICC_OPTION_LLMS_CACHE,
            array(
                'status' => 'ok',
                'content' => rtrim($content) . "\n",
                'hash' => isset($data['hash']) ? sanitize_text_field((string) $data['hash']) : hash('sha256', rtrim($content) . "\n"),
                'generated_at' => isset($data['generated_at']) ? sanitize_text_field((string) $data['generated_at']) : '',
                'fetched_at' => gmdate('c', $now),
                'fetched_ts' => $now,
                'expires_ts' => $now + $max_age,
                'stale_until_ts' => $now + self::LLMS_GRACE_SECONDS,
                'max_age' => $max_age,
                'last_error_code' => '',
                'last_error_message' => '',
            )
        );

        return true;
    }

    /**
     * Serves /llms.txt from the local cache only.
     */
    public static function maybe_serve_llms()
    {
        if ('1' !== (string) get_query_var('kicc_llms_txt')) {
            return;
        }

        self::output_llms_result(self::llms_route_result());
    }

    /**
     * Serves /llms.txt directly on 'init', before WordPress routing and
     * redirect_canonical run. Prevents the 301 (/llms.txt -> /llms.txt/) that
     * appears when the rewrite rules are stale after a plugin update. A physical
     * file is served by the webserver itself, so we stay out of its way.
     */
    public static function maybe_serve_llms_early()
    {
        if (is_admin()) {
            return;
        }

        $request = sanitize_text_field(wp_unslash($_SERVER['REQUEST_URI'] ?? ''));
        $path = (string) wp_parse_url($request, PHP_URL_PATH);
        $path = strtolower(ltrim($path, '/'));

        if ('llms.txt' !== $path) {
            return;
        }

        if (self::physical_llms_exists()) {
            return;
        }

        self::output_llms_result(self::llms_route_result());
    }

    /**
     * Emits the llms.txt response body and exits.
     *
     * @param array<string,mixed> $result Result from llms_route_result().
     */
    private static function output_llms_result($result)
    {
        if (!headers_sent()) {
            header('Content-Type: text/plain; charset=UTF-8');
            header('X-Content-Type-Options: nosniff');
        }

        if (!empty($result['ok'])) {
            if (!headers_sent()) {
                header('Cache-Control: public, max-age=300');
            }
            status_header(200);
            // llms.txt ist reiner Text (Content-Type text/plain + nosniff) - daher
            // NICHT HTML-escapen. wp_kses() wuerde Markdown wie '>' zu '&gt;'
            // verfaelschen. Der Inhalt stammt aus der eigenen, serverseitig
            // erzeugten Quelle; wir entfernen nur Steuerzeichen (ausser Tab/CR/LF).
            $content = (string) $result['content'];
            $content = (string) preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F]/', '', $content);
            // wp_kses() mit leerer Erlaubnisliste: entfernt jedes Markup und wird
            // von den WordPress-Coding-Standards als Ausgabe-Absicherung
            // anerkannt (wp_strip_all_tags() ist es nicht).
            // Bewusst NICHT esc_html(): Das wuerde auch Anfuehrungszeichen zu
            // &quot; machen und damit den reinen Text der llms.txt entstellen.
            echo wp_kses($content, array());
            exit;
        }

        status_header((int) $result['status']);
        if (!headers_sent()) {
            header('Cache-Control: no-store');
        }
        echo esc_html__('llms.txt unavailable.', 'ki-console-connect') . "\n";
        exit;
    }

    /**
     * @return string
     */
    public static function render_badge_shortcode($atts = array(), $content = null, $tag = '')
    {
        return self::badge_html();
    }

    /**
     * Renders the optional footer badge.
     */
    public static function render_footer_badge()
    {
        $settings = self::get_settings();
        if (empty($settings['footer_badge_enabled'])) {
            return;
        }

        $badge = self::badge_html();
        if ('' === $badge) {
            return;
        }

        echo wp_kses(
            '<div style="margin:24px 0;text-align:center">' . $badge . '</div>',
            array(
                'div'  => array(
                    'style' => true,
                ),
                'a'    => array(
                    'aria-label' => true,
                    'class'      => true,
                    'href'       => true,
                    'rel'        => true,
                    'style'      => true,
                ),
                'span' => array(
                    'aria-hidden' => true,
                    'style'       => true,
                ),
            )
        );
    }

    /**
     * @return array<string,mixed>
     */
    public static function get_entitlements()
    {
        $entitlements = get_option(KICC_OPTION_ENTITLEMENTS, array());

        return is_array($entitlements) ? $entitlements : array();
    }

    /**
     * @return array<string,mixed>
     */
    public static function get_llms_cache()
    {
        $cache = get_option(KICC_OPTION_LLMS_CACHE, array());

        return is_array($cache) ? $cache : array();
    }

    /**
     * @return array<string,mixed>
     */
    public static function get_llms_route_info()
    {
        $settings = self::get_settings();
        $cache = self::get_llms_cache();
        $physical_file_exists = self::physical_llms_exists();

        return array(
            'enabled' => !empty($settings['llms_enabled']) && !$physical_file_exists,
            'physical_file_exists' => $physical_file_exists,
            'blocked_by_physical_file' => $physical_file_exists,
            'route_url' => home_url('/llms.txt'),
            'cache_status' => isset($cache['status']) ? (string) $cache['status'] : '',
            'generated_at' => isset($cache['generated_at']) ? (string) $cache['generated_at'] : '',
            'fetched_at' => isset($cache['fetched_at']) ? (string) $cache['fetched_at'] : '',
            'last_error_code' => isset($cache['last_error_code']) ? (string) $cache['last_error_code'] : '',
            'last_error_message' => isset($cache['last_error_message']) ? (string) $cache['last_error_message'] : '',
        );
    }

    /**
     * @param array<string,mixed> $data API payload.
     * @return array<string,mixed>
     */
    private static function normalize_entitlements($data)
    {
        $website = isset($data['website']) && is_array($data['website']) ? $data['website'] : array();
        $features = isset($data['plan_features']) && is_array($data['plan_features']) ? $data['plan_features'] : array();
        $score = isset($data['score']) && null !== $data['score'] ? (int) $data['score'] : null;
        $now = time();

        return array(
            'status' => 'ok',
            'website_id' => isset($website['id']) ? (int) $website['id'] : 0,
            'website_domain' => isset($website['domain']) ? sanitize_text_field((string) $website['domain']) : '',
            'website_verified' => !empty($website['verified']),
            'features' => array(
                'plugin_connect' => !empty($features['plugin_connect']),
                'llms_hosting' => !empty($features['llms_hosting']),
                'optimizer_api' => !empty($features['optimizer_api']),
                'tracker' => !empty($features['tracker']),
                'badge' => !empty($features['badge']),
            ),
            'score' => $score,
            'scanned_at' => isset($data['scanned_at']) && null !== $data['scanned_at'] ? sanitize_text_field((string) $data['scanned_at']) : '',
            'report_url' => isset($data['report_url']) ? esc_url_raw((string) $data['report_url']) : '',
            'badge_state' => isset($data['badge_state']) ? sanitize_key((string) $data['badge_state']) : 'inactive',
            'badge_label' => isset($data['badge_label']) ? sanitize_text_field((string) $data['badge_label']) : '',
            'llms_available' => !empty($data['llms_available']),
            'tracking_key' => isset($data['tracking_key']) ? sanitize_text_field((string) $data['tracking_key']) : '',
            'indexnow_key' => (isset($data['indexnow_key']) && preg_match('/^[a-f0-9]{32,64}$/', (string) $data['indexnow_key'])) ? (string) $data['indexnow_key'] : '',
            'last_validated_at' => gmdate('c', $now),
            'last_validated_ts' => $now,
            'last_error_code' => '',
            'last_error_message' => '',
        );
    }

    /**
     * @param array<string,mixed> $response API error response.
     */
    private static function handle_entitlement_error($response)
    {
        $code = isset($response['error_code']) ? sanitize_key((string) $response['error_code']) : 'api_error';
        $message = isset($response['message']) ? sanitize_text_field((string) $response['message']) : __('The KI-Console API returned an error.', 'ki-console-connect');
        $status = isset($response['status']) ? (int) $response['status'] : 0;

        if (self::is_network_error($response)) {
            $existing = self::get_entitlements();
            if (self::entitlements_are_valid($existing)) {
                $existing['last_error_code'] = $code;
                $existing['last_error_message'] = $message;
                $existing['last_error_at'] = gmdate('c');
                self::store_option(KICC_OPTION_ENTITLEMENTS, $existing);

                return;
            }
        }

        self::store_entitlements_error($code, $message, $status, true);

        if (in_array($status, array(401, 403), true) || in_array($code, array('invalid_token', 'forbidden_feature'), true)) {
            self::mark_llms_fail_closed($response);
        }
    }

    /**
     * @param array<string,mixed> $entitlements Entitlements payload.
     */
    private static function store_entitlements($entitlements)
    {
        self::store_option(KICC_OPTION_ENTITLEMENTS, $entitlements);
    }

    /**
     * @param array<string,mixed> $settings Current bridge settings.
     * @param array<string,mixed> $entitlements Entitlements payload.
     */
    private static function sync_tracking_key_from_entitlements($settings, $entitlements)
    {
        $tracking_key = isset($entitlements['tracking_key']) ? trim((string) $entitlements['tracking_key']) : '';
        if ('' === $tracking_key || $tracking_key === (string) ($settings['tracking_key'] ?? '')) {
            return;
        }

        $stored = get_option(KICC_OPTION_SETTINGS, array());
        if (!is_array($stored)) {
            $stored = array();
        }

        $stored['tracking_key'] = $tracking_key;

        if (false === get_option(KICC_OPTION_SETTINGS, false)) {
            add_option(KICC_OPTION_SETTINGS, $stored, '', 'yes');
        } else {
            update_option(KICC_OPTION_SETTINGS, $stored);
        }
    }

    /**
     * @param string $code Error code.
     * @param string $message Error message.
     * @param int    $status HTTP status.
     * @param bool   $fatal Whether front-end output must fail closed.
     */
    private static function store_entitlements_error($code, $message, $status, $fatal)
    {
        self::store_option(
            KICC_OPTION_ENTITLEMENTS,
            array(
                'status' => $fatal ? 'error' : 'warning',
                'error_code' => sanitize_key((string) $code),
                'error_message' => sanitize_text_field((string) $message),
                'http_status' => (int) $status,
                'last_validated_at' => '',
                'last_validated_ts' => 0,
                'last_error_at' => gmdate('c'),
            )
        );
    }

    /**
     * @param array<string,mixed> $response API error response.
     */
    private static function mark_llms_fail_closed($response)
    {
        $cache = self::get_llms_cache();
        $cache['status'] = 'fail_closed';
        $cache['last_error_code'] = isset($response['error_code']) ? sanitize_key((string) $response['error_code']) : 'api_error';
        $cache['last_error_message'] = isset($response['message']) ? sanitize_text_field((string) $response['message']) : __('The KI-Console API returned an error.', 'ki-console-connect');
        $cache['last_error_at'] = gmdate('c');

        self::store_option(KICC_OPTION_LLMS_CACHE, $cache);
    }

    /**
     * @param array<string,mixed> $response API error response.
     */
    private static function mark_llms_network_error($response)
    {
        $cache = self::get_llms_cache();
        $cache['status'] = isset($cache['content']) && '' !== trim((string) $cache['content']) ? 'stale' : 'network_error';
        $cache['last_error_code'] = 'network_error';
        $cache['last_error_message'] = isset($response['message']) ? sanitize_text_field((string) $response['message']) : __('The KI-Console API request failed.', 'ki-console-connect');
        $cache['last_error_at'] = gmdate('c');

        self::store_option(KICC_OPTION_LLMS_CACHE, $cache);
    }

    /**
     * @param string $code Error code.
     * @param string $message Error message.
     */
    private static function mark_llms_unavailable($code, $message)
    {
        $cache = self::get_llms_cache();
        $cache['status'] = 'unavailable';
        $cache['last_error_code'] = sanitize_key((string) $code);
        $cache['last_error_message'] = sanitize_text_field((string) $message);
        $cache['last_error_at'] = gmdate('c');

        self::store_option(KICC_OPTION_LLMS_CACHE, $cache);
    }

    /**
     * Best-effort cleanup for physical robots.txt output when entitlements are not ok.
     */
    private static function remove_physical_robots_if_not_entitled()
    {
        if (!class_exists('KICC_Optimizer')) {
            return;
        }

        $entitlements = self::get_entitlements();
        if (is_array($entitlements) && 'ok' === (string) ($entitlements['status'] ?? '')) {
            return;
        }

        KICC_Optimizer::enforce_physical_robots_fail_closed();
    }

    /**
     * @return array<string,mixed>
     */
    private static function llms_route_result()
    {
        if (self::physical_llms_exists()) {
            return array('ok' => false, 'status' => 404);
        }

        $settings = self::get_settings();
        if (empty($settings['llms_enabled'])) {
            return array('ok' => false, 'status' => 404);
        }

        $entitlements = self::get_entitlements();
        if (!self::entitlements_are_valid($entitlements)) {
            return array('ok' => false, 'status' => 503);
        }

        if (empty($entitlements['llms_available'])) {
            return array('ok' => false, 'status' => 404);
        }

        $cache = self::get_llms_cache();
        $cache_status = isset($cache['status']) ? (string) $cache['status'] : '';
        if (!in_array($cache_status, array('ok', 'stale'), true)) {
            return array('ok' => false, 'status' => 'unavailable' === $cache_status ? 404 : 503);
        }

        $content = isset($cache['content']) ? (string) $cache['content'] : '';
        if ('' === trim($content)) {
            return array('ok' => false, 'status' => 503);
        }

        $stale_until = isset($cache['stale_until_ts']) ? (int) $cache['stale_until_ts'] : 0;
        if ($stale_until <= 0 || time() > $stale_until) {
            return array('ok' => false, 'status' => 503);
        }

        return array(
            'ok' => true,
            'status' => 200,
            'content' => rtrim($content) . "\n",
        );
    }

    /**
     * @return string
     */
    private static function badge_html()
    {
        $entitlements = self::get_entitlements();
        if (!self::entitlements_are_valid($entitlements) || empty($entitlements['features']['badge'])) {
            return '';
        }

        $report_url = isset($entitlements['report_url']) ? (string) $entitlements['report_url'] : '';
        if ('' === $report_url) {
            return '';
        }

        $state = isset($entitlements['badge_state']) ? sanitize_key((string) $entitlements['badge_state']) : 'inactive';
        $label = isset($entitlements['badge_label']) ? sanitize_text_field((string) $entitlements['badge_label']) : '';
        $score = isset($entitlements['score']) && null !== $entitlements['score'] ? (int) $entitlements['score'] : null;

        if ('' === $label) {
            $label = __('KI-Console score', 'ki-console-connect');
        }
        if (null !== $score && false === strpos($label, (string) $score)) {
            $label .= ' - Score ' . $score;
        }

        $dot = '#646970';
        if ('active' === $state) {
            $dot = '#1565c0';
        } elseif ('stale' === $state) {
            $dot = '#dba617';
        }

        // Das Badge steht auf der Website des Kunden und verweist zurueck auf
        // ki-console.com. Ohne rel="nofollow" waeren das massenhaft eingehende
        // Links von Drittseiten mit identischem Anker; Google wertet solche
        // Widget-Links ausdruecklich als Link-Scheme - zum Schaden beider Seiten.
        $style = 'display:inline-flex;align-items:center;gap:8px;padding:7px 12px;border:1px solid #dcdcde;border-radius:999px;background:#fff;color:#1d2327;text-decoration:none;font:600 13px/1.2 Arial,sans-serif';
        $dot_style = 'width:9px;height:9px;border-radius:999px;background:' . $dot . ';display:inline-block;flex:0 0 auto';

        return '<a class="kicc-score-badge kicc-score-badge-' . esc_attr($state) . '" href="' . esc_url($report_url) . '" rel="noopener nofollow" style="' . esc_attr($style) . '" aria-label="' . esc_attr($label) . '"><span aria-hidden="true" style="' . esc_attr($dot_style) . '"></span><span>' . esc_html($label) . '</span></a>';
    }

    /**
     * @param array<string,mixed> $entitlements Entitlements payload.
     * @return bool
     */
    private static function entitlements_are_valid($entitlements)
    {
        if (!is_array($entitlements) || 'ok' !== (string) ($entitlements['status'] ?? '')) {
            return false;
        }

        $last = isset($entitlements['last_validated_ts']) ? (int) $entitlements['last_validated_ts'] : 0;

        return $last > 0 && time() <= $last + self::LLMS_GRACE_SECONDS;
    }

    /**
     * @param array<string,mixed> $response API response.
     * @return bool
     */
    private static function is_network_error($response)
    {
        return isset($response['error_code']) && 'network_error' === (string) $response['error_code'];
    }

    /**
     * @param string $left Domain.
     * @param string $right Domain.
     * @return bool
     */
    private static function domains_match($left, $right)
    {
        $left = KICC_API::normalize_domain($left);
        $right = KICC_API::normalize_domain($right);

        return '' !== $left && '' !== $right && $left === $right;
    }

    /**
     * @return bool
     */
    public static function physical_llms_exists()
    {
        $root = self::site_root_path();

        return '' !== $root && is_file($root . 'llms.txt');
    }

    /**
     * Wurzelverzeichnis der SEITE (nicht des WordPress-Verzeichnisses).
     *
     * Wird auch im Frontend gebraucht - maybe_serve_llms_early() haengt an
     * 'init'. Deshalb wird wp-admin/includes/file.php hier NICHT nachgeladen:
     * Das waere bei jedem Seitenaufruf eine unnoetige Last und im Frontend
     * ohnehin unerwuenscht. Ist get_home_path() bereits vorhanden (Adminseiten),
     * wird es genutzt; sonst greift dieselbe Herleitung wie im WordPress-Kern
     * ueber die Optionen home und siteurl.
     *
     * @return string Mit Schraegstrich abgeschlossener Pfad.
     */
    public static function site_root_path()
    {
        if (function_exists('get_home_path')) {
            return get_home_path();
        }

        if (!defined('ABSPATH')) {
            return '';
        }

        $home = set_url_scheme((string) get_option('home'), 'http');
        $siteurl = set_url_scheme((string) get_option('siteurl'), 'http');

        if ('' !== $home && 0 !== strcasecmp($home, $siteurl)) {
            $wp_path_rel_to_home = str_ireplace($home, '', $siteurl);
            $pos = strripos(str_replace('\\', '/', ABSPATH), trailingslashit($wp_path_rel_to_home));

            if (false !== $pos) {
                return trailingslashit(substr(ABSPATH, 0, $pos));
            }
        }

        return trailingslashit(ABSPATH);
    }

    /**
     * Whether the administrator has explicitly connected this site to
     * KI-Console by storing an API token.
     *
     * Everything that talks to a remote server is gated behind this. Without
     * a token the plugin runs entirely offline: it ships with the full bot
     * catalogue and never contacts any server, so nothing about the site
     * leaves the installation until an administrator opts in.
     *
     * @return bool
     */
    public static function is_connected()
    {
        return '' !== self::get_api_token();
    }

    /**
     * @return array<string,mixed>
     */
    private static function get_settings()
    {
        $settings = get_option(KICC_OPTION_SETTINGS, array());
        if (!is_array($settings)) {
            $settings = array();
        }

        return array(
            'tracking_key' => isset($settings['tracking_key']) ? (string) $settings['tracking_key'] : '',
            'api_token' => self::get_api_token(),
            'llms_enabled' => !empty($settings['llms_enabled']) && !self::physical_llms_exists(),
            'footer_badge_enabled' => !empty($settings['footer_badge_enabled']),
        );
    }

    /**
     * @param string             $option Option name.
     * @param array<string,mixed> $value Option value.
     */
    private static function store_option($option, $value)
    {
        if (false === get_option($option, false)) {
            add_option($option, $value, '', 'no');
        } else {
            update_option($option, $value);
        }
    }
}
