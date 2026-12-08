<?php
/**
 * Plugin Name: DFUX White Label Lite
 * Plugin URI: https://wordpress.org/plugins/dfux-white-label-lite/
 * Description: Custom login and registration forms, role-based dashboards, and admin menu visibility control for WordPress sites.
 * Version: 1.2.3
 * Author: Petafusion
 * Author URI: https://petafusion.com/
 * Requires at least: 6.0
 * Requires PHP: 7.4
 * License: GPLv2 or later
 * License URI: https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain: dfux-white-label-lite
 */

if (!defined('ABSPATH')) exit;

final class DFUXWHLA_Suite {
    const VERSION = '1.2.3';
    const SLUG = 'dfuxwhla-suite';

    const OPT_SETTINGS = 'dfuxwhla_settings';
    const OPT_ADMIN_MENU_RULES = 'dfuxwhla_admin_menu_rules';

    // Audit / diagnostics
    const TABLE_AUTH_LOGS = 'dfuxwhla_auth_logs';

    private static $instance = null;

    public static function instance() {
        if (self::$instance === null) self::$instance = new self();
        return self::$instance;
    }

    private function __construct() {
        $this->define_constants();
        $this->includes();
        $this->hooks();
    }

    private function define_constants() {
        define('DFUXWHLA_PATH', plugin_dir_path(__FILE__));
        define('DFUXWHLA_URL', plugin_dir_url(__FILE__));
    }

    private function includes() {
        // Core files (always loaded)
        require_once DFUXWHLA_PATH . 'includes/helpers.php';
        require_once DFUXWHLA_PATH . 'includes/logging.php';
        require_once DFUXWHLA_PATH . 'includes/db.php';
        
        // Core modules (always loaded)
        require_once DFUXWHLA_PATH . 'includes/auth.php';
        require_once DFUXWHLA_PATH . 'includes/dashboard.php';
        require_once DFUXWHLA_PATH . 'includes/admin-menu.php';
        require_once DFUXWHLA_PATH . 'includes/admin.php';
        
        // Pro extensions (Menu Enhancement, Bricks Integration) are available in Pro version only
    }

    private function hooks() {
        register_activation_hook(__FILE__, ['DFUXWHLA_DB', 'activate']);
        
        // Extension deactivation hooks (if any extensions need cleanup)
        register_deactivation_hook(__FILE__, function() {
            // Extension cleanup if needed
        });

        add_action('plugins_loaded', function() {
            // Database setup
            DFUXWHLA_DB::maybe_upgrade();
            
            // Initialize core modules (always loaded)
            DFUXWHLA_Auth::init();
            DFUXWHLA_Dashboard::init();
            DFUXWHLA_Admin_Menu::init();
            DFUXWHLA_Admin::init();
            
            // Pro extension modules (Menu Enhancement, Bricks Integration) are available in Pro version only
        }, 5); // Priority 5 to load before other plugins
    }
}

// Initialize plugin
DFUXWHLA_Suite::instance();
