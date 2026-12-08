<?php
/**
 * One-time admin notices that survive a redirect.
 *
 * @package DisputeGuard\WooCommerce
 */

namespace DisputeGuard\WooCommerce\Admin;

defined( 'ABSPATH' ) || exit;

/**
 * Per-user flash notices stored in a short-lived transient.
 */
class Notices {

	const TRANSIENT_PREFIX = 'disputeguard_notices_';

	/**
	 * Queue a notice for the current user.
	 *
	 * @param string $type    success|error|warning|info.
	 * @param string $message Plain-text message.
	 */
	public function add( string $type, string $message ): void {
		$key       = self::TRANSIENT_PREFIX . get_current_user_id();
		$notices   = get_transient( $key );
		$notices   = is_array( $notices ) ? $notices : array();
		$notices[] = array(
			'type'    => in_array( $type, array( 'success', 'error', 'warning', 'info' ), true ) ? $type : 'info',
			'message' => $message,
		);
		set_transient( $key, $notices, 5 * MINUTE_IN_SECONDS );
	}

	/**
	 * Print and clear queued notices.
	 */
	public function render(): void {
		$key     = self::TRANSIENT_PREFIX . get_current_user_id();
		$notices = get_transient( $key );
		if ( ! is_array( $notices ) || empty( $notices ) ) {
			return;
		}
		delete_transient( $key );

		foreach ( $notices as $notice ) {
			printf(
				'<div class="notice notice-%1$s is-dismissible"><p>%2$s</p></div>',
				esc_attr( $notice['type'] ),
				esc_html( $notice['message'] )
			);
		}
	}
}
