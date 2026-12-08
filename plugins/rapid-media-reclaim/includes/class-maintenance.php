<?php
/**
 * Bounded cleanup repairs missed cron events after plugin reactivation.
 *
 * @package SafeMediaCleaner
 */

namespace SafeMediaCleaner;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** Expiry rejects downloads immediately; disk cleanup is best-effort WordPress cron work. */
final class Maintenance {
	const HOOK   = 'safe_media_cleaner_private_cleanup';
	const CURSOR = 'safe_media_cleaner_private_cursor';

	/** Schedule a bounded recurring sweep even if an inactive plugin missed earlier events. */
	public static function init(): void {
		add_action( self::HOOK, array( __CLASS__, 'sweep' ) );
		if ( ! wp_next_scheduled( self::HOOK ) ) {
			wp_schedule_event( time() + 60, 'hourly', self::HOOK ); }
	}

	/** Check at most 50 private jobs; do not lose recovery metadata on cleanup failure. */
	public static function sweep(): array {
		global $wpdb;
		Scan_Runner::repair_continuation();
		Deferred_Index::repair();
		Routing_Window::repair();
		Operation_Ledger::reconcile();
		Scan_Runner::cleanup_old_index();
		if ( ! Status_Index::usable() ) {
			Status_Index::step();
		}
		$cursor = (string) get_option( self::CURSOR, '' );
		$names  = $wpdb->get_col( $wpdb->prepare( "SELECT option_name FROM {$wpdb->options} WHERE (option_name LIKE %s OR option_name LIKE %s OR option_name LIKE %s) AND option_name>%s ORDER BY option_name LIMIT 50", $wpdb->esc_like( Recovery_Export::PREFIX ) . '%', $wpdb->esc_like( Discovery_Jobs::PREFIX ) . '%', $wpdb->esc_like( Recovery_Import_Store::PREFIX ) . '%', $cursor ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Bounded current expiry queue; values prepared.
		if ( $wpdb->last_error ) {
			return array(
				'checked' => 0,
				'error'   => true,
			); }
		$expired = 0;
		foreach ( $names as $name ) {
			$cursor = $name;
			$job    = get_option( $name );
			if ( ! is_array( $job ) || (int) ( $job['expires'] ?? PHP_INT_MAX ) > time() ) {
				continue; }
			if ( 0 === strpos( $name, Recovery_Import_Store::PREFIX ) ) {
				Recovery_Import::cleanup( substr( $name, strlen( Recovery_Import_Store::PREFIX ) ) );
			} elseif ( 0 === strpos( $name, Recovery_Export::PREFIX ) ) {
				Recovery_Export::cleanup( substr( $name, strlen( Recovery_Export::PREFIX ) ) ); } else {
				Discovery_Jobs::cleanup( substr( $name, strlen( Discovery_Jobs::PREFIX ) ) ); }
				++$expired;
		}
		update_option( self::CURSOR, count( $names ) < 50 ? '' : $cursor, false );
		return array(
			'checked'                => count( $names ),
			'expired'                => $expired,
			'cleanup_is_best_effort' => true,
		);
	}
}
