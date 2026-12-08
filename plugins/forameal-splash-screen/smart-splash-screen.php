<?php
/**
 * Plugin Name:       Smart Splash Screen
 * Plugin URI:        https://github.com/susheelhbti/smart-splash-screen
 * Description:       A modern, beautiful splash screen/popup plugin powered by SweetAlert2 - fully customizable, cookie-aware, and responsive.
 * Version:           2.1.0
 * Author:            Susheel
 * Author URI:        http://susheelonline.com
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       smart-splash
 * Requires at least: 5.8
 * Tested up to:      6.7
 * Requires PHP:      7.4
 * 
 * @package SmartSplashScreen
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

// Define plugin constants
define( 'SSS_VERSION',     '2.1.0' );
define( 'SSS_PLUGIN_DIR',  plugin_dir_path( __FILE__ ) );
define( 'SSS_PLUGIN_URL',  plugin_dir_url( __FILE__ ) );
define( 'SSS_PLUGIN_BASENAME', plugin_basename( __FILE__ ) );

// Load required modules
require_once SSS_PLUGIN_DIR . 'includes/settings.php';
require_once SSS_PLUGIN_DIR . 'includes/shortcode.php';
require_once SSS_PLUGIN_DIR . 'includes/frontend.php';
require_once SSS_PLUGIN_DIR . 'includes/ajax.php';

// Activation hook
register_activation_hook( __FILE__, 'sss_activate_plugin' );
function sss_activate_plugin() {
    if ( ! get_option( 'sss_settings' ) ) {
        $defaults = array(
            'enabled' => '1',
            'title' => 'Welcome!',
            'message' => 'Thanks for visiting our website!',
            'shortcode' => '',
            'button_text' => 'Continue to site',
            'show_on' => 'all',
            'custom_pages' => '',
            'cookie_days' => '7',
            'delay_ms' => '500',
            'animation' => 'fade',
            'bg_color' => '#0f0f0f',
            'overlay_opacity' => '85',
            'accent_color' => '#6ee7b7',
            'icon_type' => 'info',
            'custom_icon' => '',
            'title_color' => '#1e293b',
            'message_color' => '#475569',
            'button_text_color' => '#064e3b',
            'button_hover_color' => '#059669',
            'border_radius' => '20',
            'popup_width' => '600',
            'show_close_button' => '1',
            'allow_outside_click' => '1',
            'show_timer' => '0',
            'timer_seconds' => '5',
            'confirm_button_shape' => 'round',
            'popup_shadow' => '1',
            'confetti_effect' => '0',
            'sound_effect' => '0',
        );
        add_option( 'sss_settings', $defaults );
    }
}

// Deactivation hook
register_deactivation_hook( __FILE__, 'sss_deactivate_plugin' );
function sss_deactivate_plugin() {
    // Clean up if needed
    flush_rewrite_rules();
}