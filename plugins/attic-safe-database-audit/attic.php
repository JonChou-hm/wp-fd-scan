<?php
/**
 * Plugin Name:       Attic — Safe Database Cleanup (Undo-Friendly)
 * Plugin URI:        https://wordpress.org/plugins/attic-safe-database-audit/
 * Description:       Safely cleans up database bloat left by old plugins — quarantines instead of deleting, and checks your code first.
 * Version:           2.1.1
 * Requires at least: 5.6
 * Tested up to:      7.1
 * Requires PHP:      7.4
 * Author:            Bishal Shrestha
 * Author URI:        https://profiles.wordpress.org/rainynewt/
 * License:           GPL v3 or later
 * License URI:       https://www.gnu.org/licenses/gpl-3.0.html
 * Text Domain:       attic-safe-database-audit
 */

namespace Attic;

const ATTIC_VERSION    = '2.1.1';
const ATTIC_DB_VERSION = '2';
const ATTIC_FILE       = __FILE__;
const ATTIC_URL        = 'https://wordpress.org/plugins/attic-safe-database-audit/';

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// Guard: PHP 7.4+.
if ( version_compare( PHP_VERSION, '7.4.0', '<' ) ) {
	add_action(
		'admin_notices',
		static function () {
			printf(
				'<div class="notice notice-error"><p>%s</p></div>',
				esc_html__( 'Attic requires PHP 7.4 or newer.', 'attic-safe-database-audit' )
			);
		}
	);
	return;
}

// Guard: WP 5.6+.
global $wp_version;
if ( isset( $wp_version ) && version_compare( $wp_version, '5.6', '<' ) ) {
	add_action(
		'admin_notices',
		static function () {
			printf(
				'<div class="notice notice-error"><p>%s</p></div>',
				esc_html__( 'Attic requires WordPress 5.6 or newer.', 'attic-safe-database-audit' )
			);
		}
	);
	return;
}

spl_autoload_register(
	static function ( string $class ): void {
		if ( 0 !== strncmp( $class, __NAMESPACE__ . '\\', strlen( __NAMESPACE__ . '\\' ) ) ) {
			return;
		}
		$rel  = str_replace( '\\', '/', substr( $class, strlen( __NAMESPACE__ . '\\' ) ) );
		$path = __DIR__ . '/src/' . $rel . '.php';
		if ( is_file( $path ) ) {
			require $path;
		}
	}
);

function plugin(): Plugin {
	static $plugin = null;
	if ( null === $plugin ) {
		$plugin = new Plugin();
	}
	return $plugin;
}

add_action(
	'plugins_loaded',
	static function (): void {
		plugin()->boot();
	}
);

/*
 * Create the tables at activation rather than relying on a per-request
 * version check. On multisite the hook fires once, so per-site setup still
 * happens the first time each site's admin (or a network scan) runs.
 */
register_activation_hook(
	__FILE__,
	static function ( bool $network_wide = false ): void {
		if ( $network_wide && is_multisite() ) {
			foreach ( get_sites( [ 'fields' => 'ids', 'number' => 0 ] ) as $site_id ) {
				switch_to_blog( (int) $site_id );
				Support\Schema::init();
				restore_current_blog();
			}
			return;
		}

		Support\Schema::init();
	}
);

// Uninstall must never leave a scheduled scan behind on a deactivated site.
register_deactivation_hook(
	__FILE__,
	static function (): void {
		wp_clear_scheduled_hook( 'attic_scheduled_scan' );
	}
);
