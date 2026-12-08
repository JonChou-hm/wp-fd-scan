<?php
/**
 * DS Mobile Menu — Deactivator
 *
 * Handles cleanup when the plugin is deactivated. Does NOT remove
 * data — that is handled exclusively by uninstall.php.
 *
 * @package DSMobileMenu
 * @since   1.0.0
 */

declare( strict_types=1 );

namespace DSMobileMenu;

defined( 'ABSPATH' ) || exit;

/**
 * Plugin deactivator.
 *
 * @package DSMobileMenu
 * @since   1.0.0
 */
class Deactivator {

	/**
	 * Run deactivation routines.
	 *
	 * @since 1.0.0
	 */
	public static function deactivate(): void {
		self::clear_scheduled_events();
		flush_rewrite_rules();
	}

	/**
	 * Unschedule any cron events registered by the plugin.
	 *
	 * No cron events exist in Phase 1 — this is a placeholder for
	 * future Pro-tier features (e.g., analytics, update checks).
	 *
	 * @since 1.0.0
	 */
	private static function clear_scheduled_events(): void {
		$cron_hooks = array(
			'dsmm_daily_cleanup',
			'dsmm_weekly_stats',
		);

		foreach ( $cron_hooks as $hook ) {
			$timestamp = wp_next_scheduled( $hook );
			if ( $timestamp ) {
				wp_unschedule_event( $timestamp, $hook );
			}
		}
	}
}
