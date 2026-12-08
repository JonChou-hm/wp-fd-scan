<?php
/**
 * Re-check skipped links when the rules that skipped them change.
 *
 * @package Linkastra\BrokenLinkScanner
 */

namespace Linkastra\BrokenLinkScanner\Jobs;

use Linkastra\BrokenLinkScanner\Keys;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Skipped links wait 30 days before their next check, and a scan only checks links that are due.
 * When the Site Address, WordPress Address or a setting that decides skipping changes, skipped
 * links are made due at once so the next scan (or batch) checks them under the new rules.
 */
final class Requeue {

	/**
	 * Settings that decide whether a link is skipped.
	 */
	const SETTINGS = array( 'allowed_ports', 'check_internal' );

	/**
	 * Register the option hooks.
	 *
	 * @return void
	 */
	public static function register() {
		add_action( 'update_option_home', array( self::class, 'skipped_now' ), 10, 0 );
		add_action( 'update_option_siteurl', array( self::class, 'skipped_now' ), 10, 0 );
		add_action( 'update_option_' . Keys::OPTION_SETTINGS, array( self::class, 'on_settings_changed' ), 10, 2 );
		// The very first save adds the option instead of updating it.
		add_action( 'add_option_' . Keys::OPTION_SETTINGS, array( self::class, 'on_settings_added' ), 10, 2 );
	}

	/**
	 * Make every skipped link due now.
	 *
	 * @return int Number of links queued.
	 */
	public static function skipped_now() {
		return ( new JobManager() )->recheck_statuses( array( 'skipped' ) );
	}

	/**
	 * First save of the settings: compare with the defaults that applied until now.
	 *
	 * @param string $option Option name.
	 * @param mixed  $value  Saved value.
	 * @return void
	 */
	public static function on_settings_added( $option, $value ) {
		self::on_settings_changed( \Linkastra\BrokenLinkScanner\Settings::defaults(), $value );
	}

	/**
	 * Settings saved: re-check skipped links only if a setting that decides skipping changed.
	 *
	 * @param mixed $old_value Previous option value.
	 * @param mixed $new_value New option value.
	 * @return void
	 */
	public static function on_settings_changed( $old_value, $new_value ) {
		$before_all = is_array( $old_value ) ? $old_value : array();
		$after_all  = is_array( $new_value ) ? $new_value : array();

		foreach ( self::SETTINGS as $key ) {
			$before = isset( $before_all[ $key ] ) ? $before_all[ $key ] : null;
			$after  = isset( $after_all[ $key ] ) ? $after_all[ $key ] : null;

			if ( $before != $after ) { // phpcs:ignore Universal.Operators.StrictComparisons.LooseNotEqual -- Saved values may differ only in type ("80" vs 80).
				self::skipped_now();
				return;
			}
		}
	}
}
