<?php
/**
 * Plugin Name:       Lazybee Admin
 * Plugin URI:        https://lazybeehive.de/plugins/lazybee/admin/
 * Description:       Switches for what WordPress adds to every page and every admin screen by default: frontend cleanup, performance, administration, comments, feeds, security and login. Everything is off until you turn it on.
 * Version:           1.1.4
 * Requires at least: 6.5
 * Requires PHP:      7.4
 * Author:            Lazybee
 * Author URI:        https://lazybeehive.de
 * License:           GPLv2 or later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       lazybee-admin
 * Domain Path:       /languages
 *
 * @package Lazybee\Admin
 */

if ( ! defined( 'ABSPATH' ) ) {
	die();
}

/*
 * Lazybee Admin and Lazybee Admin Pro use the same classes, option and menu, so
 * only one of them can run. While Lazybee Admin Pro or one of its add-ons is
 * active, Lazybee Admin does not load and says so on the Plugins screen.
 * The add-ons require parts of the shared library that only Lazybee Admin Pro
 * contains.
 */
$lazybee_basic_active = (array) get_option( 'active_plugins', array() );

if ( is_multisite() ) {
	$lazybee_basic_active = array_merge( $lazybee_basic_active, array_keys( (array) get_site_option( 'active_sitewide_plugins', array() ) ) );
}

// Every other active plugin with the family's prefix prevents this one from loading.
$lazybee_basic_blockers = array_filter( $lazybee_basic_active, static function ( $lazybee_basic_plugin ) {
	return 0 === strpos( (string) $lazybee_basic_plugin, 'lazybee-' ) && plugin_basename( __FILE__ ) !== $lazybee_basic_plugin;
} );

unset( $lazybee_basic_active );

if ( $lazybee_basic_blockers ) {

	$lazybee_basic_pro = in_array( 'lazybee-admin-pro/lazybee-admin-pro.php', $lazybee_basic_blockers, true );

	add_action( 'after_plugin_row_' . plugin_basename( __FILE__ ), static function () use ( $lazybee_basic_pro ) {
		printf(
			'<tr class="plugin-update-tr active"><td colspan="4" class="plugin-update colspanchange"><div class="notice inline notice-info notice-alt"><p>%s</p></div></td></tr>',
			$lazybee_basic_pro
				? esc_html__( 'Lazybee Admin Pro is active and includes everything in Lazybee Admin. This plugin is not loaded and can be deactivated.', 'lazybee-admin' )
				: esc_html__( 'A Lazybee add-on is active on this site. Add-ons need Lazybee Admin Pro as their base, so Lazybee Admin is not loaded. Activate Lazybee Admin Pro, or deactivate the add-on.', 'lazybee-admin' )
		);
	} );

	unset( $lazybee_basic_blockers, $lazybee_basic_pro );

	return;
}

unset( $lazybee_basic_blockers );

/**
 * Plugin version.
 *
 * @since 0.5.0
 * @var string
 */
define( 'LAZYBEE_ADMIN_VERSION', '1.1.4' );

/**
 * Absolute path of the main plugin file.
 *
 * @since 0.5.0
 * @var string
 */
define( 'LAZYBEE_ADMIN_FILE', __FILE__ );

/**
 * Name of the edition, as shown in the menu and on the plugin's screens.
 *
 * @since 1.1.4
 * @var string
 */
define( 'LAZYBEE_ADMIN_NAME', 'Lazybee Admin' );

require __DIR__ . '/bootstrap.php';
