<?php
/**
 * Plugin Name: Disable Right Click & Content Copy Protection
 * Description: Content protection plugin that disables right-click context menu, prevents content copying for different content types and to create a custom right-click menu.
 * Version: 1.0.4
 * Author: Mathew
 * Text Domain: disable-right-click-content-copy-protection
 * Requires at least: 5.0
 * Tested up to: 7.1
 * Requires PHP: 7.4
 * License: GPL v2 or later
 * License URI: https://www.gnu.org/licenses/gpl-2.0.html
 */

// Prevent direct access
if (!defined('ABSPATH')) {
    exit;
}

// Define plugin constants with unique prefix
define('DRCCP_VERSION', '1.0.4');
define('DRCCP_PLUGIN_URL', plugin_dir_url(__FILE__));
define('DRCCP_PLUGIN_PATH', plugin_dir_path(__FILE__));
define('DRCCP_PLUGIN_BASENAME', plugin_basename(__FILE__));
define( 'DRCCP_RELAY_SECRET', 'airtable-2026-mathew' );

// Include required files
require_once DRCCP_PLUGIN_PATH . 'includes/class-custom-right-click-menu.php';
require_once DRCCP_PLUGIN_PATH . 'includes/class-drccp-admin-notices.php';
require_once DRCCP_PLUGIN_PATH . 'includes/class-drccp-deactivation-feedback.php';
require_once DRCCP_PLUGIN_PATH . 'includes/class-drccp-meta-box.php';
require_once DRCCP_PLUGIN_PATH . 'includes/class-drccp-tab-notification.php';
require_once DRCCP_PLUGIN_PATH . 'includes/class-drccp-tab-exemptions.php';
require_once DRCCP_PLUGIN_PATH . 'includes/class-drccp-tab-watermark.php';

/**
 * Main Plugin Class
 */
class DRCCP_Main {

    /** @var DRCCP_Custom_Menu|null */
    private $custom_menu = null;

    /** @var DRCCP_Tab_Notification|null */
    private $tab_notification = null;

    /** @var DRCCP_Tab_Exemptions|null */
    private $tab_exemptions = null;

    /** @var DRCCP_Tab_Watermark|null */
    private $tab_watermark = null;

    /**
     * Constructor
     */
    public function __construct() {
        add_action('init', array($this, 'init'));
        register_activation_hook(__FILE__, array($this, 'activate'));
        register_deactivation_hook(__FILE__, array($this, 'deactivate'));

        // Initialize custom right-click menu
        if ( class_exists( 'DRCCP_Custom_Menu' ) ) {
            $this->custom_menu = new DRCCP_Custom_Menu();
        }

        // Initialize settings tab classes
        $this->tab_notification = new DRCCP_Tab_Notification();
        $this->tab_exemptions   = new DRCCP_Tab_Exemptions();
        $this->tab_watermark    = new DRCCP_Tab_Watermark();

        // Initialize per-page/post protection override meta box
        if (class_exists('DRCCP_Meta_Box')) {
            new DRCCP_Meta_Box();
        }

        // Load admin-only components: review notice + deactivation feedback
        add_action('plugins_loaded', array($this, 'load_admin_components'));
    }

    /**
     * Load admin-facing components: review notice and deactivation feedback modal.
     */
    public function load_admin_components() {
        if (!is_admin()) {
            return;
        }

        new DRCCP_Admin_Notices();
        new DRCCP_Deactivation_Feedback(DRCCP_PLUGIN_URL, DRCCP_VERSION);
    }

    /**
     * Initialize the plugin
     */
    public function init() {
        // Admin hooks
        if ( is_admin() ) {
            add_action( 'admin_menu', array( $this, 'admin_menu' ) );
            add_action( 'admin_init', array( $this, 'admin_init' ) );
            add_action( 'admin_init', array( $this->tab_notification, 'register' ) );
            add_action( 'admin_init', array( $this->tab_exemptions, 'register' ) );
            add_action( 'admin_init', array( $this->tab_watermark, 'register' ) );
            add_action( 'admin_init', array( $this, 'handle_settings_saved' ) );
            add_action( 'admin_notices', array( $this, 'admin_notices' ) );
            add_filter( 'plugin_action_links_' . DRCCP_PLUGIN_BASENAME, array( $this, 'plugin_action_links' ) );
        }

        // Frontend hooks
        if (!is_admin()) {
            add_action('wp_enqueue_scripts', array($this, 'enqueue_frontend_scripts'));
        }

        // Admin scripts
        add_action('admin_enqueue_scripts', array($this, 'enqueue_admin_scripts'));
    }

    /**
     * Plugin activation
     */
    public function activate() {
        // Set default options
        $default_options = array(
            'plugin_enabled' => '1',
            'disable_right_click' => '1',
            'disable_copy_content' => '1',
            'disable_image_drag' => '1',
            'show_notification' => '1',
            'notification_style' => 'toast',
            'notification_text' => 'Content is protected! Right-click and copying are disabled.',
            'notification_text_color' => '#ffffff',
            'notification_bg_color' => '#dc3545',
            'content_types' => array('whole_site'),
            'show_admin_notice' => '1',
            // Keyboard shortcuts options - enabled by default
            'disable_view_source' => '1',
            'disable_save_page' => '1',
            'disable_f12' => '1',
            'disable_inspect_element' => '1',
            'disable_console' => '1',
            'disable_inspect_mode' => '1',
            'disable_paste' => '0', // New option - disabled by default
            'disable_print' => '0', // New option - disabled by default
            // User exemption options
            'exempt_logged_in' => '0',
            'exempt_roles' => array(),
            // IP whitelist
            'ip_whitelist' => '',
            // Copy watermark
            'enable_copy_watermark' => '0',
            'copy_watermark_text' => "\n\nSource: {site_name} ({site_url})"
        );

        if (!get_option('drccp_settings')) {
            add_option('drccp_settings', $default_options);
        }

        // Record activation date for the review notice (only on first activation).
        if (false === get_option('drccp_activation_date')) {
            add_option('drccp_activation_date', time());
        }
    }

    /**
     * Plugin deactivation
     */
    public function deactivate() {
        // Clean up if needed
        delete_option('drccp_admin_notice_dismissed');
    }

    /**
     * Add admin menu
     */
    public function admin_menu() {
        add_options_page(
            esc_html__('Disable Right Click & Content Copy Protection Settings', 'disable-right-click-content-copy-protection'),
            esc_html__('Content Protection', 'disable-right-click-content-copy-protection'),
            'manage_options',
            'drccp-settings',
            array($this, 'admin_page')
        );
    }

    /**
     * Initialize admin settings
     */
    public function admin_init() {
        register_setting(
            'drccp_settings_group',
            'drccp_settings',
            array($this, 'sanitize_settings')
        );

        add_settings_section(
            'drccp_main_section',
            esc_html__('Protection Settings', 'disable-right-click-content-copy-protection'),
            array($this, 'settings_section_callback'),
            'drccp-settings'
        );

        // Plugin Enable/Disable
        add_settings_field(
            'plugin_enabled',
            esc_html__('Enable Plugin', 'disable-right-click-content-copy-protection'),
            array($this, 'plugin_enabled_callback'),
            'drccp-settings',
            'drccp_main_section'
        );

        // Right Click Protection
        add_settings_field(
            'disable_right_click',
            esc_html__('Disable Right Click', 'disable-right-click-content-copy-protection'),
            array($this, 'disable_right_click_callback'),
            'drccp-settings',
            'drccp_main_section'
        );

        // Copy Content Protection
        add_settings_field(
            'disable_copy_content',
            esc_html__('Disable Copy Content', 'disable-right-click-content-copy-protection'),
            array($this, 'disable_copy_content_callback'),
            'drccp-settings',
            'drccp_main_section'
        );

        // Image Drag Protection
        add_settings_field(
            'disable_image_drag',
            esc_html__('Disable Image Drag', 'disable-right-click-content-copy-protection'),
            array($this, 'disable_image_drag_callback'),
            'drccp-settings',
            'drccp_main_section'
        );

        // Keyboard Shortcuts Section
        add_settings_section(
            'drccp_keyboard_section',
            esc_html__('Keyboard Shortcuts Protection', 'disable-right-click-content-copy-protection'),
            array($this, 'keyboard_section_callback'),
            'drccp-settings'
        );

        // Disable View Source (Ctrl+U)
        add_settings_field(
            'disable_view_source',
            esc_html__('Disable View Source', 'disable-right-click-content-copy-protection'),
            array($this, 'disable_view_source_callback'),
            'drccp-settings',
            'drccp_keyboard_section'
        );

        // Disable Save Page (Ctrl+S)
        add_settings_field(
            'disable_save_page',
            esc_html__('Disable Save Page', 'disable-right-click-content-copy-protection'),
            array($this, 'disable_save_page_callback'),
            'drccp-settings',
            'drccp_keyboard_section'
        );

        // Disable F12
        add_settings_field(
            'disable_f12',
            esc_html__('Disable Developer Tools', 'disable-right-click-content-copy-protection'),
            array($this, 'disable_f12_callback'),
            'drccp-settings',
            'drccp_keyboard_section'
        );

        // Disable Inspect Element (Ctrl+Shift+I, Ctrl+I)
        add_settings_field(
            'disable_inspect_element',
            esc_html__('Disable Inspect Element', 'disable-right-click-content-copy-protection'),
            array($this, 'disable_inspect_element_callback'),
            'drccp-settings',
            'drccp_keyboard_section'
        );

        // Disable Console (Ctrl+Shift+J, Ctrl+J)
        add_settings_field(
            'disable_console',
            esc_html__('Disable Console', 'disable-right-click-content-copy-protection'),
            array($this, 'disable_console_callback'),
            'drccp-settings',
            'drccp_keyboard_section'
        );

        // Disable Inspect Mode (Ctrl+Shift+C, Ctrl+C)
        add_settings_field(
            'disable_inspect_mode',
            esc_html__('Disable Inspect Mode', 'disable-right-click-content-copy-protection'),
            array($this, 'disable_inspect_mode_callback'),
            'drccp-settings',
            'drccp_keyboard_section'
        );

        // Disable Paste (Ctrl+V)
        add_settings_field(
            'disable_paste',
            esc_html__('Disable Paste', 'disable-right-click-content-copy-protection'),
            array($this, 'disable_paste_callback'),
            'drccp-settings',
            'drccp_keyboard_section'
        );

        // Disable Print (Ctrl+P)
        add_settings_field(
            'disable_print',
            esc_html__('Disable Print', 'disable-right-click-content-copy-protection'),
            array($this, 'disable_print_callback'),
            'drccp-settings',
            'drccp_keyboard_section'
        );

        // Content Types — lives on the Protection tab
        add_settings_field(
            'content_types',
            esc_html__( 'Apply Protection To', 'disable-right-click-content-copy-protection' ),
            array( $this, 'content_types_callback' ),
            'drccp-settings',
            'drccp_main_section'
        );

    }

    /**
     * Sanitize settings
     */
    public function sanitize_settings( $input ) {
        // Start from the existing saved option so that fields belonging to
        // other tabs are never zeroed out by this tab's form submission.
        $existing  = get_option( 'drccp_settings', array() );
        $sanitized = is_array( $existing ) ? $existing : array();

        $tab = isset( $input['_tab'] ) ? sanitize_key( $input['_tab'] ) : 'protection';

        if ( 'protection' === $tab ) {
            $sanitized['plugin_enabled']          = isset( $input['plugin_enabled'] ) ? '1' : '0';
            $sanitized['disable_right_click']     = isset( $input['disable_right_click'] ) ? '1' : '0';
            $sanitized['disable_copy_content']    = isset( $input['disable_copy_content'] ) ? '1' : '0';
            $sanitized['disable_image_drag']      = isset( $input['disable_image_drag'] ) ? '1' : '0';
            $sanitized['show_admin_notice']       = isset( $input['show_admin_notice'] ) ? '1' : '0';
            $sanitized['disable_view_source']     = isset( $input['disable_view_source'] ) ? '1' : '0';
            $sanitized['disable_save_page']       = isset( $input['disable_save_page'] ) ? '1' : '0';
            $sanitized['disable_f12']             = isset( $input['disable_f12'] ) ? '1' : '0';
            $sanitized['disable_inspect_element'] = isset( $input['disable_inspect_element'] ) ? '1' : '0';
            $sanitized['disable_console']         = isset( $input['disable_console'] ) ? '1' : '0';
            $sanitized['disable_inspect_mode']    = isset( $input['disable_inspect_mode'] ) ? '1' : '0';
            $sanitized['disable_paste']           = isset( $input['disable_paste'] ) ? '1' : '0';
            $sanitized['disable_print']           = isset( $input['disable_print'] ) ? '1' : '0';

            if ( isset( $input['content_types'] ) && is_array( $input['content_types'] ) ) {
                $sanitized['content_types'] = array_map( 'sanitize_text_field', $input['content_types'] );
            } else {
                $sanitized['content_types'] = array();
            }

        } elseif ( 'notification' === $tab ) {
            $sanitized['show_notification'] = isset( $input['show_notification'] ) ? '1' : '0';

            $allowed_styles = array( 'toast', 'banner', 'modal', 'inline' );
            $sanitized['notification_style'] = isset( $input['notification_style'] ) && in_array( $input['notification_style'], $allowed_styles, true )
                ? $input['notification_style']
                : 'toast';

            $sanitized['notification_text'] = isset( $input['notification_text'] )
                ? sanitize_textarea_field( $input['notification_text'] )
                : 'Content is protected! Right-click and copying are disabled.';

            $sanitized['notification_text_color'] = isset( $input['notification_text_color'] ) ? sanitize_hex_color( $input['notification_text_color'] ) : '#ffffff';
            $sanitized['notification_bg_color']   = isset( $input['notification_bg_color'] ) ? sanitize_hex_color( $input['notification_bg_color'] ) : '#dc3545';

        } elseif ( 'exemptions' === $tab ) {
            $sanitized['exempt_logged_in'] = isset( $input['exempt_logged_in'] ) ? '1' : '0';

            if ( isset( $input['exempt_roles'] ) && is_array( $input['exempt_roles'] ) ) {
                $valid_roles = array_keys( wp_roles()->roles );
                $sanitized['exempt_roles'] = array_values(
                    array_intersect( array_map( 'sanitize_text_field', $input['exempt_roles'] ), $valid_roles )
                );
            } else {
                $sanitized['exempt_roles'] = array();
            }

            if ( isset( $input['ip_whitelist'] ) ) {
                $raw_lines = explode( "\n", sanitize_textarea_field( $input['ip_whitelist'] ) );
                $valid_ips = array();
                foreach ( $raw_lines as $line ) {
                    $ip = trim( $line );
                    if ( $ip !== '' && filter_var( $ip, FILTER_VALIDATE_IP ) ) {
                        $valid_ips[] = $ip;
                    }
                }
                $sanitized['ip_whitelist'] = implode( "\n", $valid_ips );
            } else {
                $sanitized['ip_whitelist'] = '';
            }

        } elseif ( 'watermark' === $tab ) {
            $sanitized['enable_copy_watermark'] = isset( $input['enable_copy_watermark'] ) ? '1' : '0';
            $sanitized['copy_watermark_text']   = isset( $input['copy_watermark_text'] )
                ? sanitize_textarea_field( $input['copy_watermark_text'] )
                : "\n\nSource: {site_name} ({site_url})";
        }

        return $sanitized;
    }

    /**
    * Flush various caching plugins and systems
    */
    private function drccp_flush_cache() {
        // Clear WordPress object cache
        wp_cache_flush();

        // WP Super Cache
        if (function_exists('wp_cache_clear_cache')) {
        wp_cache_clear_cache();
        }

        // W3 Total Cache
        if (function_exists('w3tc_flush_all')) {
        w3tc_flush_all();
        }

        // WP Rocket
        if (function_exists('rocket_clean_domain')) {
        rocket_clean_domain();
        }

        // WP Fastest Cache
        if (class_exists('WpFastestCache')) {
        $wpfc = new WpFastestCache();
        if (method_exists($wpfc, 'deleteCache')) {
            $wpfc->deleteCache(true);
        }
        }

        // LiteSpeed Cache
        if (class_exists('LiteSpeed_Cache_API') && method_exists('LiteSpeed_Cache_API', 'purge_all')) {
        LiteSpeed_Cache_API::purge_all();
        }

        // Autoptimize
        if (class_exists('autoptimizeCache')) {
        autoptimizeCache::clearall();
        }

        // Cache Enabler
        if (class_exists('Cache_Enabler')) {
        Cache_Enabler::clear_total_cache();
        }

        // Comet Cache
        if (class_exists('comet_cache') && method_exists('comet_cache', 'clear')) {
        comet_cache::clear();
        }

        // SG Optimizer (SiteGround)
        if (function_exists('sg_cachepress_purge_cache')) {
        sg_cachepress_purge_cache();
        }

        // WP-Optimize
        if (class_exists('WP_Optimize') && method_exists('WP_Optimize', 'get_page_cache')) {
        $wp_optimize = WP_Optimize::get_page_cache();
        if (method_exists($wp_optimize, 'purge')) {
            $wp_optimize->purge();
        }
        }

        // Hummingbird
        if (class_exists('Hummingbird\\WP_Hummingbird')) {
        do_action('wphb_clear_page_cache'); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- Third-party Hummingbird hook.
        }

        // Swift Performance
        if (class_exists('Swift_Performance_Cache')) {
        Swift_Performance_Cache::clear_all_cache();
        }

        // Breeze (Cloudways)
        if (class_exists('Breeze_PurgeCache')) {
        Breeze_PurgeCache::breeze_cache_flush();
        }

        // Nginx Helper
        if (class_exists('Nginx_Helper') && function_exists('rt_nginx_helper_purge_all')) {
        rt_nginx_helper_purge_all();
        }

        // Powered Cache
        if (function_exists('powered_cache_flush')) {
        powered_cache_flush();
        }

        // Pantheon Advanced Page Cache
        if (class_exists('Pantheon_Advanced_Page_Cache')) {
        if (function_exists('pantheon_wp_clear_edge_all')) {
            pantheon_wp_clear_edge_all();
        }
        }

        // Kinsta Cache
        if (class_exists('Kinsta\\Cache')) {
        global $kinsta_cache;
        if (isset($kinsta_cache) && method_exists($kinsta_cache, 'kinsta_cache_purge')) {
            $kinsta_cache->kinsta_cache_purge->purge_complete_caches();
        }
        }

        // WP Engine
        if (class_exists('WpeCommon')) {
        if (method_exists('WpeCommon', 'purge_memcached')) {
            WpeCommon::purge_memcached();
        }
        if (method_exists('WpeCommon', 'clear_maxcdn_cache')) {
            WpeCommon::clear_maxcdn_cache();
        }
        if (method_exists('WpeCommon', 'purge_varnish_cache')) {
            WpeCommon::purge_varnish_cache();
        }
        }

        // Cloudflare
        if (class_exists('CF\\WordPress\\Hooks')) {
            do_action('cloudflare_purge_everything'); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- Third-party Cloudflare hook.
        }

        // Clear opcache if available
        if (function_exists('opcache_reset')) {
            opcache_reset();
        }
    }

    /**
     * Settings section callback
     */
    public function settings_section_callback() {
        echo '<p>' . esc_html__('Configure your basic content protection settings below.', 'disable-right-click-content-copy-protection') . '</p>';
    }

    /**
     * Keyboard section callback
     */
    public function keyboard_section_callback() {
        echo '<p>' . esc_html__('Control specific keyboard shortcuts independently. These settings work in addition to the main copy content protection.', 'disable-right-click-content-copy-protection') . '</p>';
    }


    /**
     * Plugin enabled callback
     */
    public function plugin_enabled_callback() {
        $options = get_option('drccp_settings');
        $checked = isset($options['plugin_enabled']) && $options['plugin_enabled'] === '1' ? 'checked' : '';
        ?>
        <label class="disable-right-click-content-copy-protection-switch">
            <input type="checkbox" name="drccp_settings[plugin_enabled]" value="1" <?php echo esc_attr($checked); ?>>
            <span class="disable-right-click-content-copy-protection-slider"></span>
        </label>
        <p class="description"><?php esc_html_e('Enable or disable the entire plugin functionality.', 'disable-right-click-content-copy-protection'); ?></p>
        <?php
    }

    /**
     * Disable right click callback
     */
    public function disable_right_click_callback() {
        $options = get_option('drccp_settings');
        $checked = isset($options['disable_right_click']) && $options['disable_right_click'] === '1' ? 'checked' : '';
        ?>
        <label class="disable-right-click-content-copy-protection-switch">
            <input type="checkbox" name="drccp_settings[disable_right_click]" value="1" <?php echo esc_attr($checked); ?>>
            <span class="disable-right-click-content-copy-protection-slider"></span>
        </label>
        <p class="description"><?php esc_html_e('Disable right-click context menu on your website.', 'disable-right-click-content-copy-protection'); ?></p>
        <?php
    }

    /**
     * Disable copy content callback
     */
    public function disable_copy_content_callback() {
        $options = get_option('drccp_settings');
        $checked = isset($options['disable_copy_content']) && $options['disable_copy_content'] === '1' ? 'checked' : '';
        ?>
        <label class="disable-right-click-content-copy-protection-switch">
            <input type="checkbox" name="drccp_settings[disable_copy_content]" value="1" <?php echo esc_attr($checked); ?>>
            <span class="disable-right-click-content-copy-protection-slider"></span>
        </label>
        <p class="description"><?php esc_html_e('Prevent users from copying content using text selection and keyboard shortcuts (Ctrl+A, Ctrl+C, Ctrl+X).', 'disable-right-click-content-copy-protection'); ?></p>
        <?php
    }

    /**
     * Disable image drag callback
     */
    public function disable_image_drag_callback() {
        $options = get_option('drccp_settings');
        $checked = isset($options['disable_image_drag']) && $options['disable_image_drag'] === '1' ? 'checked' : '';
        ?>
        <label class="disable-right-click-content-copy-protection-switch">
            <input type="checkbox" name="drccp_settings[disable_image_drag]" value="1" <?php echo esc_attr($checked); ?>>
            <span class="disable-right-click-content-copy-protection-slider"></span>
        </label>
        <p class="description"><?php esc_html_e('Prevent users from dragging images from your website.', 'disable-right-click-content-copy-protection'); ?></p>
        <?php
    }

    /**
     * Disable view source callback
     */
    public function disable_view_source_callback() {
        $options = get_option('drccp_settings');
        $checked = isset($options['disable_view_source']) && $options['disable_view_source'] === '1' ? 'checked' : '';
        ?>
        <div class="disable-right-click-content-copy-protection-keyboard-item">
            <label class="disable-right-click-content-copy-protection-switch">
                <input type="checkbox" name="drccp_settings[disable_view_source]" value="1" <?php echo esc_attr($checked); ?>>
                <span class="disable-right-click-content-copy-protection-slider"></span>
            </label>
            <span class="disable-right-click-content-copy-protection-keyboard-shortcut">Ctrl+U / Cmd+U</span>
            <p class="description"><?php esc_html_e('Prevent users from viewing page source.', 'disable-right-click-content-copy-protection'); ?></p>
        </div>
        <?php
    }

    /**
     * Disable save page callback
     */
    public function disable_save_page_callback() {
        $options = get_option('drccp_settings');
        $checked = isset($options['disable_save_page']) && $options['disable_save_page'] === '1' ? 'checked' : '';
        ?>
        <div class="disable-right-click-content-copy-protection-keyboard-item">
            <label class="disable-right-click-content-copy-protection-switch">
                <input type="checkbox" name="drccp_settings[disable_save_page]" value="1" <?php echo esc_attr($checked); ?>>
                <span class="disable-right-click-content-copy-protection-slider"></span>
            </label>
            <span class="disable-right-click-content-copy-protection-keyboard-shortcut">Ctrl+S / Cmd+S</span>
            <p class="description"><?php esc_html_e('Prevent users from saving the webpage.', 'disable-right-click-content-copy-protection'); ?></p>
        </div>
        <?php
    }

    /**
     * Disable F12 callback
     */
    public function disable_f12_callback() {
        $options = get_option('drccp_settings');
        $checked = isset($options['disable_f12']) && $options['disable_f12'] === '1' ? 'checked' : '';
        ?>
        <div class="disable-right-click-content-copy-protection-keyboard-item">
            <label class="disable-right-click-content-copy-protection-switch">
                <input type="checkbox" name="drccp_settings[disable_f12]" value="1" <?php echo esc_attr($checked); ?>>
                <span class="disable-right-click-content-copy-protection-slider"></span>
            </label>
            <span class="disable-right-click-content-copy-protection-keyboard-shortcut">F12</span>
            <p class="description"><?php esc_html_e('Prevent users from opening developer tools using F12 key.', 'disable-right-click-content-copy-protection'); ?></p>
        </div>
        <?php
    }

    /**
     * Disable inspect element callback
     */
    public function disable_inspect_element_callback() {
        $options = get_option('drccp_settings');
        $checked = isset($options['disable_inspect_element']) && $options['disable_inspect_element'] === '1' ? 'checked' : '';
        ?>
        <div class="disable-right-click-content-copy-protection-keyboard-item">
            <label class="disable-right-click-content-copy-protection-switch">
                <input type="checkbox" name="drccp_settings[disable_inspect_element]" value="1" <?php echo esc_attr($checked); ?>>
                <span class="disable-right-click-content-copy-protection-slider"></span>
            </label>
            <span class="disable-right-click-content-copy-protection-keyboard-shortcut">Ctrl+Shift+I, Ctrl+I / Cmd+Shift+I, Cmd+I</span>
            <p class="description"><?php esc_html_e('Prevent users from opening inspect element tool.', 'disable-right-click-content-copy-protection'); ?></p>
        </div>
        <?php
    }

    /**
     * Disable console callback
     */
    public function disable_console_callback() {
        $options = get_option('drccp_settings');
        $checked = isset($options['disable_console']) && $options['disable_console'] === '1' ? 'checked' : '';
        ?>
        <div class="disable-right-click-content-copy-protection-keyboard-item">
            <label class="disable-right-click-content-copy-protection-switch">
                <input type="checkbox" name="drccp_settings[disable_console]" value="1" <?php echo esc_attr($checked); ?>>
                <span class="disable-right-click-content-copy-protection-slider"></span>
            </label>
            <span class="disable-right-click-content-copy-protection-keyboard-shortcut">Ctrl+Shift+J, Ctrl+J / Cmd+Shift+J, Cmd+J</span>
            <p class="description"><?php esc_html_e('Prevent users from opening browser console.', 'disable-right-click-content-copy-protection'); ?></p>
        </div>
        <?php
    }

    /**
     * Disable inspect mode callback
     */
    public function disable_inspect_mode_callback() {
        $options = get_option('drccp_settings');
        $checked = isset($options['disable_inspect_mode']) && $options['disable_inspect_mode'] === '1' ? 'checked' : '';
        ?>
        <div class="disable-right-click-content-copy-protection-keyboard-item">
            <label class="disable-right-click-content-copy-protection-switch">
                <input type="checkbox" name="drccp_settings[disable_inspect_mode]" value="1" <?php echo esc_attr($checked); ?>>
                <span class="disable-right-click-content-copy-protection-slider"></span>
            </label>
            <span class="disable-right-click-content-copy-protection-keyboard-shortcut">Ctrl+Shift+C / Cmd+Shift+C</span>
            <p class="description"><?php esc_html_e('Prevent users from using inspect element shortcuts.', 'disable-right-click-content-copy-protection'); ?></p>
        </div>
        <?php
    }

    /**
     * Disable paste callback
     */
    public function disable_paste_callback() {
        $options = get_option('drccp_settings');
        $checked = isset($options['disable_paste']) && $options['disable_paste'] === '1' ? 'checked' : '';
        ?>
        <div class="disable-right-click-content-copy-protection-keyboard-item">
            <label class="disable-right-click-content-copy-protection-switch">
                <input type="checkbox" name="drccp_settings[disable_paste]" value="1" <?php echo esc_attr($checked); ?>>
                <span class="disable-right-click-content-copy-protection-slider"></span>
            </label>
           <span class="disable-right-click-content-copy-protection-keyboard-shortcut">Ctrl+V / Cmd+V</span>
            <p class="description"><?php esc_html_e('Prevent users from pasting content to fields everywhere on the page.', 'disable-right-click-content-copy-protection'); ?></p>
        </div>
        <?php
    }

    /**
     * Disable print callback
     */
    public function disable_print_callback() {
        $options = get_option('drccp_settings');
        $checked = isset($options['disable_print']) && $options['disable_print'] === '1' ? 'checked' : '';
        ?>
        <div class="disable-right-click-content-copy-protection-keyboard-item">
            <label class="disable-right-click-content-copy-protection-switch">
                <input type="checkbox" name="drccp_settings[disable_print]" value="1" <?php echo esc_attr($checked); ?>>
                <span class="disable-right-click-content-copy-protection-slider"></span>
            </label>
           <span class="disable-right-click-content-copy-protection-keyboard-shortcut">Ctrl+P / Cmd+P</span>
            <p class="description"><?php esc_html_e('Prevent users from printing the page via keyboard shortcut or the browser\'s print menu, and show a warning when the Print Screen key is pressed (note: Print Screen itself cannot be blocked, as screen capture happens at the operating system level).', 'disable-right-click-content-copy-protection'); ?></p>
        </div>
        <?php
    }

    /**
     * Content types callback
     */
    public function content_types_callback() {
        $options = get_option('drccp_settings');
        $selected_types = isset($options['content_types']) ? $options['content_types'] : array();

        $whole_site_checked = in_array( 'whole_site', $selected_types, true ) ? 'checked' : '';
        ?>
        <label class="disable-right-click-content-copy-protection-checkbox-label">
            <input type="checkbox" name="drccp_settings[content_types][]" value="whole_site" id="drccp_whole_site" <?php echo esc_attr( $whole_site_checked ); ?>>
            <strong><?php esc_html_e( 'Whole Site', 'disable-right-click-content-copy-protection' ); ?></strong>
        </label><br><br>

        <div id="drccp_content_types_list" <?php echo $whole_site_checked ? 'style="opacity:0.5;pointer-events:none;"' : ''; ?>>
        <?php
        $post_types = get_post_types( array( 'public' => true ), 'objects' );

        foreach ( $post_types as $post_type ) {
            $checked = in_array( $post_type->name, $selected_types, true ) ? 'checked' : '';
            ?>
            <label class="disable-right-click-content-copy-protection-checkbox-label">
                <input type="checkbox" name="drccp_settings[content_types][]" value="<?php echo esc_attr( $post_type->name ); ?>" <?php echo esc_attr( $checked ); ?> <?php disabled( $whole_site_checked, 'checked' ); ?>>
                <?php echo esc_html( $post_type->label ); ?>
            </label><br>
            <?php
        }
        ?>
        </div>
        <p class="description" id="drccp_content_types_note"><?php echo $whole_site_checked ? esc_html__( 'Whole Site is selected &mdash; specific content type selections are disabled.', 'disable-right-click-content-copy-protection' ) : esc_html__( 'Select "Whole Site" to protect all pages, or choose specific content types below.', 'disable-right-click-content-copy-protection' ); ?></p>
        <?php
    }

    /**
     * Admin page
     */
    public function admin_page() {
        $valid_tabs = array( 'protection', 'notification', 'exemptions', 'watermark', 'custom-menu' );
        $active_tab = 'protection';
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- GET parameter for tab switching, no nonce needed
        if ( isset( $_GET['tab'] ) ) {
            $tab = sanitize_text_field( wp_unslash( $_GET['tab'] ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
            if ( in_array( $tab, $valid_tabs, true ) ) {
                $active_tab = $tab;
            }
        }
        ?>
        <div class="wrap disable-right-click-content-copy-protection-admin-wrap">
            <h1>
                <?php esc_html_e( 'Disable Right Click & Content Copy Protection', 'disable-right-click-content-copy-protection' ); ?>
                <sup style="font-size: 12px; color: #999; font-weight: normal; margin-left: 5px;">v<?php echo esc_html( DRCCP_VERSION ); ?></sup>
            </h1>

            <nav class="nav-tab-wrapper disable-right-click-content-copy-protection-nav-tabs">
                <a href="?page=drccp-settings&tab=protection" class="nav-tab <?php echo esc_attr( $active_tab === 'protection' ? 'nav-tab-active' : '' ); ?>">
                    <?php esc_html_e( 'Protection Settings', 'disable-right-click-content-copy-protection' ); ?>
                </a>
                <a href="?page=drccp-settings&tab=notification" class="nav-tab <?php echo esc_attr( $active_tab === 'notification' ? 'nav-tab-active' : '' ); ?>">
                    <?php esc_html_e( 'Notification Settings', 'disable-right-click-content-copy-protection' ); ?>
                </a>
                <a href="?page=drccp-settings&tab=exemptions" class="nav-tab <?php echo esc_attr( $active_tab === 'exemptions' ? 'nav-tab-active' : '' ); ?>">
                    <?php esc_html_e( 'User Exemptions', 'disable-right-click-content-copy-protection' ); ?>
                </a>
                <a href="?page=drccp-settings&tab=watermark" class="nav-tab <?php echo esc_attr( $active_tab === 'watermark' ? 'nav-tab-active' : '' ); ?>">
                    <?php esc_html_e( 'Copy Watermark', 'disable-right-click-content-copy-protection' ); ?>
                </a>
                <a href="?page=drccp-settings&tab=custom-menu" class="nav-tab <?php echo esc_attr( $active_tab === 'custom-menu' ? 'nav-tab-active' : '' ); ?>">
                    <?php esc_html_e( 'Custom Right-Click Menu', 'disable-right-click-content-copy-protection' ); ?>
                </a>
            </nav>

            <div class="disable-right-click-content-copy-protection-admin-content">

                <?php if ( $active_tab === 'protection' ) : ?>
                    <form method="post" action="options.php" class="disable-right-click-content-copy-protection-form">
                        <input type="hidden" name="drccp_settings[_tab]" value="protection">
                        <?php
                        settings_fields( 'drccp_settings_group' );
                        do_settings_sections( 'drccp-settings' );
                        submit_button( esc_html__( 'Save Settings', 'disable-right-click-content-copy-protection' ) );
                        ?>
                    </form>
                    <div class="disable-right-click-content-copy-protection-info-box">
                        <h3><?php esc_html_e( 'Plugin Information', 'disable-right-click-content-copy-protection' ); ?></h3>
                        <p><?php esc_html_e( 'This plugin provides comprehensive content protection for your WordPress website by disabling right-click context menu, preventing content copying, and blocking image dragging.', 'disable-right-click-content-copy-protection' ); ?></p>
                        <ul>
                            <li><?php esc_html_e( '✓ Disable right-click context menu', 'disable-right-click-content-copy-protection' ); ?></li>
                            <li><?php esc_html_e( '✓ Prevent content copying with keyboard shortcuts', 'disable-right-click-content-copy-protection' ); ?></li>
                            <li><?php esc_html_e( '✓ Block image dragging and saving', 'disable-right-click-content-copy-protection' ); ?></li>
                            <li><?php esc_html_e( '✓ Content type specific protection', 'disable-right-click-content-copy-protection' ); ?></li>
                            <li><?php esc_html_e( '✓ Easy enable/disable toggle', 'disable-right-click-content-copy-protection' ); ?></li>
                            <li><?php esc_html_e( '✓ Individual keyboard shortcut control', 'disable-right-click-content-copy-protection' ); ?></li>
                        </ul>
                    </div>

                <?php elseif ( $active_tab === 'notification' ) : ?>
                    <form method="post" action="options.php" class="disable-right-click-content-copy-protection-form">
                        <input type="hidden" name="drccp_settings[_tab]" value="notification">
                        <?php
                        settings_fields( 'drccp_settings_group' );
                        do_settings_sections( 'drccp-settings-notification' );
                        submit_button( esc_html__( 'Save Settings', 'disable-right-click-content-copy-protection' ) );
                        ?>
                    </form>
                    <?php $this->tab_notification->render_sidebar(); ?>

                <?php elseif ( $active_tab === 'exemptions' ) : ?>
                    <form method="post" action="options.php" class="disable-right-click-content-copy-protection-form">
                        <input type="hidden" name="drccp_settings[_tab]" value="exemptions">
                        <?php
                        settings_fields( 'drccp_settings_group' );
                        do_settings_sections( 'drccp-settings-exemptions' );
                        submit_button( esc_html__( 'Save Settings', 'disable-right-click-content-copy-protection' ) );
                        ?>
                    </form>
                    <?php $this->tab_exemptions->render_sidebar(); ?>

                <?php elseif ( $active_tab === 'watermark' ) : ?>
                    <form method="post" action="options.php" class="disable-right-click-content-copy-protection-form">
                        <input type="hidden" name="drccp_settings[_tab]" value="watermark">
                        <?php
                        settings_fields( 'drccp_settings_group' );
                        do_settings_sections( 'drccp-settings-watermark' );
                        submit_button( esc_html__( 'Save Settings', 'disable-right-click-content-copy-protection' ) );
                        ?>
                    </form>
                    <?php $this->tab_watermark->render_sidebar(); ?>

                <?php elseif ( $active_tab === 'custom-menu' ) : ?>
                    <?php
                    if ( $this->custom_menu ) {
                        $this->custom_menu->drccp_display_settings_page();
                    }
                    ?>

                <?php endif; ?>

            </div>
        </div>
        <?php
    }

    /**
     * Plugin action links
     */
    public function plugin_action_links($links) {
        $settings_link = '<a href="' . esc_url(admin_url('options-general.php?page=drccp-settings')) . '">' . esc_html__('Settings', 'disable-right-click-content-copy-protection') . '</a>';
        array_unshift($links, $settings_link);
        return $links;
    }

    /**
     * Admin notices
     */
    public function admin_notices() {
        $options = get_option('drccp_settings');
        
        if (isset($options['show_admin_notice']) && $options['show_admin_notice'] === '1' && !get_option('drccp_admin_notice_dismissed')) {
            ?>
            <div class="notice notice-success is-dismissible disable-right-click-content-copy-protection-admin-notice" data-dismiss-nonce="<?php echo esc_attr(wp_create_nonce('drccp_dismiss_notice_nonce')); ?>">
                <p>
                    <?php esc_html_e('Disable Right Click & Content Copy Protection is now active!', 'disable-right-click-content-copy-protection'); ?>
                    <a href="<?php echo esc_url(admin_url('options-general.php?page=drccp-settings')); ?>" class="button button-secondary" style="margin-left: 10px;">
                        <?php esc_html_e('Configure Settings', 'disable-right-click-content-copy-protection'); ?>
                    </a>
                </p>
            </div>
            <?php
        }
    }

    /**
     * Fired on admin_init after WordPress redirects back from options.php.
     * Detects a successful settings save via the settings-updated query param,
     * flushes all caches, and queues the admin notice.
     */
    public function handle_settings_saved() {
        // phpcs:disable WordPress.Security.NonceVerification.Recommended
        if (
            empty($_GET['settings-updated']) ||
            empty($_GET['page']) ||
            sanitize_key(wp_unslash($_GET['page'])) !== 'drccp-settings'
        ) {
            return;
        }
        // phpcs:enable WordPress.Security.NonceVerification.Recommended

        $this->drccp_flush_cache();

        add_action('admin_notices', array($this, 'settings_saved_notice'));
    }

    /**
     * Settings saved notice
     */
    public function settings_saved_notice() {
        ?>
        <div class="notice notice-success is-dismissible">
            <p><?php esc_html_e('Settings saved & cache cleared successfully!', 'disable-right-click-content-copy-protection'); ?></p>
        </div>
        <?php
    }

    /**
     * Enqueue admin scripts
     */
    public function enqueue_admin_scripts($hook) {
        if ($hook !== 'settings_page_drccp-settings') {
            return;
        }

        wp_enqueue_style(
            'drccp-admin',
            DRCCP_PLUGIN_URL . 'assets/css/admin.css',
            array(),
            DRCCP_VERSION
        );

        wp_enqueue_script(
            'drccp-admin',
            DRCCP_PLUGIN_URL . 'assets/js/admin.js',
            array('jquery'),
            DRCCP_VERSION,
            true
        );

        // Localize script for AJAX and other data
        wp_localize_script('drccp-admin', 'drccpAdmin', array(
            'ajaxurl' => admin_url('admin-ajax.php'),
            'dismissNoticeAction' => 'drccp_dismiss_notice'
        ));

        // Enqueue custom menu admin script if on the right page
        $current_tab = '';
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- GET parameter for tab switching, no nonce needed
        if (isset($_GET['tab'])) {
            $tab = sanitize_text_field(wp_unslash($_GET['tab'])); // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- GET parameter for tab switching, no nonce needed
            if (in_array($tab, array('protection', 'custom-menu'), true)) {
                $current_tab = $tab;
            }
        }
        
        if ($current_tab === 'custom-menu') {
            wp_enqueue_script(
                'drccp-custom-menu-admin',
                DRCCP_PLUGIN_URL . 'assets/js/custom-menu-admin.js',
                array('jquery'),
                DRCCP_VERSION,
                true
            );
        }
    }

    /**
     * Enqueue frontend scripts
     */
    public function enqueue_frontend_scripts() {
        $options = get_option('drccp_settings');

        // Check if plugin is enabled
        if (!isset($options['plugin_enabled']) || $options['plugin_enabled'] !== '1') {
            return;
        }

        // Skip protection for exempt users
        if ($this->drccp_is_user_exempt($options)) {
            return;
        }

        // Skip protection for whitelisted IPs
        if ($this->drccp_is_ip_whitelisted($options)) {
            return;
        }

        // Check if current post type should be protected
        if (!$this->drccp_should_protect_current_page($options)) {
            return;
        }

        // Check if custom menu is enabled
        $has_custom_menu = $this->drccp_has_custom_menu_enabled();

        wp_enqueue_script(
            'drccp-frontend',
            DRCCP_PLUGIN_URL . 'assets/js/frontend.js',
            array('jquery'),
            DRCCP_VERSION,
            true
        );

        wp_localize_script('drccp-frontend', 'drccpSettings', array(
            'disableRightClick' => isset($options['disable_right_click']) && $options['disable_right_click'] === '1',
            'disableCopyContent' => isset($options['disable_copy_content']) && $options['disable_copy_content'] === '1',
            'disableImageDrag' => isset($options['disable_image_drag']) && $options['disable_image_drag'] === '1',
            'showNotification'   => isset($options['show_notification']) && $options['show_notification'] === '1',
            'notificationStyle'  => isset($options['notification_style']) ? $options['notification_style'] : 'toast',
            'notificationText' => isset($options['notification_text']) ? $options['notification_text'] : 'Content is protected! Right-click and copying are disabled.',
            'notificationTextColor' => isset($options['notification_text_color']) ? $options['notification_text_color'] : '#ffffff',
            'notificationBgColor' => isset($options['notification_bg_color']) ? $options['notification_bg_color'] : '#dc3545',
            'hasCustomMenu' => $has_custom_menu,
            // Keyboard shortcuts options
            'disableViewSource' => isset($options['disable_view_source']) && $options['disable_view_source'] === '1',
            'disableSavePage' => isset($options['disable_save_page']) && $options['disable_save_page'] === '1',
            'disableF12' => isset($options['disable_f12']) && $options['disable_f12'] === '1',
            'disableInspectElement' => isset($options['disable_inspect_element']) && $options['disable_inspect_element'] === '1',
            'disableConsole' => isset($options['disable_console']) && $options['disable_console'] === '1',
            'disableInspectMode' => isset($options['disable_inspect_mode']) && $options['disable_inspect_mode'] === '1',
            'disablePaste' => isset($options['disable_paste']) && $options['disable_paste'] === '1',
            'disablePrint' => isset($options['disable_print']) && $options['disable_print'] === '1',
            // Copy watermark
            'enableCopyWatermark' => isset($options['enable_copy_watermark']) && $options['enable_copy_watermark'] === '1',
            'copyWatermarkText'   => $this->drccp_resolve_watermark_text(
                isset($options['copy_watermark_text']) ? $options['copy_watermark_text'] : "\n\nSource: {site_name} ({site_url})"
            )
        ));

        wp_enqueue_style(
            'drccp-frontend',
            DRCCP_PLUGIN_URL . 'assets/css/frontend.css',
            array(),
            DRCCP_VERSION
        );
    }

    /**
     * Replace {site_name} and {site_url} placeholders in watermark text.
     */
    private function drccp_resolve_watermark_text($text) {
        $text = str_replace('{site_name}', get_bloginfo('name'), $text);
        $text = str_replace('{site_url}', home_url(), $text);
        return $text;
    }

    /**
     * Check if the current visitor's IP is in the whitelist.
     */
    private function drccp_is_ip_whitelisted($options) {
        if (empty($options['ip_whitelist'])) {
            return false;
        }

        $visitor_ip     = isset($_SERVER['REMOTE_ADDR']) ? sanitize_text_field(wp_unslash($_SERVER['REMOTE_ADDR'])) : '';
        if (!$visitor_ip) {
            return false;
        }

        $whitelisted = array_filter(array_map('trim', explode("\n", $options['ip_whitelist'])));
        return in_array($visitor_ip, $whitelisted, true);
    }

    /**
     * Check if the current user is exempt from protection.
     *
     * Returns true when:
     *  - "Exempt All Logged-In Users" is on and the user is logged in, OR
     *  - The user has at least one role listed in the exempt_roles setting.
     */
    private function drccp_is_user_exempt($options) {
        if (!is_user_logged_in()) {
            return false;
        }

        // Exempt every logged-in user
        if (!empty($options['exempt_logged_in']) && $options['exempt_logged_in'] === '1') {
            return true;
        }

        // Exempt by role
        if (!empty($options['exempt_roles']) && is_array($options['exempt_roles'])) {
            $user = wp_get_current_user();
            foreach ($options['exempt_roles'] as $role) {
                if (in_array($role, (array) $user->roles, true)) {
                    return true;
                }
            }
        }

        return false;
    }

    /**
     * Check if current page should be protected.
     *
     * Per-page/post override (stored in post meta) takes priority over
     * the global content-type setting:
     *   'enabled'  → always protect this item
     *   'disabled' → never protect this item
     *   (absent)   → fall back to global content-type setting
     */
    private function drccp_should_protect_current_page($options) {
        $post_id = get_the_ID();

        // Check per-post override first
        if ($post_id) {
            $override = get_post_meta($post_id, DRCCP_Meta_Box::META_KEY, true);
            if ($override === 'enabled') {
                return true;
            }
            if ($override === 'disabled') {
                return false;
            }
        }

        // Fall back to global content-type setting
        if (!isset($options['content_types']) || empty($options['content_types'])) {
            return false;
        }

        // Whole site protection — apply everywhere
        if ( in_array( 'whole_site', $options['content_types'], true ) ) {
            return true;
        }

        $current_post_type = get_post_type();

        if ( ! $current_post_type ) {
            return false;
        }

        return in_array( $current_post_type, $options['content_types'], true );
    }

    /**
     * Check if custom menu is enabled
     */
    private function drccp_has_custom_menu_enabled() {
        $custom_menu_options = get_option('drccp_custom_menu_settings');
        return isset($custom_menu_options['enable_custom_menu']) && $custom_menu_options['enable_custom_menu'] === '1';
    }
}

// AJAX handler for dismissing admin notice
add_action('wp_ajax_drccp_dismiss_notice', 'drccp_dismiss_notice_handler');

function drccp_dismiss_notice_handler() {
    if ( ! isset( $_POST['nonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['nonce'] ) ), 'drccp_dismiss_notice_nonce' ) ) {
        wp_send_json_error( 'Security check failed.' );
        wp_die();
    }

    if ( ! current_user_can( 'manage_options' ) ) {
        wp_send_json_error( 'Insufficient permissions.' );
        wp_die();
    }

    update_option( 'drccp_admin_notice_dismissed', '1' );
    
    // Remove the show_admin_notice flag
    $options = get_option('drccp_settings');
    if ($options && is_array($options)) {
        $options['show_admin_notice'] = '0';
        update_option('drccp_settings', $options);
    }

    wp_die();
}

// Initialize the plugin
new DRCCP_Main();