<?php
/**
 * Resolve and manage individual scheduled cron events.
 *
 * @package CronZombies
 */

namespace CronZombies;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** Manage events using identifiers validated against the current schedule. */
class Cron_Manager {

	/**
	 * Resolve an opaque row identifier against the current cron array.
	 *
	 * @param string $id Hex-encoded JSON event identifier.
	 * @return array|false Validated event or false when it is no longer scheduled.
	 */
	public static function get_event( $id ) {
		if ( ! is_string( $id ) || '' === $id || 0 !== strlen( $id ) % 2 || ! ctype_xdigit( $id ) ) {
			return false;
		}
		$parts = json_decode( hex2bin( $id ), true );
		if ( ! is_array( $parts ) || count( $parts ) !== 3 || ! isset( $parts[0], $parts[1], $parts[2] )
			|| ! is_int( $parts[0] ) || $parts[0] <= 0 || ! is_string( $parts[1] ) || ! is_string( $parts[2] ) ) {
			return false;
		}
		list($timestamp, $hook, $key) = $parts;
		$crons                        = _get_cron_array();
		if ( ! isset( $crons[ $timestamp ][ $hook ][ $key ] ) ) {
			return false;
		}
		return array(
			'timestamp' => $timestamp,
			'hook'      => $hook,
			'args'      => $crons[ $timestamp ][ $hook ][ $key ]['args'],
		);
	}

	/**
	 * Run the saved arguments for one scheduled event without rescheduling it.
	 *
	 * @param string $id Encoded event identifier.
	 * @return true|string True on success or a translated error.
	 */
	public static function run_cron( $id ) {
		$event = self::get_event( $id );
		if ( ! $event ) {
			return __( 'Cron job not found.', 'cron-zombies' );
		}
		if ( ! has_action( $event['hook'] ) ) {
			return __( 'No callback is registered for this cron job.', 'cron-zombies' );
		}
		// Dispatch the existing scheduled hook; adding our prefix would change its registered callback.
		// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.DynamicHooknameFound -- The hook is resolved from the current WordPress cron array.
		do_action_ref_array( $event['hook'], array_values( $event['args'] ) );
		return true;
	}

	/**
	 * Unschedule only the event matching the supplied identifier.
	 *
	 * @param string $id Encoded event identifier.
	 * @return true|string True on success or a translated error.
	 */
	public static function delete_cron( $id ) {
		$event = self::get_event( $id );
		if ( ! $event ) {
			return __( 'Cron job not found.', 'cron-zombies' );
		}
		$result = wp_unschedule_event( $event['timestamp'], $event['hook'], $event['args'], true );
		return true === $result ? true : __( 'Failed to delete cron job.', 'cron-zombies' );
	}
}
