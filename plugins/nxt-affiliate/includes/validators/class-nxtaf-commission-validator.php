<?php
/**
 * Commission validation rules.
 *
 * @package NXT_Affiliate
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class NXTAF_Commission_Validator
 */
class NXTAF_Commission_Validator {


	/**
	 * Validate list query arguments.
	 *
	 * @param  array $raw_input Raw request values.
	 * @return array<string, mixed>
	 */
	public function validate_list_args( $raw_input ) {
		$raw_input       = is_array( $raw_input ) ? $raw_input : array();
		$allowed_tabs    = array_keys( NXTAF_Config::get_commission_tabs() );
		$allowed_status  = array_keys( NXTAF_Config::get_commission_statuses() );
		$allowed_sources = array_keys( NXTAF_Config::get_tracking_source_types() );
		$allowed_reasons = array_keys( NXTAF_Config::get_commission_reason_codes() );
		$tab             = isset( $raw_input['tab'] ) ? sanitize_key( wp_unslash( (string) $raw_input['tab'] ) ) : 'all';
		$status          = isset( $raw_input['status'] ) ? sanitize_key( wp_unslash( (string) $raw_input['status'] ) ) : '';
		$source_type     = isset( $raw_input['source_type'] ) ? sanitize_key( wp_unslash( (string) $raw_input['source_type'] ) ) : '';
		$reason_code     = isset( $raw_input['reason_code'] ) ? sanitize_key( wp_unslash( (string) $raw_input['reason_code'] ) ) : '';

		if ( ! in_array( $tab, $allowed_tabs, true ) ) {
			$tab = 'all';
		}

		if ( ! in_array( $status, $allowed_status, true ) ) {
			$status = '';
		}

		if ( ! in_array( $source_type, $allowed_sources, true ) ) {
			$source_type = '';
		}

		if ( ! in_array( $reason_code, $allowed_reasons, true ) ) {
			$reason_code = '';
		}

		$args = array(
			'tab'          => $tab,
			'search'       => isset( $raw_input['search'] ) ? NXTAF_Sanitizer::clean_text( $raw_input['search'] ) : '',
			'status'       => $status,
			'source_type'  => $source_type,
			'affiliate_id' => isset( $raw_input['affiliate_id'] ) ? absint( $raw_input['affiliate_id'] ) : 0,
			'date_from'    => isset( $raw_input['date_from'] ) ? NXTAF_Sanitizer::clean_date( $raw_input['date_from'] ) : '',
			'date_to'      => isset( $raw_input['date_to'] ) ? NXTAF_Sanitizer::clean_date( $raw_input['date_to'] ) : '',
			'reason_code'  => $reason_code,
			'paged'        => isset( $raw_input['paged'] ) ? max( 1, absint( $raw_input['paged'] ) ) : 1,
			'per_page'     => NXTAF_Config::get_commissions_per_page(),
		);

		if ( ! empty( $args['date_from'] ) && ! empty( $args['date_to'] ) && strtotime( $args['date_from'] ) > strtotime( $args['date_to'] ) ) {
			$temp              = $args['date_from'];
			$args['date_from'] = $args['date_to'];
			$args['date_to']   = $temp;
		}

		return $args;
	}

	/**
	 * Validate a commission ID.
	 *
	 * @param  mixed $commission_id Commission ID.
	 * @return array<string, mixed>
	 */
	public function validate_commission_id( $commission_id ) {
		$commission_id = absint( $commission_id );

		if ( $commission_id < 1 ) {
			return NXTAF_Response::error(
				__( 'Invalid commission ID.', 'nxt-affiliate' ),
				array(
					'id' => __( 'A valid commission ID is required.', 'nxt-affiliate' ),
				)
			);
		}

		return NXTAF_Response::success( '', array( 'id' => $commission_id ) );
	}

	/**
	 * Validate a commission action request.
	 *
	 * @param  mixed $commission_id         Commission ID.
	 * @param  mixed $action_type           Action type.
	 * @param  mixed $reason                Optional reason code.
	 * @param  mixed $notes                 Optional notes.
	 * @param  mixed $action_reason         Optional internal action reason.
	 * @param  bool  $require_action_reason Whether an action reason is required.
	 * @return array<string, mixed>
	 */
	public function validate_action_request( $commission_id, $action_type, $reason = '', $notes = '', $action_reason = '', $require_action_reason = false ) {
		$id_result = $this->validate_commission_id( $commission_id );

		if ( ! NXTAF_Response::is_success( $id_result ) ) {
			return $id_result;
		}

		$action_type     = sanitize_key( wp_unslash( (string) $action_type ) );
		$allowed_actions = array(
			'approve',
			'reject',
			'mark_paid',
			'invalidate',
		);

		if ( ! in_array( $action_type, $allowed_actions, true ) ) {
			return NXTAF_Response::error(
				__( 'Invalid commission action.', 'nxt-affiliate' ),
				array(
					'action' => __( 'A valid commission action is required.', 'nxt-affiliate' ),
				)
			);
		}

		$reason_code = sanitize_key( wp_unslash( (string) $reason ) );
		$allowed     = array_keys( NXTAF_Config::get_commission_reason_codes() );

		if ( '' !== $reason_code && ! in_array( $reason_code, $allowed, true ) ) {
			$reason_code = '';
		}

		$action_reason = trim( NXTAF_Sanitizer::clean_textarea( $action_reason ) );

		if ( $require_action_reason && in_array( $action_type, array( 'reject', 'invalidate' ), true ) && '' === $action_reason ) {
			return NXTAF_Response::error(
				__( 'An action reason is required.', 'nxt-affiliate' ),
				array(
					'action_reason' => __( 'Enter an internal action reason before continuing.', 'nxt-affiliate' ),
				)
			);
		}

		return NXTAF_Response::success(
			'',
			array(
				'id'            => absint( $id_result['data']['id'] ),
				'action_type'   => $action_type,
				'reason_code'   => $reason_code,
				'notes'         => NXTAF_Sanitizer::clean_textarea( $notes ),
				'action_reason' => $action_reason,
			)
		);
	}

	/**
	 * Validate a commission mark-paid request.
	 *
	 * @param  mixed $commission_id    Commission ID.
	 * @param  mixed $payment_method   Payment method.
	 * @param  mixed $reference_number Payment reference number.
	 * @param  mixed $notes            Optional notes.
	 * @return array<string, mixed>
	 */
	public function validate_mark_paid_request( $commission_id, $payment_method, $reference_number, $notes = '' ) {
		$id_result = $this->validate_commission_id( $commission_id );

		if ( ! NXTAF_Response::is_success( $id_result ) ) {
			return $id_result;
		}

		$payment_method = sanitize_key( wp_unslash( (string) $payment_method ) );

		if ( '' === $payment_method || ! isset( NXTAF_Config::get_payment_methods()[ $payment_method ] ) ) {
			return NXTAF_Response::error(
				__( 'Please select a payment method before marking this commission as paid.', 'nxt-affiliate' ),
				array(
					'payment_method' => __( 'Choose a valid payment method before settlement.', 'nxt-affiliate' ),
				)
			);
		}

		$reference_number = trim( NXTAF_Sanitizer::clean_text( $reference_number ) );

		if ( '' === $reference_number ) {
			return NXTAF_Response::error(
				__( 'A reference number is required before marking this commission as paid.', 'nxt-affiliate' ),
				array(
					'reference_number' => __( 'Enter a payment reference number.', 'nxt-affiliate' ),
				)
			);
		}

		return NXTAF_Response::success(
			'',
			array(
				'id'               => absint( $id_result['data']['id'] ),
				'payment_method'   => $payment_method,
				'reference_number' => $reference_number,
				'notes'            => NXTAF_Sanitizer::clean_textarea( $notes ),
			)
		);
	}

	/**
	 * Sanitize visible columns.
	 *
	 * @param  mixed $columns Raw columns.
	 * @return string[]
	 */
	public function sanitize_columns( $columns ) {
		$allowed_columns = array_keys( NXTAF_Config::get_commission_columns() );
		$columns         = array_values( array_intersect( NXTAF_Sanitizer::clean_key_array( $columns ), $allowed_columns ) );

		if ( empty( $columns ) ) {
			$columns = NXTAF_Config::get_default_commission_columns();
		}

		if ( ! in_array( 'actions', $columns, true ) ) {
			$columns[] = 'actions';
		}

		return array_values( array_unique( $columns ) );
	}
}
