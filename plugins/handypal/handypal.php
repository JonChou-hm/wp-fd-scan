<?php
/**
 * Plugin Name: HandyPal Accessibility Widget
 * Plugin URI: https://www.handypal.net/wordpress
 * Description: Help visitors read and navigate your site. Customize visitor tools in WordPress and keep settings in sync with HandyPal.
 * Version: 1.5.3
 * Author: HandyPal
 * Author URI: https://www.handypal.net
 * License: GPL v2 or later
 * License URI: https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain: handypal
 * Requires at least: 5.0
 * Tested up to: 7.1
 * Requires PHP: 7.4
 */

// Prevent direct access
if (!defined('ABSPATH')) {
    exit;
}

// Plugin constants
define('HANDYPAL_VERSION', '1.5.3');
define('HANDYPAL_PLUGIN_FILE', __FILE__);
define('HANDYPAL_PLUGIN_DIR', plugin_dir_path(__FILE__));
define('HANDYPAL_PLUGIN_URL', plugin_dir_url(__FILE__));
define('HANDYPAL_API_URL', 'https://www.handypal.net');
define('HANDYPAL_CDN_URL', 'https://cdn.handypal.net');

/**
 * Main HandyPal class
 */
class HandyPal_Accessibility {

    /**
     * Single instance
     */
    private static $instance = null;

    /**
     * Get instance
     */
    public static function get_instance() {
        if (null === self::$instance) {
            self::$instance = new self();
        }
        return self::$instance;
    }

    /**
     * Constructor
     */
    private function __construct() {
        $this->load_dependencies();
        $this->init_hooks();
    }

    /**
     * Load required files
     */
    private function load_dependencies() {
        require_once HANDYPAL_PLUGIN_DIR . 'includes/class-handypal-api.php';
        require_once HANDYPAL_PLUGIN_DIR . 'includes/class-handypal-widget.php';
        if (is_admin()) {
            require_once HANDYPAL_PLUGIN_DIR . 'includes/class-handypal-admin.php';
        }
    }

    /**
     * Initialize hooks
     */
    private function init_hooks() {
        // Activation/deactivation
        register_activation_hook(__FILE__, array($this, 'activate'));
        register_deactivation_hook(__FILE__, array($this, 'deactivate'));

        // Initialize components
        add_action('init', array($this, 'init'));

        // Admin initialization
        if (is_admin()) {
            add_action('admin_init', array('HandyPal_Admin', 'init'));
            add_action('admin_menu', array('HandyPal_Admin', 'add_menu'));
            add_action('admin_enqueue_scripts', array('HandyPal_Admin', 'enqueue_scripts'));
            add_action('admin_notices', array($this, 'admin_notices'));
        }

        // Frontend widget injection
        add_action('wp_enqueue_scripts', array('HandyPal_Widget', 'inject_widget'));

        // AJAX handlers
        add_action('wp_ajax_handypal_validate_token', array('HandyPal_Admin', 'ajax_validate_token'));
        add_action('wp_ajax_handypal_widget_settings', array('HandyPal_Admin', 'ajax_widget_settings'));

    }

    /**
     * Plugin initialization
     */
    public function init() {
        // Translations are loaded automatically by WordPress for plugins hosted on WordPress.org.
    }

    /**
     * Plugin activation
     */
    public function activate() {
        // Check PHP version
        if (version_compare(PHP_VERSION, '7.4', '<')) {
            deactivate_plugins(plugin_basename(__FILE__));
            wp_die(
                esc_html__('HandyPal Accessibility requires PHP 7.4 or higher.', 'handypal'),
                'Plugin Activation Error',
                array('back_link' => true)
            );
        }

        // Set default options
        $defaults = array(
            'enabled' => true,
            'position' => 'bottom-right',
            'token' => '',
            'api_key' => '',
            'website_id' => '',
            'website_name' => '',
            'last_validation' => 0,
            'validation_status' => '',
            'subscription_status' => '',
            'auto_update' => true,
        );

        // Only set if not already set
        if (!get_option('handypal_settings')) {
            add_option('handypal_settings', $defaults);
        }

        // Schedule cache cleanup
        if (!wp_next_scheduled('handypal_cleanup_cache')) {
            wp_schedule_event(time(), 'daily', 'handypal_cleanup_cache');
        }

        // Check for conflicting plugins
        $this->check_conflicts();
    }

    /**
     * Plugin deactivation
     */
    public function deactivate() {
        // Clear scheduled events
        wp_clear_scheduled_hook('handypal_cleanup_cache');

        // Clear transient cache
        delete_transient('handypal_validation_cache');
    }

    /**
     * Check for conflicting accessibility plugins
     */
    private function check_conflicts() {
        $conflicts = array();

        $conflicting_plugins = array(
            'userway-accessibility-widget/userway.php' => 'UserWay',
            'accessibe/accessibe.php' => 'accessiBe',
            'accessibility/accessibility.php' => 'One Click Accessibility',
            'wp-accessibility/wp-accessibility.php' => 'WP Accessibility',
            'accessible-poetry/accessible-poetry.php' => 'Accessible Poetry',
        );

        include_once ABSPATH . 'wp-admin/includes/plugin.php';

        foreach ($conflicting_plugins as $plugin => $name) {
            if (is_plugin_active($plugin)) {
                $conflicts[] = $name;
            }
        }

        if (!empty($conflicts)) {
            update_option('handypal_conflicts', $conflicts);
        } else {
            delete_option('handypal_conflicts');
        }
    }

    /**
     * Display admin notices
     */
    public function admin_notices() {
        // Conflict warning
        $conflicts = get_option('handypal_conflicts', array());
        if (!empty($conflicts)) {
            $plugins = implode(', ', $conflicts);
            echo '<div class="notice notice-warning is-dismissible">';
            echo '<p><strong>' . esc_html__('HandyPal Accessibility:', 'handypal') . '</strong> ';
            echo sprintf(
                /* translators: %s: List of conflicting plugin names */
                esc_html__('Another accessibility plugin (%s) is active. Running multiple accessibility widgets may cause conflicts.', 'handypal'),
                esc_html($plugins)
            );
            echo '</p></div>';
        }

        // Setup notice (if no token configured)
        $settings = get_option('handypal_settings', array());
        if (empty($settings['token']) && empty($settings['api_key'])) {
            $screen = get_current_screen();
            if ($screen && $screen->id !== 'settings_page_handypal') {
                echo '<div class="notice notice-info is-dismissible">';
                echo '<p><strong>' . esc_html__('HandyPal Accessibility:', 'handypal') . '</strong> ';
                echo esc_html__('Complete your setup by entering your account token.', 'handypal') . ' ';
                echo '<a href="' . esc_url(admin_url('options-general.php?page=handypal')) . '">';
                echo esc_html__('Configure now', 'handypal');
                echo '</a></p></div>';
            }
        }

        // Subscription warning
        if (!empty($settings['subscription_status']) && !in_array($settings['subscription_status'], array('ACTIVE', 'TRIALING'), true)) {
            echo '<div class="notice notice-error">';
            echo '<p><strong>' . esc_html__('HandyPal Accessibility:', 'handypal') . '</strong> ';

            switch ($settings['subscription_status']) {
                case 'CANCELED':
                    echo esc_html__('Your subscription has been canceled. The widget will not appear until you resubscribe.', 'handypal');
                    break;
                case 'PAST_DUE':
                    echo esc_html__('Your payment is past due. Please update your payment method.', 'handypal');
                    break;
                default:
                    echo esc_html__('Your subscription is inactive. Please check your HandyPal account.', 'handypal');
            }

            echo ' <a href="https://www.handypal.net/dashboard/settings/billing" target="_blank">';
            echo esc_html__('Manage subscription', 'handypal');
            echo '</a></p></div>';
        }
    }
}

// Initialize the plugin
function handypal_accessibility() {
    return HandyPal_Accessibility::get_instance();
}

// Start the plugin
handypal_accessibility();
