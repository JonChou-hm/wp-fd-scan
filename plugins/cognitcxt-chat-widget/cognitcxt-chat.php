<?php
/**
 * Plugin Name: Cognitcxt AI Chat Assistant for WooCommerce
 * Plugin URI: https://cognitcxt.com
 * Description: AI-powered chat widget with license key authentication for WordPress and WooCommerce sites.
 * Version: 2.5.1
 * Requires at least: 5.8
 * Requires Plugins: woocommerce
 * Requires PHP: 7.4
 * Author: Connexion Technologies LLP
 * Author URI: https://cognitcxt.com/
 * License: GPL v2 or later
 * License URI: https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain: cognitcxt-chat-widget
 * Domain Path: /languages
 */

// Exit if accessed directly
if (!defined('ABSPATH')) {
    exit;
}

// Define plugin constants
define('COGNITCXT_CHAT_VERSION', '2.5.1');
define('COGNITCXT_CHAT_PLUGIN_DIR', plugin_dir_path(__FILE__));
define('COGNITCXT_CHAT_PLUGIN_URL', plugin_dir_url(__FILE__));

// WordPress core personal-data export/erase hooks.
require_once COGNITCXT_CHAT_PLUGIN_DIR . 'includes/privacy.php';

/**
 * ─── Bundled Dependencies ───────────────────────────────────────────
 * Load Abilities API and MCP Adapter from within this plugin so that
 * store owners only need to install ONE plugin.
 * If the standalone versions are already active, these will be skipped
 * thanks to the class_exists / function_exists guards inside each.
 * ─────────────────────────────────────────────────────────────────────
 */

// 1. Abilities API — provides wp_register_ability() framework
if (!function_exists('wp_register_ability')) {
    if (!defined('COGNITCXT_ABILITIES_API_DIR')) {
        define('COGNITCXT_ABILITIES_API_DIR', COGNITCXT_CHAT_PLUGIN_DIR . 'includes/abilities-api/');
    }
    require_once COGNITCXT_CHAT_PLUGIN_DIR . 'includes/abilities-api/bootstrap.php';
}

// 2. MCP Adapter — bridges MCP protocol to WordPress abilities.
//
// We always load our Cognitcxt\MCP adapter regardless of whether WooCommerce 9.x
// ships its own WP\MCP adapter. The two adapters use different namespaces, different
// REST routes, and register distinct abilities, so they coexist without conflict.
if (!class_exists('Cognitcxt\\MCP\\Plugin')) {
    if (!defined('COGNITCXT_MCP_DIR')) {
        define('COGNITCXT_MCP_DIR', COGNITCXT_CHAT_PLUGIN_DIR . 'includes/mcp-adapter/');
    }
    if (!defined('COGNITCXT_MCP_VERSION')) {
        define('COGNITCXT_MCP_VERSION', '0.4.1');
    }
    require_once COGNITCXT_MCP_DIR . 'includes/Autoloader.php';
    if (\Cognitcxt\MCP\Autoloader::autoload()) {
        if (class_exists('Cognitcxt\\MCP\\Plugin')) {
            \Cognitcxt\MCP\Plugin::instance();
        }
    }
}

/**
 * Main Cognitcxt Chat Plugin Class
 */
class CognitcxtChatPlugin
{

    private static $instance = null;

    /**
     * Get singleton instance
     */
    public static function get_instance()
    {
        if (null === self::$instance) {
            self::$instance = new self();
        }
        return self::$instance;
    }

    /**
     * Plugin activation hook.
     *
     * @param bool $network_wide Whether the plugin was activated network-wide.
     */
    public static function activate( $network_wide = false ): void
    {
        if ($network_wide) {
            // shortcut: all sites are loaded at once; page them if a network grows to thousands of sites.
            foreach (get_sites(array('fields' => 'ids', 'number' => 0)) as $site_id) {
                switch_to_blog($site_id);
                self::initialize_site();
                restore_current_blog();
            }
            return;
        }

        self::initialize_site();
    }

    /**
     * Generate a new CSPRNG API secret in the canonical format.
     * Format: cgnt_ + 64 hex chars (32 bytes). Backend regex depends on this.
     *
     * @return string
     */
    public static function generate_api_secret(): string
    {
        try {
            return 'cgnt_' . bin2hex(random_bytes(32));
        } catch (Exception $e) {
            // Fallback: wp_generate_password uses openssl_random_pseudo_bytes
            return 'cgnt_' . wp_generate_password(64, false);
        }
    }

    /**
     * Auto-generates cognitcxt_api_secret using a CSPRNG if not already set.
     */
    public static function initialize_site(): void
    {
        if (!get_option('cognitcxt_api_secret')) {
            $secret = self::generate_api_secret();
            update_option('cognitcxt_api_secret', $secret);
        }
    }

    /**
     * Initialize the plugin for a subsite created after network activation.
     *
     * @param WP_Site $site The newly created site.
     */
    public static function on_new_site( $site ): void
    {
        switch_to_blog($site->blog_id);
        self::initialize_site();
        restore_current_blog();
    }

    /**
     * Return (and create if needed) the WordPress Application Password named
     * "Cognitcxt AI" for the current admin user, together with the plain-text
     * credentials.
     *
     * The plain-text password is saved in a wp_option so it can be reused on
     * every activation. Reusing means zero WP writes, so concurrent
     * activations can no longer revoke each other's password (the previous
     * revoke-on-every-activation approach could leave the backend holding a
     * password that WordPress had already deleted). Existing passwords are
     * NEVER deleted here: a password is only created when the saved one no
     * longer matches anything on the WP side, and any orphaned entries are
     * harmless (they are visible and revocable in WP admin).
     *
     * WordPress keeps only the hashed version; the plain-text lives in the
     * option (same exposure class as cognitcxt_api_secret) and is also sent to
     * the backend over HTTPS.
     *
     * Requires WordPress 5.6+ and HTTPS. Returns empty strings if unavailable.
     *
     * @return array{user: string, password: string}
     */
    private function get_or_create_app_credentials(): array
    {
        if (!class_exists('WP_Application_Passwords')) {
            return ['user' => '', 'password' => ''];
        }

        $user_id = get_current_user_id();
        if (!$user_id) {
            $user_id = 1; // fallback to first admin
        }

        $option_key = 'cognitcxt_app_password_' . $user_id;
        $saved_password = get_option($option_key, '');

        // Reuse the saved password if WordPress still knows it.
        if ($saved_password !== '') {
            $passwords = WP_Application_Passwords::get_user_application_passwords($user_id);
            foreach ($passwords as $app_pass) {
                if (WP_Application_Passwords::check_password($saved_password, $app_pass['password'])) {
                    $username = get_userdata($user_id)->user_login;
                    update_option('cognitcxt_wp_app_user', $username);

                    return ['user' => $username, 'password' => $saved_password];
                }
            }
        }

        // No reusable password (first run after upgrade, or it was revoked or
        // rotated outside the plugin): create a fresh one. Do NOT delete other
        // "Cognitcxt AI" entries — deleting is what made concurrent activations
        // race each other.
        $result = WP_Application_Passwords::create_new_application_password(
            $user_id,
            ['name' => 'Cognitcxt AI']
        );

        if (is_wp_error($result)) {
            return ['user' => '', 'password' => ''];
        }

        update_option($option_key, $result[0]);

        $username = get_userdata($user_id)->user_login;
        // Store username so admin can see which account was used
        update_option('cognitcxt_wp_app_user', $username);

        return ['user' => $username, 'password' => $result[0]];
    }

    /**
     * Check that the current request is over HTTPS.
     * Can be bypassed for local dev via the cognitcxt_allow_http filter.
     */
    private function require_https(): bool
    {
        return is_ssl() || (bool) apply_filters('cognitcxt_allow_http', false);
    }

    /**
     * Constructor
     */
    private function __construct()
    {
        $this->init_hooks();
    }

    /**
     * Initialize WordPress hooks
     */
    private function init_hooks()
    {
        add_shortcode('cognitcxt_chat', array($this, 'render_chat_widget'));
        add_action('admin_menu', array($this, 'add_admin_menu'));
        add_action('admin_init', array($this, 'register_settings'));
        add_action('admin_enqueue_scripts', array($this, 'enqueue_admin_assets'));
        add_action('wp_enqueue_scripts', array($this, 'enqueue_widget_assets'));

        // Auto-inject into footer
        add_action('wp_footer', array($this, 'auto_render_widget'));

        // Flag a fresh login so the widget opens once, even if this browser closed it before
        add_action('wp_login', function ($login, $user) {
            update_user_meta($user->ID, 'cognitcxt_open_on_load', '1');
        }, 10, 2);

        // Initialize new subsites added to the network
        add_action('wp_initialize_site', array('CognitcxtChatPlugin', 'on_new_site'));

        // AJAX handler for license validation
        add_action('wp_ajax_cognitcxt_validate_license', array($this, 'ajax_validate_license'));

        // AJAX handlers for license management
        add_action('wp_ajax_cognitcxt_add_license', array($this, 'ajax_add_license'));
        add_action('wp_ajax_cognitcxt_remove_license', array($this, 'ajax_remove_license'));
        add_action('wp_ajax_cognitcxt_activate_license', array($this, 'ajax_activate_license'));
        add_action('wp_ajax_cognitcxt_generate_secret', array($this, 'ajax_generate_secret'));

        // Public AJAX: the chat iframe silently refreshes its short-lived
        // widget token (CORS-restricted to the configured chat origin).
        add_action('wp_ajax_cognitcxt_get_widget_token', array($this, 'ajax_get_widget_token'));
        add_action('wp_ajax_nopriv_cognitcxt_get_widget_token', array($this, 'ajax_get_widget_token'));

        // REST API routes for backend communication
        add_action('rest_api_init', array($this, 'register_rest_routes'));

        // MCP Adapter initialization (gracefully skips if not installed)
        add_action('plugins_loaded', array($this, 'init_mcp'), 20);
    }

    /**
     * Initialize MCP Adapter integration
     *
     * Loads the MCP abilities file once the Abilities API
     * framework is available (either bundled or standalone).
     */
    public function init_mcp()
    {
        // Abilities API must be available (loaded by bundled deps or standalone plugin)
        if (!function_exists('wp_register_ability')) {
            return;
        }

        // Require manage_woocommerce for all mcp-adapter internal abilities and transport.
        // These filters override the default 'read' capability used by the bundled mcp-adapter library.
        add_filter('cognitcxt_mcp_discover_abilities_capability', fn() => 'manage_woocommerce');
        add_filter('cognitcxt_mcp_get_ability_info_capability',   fn() => 'manage_woocommerce');
        add_filter('cognitcxt_mcp_execute_ability_capability',    fn() => 'manage_woocommerce');
        add_filter('cognitcxt_mcp_default_transport_permission_user_capability', fn() => 'manage_woocommerce');

        // Load our MCP abilities (tools the AI can call)
        $abilities_file = COGNITCXT_CHAT_PLUGIN_DIR . 'includes/mcp-abilities.php';
        if (file_exists($abilities_file)) {
            require_once $abilities_file;
        }
    }

    /**
     * Auto-render widget in footer
     */
    public function auto_render_widget()
    {
        // Check if widget should be displayed on this page
        if (!$this->should_display_on_current_page()) {
            return;
        }
        echo $this->render_chat_widget(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- output already escaped inside render_chat_widget()
    }

    /**
     * Enqueue the front-end widget toggle script when a valid license is active.
     * Enqueued globally (not per-page) so shortcode placements are also covered.
     */
    public function enqueue_widget_assets()
    {
        if (!$this->is_license_valid()) {
            return;
        }
        wp_enqueue_script(
            'cognitcxt-widget',
            COGNITCXT_CHAT_PLUGIN_URL . 'assets/js/widget.js',
            array(),
            COGNITCXT_CHAT_VERSION,
            true
        );
    }

    /**
     * Check if widget should display on current page
     */
    private function should_display_on_current_page()
    {
        // Always show on admin pages (for testing)
        if (is_admin()) {
            return false;
        }

        // Check if license is valid
        if (!$this->is_license_valid()) {
            return false;
        }

        $show_on_all = get_option('cognitcxt_show_on_all_pages', '1');

        // If "show on all pages" is enabled, display everywhere
        if ($show_on_all === '1') {
            return true;
        }

        // Get selected pages
        $selected_pages = get_option('cognitcxt_selected_pages', array());
        if (empty($selected_pages)) {
            return false;
        }

        // Check if current page/post is in the selected list
        $current_id = get_queried_object_id();

        return in_array($current_id, (array) $selected_pages);
    }

    /**
     * Check if the license key is valid (cached)
     */
    private function is_license_valid()
    {
        $license_status = get_option('cognitcxt_license_status', 'invalid');
        $license_key = get_option('cognitcxt_license_key', '');

        return !empty($license_key) && $license_status === 'valid';
    }

    /**
     * Activation token issued by the backend at activation time. It is the
     * server-side proof of possession for this site's domain binding and is
     * NEVER exposed to the browser — unlike the license key itself.
     */
    private function get_license_token()
    {
        return get_option('cognitcxt_license_token', '');
    }

    /**
     * Error text for a failed activation. A re-bind refusal means the license
     * is already bound to a different domain and this site has no activation
     * token (a fresh install never gets one), so point the merchant at the
     * dashboard — it authenticates them and can move the binding. Shown via
     * alert(), so plain text only.
     */
    private function license_error_message($body)
    {
        $message = $body['message'] ?? __('Invalid license key', 'cognitcxt-chat-widget');

        if (strpos((string) $message, 'already activated for a different domain') === false) {
            return $message;
        }

        $dashboard = untrailingslashit(get_option('cognitcxt_api_url', 'https://cognitcxt.com')) . '/dashboard';

        return sprintf(
            /* translators: 1: error message from the license server, 2: dashboard URL */
            __('%1$s If you moved this store to a new domain, set the new domain on this license in your CognitCXT dashboard (%2$s), then activate again.', 'cognitcxt-chat-widget'),
            $message,
            esc_url($dashboard)
        );
    }

    /**
     * Re-activate the stored license server-side (idempotent). Refreshes the
     * cached activation token when it expires or was never stored (upgrade).
     */
    private function auto_reactivate()
    {
        $license_key = get_option('cognitcxt_license_key', '');
        if ($license_key === '') {
            return;
        }

        if (!$this->require_https()) {
            return;
        }

        $api_url = get_option('cognitcxt_api_url', 'https://cognitcxt.com');
        $wp_credentials = $this->get_or_create_app_credentials();

        $response = wp_remote_post($api_url . '/api/license/activate', array(
            'timeout' => 30,
            'headers' => array('Content-Type' => 'application/json'),
            'body' => json_encode(array(
                'licenseKey'    => $license_key,
                'domain'        => home_url(),
                'platform'      => 'WOOCOMMERCE',
                'siteUrl'       => home_url(),
                'apiSecret'     => get_option('cognitcxt_api_secret', ''),
                'wpUser'        => $wp_credentials['user'],
                'wpAppPassword' => $wp_credentials['password'],
                // Server-side proof of this site's binding. Required by the API
                // to move a license that is already bound to another domain.
                'licenseToken'  => $this->get_license_token(),
            )),
        ));

        if (is_wp_error($response)) {
            return;
        }

        $body = json_decode(wp_remote_retrieve_body($response), true);
        if (!is_array($body) || empty($body['valid'])) {
            return;
        }

        update_option('cognitcxt_license_status', 'valid');
        if (!empty($body['licenseToken'])) {
            update_option('cognitcxt_license_token', $body['licenseToken']);
        }
    }

    /**
     * Mint a short-lived widget token for the chat iframe. The license key
     * and activation token stay server-side; only this 60s token reaches
     * the page source. Cached in a transient for 45s.
     */
    private function mint_widget_token($license_key, $license_token)
    {
        $api_url = get_option('cognitcxt_api_url', 'https://cognitcxt.com');

        $response = wp_remote_post($api_url . '/api/license/widget-token', array(
            'timeout' => 15,
            'headers' => array(
                'Content-Type' => 'application/json',
                'X-License-Token' => $license_token,
            ),
            'body' => json_encode(array(
                'licenseKey'   => $license_key,
                'licenseToken' => $license_token,
            )),
        ));

        if (is_wp_error($response)) {
            error_log('[CognitCXT] Widget token mint failed: ' . $response->get_error_message());
            return '';
        }

        $body = json_decode(wp_remote_retrieve_body($response), true);
        if (!is_array($body) || empty($body['valid']) || empty($body['token'])) {
            error_log('[CognitCXT] Widget token mint rejected: ' . ($body['message'] ?? 'unknown error'));
            return '';
        }

        set_transient('cognitcxt_widget_token', $body['token'], 45);
        return $body['token'];
    }

    /**
     * Resolve the widget token for this page render. Re-activates at most
     * once (idempotent) when the activation token is missing or expired.
     * When $force_fresh is true the transient cache is bypassed so the
     * chat iframe can proactively re-mint before its token expires.
     */
    private function get_widget_token($force_fresh = false)
    {
        if (!$force_fresh) {
            $cached = get_transient('cognitcxt_widget_token');
            if (is_string($cached) && $cached !== '') {
                return $cached;
            }
        }

        $license_key = get_option('cognitcxt_license_key', '');
        $license_token = $this->get_license_token();

        if ($license_key === '' || $license_token === '') {
            $this->auto_reactivate();
            $license_token = $this->get_license_token();
            if ($license_token === '') {
                return '';
            }
        }

        $token = $this->mint_widget_token($license_key, $license_token);
        if ($token !== '') {
            return $token;
        }

        // Expired/invalid activation token — re-activate once and retry.
        $this->auto_reactivate();
        $license_token = $this->get_license_token();
        if ($license_token === '') {
            return '';
        }
        return $this->mint_widget_token($license_key, $license_token);
    }

    /**
     * Public endpoint for the chat iframe's proactive token refresh. The
     * minted token is a short-lived, domain-bound public artifact (the page
     * source already exposes one), so no credential crosses the wire — but we
     * still restrict callers to the configured chat origin and rate-limit per
     * IP so the endpoint can't be hammered from arbitrary sites.
     *
     * Authorization on EVERY call: the browser must present the HMAC-signed
     * session token this plugin issued when it rendered the page. The browser
     * never mints on its own authority — it only relays, and each rotation
     * re-runs the same server-side minting flow (activation token against the
     * license server) that the initial page render used.
     */
    public function ajax_get_widget_token()
    {
        $origin = isset($_SERVER['HTTP_ORIGIN'])
            ? sanitize_text_field(wp_unslash($_SERVER['HTTP_ORIGIN']))
            : '';

        if (!$this->chat_origin_allowed($origin)) {
            wp_send_json(array('message' => 'Forbidden'), 403);
        }

        header('Access-Control-Allow-Origin: ' . $origin);
        header('Access-Control-Allow-Methods: GET, OPTIONS');
        header('Access-Control-Max-Age: 600');

        $session_token = isset($_GET['sessionToken'])
            ? sanitize_text_field(wp_unslash($_GET['sessionToken']))
            : '';
        if (!$this->valid_session_token($session_token)) {
            wp_send_json(array('message' => 'Forbidden'), 403);
        }

        // Simple per-IP rate limit — this is a public endpoint.
        $ip = isset($_SERVER['REMOTE_ADDR'])
            ? sanitize_text_field(wp_unslash($_SERVER['REMOTE_ADDR']))
            : '';
        $limit_key = 'cognitcxt_widget_token_rl_' . md5($ip);
        $count = (int) get_transient($limit_key);
        if ($count >= 120) {
            wp_send_json(array('message' => 'Too many requests'), 429);
        }
        set_transient($limit_key, $count + 1, 60);

        $force_fresh = !empty($_GET['refresh']);
        $token = $this->get_widget_token($force_fresh);
        if ($token === '') {
            wp_send_json(array('message' => 'Widget token unavailable'), 502);
        }

        wp_send_json(array('token' => $token));
    }

    /**
     * Verify the session token the chat iframe presents. The token is
     * HMAC-signed by this plugin at page render (self-verifying, 30-day).
     * Guests are legitimate users of the widget (user_id 0), so the HMAC
     * shape is verified directly rather than via
     * cognitcxt_resolve_session_token() (which collapses invalid and guest
     * tokens to 0). Fails closed when the abilities API isn't loaded.
     */
    private function valid_session_token(string $token): bool
    {
        if ($token === '') {
            return false;
        }
        if (!function_exists('cognitcxt_token_secret')) {
            return false;
        }

        // Legacy transient-backed token (64 hex chars) — only accept when a
        // user is actually mapped.
        if (strlen($token) === 64) {
            return function_exists('cognitcxt_resolve_session_token')
                && cognitcxt_resolve_session_token($token) > 0;
        }

        if (!ctype_xdigit($token) || strlen($token) % 2 !== 0) {
            return false;
        }

        $decoded = hex2bin($token);
        if ($decoded === false) {
            return false;
        }

        $parts = explode('|', $decoded, 3);
        if (count($parts) !== 3) {
            return false;
        }

        [$user_id, $issued_at, $provided_hmac] = $parts;
        if (!ctype_digit($user_id) || !ctype_digit($issued_at)) {
            return false;
        }

        // 30-day expiry — mirrors cognitcxt_resolve_session_token().
        if ((time() - intval($issued_at)) > 30 * DAY_IN_SECONDS) {
            return false;
        }

        $secret = cognitcxt_token_secret();
        $expected_hmac = hash_hmac('sha256', $user_id . '|' . $issued_at, $secret);

        return hash_equals($expected_hmac, $provided_hmac);
    }

    /**
     * Restrict the refresh endpoint to browsers on the configured chat
     * origin. Non-browser callers (no Origin header) are allowed — they can
     * already read a widget token from the merchant's page source, and the
     * session-token check above is the real gate.
     */
    private function chat_origin_allowed(string $origin): bool
    {
        if ($origin === '') {
            return true;
        }

        $chat_url = get_option('cognitcxt_chat_url', '');
        if ($chat_url === '') {
            return false;
        }

        $chat_host = wp_parse_url($chat_url, PHP_URL_HOST);
        $origin_host = wp_parse_url($origin, PHP_URL_HOST);
        if ($chat_host === null || $origin_host === null) {
            return false;
        }

        $chat_port = wp_parse_url($chat_url, PHP_URL_PORT);
        $origin_port = wp_parse_url($origin, PHP_URL_PORT);

        return strtolower($chat_host) === strtolower($origin_host)
            && $chat_port === $origin_port;
    }

    /**
     * Render chat widget shortcode
     */
    public function render_chat_widget($atts = array())
    {
        // Prevent double rendering if used via shortcode AND footer
        if (defined('COGNITCXT_CHAT_RENDERED')) {
            return '';
        }
        define('COGNITCXT_CHAT_RENDERED', true);

        // Check license validity
        if (!$this->is_license_valid()) {
            if (current_user_can('manage_options')) {
                return '<p style="padding: 20px; background: #fee; border: 1px solid #c00; border-radius: 8px; text-align: center;">'
                    . '<strong>' . esc_html__('Cognitcxt Chat:', 'cognitcxt-chat-widget') . '</strong> '
                    . sprintf(
                        /* translators: %s: URL to the plugin settings page */
                        wp_kses_post(__('Please <a href="%s">configure your license key</a> to enable the chat widget.', 'cognitcxt-chat-widget')),
                        esc_url(admin_url('admin.php?page=cognitcxt-chat'))
                    )
                    . '</p>';
            }
            return ''; // Don't show anything to non-admins
        }

        $atts = shortcode_atts(array(
            'position' => 'bottom-right',
            'width' => '350px',
            'height' => '600px',
        ), $atts, 'cognitcxt_chat');

        // Get settings from WordPress admin
        $chat_url = get_option('cognitcxt_chat_url', 'https://cognitcxt.com/widget/');

        $user_id = get_current_user_id();

        if (!$user_id) {
            return '<p style="padding: 20px; background: #f8f9fa; border-radius: 8px; text-align: center;">'
                . sprintf(
                    /* translators: %s: login page URL */
                    wp_kses_post(__('Please <a href="%s">log in</a> to use the chat.', 'cognitcxt-chat-widget')),
                    esc_url(wp_login_url(get_permalink()))
                )
                . '</p>';
        }

        // Mint a short-lived widget token server-side. The license key and
        // activation token must NEVER appear in browser-visible URLs or page
        // source — only this 60s token is exposed to the browser.
        $widget_token = $this->get_widget_token();
        if ($widget_token === '') {
            // Could not authenticate to the license server — keep the widget hidden.
            return '';
        }

        $force_open = get_user_meta($user_id, 'cognitcxt_open_on_load', true) === '1';
        if ($force_open) {
            delete_user_meta($user_id, 'cognitcxt_open_on_load');
        }

        // Build iframe URL — only pass what the chat UI actually needs.
        // apiKey (sk_xxx) and the license key are intentionally excluded:
        // they are server-side credentials and must never appear in
        // browser-visible URLs or page source.
        $iframe_params = array(
            'licenseToken' => $widget_token,
            'sessionToken' => cognitcxt_create_chat_session_token($user_id),
            'siteUrl'      => home_url(),
        );
        $iframe_url = add_query_arg($iframe_params, $chat_url);

        // Get position styles
        $position_styles = $this->get_position_styles($atts['position']);

        $width       = esc_attr($atts['width']);
        $height      = esc_attr($atts['height']);
        $url         = esc_url($iframe_url);
        $aria_toggle = esc_attr__('Toggle chat', 'cognitcxt-chat-widget');

        ob_start();
        ?>
<div id="cognitcxt-chat-wrapper" style="position:fixed;bottom:20px;right:20px;z-index:9999;display:flex;flex-direction:column;align-items:flex-end;">

  <div id="cognitcxt-chat-window" data-force-open="<?php echo $force_open ? '1' : '0'; ?>" style="display:none;margin-bottom:12px;border-radius:12px;overflow:hidden;box-shadow:0 8px 32px rgba(0,0,0,0.18);">
    <iframe src="<?php echo esc_url( $url ); ?>" style="width:<?php echo esc_attr( $width ); ?>;height:<?php echo esc_attr( $height ); ?>;border:none;display:block;"></iframe>
  </div>

  <button id="cognitcxt-toggle-btn" onclick="cognitcxtToggle()"
    onmouseover="this.style.transform='scale(1.08)'"
    onmouseout="this.style.transform='scale(1)'"
    style="width:56px;height:56px;border-radius:50%;background:linear-gradient(135deg,#2563eb,#4f46e5);border:none;cursor:pointer;color:#fff;box-shadow:0 4px 16px rgba(37,99,235,0.45);display:flex;align-items:center;justify-content:center;transition:transform 0.2s,box-shadow 0.2s;"
    aria-label="<?php echo esc_attr( $aria_toggle ); ?>">
    <svg id="cognitcxt-icon-open" xmlns="http://www.w3.org/2000/svg" width="26" height="26" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
      <path d="M21 15a2 2 0 0 1-2 2H7l-4 4V5a2 2 0 0 1 2-2h14a2 2 0 0 1 2 2z"/>
    </svg>
    <svg id="cognitcxt-icon-close" xmlns="http://www.w3.org/2000/svg" width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round" style="display:none;">
      <line x1="18" y1="6" x2="6" y2="18"/><line x1="6" y1="6" x2="18" y2="18"/>
    </svg>
  </button>
</div>
        <?php
        return ob_get_clean();
    }

    /**
     * Get CSS styles for widget position
     */
    private function get_position_styles($position)
    {
        $base = 'position: fixed; z-index: 9999;';

        switch ($position) {
            case 'bottom-right':
                return $base . ' bottom: 20px; right: 20px;';
            case 'bottom-left':
                return $base . ' bottom: 20px; left: 20px;';
            case 'top-right':
                return $base . ' top: 20px; right: 20px;';
            case 'top-left':
                return $base . ' top: 20px; left: 20px;';
            default:
                return $base . ' bottom: 20px; right: 20px;';
        }
    }

    /**
     * Validate license key via AJAX
     */
    public function ajax_validate_license()
    {
        check_ajax_referer('cognitcxt_admin_nonce', 'nonce');

        if (!current_user_can('manage_options')) {
            wp_send_json_error(__('Unauthorized', 'cognitcxt-chat-widget'));
            return;
        }

        $license_key = sanitize_text_field(wp_unslash($_POST['license_key'] ?? ''));
        $api_url = get_option('cognitcxt_api_url', 'https://cognitcxt.com');

        if (empty($license_key)) {
            wp_send_json_error(__('License key is required', 'cognitcxt-chat-widget'));
            return;
        }

        // Enforce HTTPS so credentials are never sent in the clear
        if (!$this->require_https()) {
            wp_send_json_error(__('HTTPS is required to activate a license. Please enable SSL on your site first.', 'cognitcxt-chat-widget'));
            return;
        }

        // Create (or rotate) the WordPress Application Password used by the
        // backend to authenticate against this site's MCP endpoint.
        $wp_credentials = $this->get_or_create_app_credentials();

        // Call /activate (superset of /validate) so the backend stores
        // siteUrl + credentials in one step — no separate activation needed.
        $response = wp_remote_post($api_url . '/api/license/activate', array(
            'timeout' => 30,
            'headers' => array('Content-Type' => 'application/json'),
            'body' => json_encode(array(
                'licenseKey'    => $license_key,
                'domain'        => home_url(),
                'platform'      => 'WOOCOMMERCE',
                'siteUrl'       => home_url(),
                'apiSecret'     => get_option('cognitcxt_api_secret', ''),
                'wpUser'        => $wp_credentials['user'],
                'wpAppPassword' => $wp_credentials['password'],
                'licenseToken'  => $this->get_license_token(),
            )),
        ));

        if (is_wp_error($response)) {
            update_option('cognitcxt_license_status', 'invalid');
            wp_send_json_error(
                sprintf(
                    /* translators: %s: error message from the license server */
                    __('Failed to connect to license server: %s', 'cognitcxt-chat-widget'),
                    $response->get_error_message()
                )
            );
            return;
        }

        $body = json_decode(wp_remote_retrieve_body($response), true);

        if (!is_array($body)) {
            update_option('cognitcxt_license_status', 'invalid');
            wp_send_json_error(__('Invalid response from license server.', 'cognitcxt-chat-widget'));
            return;
        }

        if (!empty($body['valid'])) {
            // 1. Set as the active license
            update_option('cognitcxt_license_key', $license_key);
            update_option('cognitcxt_license_status', 'valid');
            update_option('cognitcxt_license_validated_at', time());
            update_option('cognitcxt_license_merchant', $body['merchantName'] ?? '');
            update_option('cognitcxt_merchant_id', $body['merchantId'] ?? '');

            if (!empty($body['apiKey'])) {
                update_option('cognitcxt_api_key', $body['apiKey']);
            }

            if (!empty($body['licenseToken'])) {
                update_option('cognitcxt_license_token', $body['licenseToken']);
            }

            // 2. Also add to activated licenses list (if not already there)
            $activated_licenses = get_option('cognitcxt_activated_licenses', array());
            if (!is_array($activated_licenses)) {
                $activated_licenses = array();
            }

            $already_exists = false;
            foreach ($activated_licenses as $license) {
                if ($license['key'] === $license_key) {
                    $already_exists = true;
                    break;
                }
            }

            if (!$already_exists) {
                $activated_licenses[] = array(
                    'key' => $license_key,
                    'merchant_name' => $body['merchantName'] ?? 'Unknown Merchant',
                    'merchant_id' => $body['merchantId'] ?? '',
                    'api_key' => $body['apiKey'] ?? '',
                    'added_at' => time(),
                );
                update_option('cognitcxt_activated_licenses', $activated_licenses);
            }

            wp_send_json_success(array(
                'message' => __('License validated and activated!', 'cognitcxt-chat-widget'),
                'merchantName' => $body['merchantName'] ?? '',
                'merchantId' => $body['merchantId'] ?? '',
            ));
        } else {
            update_option('cognitcxt_license_status', 'invalid');
            wp_send_json_error($this->license_error_message($body));
        }
    }

    /**
     * AJAX: Get all stores for current organization
     */
    public function ajax_add_license()
    {
        check_ajax_referer('cognitcxt_admin_nonce', 'nonce');

        if (!current_user_can('manage_options')) {
            wp_send_json_error(__('Unauthorized', 'cognitcxt-chat-widget'));
            return;
        }

        $license_key = sanitize_text_field(wp_unslash($_POST['license_key'] ?? ''));
        $api_url = get_option('cognitcxt_api_url', 'https://cognitcxt.com');

        if (empty($license_key)) {
            wp_send_json_error(__('License key is required.', 'cognitcxt-chat-widget'));
            return;
        }

        // Check for duplicate before making any backend call
        $activated_licenses = get_option('cognitcxt_activated_licenses', array());
        if (!is_array($activated_licenses)) {
            $activated_licenses = array();
        }
        foreach ($activated_licenses as $existing) {
            if ($existing['key'] === $license_key) {
                wp_send_json_error(__('This license is already added.', 'cognitcxt-chat-widget'));
                return;
            }
        }

        // Enforce HTTPS before sending credentials to the backend
        if (!$this->require_https()) {
            wp_send_json_error(__('HTTPS is required to activate a license. Please enable SSL on your site first.', 'cognitcxt-chat-widget'));
            return;
        }

        // Create a WordPress Application Password for the backend to use when
        // connecting to this site's MCP endpoint (requires WP 5.6+ and HTTPS)
        $wp_credentials = $this->get_or_create_app_credentials();

        // Activate the license — stores domain, siteUrl, and auth credentials in DB
        $response = wp_remote_post(
            $api_url . '/api/license/activate',
            array(
                'timeout' => 30,
                'headers' => array('Content-Type' => 'application/json'),
                'body' => json_encode(array(
                    'licenseKey'    => $license_key,
                    'domain'        => home_url(),
                    'platform'      => 'WOOCOMMERCE',
                    'siteUrl'       => home_url(),
                    'apiSecret'     => get_option('cognitcxt_api_secret', ''),
                    'wpUser'        => $wp_credentials['user'],
                    'wpAppPassword' => $wp_credentials['password'],
                    'licenseToken'  => $this->get_license_token(),
                )),
            )
        );

        if (is_wp_error($response)) {
            wp_send_json_error(
                sprintf(
                    /* translators: %s: error message from the license server */
                    __('Failed to validate license: %s', 'cognitcxt-chat-widget'),
                    $response->get_error_message()
                )
            );
            return;
        }

        $body = json_decode(wp_remote_retrieve_body($response), true);

        if (!is_array($body)) {
            wp_send_json_error(__('Invalid response from license server.', 'cognitcxt-chat-widget'));
            return;
        }

        if (empty($body['valid'])) {
            wp_send_json_error($this->license_error_message($body));
            return;
        }

        // Add to activated licenses (duplicate already ruled out above)
        $activated_licenses[] = array(
            'key' => $license_key,
            'merchant_name' => $body['merchantName'] ?? 'Unknown Merchant',
            'merchant_id' => $body['merchantId'] ?? '',
            'api_key' => $body['apiKey'] ?? '',
            'added_at' => time(),
        );

        update_option('cognitcxt_activated_licenses', $activated_licenses);

        if (!empty($body['licenseToken'])) {
            update_option('cognitcxt_license_token', $body['licenseToken']);
        }

        wp_send_json_success(array(
            'message' => __('License added successfully!', 'cognitcxt-chat-widget'),
            'merchantName' => $body['merchantName'] ?? '',
        ));
    }

    /**
     * AJAX: Remove a license from the list
     */
    public function ajax_remove_license()
    {
        check_ajax_referer('cognitcxt_admin_nonce', 'nonce');

        if (!current_user_can('manage_options')) {
            wp_send_json_error(__('Unauthorized', 'cognitcxt-chat-widget'));
            return;
        }

        $index = isset($_POST['index']) ? intval($_POST['index']) : -1;

        // Explicit bounds validation
        if ($index < 0) {
            wp_send_json_error(__('Invalid index.', 'cognitcxt-chat-widget'));
            return;
        }

        $activated_licenses = get_option('cognitcxt_activated_licenses', array());
        if (!is_array($activated_licenses) || !isset($activated_licenses[$index])) {
            wp_send_json_error(__('License not found.', 'cognitcxt-chat-widget'));
            return;
        }

        // Check if removing the active license
        $current_license = get_option('cognitcxt_license_key', '');
        if ($activated_licenses[$index]['key'] === $current_license) {
            // Clear the active license
            update_option('cognitcxt_license_key', '');
            update_option('cognitcxt_license_status', 'invalid');
            update_option('cognitcxt_api_key', '');
            update_option('cognitcxt_merchant_id', '');
            delete_option('cognitcxt_license_token');
            delete_transient('cognitcxt_widget_token');
        }

        array_splice($activated_licenses, $index, 1);
        update_option('cognitcxt_activated_licenses', $activated_licenses);

        wp_send_json_success(array('message' => __('License removed.', 'cognitcxt-chat-widget')));
    }

    /**
     * AJAX: Activate a specific license (make it the active one)
     */
    public function ajax_activate_license()
    {
        check_ajax_referer('cognitcxt_admin_nonce', 'nonce');

        if (!current_user_can('manage_options')) {
            wp_send_json_error(__('Unauthorized', 'cognitcxt-chat-widget'));
            return;
        }

        $license_key = sanitize_text_field(wp_unslash($_POST['license_key'] ?? ''));

        if (empty($license_key)) {
            wp_send_json_error(__('License key is required.', 'cognitcxt-chat-widget'));
            return;
        }

        // Find the license in activated list
        $activated_licenses = get_option('cognitcxt_activated_licenses', array());
        $found_license = null;

        foreach ($activated_licenses as $license) {
            if ($license['key'] === $license_key) {
                $found_license = $license;
                break;
            }
        }

        if (!$found_license) {
            wp_send_json_error(__('License not found in activated list.', 'cognitcxt-chat-widget'));
            return;
        }

        // Re-validate with backend before trusting locally cached data —
        // the license may have been suspended or expired since it was added.
        // The backend requires the signed activation token, not the key alone.
        if ($this->get_license_token() === '') {
            $this->auto_reactivate();
        }
        $api_url = get_option('cognitcxt_api_url', 'https://cognitcxt.com');
        $validation = wp_remote_post($api_url . '/api/license/validate', array(
            'timeout' => 15,
            'headers' => array(
                'Content-Type' => 'application/json',
                'X-License-Token' => $this->get_license_token(),
            ),
            'body' => json_encode(array(
                'licenseKey' => $license_key,
                'domain'     => home_url(),
            )),
        ));

        if (is_wp_error($validation)) {
            wp_send_json_error(
                sprintf(
                    /* translators: %s: error message from the license server */
                    __('Failed to reach license server: %s', 'cognitcxt-chat-widget'),
                    $validation->get_error_message()
                )
            );
            return;
        }

        $validation_body = json_decode(wp_remote_retrieve_body($validation), true);
        if (!is_array($validation_body)) {
            wp_send_json_error(__('Invalid response from license server.', 'cognitcxt-chat-widget'));
            return;
        }
        if (empty($validation_body['valid'])) {
            wp_send_json_error($validation_body['message'] ?? __('License is no longer valid.', 'cognitcxt-chat-widget'));
            return;
        }

        // Update cached values with fresh data from backend
        $merchant_name = $validation_body['merchantName'] ?? $found_license['merchant_name'] ?? '';
        $merchant_id   = $validation_body['merchantId']   ?? $found_license['merchant_id']   ?? '';
        $api_key       = $validation_body['apiKey']       ?? $found_license['api_key']        ?? '';

        update_option('cognitcxt_license_key', $license_key);
        update_option('cognitcxt_license_status', 'valid');
        update_option('cognitcxt_license_merchant', $merchant_name);
        update_option('cognitcxt_merchant_id', $merchant_id);
        update_option('cognitcxt_api_key', $api_key);
        update_option('cognitcxt_license_validated_at', time());

        wp_send_json_success(array(
            'message'      => __('License activated!', 'cognitcxt-chat-widget'),
            'merchantName' => $merchant_name,
        ));
    }

    /**
     * AJAX: Generate a new API secret, sync with backend, then save locally.
     *
     * Rotation flow:
     *  1. Acquire a transient lock to serialize concurrent rotations
     *  2. Generate a new CSPRNG secret
     *  3. Push the new secret to the backend via /activate
     *  4. Only on backend success, persist locally and return the secret
     */
    public function ajax_generate_secret()
    {
        check_ajax_referer('cognitcxt_admin_nonce', 'nonce');

        if (!current_user_can('manage_options')) {
            wp_send_json_error(__('Unauthorized', 'cognitcxt-chat-widget'));
            return;
        }

        if (!$this->require_https()) {
            wp_send_json_error(__('HTTPS is required to rotate credentials.', 'cognitcxt-chat-widget'));
            return;
        }

        // Serialize rotations per site using a transient lock (10s TTL)
        $lock_key = 'cognitcxt_secret_rotation_lock';
        if (get_transient($lock_key)) {
            wp_send_json_error(__('Another rotation is in progress. Please wait and try again.', 'cognitcxt-chat-widget'));
            return;
        }
        set_transient($lock_key, 1, 10);

        $secret = self::generate_api_secret();

        // Re-register with backend if a license has already been activated
        $license_key = get_option('cognitcxt_license_key', '');
        $api_url     = get_option('cognitcxt_api_url', 'https://cognitcxt.com');

        $backend_ok = false;
        $warning    = '';

        if (!empty($license_key)) {
            $wp_credentials = $this->get_or_create_app_credentials();

            $response = wp_remote_post($api_url . '/api/license/activate', array(
                'timeout' => 30,
                'headers' => array('Content-Type' => 'application/json'),
                'body'    => json_encode(array(
                    'licenseKey'    => $license_key,
                    'domain'        => home_url(),
                    'platform'      => 'WOOCOMMERCE',
                    'siteUrl'       => home_url(),
                    'apiSecret'     => $secret,
                    'wpUser'        => $wp_credentials['user'],
                    'wpAppPassword' => $wp_credentials['password'],
                )),
            ));

            if (is_wp_error($response)) {
                $warning = sprintf(
                    /* translators: %s: error message from the license server */
                    __('Secret generated but could not sync with backend: %s', 'cognitcxt-chat-widget'),
                    $response->get_error_message()
                );
            } else {
                $body = json_decode(wp_remote_retrieve_body($response), true);
                if (!is_array($body) || empty($body['valid'])) {
                    $warning = sprintf(
                        /* translators: %s: error message from the license server */
                        __('Secret generated but backend rejected the update: %s', 'cognitcxt-chat-widget'),
                        is_array($body) ? ($body['message'] ?? __('unknown error', 'cognitcxt-chat-widget')) : __('invalid response', 'cognitcxt-chat-widget')
                    );
                } else {
                    $backend_ok = true;
                    if (!empty($body['licenseToken'])) {
                        update_option('cognitcxt_license_token', $body['licenseToken']);
                    }
                }
            }
        } else {
            // No active license — nothing to sync, just persist
            $backend_ok = true;
        }

        if ($backend_ok) {
            // Only persist locally after backend confirms (or no license to sync)
            update_option('cognitcxt_api_secret', $secret);
        } else {
            // Loud alert in error log — local secret is now OUT OF SYNC with backend
            error_log('[CognitCXT] CRITICAL: Secret rotation failed backend sync. Local option NOT updated. Secret was: ' . $secret . ' — ' . $warning);
        }

        delete_transient($lock_key);

        if ($backend_ok) {
            wp_send_json_success(array('secret' => $secret));
        } else {
            wp_send_json_error($warning);
        }
    }

    /**
     * Add admin menu
     */
    public function add_admin_menu()
    {
        add_menu_page(
            __('Cognitcxt Chat', 'cognitcxt-chat-widget'),
            __('Cognitcxt Chat', 'cognitcxt-chat-widget'),
            'manage_options',
            'cognitcxt-chat',
            array($this, 'render_settings_page'),
            'dashicons-format-chat',
            100
        );
    }

    /**
     * Enqueue admin JavaScript and Styles
     */
    public function enqueue_admin_assets($hook)
    {
        // Only load on our plugin settings page
        if ($hook !== 'toplevel_page_cognitcxt-chat') {
            return;
        }

        wp_enqueue_script(
            'cognitcxt-admin-js',
            COGNITCXT_CHAT_PLUGIN_URL . 'assets/js/admin.js',
            array('jquery'),
            COGNITCXT_CHAT_VERSION,
            true
        );

        // Securely pass localized data to the script
        wp_localize_script('cognitcxt-admin-js', 'cognitcxtAdmin', array(
            'ajax_url' => admin_url('admin-ajax.php'),
            'nonce' => wp_create_nonce('cognitcxt_admin_nonce')
        ));
    }

    /**
     * Sanitize a URL and enforce HTTPS.
     * Returns the sanitized URL, or the previously stored value if the new one is invalid/HTTP.
     */
    public function sanitize_https_url(string $url): string
    {
        $clean = esc_url_raw(trim($url));
        if (empty($clean)) {
            return '';
        }
        // Enforce HTTPS unless the dev filter explicitly allows HTTP
        if (strpos($clean, 'https://') !== 0 && !apply_filters('cognitcxt_allow_http', false)) {
            add_settings_error(
                'cognitcxt_chat_settings',
                'url_not_https',
                __('API and Chat URLs must use HTTPS to protect credentials in transit.', 'cognitcxt-chat-widget'),
            );
            // Return the old saved value unchanged rather than saving a bad URL
            return get_option(current_filter() === 'sanitize_option_cognitcxt_chat_url'
                ? 'cognitcxt_chat_url'
                : 'cognitcxt_api_url', $clean);
        }
        return $clean;
    }

    /**
     * Register plugin settings
     */
    public function register_settings()
    {
        register_setting('cognitcxt_chat_settings', 'cognitcxt_license_key', array(
            'sanitize_callback' => 'sanitize_text_field',
        ));
        register_setting('cognitcxt_chat_settings', 'cognitcxt_chat_url', array(
            'sanitize_callback' => array($this, 'sanitize_https_url'),
        ));
        register_setting('cognitcxt_chat_settings', 'cognitcxt_api_url', array(
            'sanitize_callback' => array($this, 'sanitize_https_url'),
        ));
        register_setting('cognitcxt_chat_settings', 'cognitcxt_api_secret', array(
            'sanitize_callback' => 'sanitize_text_field',
        ));
        register_setting('cognitcxt_chat_settings', 'cognitcxt_show_on_all_pages', array(
            'sanitize_callback' => 'sanitize_text_field',
        ));
        register_setting('cognitcxt_chat_settings', 'cognitcxt_selected_pages', array(
            'type' => 'array',
            'sanitize_callback' => array($this, 'sanitize_selected_pages')
        ));
        register_setting('cognitcxt_chat_settings', 'cognitcxt_return_policy_page', array(
            'type' => 'integer',
            'default' => 0,
            'sanitize_callback' => 'absint',
        ));
        register_setting('cognitcxt_chat_settings', 'cognitcxt_demo_mode', array(
            'sanitize_callback' => 'sanitize_text_field',
        ));
        register_setting('cognitcxt_chat_settings', 'cognitcxt_demo_user_id', array(
            'type' => 'integer',
            'default' => 1,
            'sanitize_callback' => 'absint',
        ));
    }

    /**
     * Sanitize selected pages array
     */
    public function sanitize_selected_pages($input)
    {
        if (!is_array($input)) {
            return array();
        }
        return array_map('absint', $input);
    }

    /**
     * Render settings page
     */
    public function render_settings_page()
    {
        if (!current_user_can('manage_options')) {
            return;
        }

        // Get current values
        $license_key = get_option('cognitcxt_license_key', '');
        $license_status = get_option('cognitcxt_license_status', 'invalid');
        $license_merchant = get_option('cognitcxt_license_merchant', '');
        $license_validated_at = get_option('cognitcxt_license_validated_at', 0);

        ?>
        <div class="wrap">
            <h1><?php echo esc_html(get_admin_page_title()); ?></h1>

            <!-- License Status Banner -->
            <?php if ($license_status === 'valid'): ?>
                <div class="notice notice-success" style="padding: 15px;">
                    <strong><?php esc_html_e('✓ License Active', 'cognitcxt-chat-widget'); ?></strong>
                    <?php if ($license_merchant): ?>
                        <span style="margin-left: 10px;"><?php esc_html_e('Merchant:', 'cognitcxt-chat-widget'); ?> <?php echo esc_html($license_merchant); ?></span>
                    <?php endif; ?>
                    <?php if ($license_validated_at): ?>
                        <span style="margin-left: 10px; color: #666;"><?php esc_html_e('Validated:', 'cognitcxt-chat-widget'); ?>
                            <?php echo esc_html(wp_date('M j, Y g:i a', $license_validated_at)); ?></span>
                    <?php endif; ?>
                </div>
            <?php else: ?>
                <div class="notice notice-warning" style="padding: 15px;">
                    <strong><?php esc_html_e('⚠ License Not Activated', 'cognitcxt-chat-widget'); ?></strong>
                    <span style="margin-left: 10px;"><?php esc_html_e('Please enter a valid license key to enable the chat widget.', 'cognitcxt-chat-widget'); ?></span>
                </div>
            <?php endif; ?>

            <!-- Tab Navigation -->
            <nav class="nav-tab-wrapper" style="margin-bottom: 20px;">
                <a href="#getting-started-tab" class="nav-tab<?php echo $license_status !== 'valid' ? ' nav-tab-active' : ''; ?>" data-tab="getting-started"><?php esc_html_e('Getting Started', 'cognitcxt-chat-widget'); ?></a>
                <a href="#settings-tab" class="nav-tab<?php echo $license_status === 'valid' ? ' nav-tab-active' : ''; ?>" data-tab="settings"><?php esc_html_e('Settings', 'cognitcxt-chat-widget'); ?></a>
                <a href="#licenses-tab" class="nav-tab" data-tab="licenses"><?php esc_html_e('Activated Licenses', 'cognitcxt-chat-widget'); ?></a>
            </nav>

            <!-- Getting Started Tab -->
            <div id="getting-started-tab" class="cognitcxt-tab-content" style="<?php echo $license_status === 'valid' ? 'display:none;' : ''; ?>">
                <div style="max-width: 720px;">
                    <h2 style="margin-top: 0;"><?php esc_html_e('Welcome to Cognitcxt Chat', 'cognitcxt-chat-widget'); ?></h2>
                    <p style="font-size: 14px; color: #555;">
                        <?php esc_html_e('Cognitcxt adds an AI-powered chat assistant to your WooCommerce store — so shoppers can ask about products, track orders, and get instant answers without leaving your site. Follow the three steps below to get up and running in under 5 minutes.', 'cognitcxt-chat-widget'); ?>
                    </p>

                    <!-- Step 1 -->
                    <div style="display: flex; gap: 16px; align-items: flex-start; margin: 28px 0; padding: 20px; background: #f9f9f9; border: 1px solid #e0e0e0; border-radius: 8px;">
                        <div style="flex-shrink: 0; width: 36px; height: 36px; background: #2271b1; color: #fff; border-radius: 50%; display: flex; align-items: center; justify-content: center; font-size: 18px; font-weight: bold; line-height: 36px; text-align: center;">1</div>
                        <div>
                            <h3 style="margin: 0 0 6px;"><?php esc_html_e('Purchase a plan & get your license key', 'cognitcxt-chat-widget'); ?></h3>
                            <p style="margin: 0 0 10px; color: #555;">
                                <?php esc_html_e('Log in to the Cognitcxt dashboard, choose a plan for your store, and copy the license key that is generated for you (CGNT-XXXX-XXXX-XXXX).', 'cognitcxt-chat-widget'); ?>
                            </p>
                            <a href="https://cognitcxt.com" target="_blank" rel="noopener noreferrer"
                               class="button button-primary">
                                <?php esc_html_e('Open Dashboard →', 'cognitcxt-chat-widget'); ?>
                            </a>
                        </div>
                    </div>

                    <!-- Step 2 -->
                    <div style="display: flex; gap: 16px; align-items: flex-start; margin: 28px 0; padding: 20px; background: #f9f9f9; border: 1px solid #e0e0e0; border-radius: 8px;">
                        <div style="flex-shrink: 0; width: 36px; height: 36px; background: #2271b1; color: #fff; border-radius: 50%; display: flex; align-items: center; justify-content: center; font-size: 18px; font-weight: bold; line-height: 36px; text-align: center;">2</div>
                        <div>
                            <h3 style="margin: 0 0 6px;"><?php esc_html_e('Make sure your site has HTTPS & WooCommerce', 'cognitcxt-chat-widget'); ?></h3>
                            <p style="margin: 0; color: #555;">
                                <?php esc_html_e('Cognitcxt requires:', 'cognitcxt-chat-widget'); ?>
                            </p>
                            <ul style="margin: 8px 0 0 18px; color: #555;">
                                <li><?php esc_html_e('WordPress 5.6+ — for Application Passwords (used internally by the plugin)', 'cognitcxt-chat-widget'); ?></li>
                                <li><?php esc_html_e('WooCommerce — for product & order look-ups in the chat', 'cognitcxt-chat-widget'); ?></li>
                                <li><?php esc_html_e('HTTPS (SSL) — credentials are never sent over plain HTTP', 'cognitcxt-chat-widget'); ?></li>
                            </ul>
                            <?php if (!is_ssl()): ?>
                                <div style="margin-top: 10px; padding: 8px 12px; background: #fff3cd; border: 1px solid #ffc107; border-radius: 4px; color: #856404;">
                                    <strong><?php esc_html_e('Warning:', 'cognitcxt-chat-widget'); ?></strong> <?php esc_html_e('This site is not currently using HTTPS. You will need to enable SSL before activating the license.', 'cognitcxt-chat-widget'); ?>
                                </div>
                            <?php else: ?>
                                <div style="margin-top: 10px; padding: 8px 12px; background: #d4edda; border: 1px solid #28a745; border-radius: 4px; color: #155724;">
                                    <strong><?php esc_html_e('HTTPS detected.', 'cognitcxt-chat-widget'); ?></strong> <?php esc_html_e('Your site is ready.', 'cognitcxt-chat-widget'); ?>
                                </div>
                            <?php endif; ?>
                        </div>
                    </div>

                    <!-- Step 3 -->
                    <div style="display: flex; gap: 16px; align-items: flex-start; margin: 28px 0; padding: 20px; background: #f9f9f9; border: 1px solid #e0e0e0; border-radius: 8px;">
                        <div style="flex-shrink: 0; width: 36px; height: 36px; background: #2271b1; color: #fff; border-radius: 50%; display: flex; align-items: center; justify-content: center; font-size: 18px; font-weight: bold; line-height: 36px; text-align: center;">3</div>
                        <div style="flex: 1;">
                            <h3 style="margin: 0 0 6px;"><?php esc_html_e('Enter your license key and activate', 'cognitcxt-chat-widget'); ?></h3>
                            <p style="margin: 0 0 12px; color: #555;">
                                <?php esc_html_e('Paste your license key below and click Activate. The plugin will automatically:', 'cognitcxt-chat-widget'); ?>
                            </p>
                            <ul style="margin: 0 0 16px 18px; color: #555;">
                                <li><?php esc_html_e('Register your store with the Cognitcxt backend', 'cognitcxt-chat-widget'); ?></li>
                                <li><?php esc_html_e('Create a secure WordPress Application Password (no action needed from you)', 'cognitcxt-chat-widget'); ?></li>
                                <li><?php esc_html_e('Start showing the AI chat widget to your visitors', 'cognitcxt-chat-widget'); ?></li>
                            </ul>

                            <!-- Inline activation form -->
                            <div style="display: flex; gap: 8px; align-items: center; flex-wrap: wrap;">
                                <input type="text" id="cognitcxt_onboarding_license_key" class="regular-text"
                                    placeholder="<?php echo esc_attr__('CGNT-XXXX-XXXX-XXXX', 'cognitcxt-chat-widget'); ?>"
                                    style="max-width: 280px;"
                                    value="<?php echo esc_attr($license_key); ?>">
                                <button type="button" id="cognitcxt_onboarding_activate_btn" class="button button-primary">
                                    <?php esc_html_e('Activate License', 'cognitcxt-chat-widget'); ?>
                                </button>
                                <span id="cognitcxt_onboarding_result" style="font-size: 13px;"></span>
                            </div>
                        </div>
                    </div>

                    <!-- Done state (only shown when active) -->
                    <?php if ($license_status === 'valid'): ?>
                    <div style="padding: 20px; background: #d4edda; border: 1px solid #28a745; border-radius: 8px; margin-top: 10px;">
                        <strong style="color: #155724;"><?php esc_html_e("You're all set!", 'cognitcxt-chat-widget'); ?></strong>
                        <span style="color: #155724; margin-left: 8px;">
                            <?php
                            printf(
                                /* translators: %s: settings tab link */
                                wp_kses_post(__('The chat widget is now live on your store. Head to the <a href="#" data-tab="settings" class="cognitcxt-tab-link" style="color: #155724;">Settings tab</a> to customise where it appears.', 'cognitcxt-chat-widget'))
                            );
                            ?>
                        </span>
                    </div>
                    <?php endif; ?>

                    <hr style="margin: 32px 0;">

                    <h3><?php esc_html_e('Need help?', 'cognitcxt-chat-widget'); ?></h3>
                    <ul style="color: #555;">
                        <li><?php
                            printf(
                                /* translators: %s: cognitcxt.com URL */
                                wp_kses_post(__('Dashboard &amp; billing: <a href="https://cognitcxt.com" target="_blank" rel="noopener noreferrer">cognitcxt.com</a>', 'cognitcxt-chat-widget'))
                            );
                        ?></li>
                        <li><?php esc_html_e('If activation fails, make sure your site is reachable over HTTPS and WooCommerce is active.', 'cognitcxt-chat-widget'); ?></li>
                        <li><?php esc_html_e('To rotate credentials at any time, go to Settings → API Secret → Regenerate.', 'cognitcxt-chat-widget'); ?></li>
                    </ul>
                </div>
            </div><!-- End Getting Started Tab -->

            <!-- Settings Tab Content -->
            <div id="settings-tab" class="cognitcxt-tab-content" style="<?php echo $license_status !== 'valid' ? 'display:none;' : ''; ?>">

                <form action="options.php" method="post">
                    <?php
                    settings_fields('cognitcxt_chat_settings');
                    do_settings_sections('cognitcxt_chat_settings');
                    ?>
                    <table class="form-table">
                        <tr>
                            <th scope="row"><label for="cognitcxt_license_key"><?php esc_html_e('License Key', 'cognitcxt-chat-widget'); ?></label></th>
                            <td>
                                <input type="text" id="cognitcxt_license_key" name="cognitcxt_license_key"
                                    value="<?php echo esc_attr($license_key); ?>" class="regular-text"
                                    placeholder="<?php echo esc_attr__('CGNT-XXXX-XXXX-XXXX', 'cognitcxt-chat-widget'); ?>">
                                <button type="button" id="cognitcxt_validate_btn" class="button button-secondary"
                                    style="margin-left: 10px;">
                                    <?php esc_html_e('Validate License', 'cognitcxt-chat-widget'); ?>
                                </button>
                                <span id="cognitcxt_validation_result" style="margin-left: 10px;"></span>
                                <p class="description"><?php esc_html_e("Enter your Cognitcxt license key. Contact support if you don't have one.", 'cognitcxt-chat-widget'); ?></p>
                            </td>
                        </tr>
                        <tr>
                            <th scope="row"><label for="cognitcxt_chat_url"><?php esc_html_e('Chat UI URL', 'cognitcxt-chat-widget'); ?></label></th>
                            <td>
                                <input type="text" id="cognitcxt_chat_url" name="cognitcxt_chat_url"
                                    value="<?php echo esc_attr(get_option('cognitcxt_chat_url', 'https://cognitcxt.com/widget/')); ?>"
                                    class="regular-text">
                                <p class="description"><?php esc_html_e('The URL of your Cognitcxt chat UI.', 'cognitcxt-chat-widget'); ?></p>
                            </td>
                        </tr>
                        <tr>
                            <th scope="row"><label for="cognitcxt_api_url"><?php esc_html_e('API Server URL', 'cognitcxt-chat-widget'); ?></label></th>
                            <td>
                                <input type="text" id="cognitcxt_api_url" name="cognitcxt_api_url"
                                    value="<?php echo esc_attr(get_option('cognitcxt_api_url', 'https://cognitcxt.com')); ?>"
                                    class="regular-text">
                                <p class="description"><?php esc_html_e('The base URL of the Cognitcxt service.', 'cognitcxt-chat-widget'); ?></p>
                            </td>
                        </tr>
                        <tr>
                            <th scope="row"><label for="cognitcxt_api_secret"><?php esc_html_e('API Secret', 'cognitcxt-chat-widget'); ?></label></th>
                            <td>
                                <?php
                                $api_secret = get_option('cognitcxt_api_secret', '');
                                ?>
                                <div style="display: flex; align-items: center; gap: 5px;">
                                    <input type="password" id="cognitcxt_api_secret" name="cognitcxt_api_secret"
                                        value="<?php echo esc_attr($api_secret); ?>" class="regular-text">
                                    <button type="button" id="cognitcxt_toggle_secret" class="button button-secondary"
                                        title="<?php echo esc_attr__('Show/Hide Secret', 'cognitcxt-chat-widget'); ?>" style="padding: 0 8px;">
                                        <span class="dashicons dashicons-visibility" style="line-height: 1.8;"></span>
                                    </button>
                                    <button type="button" id="cognitcxt_generate_secret" class="button button-secondary">
                                        <?php echo empty($api_secret) ? esc_html__('Generate Secret', 'cognitcxt-chat-widget') : esc_html__('Regenerate', 'cognitcxt-chat-widget'); ?>
                                    </button>
                                </div>
                                <p class="description">
                                    <?php esc_html_e('This secret authenticates API requests from the backend.', 'cognitcxt-chat-widget'); ?>
                                    <strong><?php esc_html_e('Keep this secure!', 'cognitcxt-chat-widget'); ?></strong> <?php esc_html_e('Share only with your backend configuration.', 'cognitcxt-chat-widget'); ?>
                                </p>
                            </td>
                        </tr>
                        <tr>
                            <th scope="row"><?php esc_html_e('Display Settings', 'cognitcxt-chat-widget'); ?></th>
                            <td>
                                <?php
                                $show_on_all = get_option('cognitcxt_show_on_all_pages', '1');
                                $selected_pages = get_option('cognitcxt_selected_pages', array());
                                ?>
                                <label>
                                    <input type="checkbox" id="cognitcxt_show_on_all_pages" name="cognitcxt_show_on_all_pages"
                                        value="1" <?php checked($show_on_all, '1'); ?> />
                                    <?php esc_html_e('Show on all pages', 'cognitcxt-chat-widget'); ?>
                                </label>
                                <p class="description"><?php esc_html_e('Uncheck to select specific pages where the chat widget should appear.', 'cognitcxt-chat-widget'); ?></p>

                                <div id="cognitcxt-page-selector"
                                    style="margin-top: 15px; <?php echo $show_on_all === '1' ? 'display: none;' : ''; ?>">
                                    <p><strong><?php esc_html_e('Select pages to display the widget:', 'cognitcxt-chat-widget'); ?></strong></p>
                                    <?php
                                    $pages = get_pages(array('post_status' => 'publish'));
                                    $posts = get_posts(array('post_status' => 'publish', 'numberposts' => -1));
                                    $all_content = array_merge($pages, $posts);

                                    if (!empty($all_content)) {
                                        echo '<div style="max-height: 200px; overflow-y: auto; border: 1px solid #ccc; padding: 10px; background: #fff;">';
                                        $selected_ids = array_flip((array) $selected_pages);
                                        foreach ($all_content as $item) {
                                            $checked = isset($selected_ids[$item->ID]) ? 'checked' : '';
                                            /* translators: post type label shown in page selector, e.g. [Page] or [Post] */
                                            $type_label = $item->post_type === 'page' ? __('[Page]', 'cognitcxt-chat-widget') : __('[Post]', 'cognitcxt-chat-widget');
                                            echo '<label style="display: block; margin-bottom: 5px;">';
                                            echo '<input type="checkbox" name="cognitcxt_selected_pages[]" value="' . esc_attr($item->ID) . '" ' . esc_attr($checked) . ' /> ';
                                            echo esc_html($type_label . ' ' . $item->post_title);
                                            echo '</label>';
                                        }
                                        echo '</div>';
                                    } else {
                                        echo '<p>' . esc_html__('No pages or posts found.', 'cognitcxt-chat-widget') . '</p>';
                                    }
                                    ?>
                                </div>
                            </td>
                        </tr>
                        <tr>
                            <th scope="row"><?php esc_html_e('Demo Mode', 'cognitcxt-chat-widget'); ?></th>
                            <td>
                                <?php
                                $demo_mode    = get_option('cognitcxt_demo_mode', '0');
                                $demo_user_id = get_option('cognitcxt_demo_user_id', 1);
                                ?>
                                <label>
                                    <input type="checkbox" name="cognitcxt_demo_mode" value="1" <?php checked($demo_mode, '1'); ?> />
                                    <?php esc_html_e('Enable demo mode', 'cognitcxt-chat-widget'); ?>
                                </label>
                                <p class="description">
                                    <?php esc_html_e('When enabled, unauthenticated visitors who open a page with ?cgx_demo=1 will see the chat widget using the demo user below. Use this for live demo links on your marketing site.', 'cognitcxt-chat-widget'); ?>
                                </p>
                                <br>
                                <label>
                                    <?php esc_html_e('Demo WordPress User ID:', 'cognitcxt-chat-widget'); ?>
                                    <input type="number" name="cognitcxt_demo_user_id" value="<?php echo esc_attr($demo_user_id); ?>" min="1" style="width: 80px;" />
                                </label>
                                <p class="description"><?php esc_html_e("The WordPress user ID whose store data (orders, account) will be shown to demo visitors. Default: 1 (admin).", 'cognitcxt-chat-widget'); ?></p>
                            </td>
                        </tr>
                    </table>
                    <?php submit_button(__('Save Settings', 'cognitcxt-chat-widget')); ?>
                </form>

                <hr>

                <h2><?php esc_html_e('Usage', 'cognitcxt-chat-widget'); ?></h2>
                <p><?php esc_html_e('The chat widget will automatically appear on your site once a valid license key is configured.', 'cognitcxt-chat-widget'); ?></p>
                <p><?php esc_html_e('You can also add the chat widget manually using the shortcode:', 'cognitcxt-chat-widget'); ?></p>
                <code style="background: #f0f0f0; padding: 10px; display: block; margin: 10px 0;">[cognitcxt_chat]</code>

                <h3><?php esc_html_e('Shortcode Parameters', 'cognitcxt-chat-widget'); ?></h3>
                <ul>
                    <li><strong><?php esc_html_e('position', 'cognitcxt-chat-widget'); ?></strong>: <?php esc_html_e('Widget position (default: "bottom-right")', 'cognitcxt-chat-widget'); ?>
                        <ul>
                            <li><?php esc_html_e('Options: bottom-right, bottom-left, top-right, top-left', 'cognitcxt-chat-widget'); ?></li>
                            <li><?php esc_html_e('Example:', 'cognitcxt-chat-widget'); ?> <code>[cognitcxt_chat position="bottom-left"]</code></li>
                        </ul>
                    </li>
                    <li><strong><?php esc_html_e('width', 'cognitcxt-chat-widget'); ?></strong>: <?php esc_html_e('Widget width (default: "350px")', 'cognitcxt-chat-widget'); ?>
                        <ul>
                            <li><?php esc_html_e('Example:', 'cognitcxt-chat-widget'); ?> <code>[cognitcxt_chat width="400px"]</code></li>
                        </ul>
                    </li>
                    <li><strong><?php esc_html_e('height', 'cognitcxt-chat-widget'); ?></strong>: <?php esc_html_e('Widget height (default: "600px")', 'cognitcxt-chat-widget'); ?>
                        <ul>
                            <li><?php esc_html_e('Example:', 'cognitcxt-chat-widget'); ?> <code>[cognitcxt_chat height="700px"]</code></li>
                        </ul>
                    </li>
                </ul>
            </div>
        </div><!-- End Settings Tab -->

        <!-- Activated Licenses Tab Content -->
        <div id="licenses-tab" class="cognitcxt-tab-content" style="display: none;">
            <h2><?php esc_html_e('Activated Licenses', 'cognitcxt-chat-widget'); ?></h2>
            <p><?php esc_html_e('Manage license keys for this WordPress site. License keys are provided by your Cognitcxt administrator.', 'cognitcxt-chat-widget'); ?></p>

            <?php
            // Get stored licenses (stored as JSON array)
            $activated_licenses = get_option('cognitcxt_activated_licenses', array());
            if (!is_array($activated_licenses)) {
                $activated_licenses = array();
            }
            ?>

            <div id="cognitcxt-licenses-list" style="margin: 20px 0;">
                <?php if (empty($activated_licenses)): ?>
                    <p style="color: #666; font-style: italic;"><?php esc_html_e('No licenses activated yet.', 'cognitcxt-chat-widget'); ?></p>
                <?php else: ?>
                    <?php foreach ($activated_licenses as $index => $license): ?>
                        <div class="cognitcxt-license-item"
                            style="border: 1px solid #ddd; padding: 15px; margin-bottom: 10px; border-radius: 5px; background: <?php echo ($license['key'] === $license_key) ? '#d4edda' : '#fff'; ?>;">
                            <div style="display: flex; justify-content: space-between; align-items: center;">
                                <div>
                                    <strong><?php echo esc_html($license['merchant_name'] ?? __('Unknown Merchant', 'cognitcxt-chat-widget')); ?></strong>
                                    <?php if ($license['key'] === $license_key): ?>
                                        <span
                                            style="background: #28a745; color: white; padding: 2px 8px; border-radius: 3px; font-size: 11px; margin-left: 10px;"><?php esc_html_e('ACTIVE', 'cognitcxt-chat-widget'); ?></span>
                                    <?php endif; ?>
                                    <br>
                                    <code style="color: #666;"><?php echo esc_html($license['key']); ?></code>
                                </div>
                                <div>
                                    <?php if ($license['key'] !== $license_key): ?>
                                        <button type="button" class="button button-primary cognitcxt-activate-license"
                                            data-license="<?php echo esc_attr($license['key']); ?>">
                                            <?php esc_html_e('Activate', 'cognitcxt-chat-widget'); ?>
                                        </button>
                                    <?php endif; ?>
                                    <button type="button" class="button cognitcxt-remove-license" data-index="<?php echo esc_attr($index); ?>"
                                        style="color: #a00;">
                                        <?php esc_html_e('Remove', 'cognitcxt-chat-widget'); ?>
                                    </button>
                                </div>
                            </div>
                        </div>
                    <?php endforeach; ?>
                <?php endif; ?>
            </div>

            <hr style="margin: 30px 0;">

            <h3><?php esc_html_e('Add New License', 'cognitcxt-chat-widget'); ?></h3>
            <table class="form-table">
                <tr>
                    <th scope="row"><label for="cognitcxt_new_license"><?php esc_html_e('License Key', 'cognitcxt-chat-widget'); ?></label></th>
                    <td>
                        <input type="text" id="cognitcxt_new_license" class="regular-text" placeholder="<?php echo esc_attr__('CGNT-XXXX-XXXX-XXXX', 'cognitcxt-chat-widget'); ?>">
                        <button type="button" id="cognitcxt_add_license_btn" class="button button-primary"
                            style="margin-left: 10px;">
                            <?php esc_html_e('Add & Validate', 'cognitcxt-chat-widget'); ?>
                        </button>
                        <span id="cognitcxt_add_license_result" style="margin-left: 10px;"></span>
                    </td>
                </tr>
            </table>
        </div><!-- End Activated Licenses Tab -->
        <?php
    }

    /**
     * Register REST API routes for backend communication
     */
    public function register_rest_routes()
    {
        // Get single order by ID
        register_rest_route('cognitcxt/v1', '/orders/(?P<id>\d+)', array(
            'methods' => 'GET',
            'callback' => array($this, 'rest_get_order'),
            'permission_callback' => array($this, 'rest_verify_secret'),
            'args' => array(
                'id' => array(
                    'validate_callback' => function ($param) {
                        return is_numeric($param);
                    }
                ),
            ),
        ));

        // Get orders for a user by email or user_id
        register_rest_route('cognitcxt/v1', '/orders', array(
            'methods' => 'GET',
            'callback' => array($this, 'rest_get_user_orders'),
            'permission_callback' => array($this, 'rest_verify_secret'),
        ));

        // Get single product by ID
        register_rest_route('cognitcxt/v1', '/products/(?P<id>\d+)', array(
            'methods' => 'GET',
            'callback' => array($this, 'rest_get_product'),
            'permission_callback' => array($this, 'rest_verify_secret'),
            'args' => array(
                'id' => array(
                    'validate_callback' => function ($param) {
                        return is_numeric($param);
                    }
                ),
            ),
        ));

        // Search products
        register_rest_route('cognitcxt/v1', '/products', array(
            'methods' => 'GET',
            'callback' => array($this, 'rest_search_products'),
            'permission_callback' => array($this, 'rest_verify_secret'),
        ));

        // Rotate session secret (called by backend service with Application Password)
        register_rest_route('cognitcxt/v1', '/session-secret/rotate', array(
            'methods' => 'POST',
            'callback' => array($this, 'rest_rotate_session_secret'),
            'permission_callback' => array($this, 'rest_verify_admin'),
        ));
    }

    /**
     * Verify X-Cognitcxt-Secret header matches stored secret
     */
    public function rest_verify_secret($request)
    {
        $secret = $request->get_header('X-Cognitcxt-Secret');
        $stored = get_option('cognitcxt_api_secret', '');

        if (empty($stored)) {
            return new WP_Error('no_secret', __('API secret not configured', 'cognitcxt-chat-widget'), array('status' => 500));
        }

        if (empty($secret) || !hash_equals($stored, $secret)) {
            return new WP_Error('forbidden', __('Invalid API secret', 'cognitcxt-chat-widget'), array('status' => 403));
        }

        return true;
    }

    /**
     * Verify request is authenticated via Application Password with manage_options capability.
     * Used for admin-level REST endpoints called by the backend service.
     */
    public function rest_verify_admin($request)
    {
        if (!current_user_can('manage_options')) {
            return new WP_Error('forbidden', __('Manage options capability required', 'cognitcxt-chat-widget'), array('status' => 403));
        }
        return true;
    }

    /**
     * REST: Get single order by ID
     */
    public function rest_get_order($request)
    {
        if (!class_exists('WooCommerce')) {
            return new WP_Error('woo_not_active', __('WooCommerce is not active', 'cognitcxt-chat-widget'), array('status' => 500));
        }

        $order = wc_get_order($request['id']);
        if (!$order) {
            return new WP_Error('not_found', __('Order not found', 'cognitcxt-chat-widget'), array('status' => 404));
        }

        return rest_ensure_response($this->format_order($order));
    }

    /**
     * REST: Get orders for a user
     */
    public function rest_get_user_orders($request)
    {
        if (!class_exists('WooCommerce')) {
            return new WP_Error('woo_not_active', __('WooCommerce is not active', 'cognitcxt-chat-widget'), array('status' => 500));
        }

        $args = array(
            'limit'   => min(absint($request->get_param('limit') ?: 10), 100),
            'orderby' => 'date',
            'order'   => 'DESC',
        );

        // Filter by email
        if ($email = $request->get_param('email')) {
            $args['billing_email'] = sanitize_email($email);
        }

        // Filter by WordPress user ID (wp_123 format)
        if ($user_id = $request->get_param('user_id')) {
            // Strip "wp_" prefix if present
            $wp_user_id = preg_replace('/^wp_/', '', $user_id);
            if (is_numeric($wp_user_id)) {
                $args['customer_id'] = intval($wp_user_id);
            }
        }

        $orders = wc_get_orders($args);
        $result = array();

        foreach ($orders as $order) {
            $result[] = $this->format_order($order);
        }

        return rest_ensure_response($result);
    }

    /**
     * REST: Get single product by ID
     */
    public function rest_get_product($request)
    {
        if (!class_exists('WooCommerce')) {
            return new WP_Error('woo_not_active', __('WooCommerce is not active', 'cognitcxt-chat-widget'), array('status' => 500));
        }

        $product = wc_get_product($request['id']);
        if (!$product) {
            return new WP_Error('not_found', __('Product not found', 'cognitcxt-chat-widget'), array('status' => 404));
        }

        return rest_ensure_response($this->format_product($product));
    }

    /**
     * REST: Search products
     */
    public function rest_search_products($request)
    {
        if (!class_exists('WooCommerce')) {
            return new WP_Error('woo_not_active', __('WooCommerce is not active', 'cognitcxt-chat-widget'), array('status' => 500));
        }

        $args = array(
            'limit'  => min(absint($request->get_param('limit') ?: 10), 100),
            'page'   => max(1, absint($request->get_param('page') ?: 1)),
            'status' => 'publish',
        );

        if ($search = $request->get_param('search')) {
            $args['s'] = sanitize_text_field($search);
        }

        $products = wc_get_products($args);
        $result = array();

        foreach ($products as $product) {
            $result[] = $this->format_product($product);
        }

        return rest_ensure_response($result);
    }

    /**
     * REST: Rotate the session signing secret.
     *
     * Generates a new CSPRNG secret, saves it to the wp_options table,
     * and returns it. Called by the backend service using Application Password auth.
     * Uses a transient lock to serialize with admin-initiated rotations.
     */
    public function rest_rotate_session_secret($request)
    {
        if (!$this->require_https()) {
            return new WP_Error('https_required', __('HTTPS is required to rotate credentials.', 'cognitcxt-chat-widget'), array('status' => 400));
        }

        // Serialize with admin-initiated rotations (same lock key)
        $lock_key = 'cognitcxt_secret_rotation_lock';
        if (get_transient($lock_key)) {
            return new WP_Error('rotation_in_progress', __('Another rotation is in progress. Please retry.', 'cognitcxt-chat-widget'), array('status' => 409));
        }
        set_transient($lock_key, 1, 10);

        $secret = self::generate_api_secret();

        update_option('cognitcxt_api_secret', $secret);

        delete_transient($lock_key);

        error_log('[CognitCXT] Session secret rotated via REST API');

        return rest_ensure_response(array('secret' => $secret));
    }

    /**
     * Format order for REST response
     */
    private function format_order($order)
    {
        $items = array();
        foreach ($order->get_items() as $item) {
            $items[] = array(
                'id' => $item->get_id(),
                'name' => $item->get_name(),
                'quantity' => $item->get_quantity(),
                'total' => $item->get_total(),
            );
        }

        return array(
            'id' => $order->get_id(),
            'status' => $order->get_status(),
            'total' => $order->get_total(),
            'currency' => $order->get_currency(),
            'date_created' => $order->get_date_created() ? $order->get_date_created()->format('Y-m-d H:i:s') : null,
            'billing' => array(
                'first_name' => $order->get_billing_first_name(),
                'last_name' => $order->get_billing_last_name(),
                'email' => $order->get_billing_email(),
            ),
            'shipping' => array(
                'first_name' => $order->get_shipping_first_name(),
                'last_name' => $order->get_shipping_last_name(),
                'address_1' => $order->get_shipping_address_1(),
                'city' => $order->get_shipping_city(),
                'country' => $order->get_shipping_country(),
            ),
            'items' => $items,
        );
    }

    /**
     * Format product for REST response
     */
    private function format_product($product)
    {
        return array(
            'id' => $product->get_id(),
            'name' => $product->get_name(),
            'slug' => $product->get_slug(),
            'price' => $product->get_price(),
            'regular_price' => $product->get_regular_price(),
            'sale_price' => $product->get_sale_price(),
            'stock_status' => $product->get_stock_status(),
            'stock_quantity' => (int) ($product->get_stock_quantity() ?? 0),
            'description' => $product->get_short_description(),
            'permalink' => $product->get_permalink(),
        );
    }
}

/**
 * Initialize the plugin
 */
function cognitcxt_chat_init()
{
    return CognitcxtChatPlugin::get_instance();
}
register_activation_hook(__FILE__, ['CognitcxtChatPlugin', 'activate']);
add_action('plugins_loaded', 'cognitcxt_chat_init');

// HPOS: order reads use WC CRUD; raw $wpdb covers only sessions and product lookup.
add_action('before_woocommerce_init', function () {
    if (!class_exists(\Automattic\WooCommerce\Utilities\FeaturesUtil::class)) {
        return;
    }
    \Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility('custom_order_tables', __FILE__, true);
});
