<?php

	/**
	 * Adwire Plugin
	 *
	 * @package           adwire/adwire-wp
	 * @author            adwire.dev
	 * @copyright         2021 adwire.dev
	 * @license           GPL-2.0-or-later
	 *
	 * Plugin Name:       Adwire
	 * Plugin URI:        https://www.adwire.dev/wordpress-plugin
	 * Description:       An easy way to monetize embedded YouTube videos on your website.
	 * Version:           0.4.0
	 * Requires at least: 5.0
	 * Requires PHP:      7.4
	 * Text Domain:       adwire
	 * Author:            adwire.dev
	 * Author URI:        https://www.adwire.dev
	 * License:           GPL v2 or later
	 * License URI:       http://www.gnu.org/licenses/gpl-2.0.txt
	 */

	declare( strict_types = 1 );

	if ( ! defined( 'ABSPATH' ) ) {
		exit( 1 );
	}

	add_action( 'admin_notices', 'adwire_discontinued_notice' );

	delete_option( 'adwire_settings' );

	deactivate_plugins( plugin_basename( __FILE__ ) );

	function adwire_discontinued_notice() {

		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}

		echo '<div class="notice notice-warning"><p><strong>Adwire Plugin has been discontinued.</strong><br />The service that powered Adwire plugin has been permanently shut down. The plugin no longer provides any functionality and can be safely removed.</p></div>';

	}
