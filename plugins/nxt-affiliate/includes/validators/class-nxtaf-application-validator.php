<?php
/**
 * Admin application validation rules.
 *
 * @package NXT_Affiliate
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class NXTAF_Application_Validator
 */
class NXTAF_Application_Validator {


	/**
	 * Validate list query arguments.
	 *
	 * @param  array $raw_input Raw input.
	 * @return array<string, mixed>
	 */
	public function validate_list_args( $raw_input ) {
		$raw_input      = is_array( $raw_input ) ? $raw_input : array();
		$allowed_status = array_merge( array_keys( NXTAF_Config::get_application_statuses() ), array( 'all' ) );
		$allowed_gender = array_keys( NXTAF_Config::get_gender_options() );
		$status         = isset( $raw_input['status'] ) ? sanitize_key( wp_unslash( (string) $raw_input['status'] ) ) : 'pending';
		$gender         = isset( $raw_input['gender'] ) ? sanitize_key( wp_unslash( (string) $raw_input['gender'] ) ) : '';

		if ( ! in_array( $status, $allowed_status, true ) ) {
			$status = 'pending';
		}

		if ( ! in_array( $gender, $allowed_gender, true ) ) {
			$gender = '';
		}

		$args = array(
			'status'         => $status,
			'search'         => isset( $raw_input['search'] ) ? NXTAF_Sanitizer::clean_text( $raw_input['search'] ) : '',
			'country_region' => isset( $raw_input['country_region'] ) ? NXTAF_Sanitizer::clean_text( $raw_input['country_region'] ) : '',
			'gender'         => $gender,
			'date_from'      => isset( $raw_input['date_from'] ) ? NXTAF_Sanitizer::clean_date( $raw_input['date_from'] ) : '',
			'date_to'        => isset( $raw_input['date_to'] ) ? NXTAF_Sanitizer::clean_date( $raw_input['date_to'] ) : '',
			'paged'          => isset( $raw_input['paged'] ) ? max( 1, absint( $raw_input['paged'] ) ) : 1,
			'per_page'       => NXTAF_Config::get_applications_per_page(),
		);

		if ( ! empty( $args['date_from'] ) && ! empty( $args['date_to'] ) && strtotime( $args['date_from'] ) > strtotime( $args['date_to'] ) ) {
			$temp              = $args['date_from'];
			$args['date_from'] = $args['date_to'];
			$args['date_to']   = $temp;
		}

		return $args;
	}

	/**
	 * Validate an application ID.
	 *
	 * @param  mixed $application_id Raw application ID.
	 * @return array<string, mixed>
	 */
	public function validate_application_id( $application_id ) {
		$application_id = absint( $application_id );

		if ( $application_id < 1 ) {
			return NXTAF_Response::error(
				__( 'Invalid application ID.', 'nxt-affiliate' ),
				array(
					'id' => __( 'A valid application ID is required.', 'nxt-affiliate' ),
				)
			);
		}

		return NXTAF_Response::success( '', array( 'id' => $application_id ) );
	}

	/**
	 * Validate a status transition.
	 *
	 * @param  string $current_status Current status.
	 * @param  string $new_status     Requested status.
	 * @return array<string, mixed>
	 */
	public function validate_status_transition( $current_status, $new_status ) {
		$statuses = array_keys( NXTAF_Config::get_application_statuses() );

		if ( ! in_array( $new_status, $statuses, true ) ) {
			return NXTAF_Response::error(
				__( 'Invalid application status.', 'nxt-affiliate' ),
				array(
					'status' => __( 'The selected status is not allowed.', 'nxt-affiliate' ),
				)
			);
		}

		if ( $current_status === $new_status ) {
			return NXTAF_Response::success(
				__( 'The application is already in that status.', 'nxt-affiliate' ),
				array(
					'status' => $new_status,
					'noop'   => true,
				)
			);
		}

		$allowed_transitions = array(
			'pending'      => array( 'pending_info', 'approved', 'rejected', 'blocked' ),
			'pending_info' => array( 'pending', 'approved', 'rejected', 'blocked' ),
			'approved'     => array( 'blocked' ),
			'rejected'     => array( 'pending_info', 'approved', 'blocked' ),
			'blocked'      => array( 'pending_info', 'rejected', 'approved' ),
		);
		$allowed_for_status  = isset( $allowed_transitions[ $current_status ] ) ? $allowed_transitions[ $current_status ] : array();

		if ( ! in_array( $new_status, $allowed_for_status, true ) ) {
			return NXTAF_Response::error(
				__( 'That status change is not allowed.', 'nxt-affiliate' ),
				array(
					'status' => __( 'The selected transition is not available for this application.', 'nxt-affiliate' ),
				)
			);
		}

		return NXTAF_Response::success(
			'',
			array(
				'status' => $new_status,
				'noop'   => false,
			)
		);
	}

	/**
	 * Validate an admin note.
	 *
	 * @param  mixed $note Raw note.
	 * @return array<string, mixed>
	 */
	public function validate_note( $note ) {
		$note = NXTAF_Sanitizer::clean_textarea( $note );

		if ( strlen( $note ) > 10000 ) {
			return NXTAF_Response::error(
				__( 'The note is too long.', 'nxt-affiliate' ),
				array(
					'note' => __( 'Admin notes must be 10,000 characters or fewer.', 'nxt-affiliate' ),
				)
			);
		}

		return NXTAF_Response::success( '', array( 'note' => $note ) );
	}

	/**
	 * Validate a status-action reason.
	 *
	 * @param  string $new_status Target status.
	 * @param  mixed  $reason     Raw reason.
	 * @return array<string, mixed>
	 */
	public function validate_status_reason( $new_status, $reason ) {
		$new_status      = sanitize_key( (string) $new_status );
		$reason          = trim( NXTAF_Sanitizer::clean_textarea( $reason ) );
		$requires_reason = in_array( $new_status, array( 'pending_info', 'rejected', 'blocked' ), true );

		if ( ! $requires_reason ) {
			return NXTAF_Response::success( '', array( 'reason' => '' ) );
		}

		if ( '' === $reason ) {
			return NXTAF_Response::error(
				__( 'A reason is required for this status change.', 'nxt-affiliate' ),
				array(
					'reason' => __( 'Enter a reason before continuing.', 'nxt-affiliate' ),
				)
			);
		}

		if ( strlen( $reason ) > 1000 ) {
			return NXTAF_Response::error(
				__( 'The reason is too long.', 'nxt-affiliate' ),
				array(
					'reason' => __( 'Reasons must be 1,000 characters or fewer.', 'nxt-affiliate' ),
				)
			);
		}

		return NXTAF_Response::success( '', array( 'reason' => $reason ) );
	}

	/**
	 * Validate a bulk action request.
	 *
	 * @param  mixed $action          Requested action.
	 * @param  mixed $application_ids Requested application IDs.
	 * @return array<string, mixed>
	 */
	public function validate_bulk_action( $action, $application_ids ) {
		$action          = sanitize_key( wp_unslash( (string) $action ) );
		$allowed_actions = array_keys( NXTAF_Config::get_bulk_actions() );
		$application_ids = is_array( $application_ids ) ? $application_ids : array();
		$ids             = array_values( array_filter( array_map( 'absint', $application_ids ) ) );

		if ( ! in_array( $action, $allowed_actions, true ) ) {
			return NXTAF_Response::error(
				__( 'Invalid bulk action.', 'nxt-affiliate' ),
				array(
					'action' => __( 'Select a valid bulk action.', 'nxt-affiliate' ),
				)
			);
		}

		if ( empty( $ids ) ) {
			return NXTAF_Response::error(
				__( 'No applications selected.', 'nxt-affiliate' ),
				array(
					'ids' => __( 'Select at least one application.', 'nxt-affiliate' ),
				)
			);
		}

		return NXTAF_Response::success(
			'',
			array(
				'action' => $action,
				'ids'    => $ids,
			)
		);
	}

	/**
	 * Sanitize visible table columns.
	 *
	 * @param  mixed $columns Raw columns.
	 * @return string[]
	 */
	public function sanitize_columns( $columns ) {
		$allowed_columns = array_keys( NXTAF_Config::get_available_columns() );
		$columns         = array_values( array_intersect( NXTAF_Sanitizer::clean_key_array( $columns ), $allowed_columns ) );

		if ( empty( $columns ) ) {
			$columns = NXTAF_Config::get_default_visible_columns();
		}

		if ( ! in_array( 'actions', $columns, true ) ) {
			$columns[] = 'actions';
		}

		return array_values( array_unique( $columns ) );
	}
}
