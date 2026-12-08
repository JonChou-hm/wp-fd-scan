<?php
/**
 * One-shot notice shown after an admin form redirects back.
 *
 * @package ADAComply_PDF_Connector
 */

defined( 'ABSPATH' ) || exit;

/**
 * Stored per user in a short transient.
 */
final class ADAComply_Admin_Notice {

	/**
	 * Save a notice for the current user.
	 *
	 * @param string $type    success|error|warning|info.
	 * @param string $message Text.
	 */
	public static function set( $type, $message ) {
		set_transient( self::key(), array( 'type' => $type, 'message' => $message ), 120 );
	}

	/**
	 * Take the notice (and forget it).
	 *
	 * @return array|null
	 */
	public static function take() {
		$notice = get_transient( self::key() );
		if ( false === $notice ) {
			return null;
		}
		delete_transient( self::key() );
		return is_array( $notice ) ? $notice : null;
	}

	/**
	 * Echo a notice box.
	 *
	 * @param array|null $notice Notice.
	 */
	public static function render( $notice ) {
		if ( empty( $notice['message'] ) ) {
			return;
		}
		$type = in_array( $notice['type'], array( 'success', 'error', 'warning', 'info' ), true ) ? $notice['type'] : 'info';
		printf(
			'<div class="notice notice-%1$s"><p>%2$s</p></div>',
			esc_attr( $type ),
			esc_html( $notice['message'] )
		);
	}

	/**
	 * Transient key.
	 *
	 * @return string
	 */
	private static function key() {
		return 'adacomply_notice_' . get_current_user_id();
	}
}
