<?php
/**
 * Inbox actor resolver (WP user or portal viewer).
 *
 * @package SobiForms
 */

defined( 'ABSPATH' ) || exit;

/**
 * Resolves the current inbox actor (WP user or portal viewer).
 */
final class Sobiforms_Inbox_Actor {

	/**
	 * Get the current actor.
	 *
	 * @return Sobiforms_Portal_Actor|null
	 */
	public static function current() {
		// Prefer an active portal session so ACL stays revoke-safe on the portal surface.
		if ( Sobiforms_Inbox_Pro_Settings::portal_enabled() ) {
			$viewer = Sobiforms_Portal_Auth::get_session_viewer();
			if ( $viewer ) {
				$form_ids = isset( $viewer['form_ids'] ) ? json_decode( (string) $viewer['form_ids'], true ) : array();
				if ( ! is_array( $form_ids ) ) {
					$form_ids = array();
				}

				$allowed_form_ids = ( 'all' === $viewer['scope'] ) ? null : array_map( 'absint', $form_ids );

				return new Sobiforms_Portal_Actor(
					'portal_viewer',
					$viewer['email'],
					$viewer['email'],
					$viewer['email'],
					$allowed_form_ids,
					Sobiforms_Inbox_Pro_Settings::portal_export_enabled()
				);
			}
		}

		if ( is_user_logged_in() && Sobiforms_Capabilities::can_manage_submissions() ) {
			$user = wp_get_current_user();
			return new Sobiforms_Portal_Actor(
				'wp_user',
				$user->ID,
				$user->user_email,
				$user->display_name,
				null // v1: WP staff with submissions cap see all forms.
			);
		}

		return null;
	}

	/**
	 * Check if current request has portal access (any actor).
	 *
	 * @return bool
	 */
	public static function has_access() {
		return null !== self::current();
	}

	/**
	 * Require portal access (die if not authorized).
	 */
	public static function require_access() {
		if ( ! self::has_access() ) {
			wp_send_json_error(
				array( 'message' => __( 'Unauthorized', 'sobi-forms' ) ),
				403
			);
		}
	}

	/**
	 * WordPress user id for timeline rows (0 for portal viewers).
	 *
	 * @param Sobiforms_Portal_Actor|null $actor Actor.
	 * @return int
	 */
	public static function timeline_user_id( $actor = null ) {
		$actor = $actor ? $actor : self::current();
		if ( ! $actor || $actor->is_portal_viewer() ) {
			return 0;
		}
		return absint( $actor->get_id() );
	}

	/**
	 * Extra payload fields identifying a portal viewer author.
	 *
	 * @param Sobiforms_Portal_Actor|null $actor Actor.
	 * @return array<string, string>
	 */
	public static function author_payload_fields( $actor = null ) {
		$actor = $actor ? $actor : self::current();
		if ( ! $actor || ! $actor->is_portal_viewer() ) {
			return array();
		}

		return array(
			'authorEmail' => $actor->get_email(),
			'authorName'  => $actor->get_display_name(),
		);
	}

	/**
	 * Require actor can access a submission's form.
	 *
	 * @param int                         $submission_id Submission ID.
	 * @param Sobiforms_Portal_Actor|null $actor         Actor.
	 * @return array<string, mixed>|null Submission row, or null after sending error.
	 */
	public static function require_submission_access( $submission_id, $actor = null ) {
		$actor = $actor ? $actor : self::current();
		if ( ! $actor ) {
			wp_send_json_error( array( 'message' => __( 'Unauthorized', 'sobi-forms' ) ), 403 );
			return null;
		}

		$submission_id = absint( $submission_id );
		$row           = $submission_id ? Sobiforms_Submission_Store::get_by_id( $submission_id ) : null;
		if ( ! $row ) {
			wp_send_json_error( array( 'message' => __( 'Submission not found.', 'sobi-forms' ) ), 404 );
			return null;
		}

		if ( ! $actor->can_access_form( (int) $row['form_id'] ) ) {
			wp_send_json_error( array( 'message' => __( 'Access denied.', 'sobi-forms' ) ), 403 );
			return null;
		}

		return $row;
	}
}
