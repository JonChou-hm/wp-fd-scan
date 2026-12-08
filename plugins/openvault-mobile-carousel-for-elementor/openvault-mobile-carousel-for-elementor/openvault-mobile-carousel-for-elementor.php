<?php
/**
 * Plugin Name:       OpenVault Mobile Carousel for Elementor
 * Description:       Turns an Elementor container into a touch carousel on mobile with one switch. The desktop layout stays untouched.
 * Text Domain:       openvault-mobile-carousel-for-elementor
 * Version:           2.0.1
 * Author:            OpenVault
 * Author URI:        https://openvault.pro
 * License:           GPLv2 or later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Requires at least: 6.5
 * Requires PHP:      7.4
 * Requires Plugins:  elementor
 * Elementor tested up to: 4.4
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

// Free and Pro share this code: only the first one loaded runs.
if ( defined( 'OPENVAULT_MOBILE_CAROUSEL_VERSION' ) ) {
    return;
}

// The Pro version includes everything this one does: stay idle while it is active.
if ( in_array( 'openvault-mobile-carousel/openvault-mobile-carousel.php', (array) get_option( 'active_plugins', array() ), true ) ) {
    return;
}

define( 'OPENVAULT_MOBILE_CAROUSEL_VERSION', '2.0.1' );
// Viewport width (px) below which the per-setting mobile overrides apply.
define( 'OPENVAULT_MOBILE_CAROUSEL_MOBILE_BP', 767 );
define( 'OPENVAULT_MOBILE_CAROUSEL_PLUGIN_DIR', plugin_dir_path( __FILE__ ) );
define( 'OPENVAULT_MOBILE_CAROUSEL_PLUGIN_URL', plugin_dir_url( __FILE__ ) );
define( 'OPENVAULT_MOBILE_CAROUSEL_PLUGIN_FILE', __FILE__ );

// Everything else lives in an include on purpose: PHP declares the functions of
// a file before running it, so if they sat here the guards above could not stop
// Free and Pro from declaring them twice when both are active.
require_once OPENVAULT_MOBILE_CAROUSEL_PLUGIN_DIR . 'includes/core.php';
