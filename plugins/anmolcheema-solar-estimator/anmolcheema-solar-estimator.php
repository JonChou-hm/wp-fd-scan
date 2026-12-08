<?php
/**
 * Plugin Name: AnmolCheema Solar Estimator – Solar Panel & Installation Calculator
 * Description: A customizable solar panel calculator and installation estimator. Generate leads, estimate system costs, and calculate solar ROI.
 * Version: 1.0.0
 * Author: Anmol Cheema
 * Author URI: https://anmolcheema836.github.io/lookbook/
 * Text Domain: anmolcheema-solar-estimator
 * Requires at least: 5.8
 * Requires PHP: 7.4
 * License: GPLv2 or later
 * License URI: https://www.gnu.org/licenses/gpl-2.0.html
 */

if ( ! defined( 'ABSPATH' ) ) exit;

define( 'ACSE_VERSION', '1.0.0' );
define( 'ACSE_PLUGIN_DIR', plugin_dir_path( __FILE__ ) );
define( 'ACSE_PLUGIN_URL', plugin_dir_url( __FILE__ ) );

require_once ACSE_PLUGIN_DIR . 'includes/class-scp-loader.php';
require_once ACSE_PLUGIN_DIR . 'includes/class-scp-activator.php';
require_once ACSE_PLUGIN_DIR . 'includes/class-scp-deactivator.php';
require_once ACSE_PLUGIN_DIR . 'includes/class-scp-calculation-engine.php';
require_once ACSE_PLUGIN_DIR . 'includes/class-scp-database.php';
require_once ACSE_PLUGIN_DIR . 'includes/class-scp-helpers.php';
require_once ACSE_PLUGIN_DIR . 'includes/class-scp-email.php';
require_once ACSE_PLUGIN_DIR . 'includes/class-scp-export.php';
require_once ACSE_PLUGIN_DIR . 'includes/class-scp-privacy.php';

require_once ACSE_PLUGIN_DIR . 'admin/class-scp-admin-menu.php';
require_once ACSE_PLUGIN_DIR . 'admin/class-scp-admin-settings.php';

require_once ACSE_PLUGIN_DIR . 'frontend/class-scp-shortcode.php';
require_once ACSE_PLUGIN_DIR . 'frontend/class-scp-form-handler.php';

register_activation_hook( __FILE__, array( 'ACSE_Activator', 'activate' ) );
register_deactivation_hook( __FILE__, array( 'ACSE_Deactivator', 'deactivate' ) );

function acse_init() {
    new ACSE_Admin_Menu();
    new ACSE_Admin_Settings();
    $shortcode = new ACSE_Shortcode();
    new ACSE_Form_Handler();
    new ACSE_Export();
    new ACSE_Privacy();

    if ( function_exists( 'register_block_type' ) ) {
        register_block_type( 'anmolcheema-solar-estimator/calculator', array(
            'api_version'     => 3,
            'editor_script'   => 'acse-block-editor-js',
            'render_callback' => array( $shortcode, 'render_shortcode' ),
        ) );
    }
}
add_action( 'plugins_loaded', 'acse_init' );

function acse_enqueue_block_editor_assets() {
    wp_enqueue_script(
        'acse-block-editor-js',
        ACSE_PLUGIN_URL . 'blocks/solar-calculator/block.js',
        array( 'wp-blocks', 'wp-element', 'wp-block-editor', 'wp-server-side-render' ),
        ACSE_VERSION,
        true
    );
}
add_action( 'enqueue_block_editor_assets', 'acse_enqueue_block_editor_assets' );

function acse_admin_scripts( $hook ) {
    if ( strpos( $hook, 'acse-' ) !== false ) {
        wp_enqueue_style( 'acse-admin-css', ACSE_PLUGIN_URL . 'admin/css/admin.css', array(), ACSE_VERSION );
        wp_enqueue_script( 'acse-admin-js', ACSE_PLUGIN_URL . 'admin/js/admin.js', array( 'jquery' ), ACSE_VERSION, true );
        wp_localize_script( 'acse-admin-js', 'acseAdmin', array( 'nonce' => wp_create_nonce( 'acse_admin_action' ) ) );
    }
}
add_action( 'admin_enqueue_scripts', 'acse_admin_scripts' );