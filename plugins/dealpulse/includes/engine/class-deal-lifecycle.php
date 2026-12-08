<?php
/**
 * Deal schedule lifecycle hooks (before run, started, finished).
 *
 * @package WPEXT_Dealpulse
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Fires lifecycle actions when deal schedule state changes.
 */
class WPEXT_Dealpulse_Deal_Lifecycle {

	/**
	 * Summary.
	 * @return void
	 */
	public static function init() {
		add_action( 'wpext_dealpulse_lifecycle_cron', array( __CLASS__, 'tick' ) );
		add_action( 'admin_init', array( __CLASS__, 'tick' ) );

		if ( ! wp_next_scheduled( 'wpext_dealpulse_lifecycle_cron' ) ) {
			wp_schedule_event( time(), 'hourly', 'wpext_dealpulse_lifecycle_cron' );
		}
	}

	/**
	 * Summary.
	 * @return void
	 */
	public static function tick() {
		if ( ! apply_filters( 'wpext_dealpulse_enable_lifecycle', true ) ) {
			return;
		}

		$deals = WPEXT_Dealpulse_Deal_Repository::query_active();

		foreach ( $deals as $deal ) {
			self::process_deal( $deal );
		}
	}

	/**
	 * Summary.
	 * @param array<string, mixed> $deal Deal row.
	 * @return void
	 */
	private static function process_deal( $deal ) {
		if ( 'active' !== ( $deal['status'] ?? '' ) ) {
			return;
		}

		$deal_id = (int) ( $deal['id'] ?? 0 );
		if ( $deal_id <= 0 ) {
			return;
		}

		$occurrence = WPEXT_Dealpulse_Schedule_Resolver::get_occurrence_key( $deal );
		$status     = WPEXT_Dealpulse_Schedule_Resolver::get_display_status( $deal );
		$state_key  = 'wpext_dealpulse_lc_' . $deal_id;
		$stored     = get_option( $state_key, array() );

		if ( ! is_array( $stored ) ) {
			$stored = array();
		}

		if ( ( $stored['occurrence'] ?? '' ) !== $occurrence ) {
			$stored = array(
				'occurrence'     => $occurrence,
				'status'         => $status,
				'before_running' => false,
				'started'        => false,
				'finished'       => false,
			);
		}

		if ( 'running' === $status && empty( $stored['started'] ) ) {
			if ( empty( $stored['before_running'] ) ) {
				/**
				 * Fires once per occurrence immediately before a deal enters the running window.
				 *
				 * @param array<string, mixed> $deal Deal row.
				 */
				do_action( 'wpext_dealpulse_before_deal_running', $deal );
				$stored['before_running'] = true;
			}

			/**
			 * Fires once per occurrence when a deal has started (schedule window is active).
			 *
			 * @param array<string, mixed> $deal Deal row.
			 */
			do_action( 'wpext_dealpulse_deal_started', $deal );
			$stored['started'] = true;
		}

		if ( 'finished' === $status && empty( $stored['finished'] ) ) {
			/**
			 * Fires once per occurrence when a deal schedule window has ended.
			 *
			 * @param array<string, mixed> $deal Deal row.
			 */
			do_action( 'wpext_dealpulse_after_deal_finished', $deal );
			$stored['finished'] = true;
		}

		$stored['status'] = $status;
		update_option( $state_key, $stored, false );
	}

	/**
	 * Clear stored lifecycle flags (tests / manual reset).
	 *
	 * @param int $deal_id Deal id.
	 * @return void
	 */
	public static function reset_deal( $deal_id ) {
		delete_option( 'wpext_dealpulse_lc_' . absint( $deal_id ) );
	}
}
