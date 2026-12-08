<?php
/**
 * Shared clean-up helpers for deactivation and uninstall.
 *
 * @package Linkastra
 */

namespace Linkastra\BrokenLinkScanner\Lifecycle;

use Linkastra\BrokenLinkScanner\Keys;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Removes plugin-owned options and transients for the current site.
 */
final class Cleanup {

	/**
	 * Delete every `linkastra_bls_` transient (and its timeout row) for the current site.
	 *
	 * Uses a prepared LIKE with an escaped prefix so only this plugin's rows match.
	 * Object-cache copies are flushed per key via delete_transient().
	 *
	 * @param \wpdb|object|null $wpdb Database object; defaults to the global $wpdb.
	 * @return int Number of transients deleted.
	 */
	public static function delete_transients( $wpdb = null ) {
		if ( null === $wpdb ) {
			$wpdb = $GLOBALS['wpdb'];
		}

		$like = $wpdb->esc_like( '_transient_' . Keys::PREFIX ) . '%';

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- One-off clean-up; no API lists transients by prefix.
		$names = $wpdb->get_col( $wpdb->prepare( "SELECT option_name FROM {$wpdb->options} WHERE option_name LIKE %s", $like ) );

		$deleted = 0;

		foreach ( (array) $names as $name ) {
			$key = substr( (string) $name, strlen( '_transient_' ) );

			if ( '' !== $key && delete_transient( $key ) ) {
				++$deleted;
			}
		}

		return $deleted;
	}

	/**
	 * Delete every plugin option for the current site.
	 *
	 * @return void
	 */
	public static function delete_options() {
		foreach ( Keys::options() as $option ) {
			delete_option( $option );
		}
	}
}
