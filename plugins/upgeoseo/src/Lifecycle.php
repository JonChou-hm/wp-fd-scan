<?php
/**
 * Activation and deactivation.
 *
 * @package UPGeoSEO
 */

namespace UPGeoSEO;

use UPGeoSEO\Google\Connection;
use UPGeoSEO\Google\Sync;
use UPGeoSEO\IndexNow\Key;

defined( 'ABSPATH' ) || exit;

/**
 * Activation stores the default settings and the IndexNow key, then adds the key file's rewrite rule. Deactivation
 * unschedules the plugin's WP-Cron events, drops its rewrite rule and keeps the settings, because deactivating is
 * reversible. uninstall.php removes everything.
 */
final class Lifecycle {

	/**
	 * Prefix of every option, transient, post meta key and WP-Cron hook the plugin creates.
	 */
	const PREFIX = 'upgeoseo_';

	/**
	 * Activation: store the defaults (add_option never overwrites) and the key, and register the key file's rule.
	 * A site that is still connected to UPGeoSEO (a reactivation) gets its hourly sync back.
	 */
	public static function activate(): void {
		add_option( Settings::OPTION, Settings::defaults() );
		Key::get();
		Key::add_rewrite_rule();
		flush_rewrite_rules( false );
		if ( Connection::is_usable() ) {
			Sync::schedule();
		}
	}

	/**
	 * Deactivation: unschedule every WP-Cron event of the plugin, whatever its arguments, and let WordPress rebuild
	 * its rewrite rules without the key file's rule on the next request.
	 */
	public static function deactivate(): void {
		foreach ( self::scheduled_hooks() as $hook ) {
			wp_unschedule_hook( $hook );
		}
		delete_option( 'rewrite_rules' );
	}

	/**
	 * Hooks of the scheduled WP-Cron events that belong to the plugin, on the current site.
	 *
	 * @return string[]
	 */
	public static function scheduled_hooks(): array {
		$hooks = array();
		// Always an array since WordPress 6.1; the plugin requires 6.6.
		foreach ( _get_cron_array() as $events ) {
			foreach ( array_keys( $events ) as $hook ) {
				$hook = (string) $hook;
				if ( 0 === strncmp( $hook, self::PREFIX, strlen( self::PREFIX ) ) ) {
					$hooks[ $hook ] = true;
				}
			}
		}
		return array_keys( $hooks );
	}
}
