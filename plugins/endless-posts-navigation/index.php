<?php if ( ! defined( 'ABSPATH' ) ) exit; // Exit if accessed directly
/*
Plugin Name: Endless Posts Navigation
Plugin URI: http://androidbubble.com/blog/wordpress/plugins/endless-posts-navigation
Description: Loops through your posts and pages in alphabetical order, with previous and next links that wrap around at both ends. Works with custom post types and taxonomies.
Version: 2.4.1
Requires at least: 4.7
Requires PHP: 7.0
Author: Fahad Mahmood
Author URI: https://www.androidbubbles.com
Text Domain: endless-posts-navigation
Domain Path: /languages
License: GPLv2 or later
License URI: http://www.gnu.org/licenses/gpl-2.0.html

This WordPress Plugin is free software: you can redistribute it and/or modify
it under the terms of the GNU General Public License as published by
the Free Software Foundation, either version 2 of the License, or
any later version.

This free software is distributed in the hope that it will be useful,
but WITHOUT ANY WARRANTY; without even the implied warranty of
MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE. See the
GNU General Public License for more details.

You should have received a copy of the GNU General Public License
along with this software. If not, see http://www.gnu.org/licenses/gpl-2.0.html.
*/

	if ( ! defined( 'EPN_VERSION' ) ) {
		define( 'EPN_VERSION', '2.4.1' );
	}
	if ( ! defined( 'EPN_FILE' ) ) {
		define( 'EPN_FILE', __FILE__ );
	}
	if ( ! defined( 'EPN_DIR' ) ) {
		define( 'EPN_DIR', plugin_dir_path( __FILE__ ) );
	}
	if ( ! defined( 'EPN_URL' ) ) {
		define( 'EPN_URL', plugin_dir_url( __FILE__ ) );
	}

	// Legacy globals, kept for backward compatibility.
	// $epn_data, $epn_all_plugins and $epn_plugins_activated are only needed on the settings screen,
	// so they are populated on demand by epn_load_settings_context() instead of on every request.
	global $epn_data, $epn_dir, $epn_url, $epn_all_plugins, $epn_plugins_activated;

	$epn_dir = EPN_DIR;
	$epn_url = EPN_URL;

	include_once EPN_DIR . 'inc/functions.php';
	include_once EPN_DIR . 'io/functions-inner.php';

	/**
	 * Loads the bundled translations (languages/*.mo).
	 */
	function epn_load_textdomain() {
		load_plugin_textdomain( 'endless-posts-navigation', false, dirname( plugin_basename( EPN_FILE ) ) . '/languages' );
	}
	add_action( 'init', 'epn_load_textdomain' );

	/**
	 * Populates the legacy globals used by the settings screen.
	 */
	function epn_load_settings_context() {

		global $epn_data, $epn_all_plugins, $epn_plugins_activated;

		if ( ! function_exists( 'get_plugin_data' ) || ! function_exists( 'get_plugins' ) ) {
			require_once ABSPATH . 'wp-admin/includes/plugin.php';
		}

		$epn_data              = get_plugin_data( EPN_FILE, false, false );
		$epn_all_plugins       = get_plugins();
		$epn_plugins_activated = apply_filters( 'active_plugins', get_option( 'active_plugins' ) );

	}

	function epn_menu() {

		add_options_page( 'Endless Posts Navigation', 'Endless Posts Navigation', 'manage_options', 'endless_posts_navigation', 'endless_posts_navigation' );

	}

	function endless_posts_navigation() {

		if ( ! current_user_can( 'manage_options' ) ) {

			wp_die( esc_html__( 'You do not have sufficient permissions to access this page.', 'endless-posts-navigation' ) );

		}

		epn_load_settings_context();

		include EPN_DIR . 'inc/epn_settings.php';

	}

	/**
	 * Admin assets are loaded on the plugin settings screen only.
	 *
	 * @param string $hook Current admin page hook suffix.
	 */
	function register_epn_scripts( $hook = '' ) {

		if ( 'settings_page_endless_posts_navigation' !== $hook ) {
			return;
		}

		wp_register_style( 'epn-styles', EPN_URL . 'css/admin-style.css', array(), EPN_VERSION );
		wp_enqueue_style( 'epn-styles' );

		wp_enqueue_script( 'epn-script', EPN_URL . 'js/functions.js', array( 'jquery' ), EPN_VERSION, true );

		wp_localize_script(
			'epn-script',
			'epnAdmin',
			array(
				'ajaxurl' => admin_url( 'admin-ajax.php' ),
				'nonce'   => wp_create_nonce( 'epn_qrcode' ),
				'loading' => __( 'Loading....', 'endless-posts-navigation' ),
				'error'   => __( 'The QR code could not be generated. Please reload the page and try again.', 'endless-posts-navigation' ),
			)
		);

	}

	add_action( 'admin_enqueue_scripts', 'register_epn_scripts' );

	// The front-end styles are enqueued on demand, only when a navigation link is rendered (see epn_enqueue_front_assets()).

	if ( is_admin() ) {

		add_action( 'admin_menu', 'epn_menu' );

		$epn_plugin = plugin_basename( EPN_FILE );
		add_filter( "plugin_action_links_$epn_plugin", 'epn_plugin_links' );

	}
