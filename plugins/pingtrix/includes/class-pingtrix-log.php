<?php
/**
 * Delivery log: the last entries are kept in an option.
 *
 * @package Pingtrix
 */

defined( 'ABSPATH' ) || exit;

/**
 * Small ring log of sent and failed messages. Message texts are not stored.
 */
class Pingtrix_Log {

	const OPTION = 'pingtrix_log';

	/** Number of entries kept. */
	const SIZE = 50;

	/**
	 * Adds an entry.
	 *
	 * @param string $event   Event key.
	 * @param string $channel Channel key.
	 * @param bool   $ok      Whether the message was delivered.
	 * @param string $note    Error text or extra information.
	 * @param int    $attempt Attempt number.
	 */
	public static function add( $event, $channel, $ok, $note = '', $attempt = 1 ) {
		$log = self::all();
		array_unshift(
			$log,
			array(
				'time'    => time(),
				'event'   => sanitize_key( $event ),
				'channel' => sanitize_key( $channel ),
				'ok'      => $ok ? 1 : 0,
				'note'    => function_exists( 'mb_substr' ) ? mb_substr( (string) $note, 0, 300 ) : substr( (string) $note, 0, 300 ),
				'attempt' => (int) $attempt,
			)
		);
		update_option( self::OPTION, array_slice( $log, 0, self::SIZE ), false );
	}

	/**
	 * All entries, newest first.
	 *
	 * @return array
	 */
	public static function all() {
		$log = get_option( self::OPTION, array() );
		return is_array( $log ) ? $log : array();
	}

	/**
	 * Clears the log.
	 */
	public static function clear() {
		update_option( self::OPTION, array(), false );
	}
}
