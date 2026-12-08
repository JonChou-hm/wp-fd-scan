<?php
if (! defined('ABSPATH')) {
    exit;
}

class Ibs_Webmcp_Gateway_Admin
{
    private $plugin_name;
    private $version;

    public function __construct($plugin_name, $version)
    {

        $this->plugin_name = $plugin_name;
        $this->version = $version;

        add_action(
            'admin_enqueue_scripts',
            array($this, 'enqueue_assets')
        );

        add_action(
            'admin_post_ibs_wmcp_preview_save_wp_tools',
            array($this, 'save_wordpress_tools')
        );

        add_action(
            'admin_post_ibs_wmcp_preview_save_woocommerce',
            array($this, 'save_woocommerce_settings')
        );

        add_action(
            'admin_post_ibs_wmcp_preview_save_security',
            array($this, 'save_security_settings')
        );

        add_action(
            'admin_post_ibs_wmcp_preview_download_logs',
            array($this, 'download_logs')
        );

        add_action(
            'admin_post_ibs_wmcp_preview_clear_logs',
            array($this, 'clear_logs')
        );

        add_action(
            'admin_post_ibs_wmcp_preview_toggle_gateway',
            array($this, 'toggle_gateway')
        );

        add_action(
            'update_option_ibs_webmcp_gateway_enabled_tools',
            [$this, 'clear_tools_cache']
        );

        add_action(
            'update_option_ibs_webmcp_gateway_enable',
            [$this, 'clear_tools_cache']
        );

        add_action(
            'update_option_ibs_webmcp_gateway_rate_limit',
            [$this, 'clear_tools_cache']
        );

        add_action(
            'update_option_ibs_webmcp_gateway_rate_window',
            [$this, 'clear_tools_cache']
        );

        add_action(
            'update_option_ibs_webmcp_gateway_enable_woocommerce',
            [$this, 'log_woocommerce_toggle'],
            10,
            2
        );

        add_action(
            'update_option_ibs_webmcp_gateway_enable_woocommerce',
            [$this, 'clear_tools_cache']
        );

        add_action('admin_post_ibs_webmcp_clear_cache', [$this, 'handle_clear_cache']);
        add_action('admin_notices', [$this, 'cache_cleared_notice']);

        add_action(
            'update_option_ibs_webmcp_gateway_enabled_tools',
            [$this, 'log_enabled_tools_change'],
            10,
            2
        );
    }

    public function log_enabled_tools_change($old_value, $new_value)
    {
        $old_tools = is_array($old_value) ? $old_value : [];
        $new_tools = is_array($new_value) ? $new_value : [];

        $enabled = array_diff($new_tools, $old_tools);
        $disabled = array_diff($old_tools, $new_tools);

        if (!empty($enabled)) {
            Ibs_Webmcp_Gateway_Logger::log(
                'WordPress tools enabled: ' . implode(', ', $enabled)
            );
        }

        if (!empty($disabled)) {
            Ibs_Webmcp_Gateway_Logger::log(
                'WordPress tools disabled: ' . implode(', ', $disabled),
                'WARNING'
            );
        }
    }

    /**
     * Get Gateway display name.
     */
    public static function get_display_name()
    {
        return defined('IBS_WEBMCP_GATEWAY_NAME')
            ? IBS_WEBMCP_GATEWAY_NAME
            : 'IBS WebMCP Gateway';
    }

    public function add_menu()
    {
        add_menu_page(
            IBS_WEBMCP_GATEWAY_NAME . ' Settings',
            IBS_WEBMCP_GATEWAY_NAME,
            'manage_options',
            IBS_WEBMCP_GATEWAY_SLUG,
            array( $this, 'display_settings_page' ),
            'dashicons-admin-generic',
            54.5
        );
    }

    public function display_settings_page()
    {
        if (!current_user_can('manage_options')) {
            wp_die(
                esc_html__('You do not have permission to access this page.', 'ibs-webmcp-gateway')
            );
        }

        require IBS_WEBMCP_GATEWAY_PLUGIN_DIR
            . 'admin/partials/new-dashboard/dashboard-display.php';
    }

    /**
     * Load assets only on the preview page.
     */
    public function enqueue_assets($hook_suffix)
    {
        // Load assets only on the main Gateway dashboard.
        $expected_hook = 'toplevel_page_' . IBS_WEBMCP_GATEWAY_SLUG;

        if ($hook_suffix !== $expected_hook) {
            return;
        }

        $css_path = IBS_WEBMCP_GATEWAY_PLUGIN_DIR . 'admin/css/new-dashboard.css';
        $js_path  = IBS_WEBMCP_GATEWAY_PLUGIN_DIR . 'admin/js/new-dashboard.js';

        wp_enqueue_style(
            'ibs-webmcp-gateway-new-dashboard',
            IBS_WEBMCP_GATEWAY_PLUGIN_URL . 'admin/css/new-dashboard.css',
            array(),
            file_exists($css_path) ? filemtime($css_path) : IBS_WEBMCP_GATEWAY_VERSION
        );

        wp_enqueue_script(
            'ibs-webmcp-gateway-new-dashboard',
            IBS_WEBMCP_GATEWAY_PLUGIN_URL . 'admin/js/new-dashboard.js',
            array(),
            file_exists($js_path) ? filemtime($js_path) : IBS_WEBMCP_GATEWAY_VERSION,
            true
        );
    }

    /**
     * Save WordPress tool settings from the new dashboard.
     */
    public function save_wordpress_tools()
    {
        if (!current_user_can('manage_options')) {
            wp_die(
                esc_html__('Permission denied.', 'ibs-webmcp-gateway')
            );
        }

        check_admin_referer('ibs_wmcp_preview_save_wp_tools');

        $allowed_tools = array(
            'search_posts',
            'get_posts',
            'get_post',
            'get_categories',
            'get_menu',
            'get_site_info',
        );

        $submitted = isset($_POST['ibs_wmcp_wp_tools'])
            && is_array($_POST['ibs_wmcp_wp_tools'])
            ? wp_unslash($_POST['ibs_wmcp_wp_tools'])
            : array();

        $enabled_tools = array();

        foreach ($submitted as $tool) {
            if (!is_string($tool)) {
                continue;
            }

            $tool = sanitize_key($tool);

            if (in_array($tool, $allowed_tools, true)) {
                $enabled_tools[] = $tool;
            }
        }

        update_option(
            'ibs_webmcp_gateway_enabled_tools',
            array_values(array_unique($enabled_tools))
        );

        wp_safe_redirect(
            add_query_arg(
                array(
            'dashboard_tab' => 'wordpress',
            'wp-tools-saved' => '1',
        ),
                admin_url('admin.php?page=' . IBS_WEBMCP_GATEWAY_SLUG)
            )
        );

        exit;
    }

    /**
     * Save WooCommerce settings.
     */

    public function save_woocommerce_settings()
    {
        if (!current_user_can('manage_options')) {
            wp_die(
                esc_html__('Permission denied.', 'ibs-webmcp-gateway')
            );
        }

        check_admin_referer('ibs_wmcp_preview_save_woocommerce');

        $woocommerce_available = class_exists('WooCommerce');

        $enabled = (
            isset($_POST['ibs_wmcp_enable_woocommerce']) &&
            sanitize_text_field(
                wp_unslash($_POST['ibs_wmcp_enable_woocommerce'])
            ) === '1'
        );

        // WooCommerce must be installed and active.
        if (!$woocommerce_available) {
            $enabled = false;
        }

        // Save WooCommerce setting.
        update_option(
            'ibs_webmcp_gateway_enable_woocommerce',
            $enabled ? 1 : 0
        );

        // Refresh registered tool cache.
        delete_transient('ibs_webmcp_gateway_tools_cache');

        wp_safe_redirect(
            add_query_arg(
                array(
                    'dashboard_tab' => 'woocommerce',
                    'woo-settings-saved' => '1',
                ),
                admin_url(
                    'admin.php?page=' . IBS_WEBMCP_GATEWAY_SLUG
                )
            )
        );

        exit;
    }


    /**
     * Save Security & Logs settings.
     */
    public function save_security_settings()
    {
        if (!current_user_can('manage_options')) {
            wp_die(esc_html__('Permission denied.', 'ibs-webmcp-gateway'));
        }

        check_admin_referer('ibs_wmcp_preview_save_security');

        $old_logs_enabled = (int) get_option(
            'ibs_webmcp_gateway_enable_logs',
            1
        );

        $new_logs_enabled = (
            isset($_POST['ibs_wmcp_enable_logs']) &&
            sanitize_text_field(
                wp_unslash($_POST['ibs_wmcp_enable_logs'])
            ) === '1'
        ) ? 1 : 0;

        $rate_limit = isset($_POST['ibs_wmcp_rate_limit'])
            ? max(1, absint(wp_unslash($_POST['ibs_wmcp_rate_limit'])))
            : 120;

        $rate_window = isset($_POST['ibs_wmcp_rate_window'])
            ? max(1, absint(wp_unslash($_POST['ibs_wmcp_rate_window'])))
            : 60;

        if ($old_logs_enabled && !$new_logs_enabled) {
            Ibs_Webmcp_Gateway_Logger::log(
                'Logging disabled by admin',
                'WARNING'
            );
        }

        update_option(
            'ibs_webmcp_gateway_enable_logs',
            $new_logs_enabled
        );

        update_option(
            'ibs_webmcp_gateway_rate_limit',
            $rate_limit
        );

        update_option(
            'ibs_webmcp_gateway_rate_window',
            $rate_window
        );

        if (!$old_logs_enabled && $new_logs_enabled) {
            Ibs_Webmcp_Gateway_Logger::log(
                'Logging enabled by admin'
            );
        }

        wp_safe_redirect(
            add_query_arg(
                array(
                    'dashboard_tab' => 'security',
                    'security-settings-saved' => '1',
                ),
                admin_url(
                    'admin.php?page=' . IBS_WEBMCP_GATEWAY_SLUG
                )
            )
        );

        exit;
    }

    /**
     * Get the existing Gateway log file path.
     */
    private function get_log_file_path()
    {
        $upload_dir = wp_upload_dir();

        return trailingslashit($upload_dir['basedir'])
            . 'ibs-webmcp-gateway-logs/ibs-webmcp-gateway.log';
    }

    /**
      * Download the Gateway log file.
      */
    public function download_logs()
    {
        if (!current_user_can('manage_options')) {
            wp_die(esc_html__('Permission denied.', 'ibs-webmcp-gateway'));
        }

        check_admin_referer('ibs_wmcp_preview_download_logs');

        $log_file = $this->get_log_file_path();

        if (!is_file($log_file) || !is_readable($log_file)) {
            wp_die(
                esc_html__('Gateway log file is not available.', 'ibs-webmcp-gateway')
            );
        }

        nocache_headers();

        header('Content-Type: text/plain; charset=utf-8');
        header('Content-Disposition: attachment; filename="ibs-webmcp-gateway.log"');
        header('Content-Length: ' . filesize($log_file));

        readfile($log_file);
        exit;
    }

    /**
     * Clear Gateway logs.
     */
    public function clear_logs()
    {
        if (!current_user_can('manage_options')) {
            wp_die(
                esc_html__('Permission denied.', 'ibs-webmcp-gateway')
            );
        }

        check_admin_referer('ibs_wmcp_preview_clear_logs');

        $log_file = $this->get_log_file_path();

        if (!is_file($log_file) || !is_writable($log_file)) {
            wp_die(
                esc_html__('Gateway log file cannot be cleared.', 'ibs-webmcp-gateway')
            );
        }

        $result = file_put_contents(
            $log_file,
            '',
            LOCK_EX
        );

        if ($result === false) {
            wp_die(
                esc_html__('Unable to clear the Gateway log file.', 'ibs-webmcp-gateway')
            );
        }

        // Record the clear operation when logging is enabled.
        Ibs_Webmcp_Gateway_Logger::log(
            'Gateway logs cleared by admin',
            'WARNING'
        );

        wp_safe_redirect(
            add_query_arg(
                array(
                    'dashboard_tab' => 'security',
                    'logs-cleared' => '1',
                ),
                admin_url(
                    'admin.php?page=' . IBS_WEBMCP_GATEWAY_SLUG
                )
            )
        );

        exit;
    }

    /**
     * Toggle Gateway status from the new dashboard.
     */
    public function toggle_gateway()
    {
        if (!current_user_can('manage_options')) {
            wp_die(
                esc_html__('Permission denied.', 'ibs-webmcp-gateway')
            );
        }

        check_admin_referer('ibs_wmcp_preview_toggle_gateway');

        $enabled = (
            isset($_POST['ibs_wmcp_gateway_enabled']) &&
            sanitize_text_field(
                wp_unslash($_POST['ibs_wmcp_gateway_enabled'])
            ) === '1'
        );

        update_option(
            'ibs_webmcp_gateway_enable',
            $enabled ? 1 : 0
        );

        wp_safe_redirect(
            add_query_arg(
                array(
                    'dashboard_tab' => 'overview',
                    'gateway-saved' => '1',
                ),
                admin_url('admin.php?page=' . IBS_WEBMCP_GATEWAY_SLUG)
            )
        );

        exit;
    }


    public function register_settings()
    {

        add_settings_section(
            IBS_WEBMCP_GATEWAY_SETTINGS_SECTION,
            'Main Settings',
            [$this, 'section_callback'],
            IBS_WEBMCP_GATEWAY_SLUG
        );

        register_setting(
            'ibs_webmcp_gateway_settings_group',
            'ibs_webmcp_gateway_enable',
            [
                'type'              => 'integer',
                'sanitize_callback' => [$this, 'sanitize_webmcp_enable'],
                'default'           => 0,
            ]
        );

        add_settings_field(
            'ibs_webmcp_gateway_enable',
            'Enable IBS WebMCP Gateway',
            [$this, 'enable_callback'],
            IBS_WEBMCP_GATEWAY_SLUG,
            IBS_WEBMCP_GATEWAY_SETTINGS_SECTION
        );

        register_setting(
            'ibs_webmcp_gateway_settings_group',
            'ibs_webmcp_gateway_enabled_tools',
            [
                'type'              => 'array',
                'sanitize_callback' => 'ibs_webmcp_gateway_sanitize_enabled_tools',
                'default' => [
                    'search_posts',
                    'get_posts',
                    'get_post',
                    'get_categories',
                    'get_menu',
                    'get_site_info',
                ],
            ]
        );

        add_settings_field(
            'ibs_webmcp_gateway_enabled_tools',
            'Enable Wordpress Tools',
            array( $this, 'tools_callback' ),
            IBS_WEBMCP_GATEWAY_SLUG,
            IBS_WEBMCP_GATEWAY_SETTINGS_SECTION
        );

        register_setting(
            'ibs_webmcp_gateway_settings_group',
            'ibs_webmcp_gateway_enable_woocommerce',
            [
                'type'              => 'integer',
                'sanitize_callback' => 'absint',
                'default'           => 0,
            ]
        );

        add_settings_field(
            'ibs_webmcp_gateway_enable_woocommerce',
            'Enable WooCommerce',
            [$this, 'woocommerce_toggle_callback'],
            IBS_WEBMCP_GATEWAY_SLUG,
            IBS_WEBMCP_GATEWAY_SETTINGS_SECTION
        );

        // Allow integration classes to register their settings fields.
        do_action(
            'ibs_webmcp_gateway_register_integration_settings_fields'
        );

        register_setting(
            'ibs_webmcp_gateway_settings_group',
            'ibs_webmcp_gateway_enable_logs',
            [
                'type'              => 'integer',
                'sanitize_callback' => [$this, 'sanitize_enable_logs'],
                'default'           => 1,
            ]
        );

        add_settings_field(
            'ibs_webmcp_gateway_enable_logs',
            'Enable Logs',
            [$this, 'enable_logs_callback'],
            IBS_WEBMCP_GATEWAY_SLUG,
            IBS_WEBMCP_GATEWAY_SETTINGS_SECTION
        );

        register_setting(
            'ibs_webmcp_gateway_settings_group',
            'ibs_webmcp_gateway_rate_limit',
            [
                'type' => 'integer',
                'sanitize_callback' => 'absint',
                'default' => 120
            ]
        );

        add_settings_field(
            'ibs_webmcp_gateway_rate_limit',
            'Rate limit (calls)',
            [$this, 'rate_limit_callback'],
            IBS_WEBMCP_GATEWAY_SLUG,
            IBS_WEBMCP_GATEWAY_SETTINGS_SECTION
        );

        register_setting(
            'ibs_webmcp_gateway_settings_group',
            'ibs_webmcp_gateway_rate_window',
            [
                'type' => 'integer',
                'sanitize_callback' => 'absint',
                'default' => 60
            ]
        );

        add_settings_field(
            'ibs_webmcp_gateway_rate_window',
            'Rate window (seconds)',
            [$this, 'rate_window_callback'],
            IBS_WEBMCP_GATEWAY_SLUG,
            IBS_WEBMCP_GATEWAY_SETTINGS_SECTION
        );

    }

    public function woocommerce_toggle_callback()
    {
        $woocommerce_available = class_exists('WooCommerce');

        if (! $woocommerce_available) {
            update_option('ibs_webmcp_gateway_enable_woocommerce', 0);
        }

        $enabled = get_option('ibs_webmcp_gateway_enable_woocommerce', 0);

        echo '<label style="display:block;margin-bottom:10px;">';

        echo '<input type="checkbox"
            name="ibs_webmcp_gateway_enable_woocommerce"
            value="1"
            ' . checked(1, $enabled, false) . '
            ' . disabled(!$woocommerce_available, true, false) . '>';

        echo ' <strong>WooCommerce</strong><br>';

        echo '<span style="color:#666;font-size:13px;">Agents can search products, manage cart, apply coupons.</span>';

        echo '</label>';
    }

    public function clear_tools_cache()
    {
        static $done = false;
        if ($done) {
            return;
        }

        $done = true;

        delete_transient('ibs_webmcp_gateway_tools_cache');
    }

    public function handle_clear_cache()
    {

        if (! current_user_can('manage_options')) {
            wp_die('Unauthorized');
        }

        check_admin_referer('ibs_webmcp_gateway_clear_cache_nonce');

        global $wpdb;

        // phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery
        // phpcs:disable WordPress.DB.DirectDatabaseQuery.NoCaching



        $transient_prefix = $wpdb->esc_like('_transient_webmcp_') . '%';

        $timeout_prefix = $wpdb->esc_like('_transient_timeout_webmcp_') . '%';

        $wpdb->query(
            $wpdb->prepare(
                "DELETE FROM {$wpdb->options}
                WHERE option_name LIKE %s
                OR option_name LIKE %s",
                $transient_prefix,
                $timeout_prefix
            )
        );

        // Clear the tool registry cache.
        delete_transient('ibs_webmcp_gateway_tools_cache');

        // phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery
        // phpcs:enable WordPress.DB.DirectDatabaseQuery.NoCaching

        Ibs_Webmcp_Gateway_Logger::log('Clear cache button clicked by admin');

        wp_safe_redirect(
            add_query_arg(
                [
                    'page' => IBS_WEBMCP_GATEWAY_SLUG,
                    'ibs_webmcp_gateway_cache_cleared' => '1',
                    '_wpnonce' => wp_create_nonce('ibs_webmcp_gateway_cache_notice')
                ],
                admin_url('admin.php')
            )
        );

        exit;
    }

    public function section_callback()
    {
        echo '<p>Configure ' . esc_html(IBS_WEBMCP_GATEWAY_NAME) . ' settings below.</p>';
    }

    public function enable_callback()
    {

        $enabled = get_option('ibs_webmcp_gateway_enable', 0); ?>

		<label>
			<input type="hidden" name="ibs_webmcp_gateway_enable" value="0">
			<input type="checkbox" name="ibs_webmcp_gateway_enable" value="1" <?php checked('1', $enabled); ?> />
		</label>
		<p class="description">
			Exposes the manifest and tool execution endpoints.
		</p>

		<?php
    }


    public function tools_callback()
    {

        $saved = get_option('ibs_webmcp_gateway_enabled_tools', null);

        $default_enabled_tools = [
            'search_posts',
            'get_posts',
            'get_post',
            'get_categories',
            'get_menu',
            'get_site_info',
        ];

        if ($saved === null) {
            $saved = $default_enabled_tools;
        } elseif (!is_array($saved)) {
            $saved = [];
        }

        $ibs_Webmcp_Gateway_Tools = [

            'search_posts' => [
                'label' => 'Search Posts',
                'desc' => 'Search posts, pages, or other public post types'
            ],

            'get_posts' => [
                'label' => 'Get Posts',
                'desc'  => 'Retrieve a list of posts with pagination support.'
            ],

            'get_post' => [
                'label' => 'Get Single Post',
                'desc'  => 'Retrieve a single WordPress post or page by title, keyword, slug, or ID.'
            ],

            'get_categories' => [
                'label' => 'Get categories',
                'desc'  => 'List all post categories with their slugs and post counts.'
            ],

            'get_menu' => [
                'label' => 'Navigation',
                'desc'  => 'Provides access to the site’s menu structure.'
            ],

            'get_site_info' => [
                'label' => 'Get Site Information',
                'desc' => 'Return basic site metadata'
            ],
        ];

        $woo_enabled = (bool) get_option(
            'ibs_webmcp_gateway_enable_woocommerce',
            0
        );

        echo '<input type="hidden" name="ibs_webmcp_gateway_enabled_tools[]" value="">';

        foreach ($ibs_Webmcp_Gateway_Tools as $key => $ibs_webmcp_gateway_tool) {

            if (! $woo_enabled && strpos($key, 'wc_') === 0) {
                continue;
            }

            echo '<label style="display:block;margin-bottom:10px;">';

            echo '<input type="checkbox" name="ibs_webmcp_gateway_enabled_tools[]" value="' .
            esc_attr($key) . '" ' .
            checked(in_array($key, $saved, true), true, false) .
            '> ';

            echo '<strong>' . esc_html($ibs_webmcp_gateway_tool['label']) . '</strong><br>';

            echo '<span style="color:#666;font-size:13px;">' . esc_html($ibs_webmcp_gateway_tool['desc']) . '</span>';

            echo '</label>';
        }
    }

    public function sanitize_webmcp_enable($value)
    {
        $value = absint($value);

        $old_value = get_option('ibs_webmcp_gateway_enable', 0);

        if ($old_value != $value) {

            if ($value === 1) {
                Ibs_Webmcp_Gateway_Logger::log(
                    IBS_WEBMCP_GATEWAY_NAME . ' enabled by admin'
                );
            } else {
                Ibs_Webmcp_Gateway_Logger::log(
                    IBS_WEBMCP_GATEWAY_NAME . ' disabled by admin',
                    'WARNING'
                );
            }
        }

        return $value;
    }

    public function rate_limit_callback()
    {

        $value = get_option('ibs_webmcp_gateway_rate_limit', 120);

        echo '<input type="number" min="1" step="1" name="ibs_webmcp_gateway_rate_limit" value="' . esc_attr($value) . '" />';

        echo '<p class="description">Max /execute calls allowed in the time window (global, not per-IP). Default: 120.</p>';
    }

    public function rate_window_callback()
    {

        $value = get_option('ibs_webmcp_gateway_rate_window', 60);

        echo '<input type="number" min="1" step="1" name="ibs_webmcp_gateway_rate_window" value="' . esc_attr($value) . '" />';

        echo '<p class="description">Time window in seconds for the rate limit counter. Default: 60.</p>';
    }

    public function log_woocommerce_toggle($old_value, $new_value)
    {
        if ((int) $new_value === 1) {

            Ibs_Webmcp_Gateway_Logger::log(
                'WooCommerce tools enabled by admin'
            );

            return;
        }

        if (get_option('ibs_webmcp_gateway_auto_disabling_wc_tools')) {

            delete_option('ibs_webmcp_gateway_auto_disabling_wc_tools');

            return;
        }

        Ibs_Webmcp_Gateway_Logger::log(
            'WooCommerce tools disabled by admin',
            'WARNING'
        );
    }

    public function cache_cleared_notice()
    {
        if (
            isset($_GET['ibs_webmcp_gateway_cache_cleared'], $_GET['_wpnonce']) &&
            wp_verify_nonce(
                sanitize_text_field(wp_unslash($_GET['_wpnonce'])),
                'ibs_webmcp_gateway_cache_notice'
            )
        ) {

            echo '<div class="notice notice-success is-dismissible">
				 <p><strong>All ' . esc_html(IBS_WEBMCP_GATEWAY_NAME) . ' cache cleared successfully.</strong></p>
			</div>';
        }
    }

    public function enable_logs_callback()
    {

        $enabled = get_option('ibs_webmcp_gateway_enable_logs', 1);

        echo '<label>';
        echo '<input type="checkbox" name="ibs_webmcp_gateway_enable_logs" value="1" ' . checked(1, $enabled, false) . ' />';
        echo ' <strong>Enable logging for ' . esc_html(IBS_WEBMCP_GATEWAY_NAME) . '</strong>';
        echo '</label>';

        echo '<p class="description">When enabled, plugin activity will be recorded in the log file.</p>';
    }

    public function sanitize_enable_logs($value)
    {

        $value = absint($value);

        $old_value = get_option('ibs_webmcp_gateway_enable_logs', 1);

        if ($old_value != $value) {

            if ($value == 1) {
                Ibs_Webmcp_Gateway_Logger::log(IBS_WEBMCP_GATEWAY_NAME . ' logging enabled by admin');
            } else {
                Ibs_Webmcp_Gateway_Logger::log(IBS_WEBMCP_GATEWAY_NAME . ' logging disabled by admin');
            }

        }

        return $value;
    }

}

function ibs_webmcp_gateway_sanitize_enabled_tools($input)
{
    $allowed_tools = [
        'search_posts',
        'get_posts',
        'get_post',
        'get_categories',
        'get_menu',
        'get_site_info',
    ];

    if (!is_array($input)) {
        return [];
    }

    $sanitized = [];

    foreach ($input as $tool) {
        if (!is_string($tool)) {
            continue;
        }

        $tool = sanitize_key($tool);

        if (in_array($tool, $allowed_tools, true)) {
            $sanitized[] = $tool;
        }
    }

    return array_values(array_unique($sanitized));
}
