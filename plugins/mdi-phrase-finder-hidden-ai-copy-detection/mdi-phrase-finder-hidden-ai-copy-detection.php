<?php
/**
 * Plugin Name:         MDI Phrase Finder & Hidden AI Copy Detection
 * Description:         Scan your WordPress content for any phrase — hidden AI/ChatGPT/Claude copy-paste artifacts, common misspellings, brand-name variations, or any exact text you need to find and clean. Covers all post types and Elementor data, with grouped reports and scheduled scans.
 * Version:             1.0.4
 * Author:              Medium Interactive
 * Author URI:          https://mediuminteractive.com
 * Text Domain:         mdi-phrase-finder-hidden-ai-copy-detection
 * License:             GPLv2 or later
 * License URI:         https://www.gnu.org/licenses/gpl-2.0.html
 * Requires at least:   5.5
 * Requires PHP:        7.0
 */

if ( ! defined( 'ABSPATH' ) ) exit;

define( 'FPFHACD_VERSION',     '1.0.4' );
define( 'FPFHACD_PLUGIN_NAME', 'MDI Phrase Finder & Hidden AI Copy Detection' );
define( 'FPFHACD_MENU_NAME',   'Phrase Finder' );
define( 'FPFHACD_PLUGIN_DIR',  plugin_dir_path( __FILE__ ) );
define( 'FPFHACD_PLUGIN_URL',  plugin_dir_url( __FILE__ ) );
define( 'FPFHACD_TABLE',       'fpfhacd_scan_results' );

require_once FPFHACD_PLUGIN_DIR . 'includes/class-cps-tabs.php';
require_once FPFHACD_PLUGIN_DIR . 'includes/class-cps-support.php';
require_once FPFHACD_PLUGIN_DIR . 'includes/class-cps-help.php';
require_once FPFHACD_PLUGIN_DIR . 'includes/class-cps-cron.php';
require_once FPFHACD_PLUGIN_DIR . 'includes/class-cps-ajax.php';
require_once FPFHACD_PLUGIN_DIR . 'includes/class-cps-settings.php';
require_once FPFHACD_PLUGIN_DIR . 'includes/class-cps-results.php';
require_once FPFHACD_PLUGIN_DIR . 'includes/class-cps-scanner.php';
require_once FPFHACD_PLUGIN_DIR . 'includes/class-cps-db.php';

register_activation_hook( __FILE__, array( 'FPFHACD_DB', 'create_table' ) );
register_deactivation_hook( __FILE__, array( 'FPFHACD_Cron', 'clear_schedules' ) );

add_action( 'plugins_loaded', 'fpfhacd_init' );
function fpfhacd_init() {
    if ( is_admin() ) {
        FPFHACD_DB::maybe_upgrade_table();
    }
    FPFHACD_Settings::init();
    FPFHACD_Results::init();
    FPFHACD_Cron::init();
    FPFHACD_Ajax::init();
}

add_action( 'admin_menu', 'fpfhacd_admin_menu' );
function fpfhacd_admin_menu() {
    add_menu_page(
        FPFHACD_PLUGIN_NAME,
        FPFHACD_MENU_NAME,
        'manage_options',
        'fpfhacd-settings',
        array( 'FPFHACD_Settings', 'render' ),
        'dashicons-search',
        80
    );
    add_submenu_page( 'fpfhacd-settings', 'Settings',     'Settings',     'manage_options', 'fpfhacd-settings', array( 'FPFHACD_Settings', 'render' ) );
    add_submenu_page( 'fpfhacd-settings', 'Scan Results', 'Scan Results', 'manage_options', 'fpfhacd-results',  array( 'FPFHACD_Results',  'render' ) );
    add_submenu_page( 'fpfhacd-settings', 'How to Use',   'How to Use',   'manage_options', 'fpfhacd-help',     array( 'FPFHACD_Help',     'render' ) );
    add_submenu_page( 'fpfhacd-settings', 'Support',      'Support',      'manage_options', 'fpfhacd-support',  array( 'FPFHACD_Help',     'render_support' ) );
}

add_action( 'admin_enqueue_scripts', 'fpfhacd_enqueue_assets' );
function fpfhacd_enqueue_assets( $hook ) {
    if ( strpos( $hook, 'fpfhacd-' ) === false ) return;
    wp_enqueue_style(  'fpfhacd-admin', FPFHACD_PLUGIN_URL . 'assets/admin.css', array(), FPFHACD_VERSION );
    wp_enqueue_script( 'fpfhacd-admin', FPFHACD_PLUGIN_URL . 'assets/admin.js',  array( 'jquery' ), FPFHACD_VERSION, true );
    wp_localize_script( 'fpfhacd-admin', 'FPFHACD', array(
        'ajax_url'    => admin_url( 'admin-ajax.php' ),
        'nonce'       => wp_create_nonce( 'fpfhacd_scan' ),
        'results_url' => admin_url( 'admin.php?page=fpfhacd-results&view=by_page' ),
    ));
}