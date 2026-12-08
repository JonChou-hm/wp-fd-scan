<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Closes the biggest gap in the existing localStorage-only favorites
 * system: for a logged-in visitor, favorites also persist to their
 * user account (as user meta), so starting a list on one device and
 * finishing it on another actually works. Guests are entirely
 * unaffected - they keep the existing browser-only behavior.
 *
 * Design: the client (script.js) remains the source of truth for "what
 * just happened" (a click just added/removed one ID), since that's
 * instant and needs no round trip. This class only ever receives the
 * client's CURRENT full list and persists it, or is asked to return
 * the account's stored list so the client can merge it in - it never
 * tries to diff/reconcile itself, which keeps the logic on both ends
 * simple and avoids any risk of racing/clobbering between devices
 * (last full list saved wins, same as the localStorage model already
 * used for guests).
 */
class WPNED_Namelist_Sync {

	private static $instance = null;

	const USER_META_KEY = '_wpned_namelist';
	const GET_ACTION     = 'wpned_get_namelist';
	const SAVE_ACTION    = 'wpned_save_namelist';
	const NONCE_ACTION   = 'wpned_namelist_nonce';
	const MAX_IDS        = 2000; // matches the outer bound of the favorites_cap setting's own range

	public static function instance() {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}
		return self::$instance;
	}

	private function __construct() {
		add_action( 'wp_ajax_' . self::GET_ACTION, array( $this, 'ajax_get_namelist' ) );
		add_action( 'wp_ajax_' . self::SAVE_ACTION, array( $this, 'ajax_save_namelist' ) );
		// Deliberately no wp_ajax_nopriv_ hooks - this feature only
		// exists for logged-in visitors; guests keep the existing
		// localStorage-only behavior untouched.
	}

	/**
	 * Returns the current visitor's saved-on-their-account ID list, so
	 * the client can merge it with whatever is in localStorage.
	 */
	public function ajax_get_namelist() {
		check_ajax_referer( self::NONCE_ACTION, 'nonce' );

		if ( ! is_user_logged_in() ) {
			wp_send_json_error( array( 'message' => __( 'Not logged in.', 'estasoft-name-catalog' ) ), 403 );
		}

		wp_send_json_success( array( 'ids' => self::get_stored_ids( get_current_user_id() ) ) );
	}

	/**
	 * Persists the client's current full ID list to the visitor's
	 * account, replacing whatever was stored before - the client only
	 * ever calls this right after it has already updated its own
	 * localStorage, so both stay in sync.
	 */
	public function ajax_save_namelist() {
		check_ajax_referer( self::NONCE_ACTION, 'nonce' );

		if ( ! is_user_logged_in() ) {
			wp_send_json_error( array( 'message' => __( 'Not logged in.', 'estasoft-name-catalog' ) ), 403 );
		}

		$raw_ids = array();
		if ( ! empty( $_POST['ids'] ) && is_array( $_POST['ids'] ) ) {
			// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.MissingUnslash, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- sanitize_id_list() immediately below casts every element with absint().
			$raw_ids = wp_unslash( $_POST['ids'] );
		}

		$ids = self::sanitize_id_list( $raw_ids );

		update_user_meta( get_current_user_id(), self::USER_META_KEY, $ids );

		wp_send_json_success( array( 'ids' => $ids ) );
	}

	/**
	 * @param int $user_id
	 * @return string[] Post IDs as strings (matching the string IDs
	 *                   localStorage already stores everywhere else).
	 */
	private static function get_stored_ids( $user_id ) {
		$stored = get_user_meta( $user_id, self::USER_META_KEY, true );
		if ( ! is_array( $stored ) ) {
			return array();
		}
		return self::sanitize_id_list( $stored );
	}

	/**
	 * @param array $raw
	 * @return string[]
	 */
	private static function sanitize_id_list( $raw ) {
		$ids = array();
		foreach ( (array) $raw as $raw_id ) {
			$id = absint( $raw_id );
			if ( $id > 0 ) {
				$ids[] = (string) $id;
			}
		}
		return array_slice( array_values( array_unique( $ids ) ), 0, self::MAX_IDS );
	}
}
