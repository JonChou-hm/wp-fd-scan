<?php
/**
 * The last purges, for the settings page and the error notice.
 *
 * @package CDNShark_CDN
 */

defined( 'ABSPATH' ) || exit;

/**
 * A short log of purges (newest first).
 */
class CDNShark_CDN_Log {

	const OPTION = 'cdnshark_cdn_log';
	const KEEP   = 20;

	/**
	 * Record one purge.
	 *
	 * @param string $what    What was purged, for people.
	 * @param bool   $ok      Whether CDNShark accepted it.
	 * @param string $message CDNShark's answer or the error.
	 * @param int    $status  HTTP status (0 = not reached).
	 */
	public static function add( $what, $ok, $message, $status = 0 ) {
		$log = self::all();
		array_unshift(
			$log,
			array(
				'time'    => time(),
				'what'    => (string) $what,
				'ok'      => (bool) $ok,
				'message' => (string) $message,
				'status'  => (int) $status,
			)
		);
		update_option( self::OPTION, array_slice( $log, 0, self::KEEP ), false );
	}

	/**
	 * All entries, newest first.
	 *
	 * @return array<int, array<string, mixed>>
	 */
	public static function all() {
		$log = get_option( self::OPTION, array() );

		return is_array( $log ) ? $log : array();
	}

	/**
	 * The newest entry, if it failed in a way the owner must fix (token
	 * revoked, wrong domain): drives the admin notice.
	 *
	 * @return array<string, mixed>|null
	 */
	public static function blocking_error() {
		$log = self::all();
		if ( empty( $log[0] ) || $log[0]['ok'] ) {
			return null;
		}

		return in_array( (int) $log[0]['status'], array( 401, 403, 404 ), true ) ? $log[0] : null;
	}
}
