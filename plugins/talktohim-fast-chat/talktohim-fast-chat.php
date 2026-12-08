<?php
/**
 * Plugin Name:       TalkToHim Fast Chat
 * Description:       Open WhatsApp chats without saving phone numbers and add a customizable floating contact widget with multiple operators and working hours.
 * Version:           2.1.7
 * Requires at least: 6.0
 * Tested up to:      7.1
 * Requires PHP:      7.4
 * Author:            Davelabs
 * Author URI:        https://profiles.wordpress.org/davelabs
 * License:           GPL v2 or later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       talktohim-fast-chat
 *
 * @package TalkToHimFastChat
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// Plugin constants
define( 'WSNM277_VERSION',     '2.1.7' );
define( 'WSNM277_PLUGIN_DIR',  plugin_dir_path( __FILE__ ) );
define( 'WSNM277_PLUGIN_URL',  plugin_dir_url( __FILE__ ) );
define( 'WSNM277_PLUGIN_FILE', __FILE__ );
define( 'WSNM277_SLUG',        'talktohim-fast-chat' );

// Load includes
require_once WSNM277_PLUGIN_DIR . 'includes/dashboard.php';
require_once WSNM277_PLUGIN_DIR . 'includes/admin-page.php';
require_once WSNM277_PLUGIN_DIR . 'includes/shortcode.php';
require_once WSNM277_PLUGIN_DIR . 'includes/settings.php';
require_once WSNM277_PLUGIN_DIR . 'includes/widget-options.php';
require_once WSNM277_PLUGIN_DIR . 'includes/operators.php';
require_once WSNM277_PLUGIN_DIR . 'includes/operator-editor.php';
require_once WSNM277_PLUGIN_DIR . 'includes/widget-admin.php';
require_once WSNM277_PLUGIN_DIR . 'includes/widget.php';

/**
 * Register admin menu.
 */
function wsnm277_register_menu() {
    global $wsnm277_admin_page_hooks;
    $wsnm277_admin_page_hooks = array();

    $wsnm277_admin_page_hooks['dashboard'] = add_menu_page(
        esc_html__( 'TalkToHim Fast Chat', 'talktohim-fast-chat' ),
        esc_html__( 'TalkToHim', 'talktohim-fast-chat' ),
        'manage_options',
        WSNM277_SLUG,
        'wsnm277_render_dashboard_page',
        wsnm277_get_menu_icon(),
        80
    );

    // The same slug keeps the existing top-level admin URL working.
    add_submenu_page(
        WSNM277_SLUG,
        esc_html__( 'Dashboard', 'talktohim-fast-chat' ),
        esc_html__( 'Dashboard', 'talktohim-fast-chat' ),
        'manage_options',
        WSNM277_SLUG,
        'wsnm277_render_dashboard_page'
    );

    $wsnm277_admin_page_hooks['send'] = add_submenu_page(
        WSNM277_SLUG,
        esc_html__( 'Send Message', 'talktohim-fast-chat' ),
        esc_html__( 'Send Message', 'talktohim-fast-chat' ),
        'manage_options',
        WSNM277_SLUG . '-send',
        'wsnm277_render_admin_page'
    );

    $wsnm277_admin_page_hooks['widget'] = add_submenu_page(
        WSNM277_SLUG,
        esc_html__( 'Floating Widget', 'talktohim-fast-chat' ),
        esc_html__( 'Floating Widget', 'talktohim-fast-chat' ),
        'manage_options',
        WSNM277_SLUG . '-widget',
        'wsnm277_render_widget_settings_page'
    );

    $wsnm277_admin_page_hooks['operators'] = add_submenu_page(
        WSNM277_SLUG,
        esc_html__( 'Operators', 'talktohim-fast-chat' ),
        esc_html__( 'Operators', 'talktohim-fast-chat' ),
        'manage_options',
        WSNM277_SLUG . '-operators',
        'wsnm277_render_operators_screen'
    );

    $wsnm277_admin_page_hooks['settings'] = add_submenu_page(
        WSNM277_SLUG,
        esc_html__( 'Settings', 'talktohim-fast-chat' ),
        esc_html__( 'Settings', 'talktohim-fast-chat' ),
        'manage_options',
        WSNM277_SLUG . '-settings',
        'wsnm277_render_settings_page'
    );
}
add_action( 'admin_menu', 'wsnm277_register_menu' );

/**
 * Enqueue admin assets only on plugin pages.
 *
 * @param string $hook Current admin page hook.
 */
function wsnm277_enqueue_admin_assets( $hook ) {
    global $wsnm277_admin_page_hooks;
    if ( empty( $wsnm277_admin_page_hooks ) || ! is_array( $wsnm277_admin_page_hooks ) ) {
        return;
    }

    $unified_screens = array_filter( array_intersect_key(
        $wsnm277_admin_page_hooks,
        array_flip( array( 'dashboard', 'send', 'settings' ) )
    ) );
    if ( ! in_array( $hook, $unified_screens, true ) ) {
        return;
    }

    // The original tool and settings CSS/JS remain unchanged and are loaded only there.
    if ( $hook === $wsnm277_admin_page_hooks['send'] || $hook === $wsnm277_admin_page_hooks['settings'] ) {
        wp_enqueue_style(
            'wsnm277-admin',
            WSNM277_PLUGIN_URL . 'assets/css/admin.css',
            array(),
            WSNM277_VERSION
        );
        wp_enqueue_script(
            'wsnm277-admin',
            WSNM277_PLUGIN_URL . 'assets/js/admin.js',
            array(),
            WSNM277_VERSION,
            true
        );
    }

    wp_enqueue_style(
        'wsnm277-admin-unified',
        WSNM277_PLUGIN_URL . 'assets/css/admin-unified.css',
        ( $hook === $wsnm277_admin_page_hooks['dashboard'] ) ? array() : array( 'wsnm277-admin' ),
        WSNM277_VERSION
    );
}
add_action( 'admin_enqueue_scripts', 'wsnm277_enqueue_admin_assets' );

/** Load the modern administration UI using real WordPress page hooks. */
function wsnm277_v2_enqueue_admin_assets( $hook ) {
    global $wsnm277_admin_page_hooks;
    if ( empty( $wsnm277_admin_page_hooks ) ) {
        return;
    }
    $screens = array_filter( array_intersect_key( $wsnm277_admin_page_hooks, array_flip( array( 'widget', 'operators' ) ) ) );
    if ( ! in_array( $hook, $screens, true ) ) {
        return;
    }
    // A separate stylesheet on plugin-specific pages, not the theme or global admin.
    wp_enqueue_style( 'wsnm277-widget-admin', WSNM277_PLUGIN_URL . 'assets/css/widget-admin.css', array(), WSNM277_VERSION . '-' . filemtime( WSNM277_PLUGIN_DIR . 'assets/css/widget-admin.css' ) );
    if ( $hook === $wsnm277_admin_page_hooks['widget'] ) {
        wp_enqueue_script( 'wsnm277-widget-admin', WSNM277_PLUGIN_URL . 'assets/js/widget-admin.js', array(), WSNM277_VERSION . '-' . filemtime( WSNM277_PLUGIN_DIR . 'assets/js/widget-admin.js' ), true );
    }
    if ( $hook === $wsnm277_admin_page_hooks['operators'] ) {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only screen check for enqueueing the correct admin assets.
        $is_editor = isset( $_GET['view'] ) && 'edit' === sanitize_key( wp_unslash( $_GET['view'] ) );
        if ( $is_editor ) {
            wp_enqueue_media();
            wp_enqueue_script( 'wsnm277-operator-admin', WSNM277_PLUGIN_URL . 'assets/js/operator-admin.js', array( 'media-views' ), WSNM277_VERSION . '-ui2', true );
        } else {
            wp_enqueue_script( 'wsnm277-operator-sort', WSNM277_PLUGIN_URL . 'assets/js/operator-sort.js', array(), WSNM277_VERSION . '-ui2', true );
        }
    }
}
add_action( 'admin_enqueue_scripts', 'wsnm277_v2_enqueue_admin_assets' );


/**
 * Enqueue front-end assets for shortcode.
 */
function wsnm277_enqueue_frontend_assets() {
	wp_enqueue_style(
		'wsnm277-frontend',
		WSNM277_PLUGIN_URL . 'assets/css/frontend.css',
		array(),
		WSNM277_VERSION
	);

	wp_enqueue_script(
		'wsnm277-frontend',
		WSNM277_PLUGIN_URL . 'assets/js/frontend.js',
		array(),
		WSNM277_VERSION,
		true
	);


}

/**
 * Returns a base64-encoded SVG chat icon for the menu.
 *
 * @return string
 */
function wsnm277_get_menu_icon() {
	$svg = '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="#a7aaad"><path d="M4 6.5C4 4.57 5.57 3 7.5 3h9C18.43 3 20 4.57 20 6.5v5C20 13.43 18.43 15 16.5 15H12l-5 4v-4.25C5.28 14.5 4 13.03 4 11.25V6.5z"/></svg>';
	return 'data:image/svg+xml;base64,' . base64_encode( $svg );
}

/**
 * Activation hook.
 */
function wsnm277_activate() {
	if ( ! get_option( 'wsnm277_default_prefix' ) ) {
		add_option( 'wsnm277_default_prefix', '1' );
	}
	if ( ! get_option( 'wsnm277_default_message' ) ) {
		add_option( 'wsnm277_default_message', '' );
	}

	$wsnm277_default_widget_options = array(
		'wsnm277_widget_enabled'      => '0',
		'wsnm277_widget_prefix'       => get_option( 'wsnm277_default_prefix', '1' ),
		'wsnm277_widget_phone'        => '',
		'wsnm277_widget_message'      => '',
		'wsnm277_widget_label'        => 'Chat on WhatsApp',
		'wsnm277_widget_position'     => 'right',
		'wsnm277_widget_display_mode' => 'icon_text',
		'wsnm277_widget_color'        => '#25D366',
		'wsnm277_widget_show_mobile'  => '1',
		'wsnm277_widget_show_desktop' => '1',
	);

	// Fresh installations use Smart Mode; upgrades migrate to Direct Mode on first load.
	add_option( 'wsnm277_v2_migrated', '1' );
	foreach ( $wsnm277_default_widget_options as $wsnm277_option_name => $wsnm277_option_value ) {
		if ( false === get_option( $wsnm277_option_name, false ) ) {
			add_option( $wsnm277_option_name, $wsnm277_option_value );
		}
	}
}
register_activation_hook( __FILE__, 'wsnm277_activate' );

/**
 * Deactivation hook.
 */
function wsnm277_deactivate() {
	// Nothing to clean on deactivation; options are kept intentionally.
}
register_deactivation_hook( __FILE__, 'wsnm277_deactivate' );
