<?php
/**
 * Stored state for the connector.
 *
 * @package EmailSendCheck
 */

defined( 'ABSPATH' ) || exit;

/**
 * Stored state: the connection, the connection window, rate limiting and the activity log.
 */
final class EmailSendCheck_State {

	const OPT_BINDING   = 'emailsendcheck_binding';           // array: site_id, connected_at
	const OPT_PAIRING   = 'emailsendcheck_pairing_opened_at'; // int timestamp; 0 = closed; absent = never opened
	const OPT_LOG       = 'emailsendcheck_log';
	const OPT_LAST_TEST = 'emailsendcheck_last_test';
	const OPT_UNBOUND   = 'emailsendcheck_unbound_at';        // int timestamp: last disconnected by the service
	const LOG_MAX       = 25;

	/* ---------- Lifecycle ---------- */

	/**
	 * Activation: a fresh install, or a reinstall after uninstall, gets a new connection window.
	 */
	public static function on_activate() {
		// A fresh install, or a reinstall after uninstall, gets a new pairing window.
		if ( ! self::get_binding() ) {
			self::open_pairing();
		}
	}

	/**
	 * Covers installs where the activation hook didn't run (e.g. each site in a
	 * network activation, or mu-plugin loaders): the connection window opens
	 * the first time an administrator opens that site's dashboard. Not on
	 * front-end requests, and not for admin-ajax calls made by visitors, so a
	 * site's window never opens without an admin.
	 */
	public static function maybe_open_initial_pairing() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}

		if ( false === get_option( self::OPT_PAIRING ) && ! self::get_binding() ) {
			self::open_pairing();
		}
	}

	/* ---------- Binding ---------- */

	/**
	 * The stored connection, if any.
	 *
	 * @return array|null
	 */
	public static function get_binding() {
		$b = get_option( self::OPT_BINDING );
		return ( is_array( $b ) && ! empty( $b['site_id'] ) ) ? $b : null;
	}

	/**
	 * Stores the connection and closes the connection window.
	 *
	 * @param string $site_id Site ID from the service.
	 */
	public static function bind( $site_id ) {
		update_option(
			self::OPT_BINDING,
			array(
				'site_id'      => $site_id,
				'connected_at' => time(),
			)
		);
		delete_option( self::OPT_UNBOUND );
		update_option( self::OPT_PAIRING, 0 );
	}

	/**
	 * Removes the connection at the service's request, leaving the
	 * connection window closed until an administrator opens it.
	 */
	public static function unbind() {
		delete_option( self::OPT_BINDING );
		delete_option( self::OPT_LAST_TEST );
		// So the Tools screen can say why the site isn't connected.
		update_option( self::OPT_UNBOUND, time(), false );
		// 0 = closed. Not deleted: an absent value would let
		// maybe_open_initial_pairing() open it on the next admin visit.
		update_option( self::OPT_PAIRING, 0 );
	}

	/**
	 * When the service last disconnected the site (an unbind), or 0. Cleared
	 * when the site connects again or the connection is reset.
	 *
	 * @return int
	 */
	public static function unbound_at() {
		return (int) get_option( self::OPT_UNBOUND, 0 );
	}

	/**
	 * Removes the connection and opens a new connection window.
	 */
	public static function reset() {
		delete_option( self::OPT_BINDING );
		delete_option( self::OPT_LAST_TEST );
		delete_option( self::OPT_UNBOUND );
		self::open_pairing();
	}

	/* ---------- Connection window ---------- */

	/**
	 * Opens the connection window from now.
	 */
	public static function open_pairing() {
		update_option( self::OPT_PAIRING, time() );
	}

	/**
	 * Whether the connection window is open.
	 *
	 * @return bool
	 */
	public static function pairing_open() {
		$opened = (int) get_option( self::OPT_PAIRING, 0 );
		return $opened > 0 && ( time() - $opened ) < EmailSendCheck_Config::PAIRING_WINDOW;
	}

	/**
	 * When the connection window closes.
	 *
	 * @return int Unix timestamp, or 0 if it was never opened.
	 */
	public static function pairing_closes_at() {
		$opened = (int) get_option( self::OPT_PAIRING, 0 );
		return $opened > 0 ? $opened + EmailSendCheck_Config::PAIRING_WINDOW : 0;
	}

	/* ---------- Rate limit and replay protection ---------- */

	/*
	 * Both are written straight to the options table with INSERT IGNORE and
	 * conditional UPDATEs, which the database applies one at a time. Two
	 * copies of a request arriving together can't both pass, as they could
	 * with get_transient() followed by set_transient(). (add_option() doesn't
	 * help: it writes with ON DUPLICATE KEY UPDATE, so both copies succeed.)
	 * The rows are never read through get_option(), so the options cache
	 * doesn't matter, and they aren't autoloaded.
	 */

	const MSG_PREFIX     = 'emailsendcheck_msg_';     // value: when the message ID may be forgotten
	const RL_SLOT_PREFIX = 'emailsendcheck_rl_slot_'; // value: when the slot was last used

	/**
	 * Counts one test email against the limit: at most tests_per_hour() in
	 * any 60 minutes (a sliding window, so not 2x the limit across the turn
	 * of an hour). Each slot holds the time of one send; a test takes a slot
	 * nobody has used in the last hour.
	 *
	 * @return bool False if the limit is already reached.
	 */
	public static function consume_rate_limit() {
		global $wpdb;

		$now = time();

		for ( $slot = 0; $slot < EmailSendCheck_Config::tests_per_hour(); $slot++ ) {
			$name = self::RL_SLOT_PREFIX . $slot;

			// A slot never used: take it by creating it.
			if ( self::insert_row( $name, $now ) ) {
				return true;
			}

			// A slot last used over an hour ago: take it, unless another request just did.
			$taken = $wpdb->query( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Must be atomic; see above.
				$wpdb->prepare(
					"UPDATE {$wpdb->options} SET option_value = %s WHERE option_name = %s AND CAST(option_value AS UNSIGNED) <= %d",
					(string) $now,
					$name,
					$now - HOUR_IN_SECONDS
				)
			);

			if ( 1 === $taken ) {
				return true;
			}
		}

		return false;
	}

	/**
	 * Returns true if this message id was already seen; otherwise records it.
	 * Also forgets IDs old enough that their timestamp would be refused anyway.
	 *
	 * @param string $message_id Message ID from the request.
	 * @return bool
	 */
	public static function is_replay( $message_id ) {
		global $wpdb;

		$now = time();

		$wpdb->query( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Pruning rows written directly; see above.
			$wpdb->prepare(
				"DELETE FROM {$wpdb->options} WHERE option_name LIKE %s AND CAST(option_value AS UNSIGNED) < %d LIMIT 100",
				$wpdb->esc_like( self::MSG_PREFIX ) . '%',
				$now
			)
		);

		$forget_at = $now + 2 * EmailSendCheck_Config::TIMESTAMP_TOLERANCE + 60;

		// Only the first copy creates the row. A failed write also counts as
		// a replay: refusing a request is safer than accepting one twice.
		return ! self::insert_row( self::MSG_PREFIX . md5( $message_id ), $forget_at );
	}

	/**
	 * Creates an option row if none exists with that name.
	 *
	 * @param string $name  Option name.
	 * @param int    $value Timestamp to store.
	 * @return bool True if this call created it.
	 */
	private static function insert_row( $name, $value ) {
		global $wpdb;

		$created = $wpdb->query( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Must be atomic; see above.
			$wpdb->prepare(
				"INSERT IGNORE INTO {$wpdb->options} (option_name, option_value, autoload) VALUES (%s, %s, 'no')",
				$name,
				(string) $value
			)
		);

		return 1 === $created;
	}

	/* ---------- Activity ---------- */

	/**
	 * Records when the last test email was sent.
	 */
	public static function record_test() {
		update_option( self::OPT_LAST_TEST, time(), false );
	}

	/**
	 * When the last test email was sent.
	 *
	 * @return int Unix timestamp, or 0.
	 */
	public static function last_test() {
		return (int) get_option( self::OPT_LAST_TEST, 0 );
	}

	/**
	 * Adds an entry to the activity log, keeping the most recent LOG_MAX.
	 *
	 * @param string $type   Request or action type.
	 * @param string $result Result code.
	 * @param string $detail Plain-text detail.
	 */
	public static function log( $type, $result, $detail = '' ) {
		$log = get_option( self::OPT_LOG, array() );
		if ( ! is_array( $log ) ) {
			$log = array();
		}
		array_unshift(
			$log,
			array(
				'time'   => time(),
				'type'   => (string) $type,
				'result' => (string) $result,
				'detail' => (string) $detail,
			)
		);
		update_option( self::OPT_LOG, array_slice( $log, 0, self::LOG_MAX ), false );
	}

	/**
	 * The activity log, newest first.
	 *
	 * @return array
	 */
	public static function get_log() {
		$log = get_option( self::OPT_LOG, array() );
		return is_array( $log ) ? $log : array();
	}
}
