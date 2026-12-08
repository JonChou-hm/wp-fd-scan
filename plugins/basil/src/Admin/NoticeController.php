<?php
/**
 * Persistent administration notice dismissal.
 *
 * @package BasilCache
 */

declare(strict_types=1);

namespace BasilCache\Admin;

/**
 * Registers the local dismissal asset and stores allowlisted notice choices per user.
 */
final class NoticeController {

	public const NOTICE_CONFIGURED = 'configured-cache-v1';

	private const AJAX_ACTION  = 'basil_cache_dismiss_notice';
	private const NONCE_ACTION = 'basil_cache_dismiss_notice';
	private const META_KEY     = 'basil_cache_dismissed_notices_v1';
	private const SCRIPT       = 'basil_cache_notice_dismissal';

	/**
	 * Register administration hooks.
	 */
	public function register(): void {
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue_asset' ) );
		add_action( 'wp_ajax_' . self::AJAX_ACTION, array( $this, 'dismiss' ) );
	}

	/**
	 * Load the small local dismissal helper for administrators.
	 */
	public function enqueue_asset(): void {
		if (
			! current_user_can( 'manage_options' )
			|| ! defined( 'BASIL_CACHE_FILE' )
			|| ! defined( 'BASIL_CACHE_VERSION' )
		) {
			return;
		}

		wp_enqueue_script(
			self::SCRIPT,
			plugins_url( 'assets/admin/notices.js', BASIL_CACHE_FILE ),
			array(),
			BASIL_CACHE_VERSION,
			true
		);
		wp_localize_script(
			self::SCRIPT,
			'basil_cache_notice_dismissal',
			array(
				'action'  => self::AJAX_ACTION,
				'ajaxUrl' => admin_url( 'admin-ajax.php' ),
				'nonce'   => wp_create_nonce( self::NONCE_ACTION ),
			)
		);
	}

	/**
	 * Persist one protected dismissal request for the current administrator.
	 */
	public function dismiss(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( null, 403 );
		}

		check_ajax_referer( self::NONCE_ACTION, 'basil_cache_nonce' );
		$notice = isset( $_POST['basil_cache_notice'] )
			&& is_string( $_POST['basil_cache_notice'] )
			? sanitize_key( wp_unslash( $_POST['basil_cache_notice'] ) )
			: '';
		if ( ! $this->record_dismissal( get_current_user_id(), $notice ) ) {
			wp_send_json_error( null, 400 );
		}

		wp_send_json_success();
	}

	/**
	 * Determine whether the current user dismissed an allowlisted notice.
	 *
	 * @param string $notice Allowlisted stable notice identifier.
	 */
	public function is_dismissed( string $notice ): bool {
		$user_id = get_current_user_id();
		if ( 0 >= $user_id || ! $this->is_allowed( $notice ) ) {
			return false;
		}

		$dismissed = get_user_meta( $user_id, self::META_KEY, true );

		return is_array( $dismissed ) && in_array( $notice, $dismissed, true );
	}

	/**
	 * Record one allowlisted choice without accepting arbitrary metadata.
	 *
	 * @param int    $user_id Positive WordPress user ID.
	 * @param string $notice  Allowlisted stable notice identifier.
	 */
	public function record_dismissal( int $user_id, string $notice ): bool {
		if ( 0 >= $user_id || ! $this->is_allowed( $notice ) ) {
			return false;
		}

		$stored    = get_user_meta( $user_id, self::META_KEY, true );
		$dismissed = is_array( $stored )
			? array_values( array_filter( $stored, 'is_string' ) )
			: array();
		if ( in_array( $notice, $dismissed, true ) ) {
			return true;
		}

		$dismissed[] = $notice;

		return false !== update_user_meta( $user_id, self::META_KEY, $dismissed );
	}

	/**
	 * Remove Basil's exact dismissal metadata from every user during uninstall.
	 */
	public static function remove_all(): bool {
		return delete_metadata( 'user', 0, self::META_KEY, '', true );
	}

	/**
	 * Restrict persistence to notice identifiers owned by this version.
	 *
	 * @param string $notice Candidate identifier.
	 */
	private function is_allowed( string $notice ): bool {
		return self::NOTICE_CONFIGURED === $notice;
	}
}
