<?php
/**
 * One-time messages shown after an admin action.
 *
 * @package WPNewsSync\Receiver
 */

namespace WPNewsSync\Receiver;

defined( 'ABSPATH' ) || exit;

/**
 * Carries the outcome of an action (admin-post handlers redirect afterwards) to the next screen, per user.
 * Messages are plain text and escaped on output. Never put secrets in them.
 */
final class Flash {

	/**
	 * Adds a message for the current user.
	 *
	 * @param string $type    success, error, warning or info.
	 * @param string $message Plain text.
	 * @return void
	 */
	public static function add( string $type, string $message ): void {
		$type     = in_array( $type, array( 'success', 'error', 'warning', 'info' ), true ) ? $type : 'info';
		$messages = self::read();

		$messages[] = array(
			'type'    => $type,
			'message' => $message,
		);

		set_transient( self::key(), array_slice( $messages, -10 ), 5 * MINUTE_IN_SECONDS );
	}

	/**
	 * Returns and clears the current user's messages.
	 *
	 * @return array<int, array{type: string, message: string}>
	 */
	public static function take(): array {
		$messages = self::read();

		if ( $messages ) {
			delete_transient( self::key() );
		}

		return $messages;
	}

	/**
	 * Prints the messages as WordPress admin notices.
	 *
	 * @return void
	 */
	public static function render(): void {
		foreach ( self::take() as $item ) {
			printf(
				'<div class="notice notice-%1$s is-dismissible" role="%2$s"><p>%3$s</p></div>',
				esc_attr( $item['type'] ),
				esc_attr( 'error' === $item['type'] ? 'alert' : 'status' ),
				esc_html( $item['message'] )
			);
		}
	}

	/**
	 * Stored messages.
	 *
	 * @return array<int, array{type: string, message: string}>
	 */
	private static function read(): array {
		$messages = get_transient( self::key() );

		return is_array( $messages ) ? $messages : array();
	}

	/**
	 * Transient key of the current user.
	 *
	 * @return string
	 */
	private static function key(): string {
		return 'knsrcv_flash_' . get_current_user_id();
	}
}
