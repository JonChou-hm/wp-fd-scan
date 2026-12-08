<?php
/**
 * Payment validation rules.
 *
 * @package NXT_Affiliate
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class NXTAF_Payment_Validator
 */
class NXTAF_Payment_Validator {


	/**
	 * Validate payment list query arguments.
	 *
	 * @param  array $raw_input Raw request values.
	 * @return array<string, mixed>
	 */
	public function validate_list_args( $raw_input ) {
		$raw_input        = is_array( $raw_input ) ? $raw_input : array();
		$allowed_tabs     = array_keys( NXTAF_Config::get_payment_tabs() );
		$allowed_statuses = array_keys( NXTAF_Config::get_payment_statuses() );
		$allowed_methods  = array_keys( NXTAF_Config::get_payment_methods() );
		$tab              = isset( $raw_input['tab'] ) ? sanitize_key( wp_unslash( (string) $raw_input['tab'] ) ) : 'all';
		$status           = isset( $raw_input['status'] ) ? sanitize_key( wp_unslash( (string) $raw_input['status'] ) ) : '';
		$payment_method   = isset( $raw_input['payment_method'] ) ? sanitize_key( wp_unslash( (string) $raw_input['payment_method'] ) ) : '';

		if ( ! in_array( $tab, $allowed_tabs, true ) ) {
			$tab = 'all';
		}

		if ( ! in_array( $status, $allowed_statuses, true ) ) {
			$status = '';
		}

		if ( ! in_array( $payment_method, $allowed_methods, true ) ) {
			$payment_method = '';
		}

		$args = array(
			'tab'            => $tab,
			'search'         => isset( $raw_input['search'] ) ? NXTAF_Sanitizer::clean_text( $raw_input['search'] ) : '',
			'status'         => $status,
			'payment_method' => $payment_method,
			'affiliate_id'   => isset( $raw_input['affiliate_id'] ) ? absint( $raw_input['affiliate_id'] ) : 0,
			'currency'       => isset( $raw_input['currency'] ) ? strtoupper( NXTAF_Sanitizer::clean_text( $raw_input['currency'] ) ) : '',
			'date_from'      => isset( $raw_input['date_from'] ) ? NXTAF_Sanitizer::clean_date( $raw_input['date_from'] ) : '',
			'date_to'        => isset( $raw_input['date_to'] ) ? NXTAF_Sanitizer::clean_date( $raw_input['date_to'] ) : '',
			'paged'          => isset( $raw_input['paged'] ) ? max( 1, absint( $raw_input['paged'] ) ) : 1,
			'per_page'       => NXTAF_Config::get_payments_per_page(),
		);

		if ( ! empty( $args['date_from'] ) && ! empty( $args['date_to'] ) && strtotime( $args['date_from'] ) > strtotime( $args['date_to'] ) ) {
			$temp              = $args['date_from'];
			$args['date_from'] = $args['date_to'];
			$args['date_to']   = $temp;
		}

		return $args;
	}

	/**
	 * Validate eligible-commission workspace query arguments.
	 *
	 * @param  array $raw_input Raw request values.
	 * @return array<string, mixed>
	 */
	public function validate_workspace_args( $raw_input ) {
		$raw_input = is_array( $raw_input ) ? $raw_input : array();
		$args      = array(
			'search'       => isset( $raw_input['search'] ) ? NXTAF_Sanitizer::clean_text( $raw_input['search'] ) : '',
			'affiliate_id' => isset( $raw_input['affiliate_id'] ) ? absint( $raw_input['affiliate_id'] ) : 0,
			'currency'     => isset( $raw_input['currency'] ) ? strtoupper( NXTAF_Sanitizer::clean_text( $raw_input['currency'] ) ) : '',
			'date_from'    => isset( $raw_input['date_from'] ) ? NXTAF_Sanitizer::clean_date( $raw_input['date_from'] ) : '',
			'date_to'      => isset( $raw_input['date_to'] ) ? NXTAF_Sanitizer::clean_date( $raw_input['date_to'] ) : '',
			'paged'        => isset( $raw_input['paged'] ) ? max( 1, absint( $raw_input['paged'] ) ) : 1,
			'per_page'     => NXTAF_Config::get_payment_workspace_per_page(),
		);

		if ( ! empty( $args['date_from'] ) && ! empty( $args['date_to'] ) && strtotime( $args['date_from'] ) > strtotime( $args['date_to'] ) ) {
			$temp              = $args['date_from'];
			$args['date_from'] = $args['date_to'];
			$args['date_to']   = $temp;
		}

		return $args;
	}

	/**
	 * Validate and sanitize one payment ID.
	 *
	 * @param  mixed $payment_id Payment ID.
	 * @return array<string, mixed>
	 */
	public function validate_payment_id( $payment_id ) {
		$payment_id = absint( $payment_id );

		if ( $payment_id < 1 ) {
			return NXTAF_Response::error(
				__( 'Invalid payment ID.', 'nxt-affiliate' ),
				array(
					'id' => __( 'A valid payment ID is required.', 'nxt-affiliate' ),
				)
			);
		}

		return NXTAF_Response::success( '', array( 'id' => $payment_id ) );
	}

	/**
	 * Validate payment creation input.
	 *
	 * @param  array $raw_input Raw POST payload.
	 * @return array<string, mixed>
	 */
	public function validate_create_request( $raw_input ) {
		$raw_input         = is_array( $raw_input ) ? $raw_input : array();
		$selected_ids      = $this->sanitize_id_list( isset( $raw_input['commission_ids'] ) ? $raw_input['commission_ids'] : array() );
		$select_all        = ! empty( $raw_input['select_all_matching'] );
		$adjustment_amount = $this->sanitize_decimal( isset( $raw_input['adjustment_amount'] ) ? $raw_input['adjustment_amount'] : 0 );
		$adjustment_reason = trim( NXTAF_Sanitizer::clean_textarea( isset( $raw_input['adjustment_reason'] ) ? $raw_input['adjustment_reason'] : '' ) );
		$notes             = NXTAF_Sanitizer::clean_textarea( isset( $raw_input['notes'] ) ? $raw_input['notes'] : '' );
		$filters           = $this->validate_workspace_args(
			array(
				'search'       => isset( $raw_input['filter_search'] ) ? $raw_input['filter_search'] : '',
				'affiliate_id' => isset( $raw_input['filter_affiliate_id'] ) ? $raw_input['filter_affiliate_id'] : 0,
				'currency'     => isset( $raw_input['filter_currency'] ) ? $raw_input['filter_currency'] : '',
				'date_from'    => isset( $raw_input['filter_date_from'] ) ? $raw_input['filter_date_from'] : '',
				'date_to'      => isset( $raw_input['filter_date_to'] ) ? $raw_input['filter_date_to'] : '',
			)
		);

		$payment_method_result = $this->validate_payment_method_input(
			isset( $raw_input['payment_method'] ) ? $raw_input['payment_method'] : '',
			true
		);

		if ( ! NXTAF_Response::is_success( $payment_method_result ) ) {
			return $payment_method_result;
		}

		if ( ! $select_all && empty( $selected_ids ) ) {
			return NXTAF_Response::error(
				__( 'Select at least one eligible commission before creating payments.', 'nxt-affiliate' ),
				array(
					'commission_ids' => __( 'Choose one or more eligible commissions, or select all matching results.', 'nxt-affiliate' ),
				)
			);
		}

		if ( 0.0 !== $adjustment_amount && '' === $adjustment_reason ) {
			return NXTAF_Response::error(
				__( 'An adjustment reason is required when the adjustment amount is not zero.', 'nxt-affiliate' ),
				array(
					'adjustment_reason' => __( 'Enter a reason for this payout adjustment.', 'nxt-affiliate' ),
				)
			);
		}

		return NXTAF_Response::success(
			'',
			array(
				'commission_ids'      => $selected_ids,
				'select_all_matching' => $select_all,
				'filters'             => $filters,
				'payment_method'      => $payment_method_result['data']['payment_method'],
				'adjustment_amount'   => $adjustment_amount,
				'adjustment_reason'   => $adjustment_reason,
				'notes'               => $notes,
			)
		);
	}

	/**
	 * Validate draft-payment update input.
	 *
	 * @param  array $raw_input Raw request payload.
	 * @return array<string, mixed>
	 */
	public function validate_draft_update_request( $raw_input ) {
		$raw_input = is_array( $raw_input ) ? $raw_input : array();
		$id_result = $this->validate_payment_id( isset( $raw_input['payment_id'] ) ? $raw_input['payment_id'] : 0 );

		if ( ! NXTAF_Response::is_success( $id_result ) ) {
			return $id_result;
		}

		$payment_method_result = $this->validate_payment_method_input(
			isset( $raw_input['payment_method'] ) ? $raw_input['payment_method'] : '',
			true
		);

		if ( ! NXTAF_Response::is_success( $payment_method_result ) ) {
			return $payment_method_result;
		}

		return NXTAF_Response::success(
			'',
			array(
				'id'                => absint( $id_result['data']['id'] ),
				'payment_method'    => $payment_method_result['data']['payment_method'],
				'adjustment_amount' => $this->sanitize_decimal( isset( $raw_input['adjustment_amount'] ) ? $raw_input['adjustment_amount'] : 0 ),
				'adjustment_reason' => trim( NXTAF_Sanitizer::clean_textarea( isset( $raw_input['adjustment_reason'] ) ? $raw_input['adjustment_reason'] : '' ) ),
				'notes'             => NXTAF_Sanitizer::clean_textarea( isset( $raw_input['notes'] ) ? $raw_input['notes'] : '' ),
			)
		);
	}

	/**
	 * Validate mark-paid input.
	 *
	 * @param  mixed $payment_id       Payment ID.
	 * @param  mixed $payment_method   Payment method.
	 * @param  mixed $reference_number Reference number.
	 * @param  mixed $notes            Optional note.
	 * @return array<string, mixed>
	 */
	public function validate_mark_paid_request( $payment_id, $payment_method, $reference_number, $notes = '' ) {
		$id_result = $this->validate_payment_id( $payment_id );

		if ( ! NXTAF_Response::is_success( $id_result ) ) {
			return $id_result;
		}

		$payment_method_result = $this->validate_payment_method_input( $payment_method, false );

		if ( ! NXTAF_Response::is_success( $payment_method_result ) ) {
			return NXTAF_Response::error(
				__( 'Please select a payment method before marking this payment as paid.', 'nxt-affiliate' ),
				array(
					'payment_method' => __( 'Choose a valid payment method before settlement.', 'nxt-affiliate' ),
				)
			);
		}

		$reference_number = trim( NXTAF_Sanitizer::clean_text( $reference_number ) );

		if ( '' === $reference_number ) {
			return NXTAF_Response::error(
				__( 'A reference number is required before marking this payment as paid.', 'nxt-affiliate' ),
				array(
					'reference_number' => __( 'Enter a payment reference number.', 'nxt-affiliate' ),
				)
			);
		}

		return NXTAF_Response::success(
			'',
			array(
				'id'               => absint( $id_result['data']['id'] ),
				'payment_method'   => $payment_method_result['data']['payment_method'],
				'reference_number' => $reference_number,
				'notes'            => NXTAF_Sanitizer::clean_textarea( $notes ),
			)
		);
	}

	/**
	 * Validate move-to-hold input.
	 *
	 * @param  mixed $payment_id Payment ID.
	 * @param  mixed $reason     Hold reason.
	 * @return array<string, mixed>
	 */
	public function validate_hold_request( $payment_id, $reason ) {
		$id_result = $this->validate_payment_id( $payment_id );

		if ( ! NXTAF_Response::is_success( $id_result ) ) {
			return $id_result;
		}

		$reason = trim( NXTAF_Sanitizer::clean_textarea( $reason ) );

		if ( '' === $reason ) {
			return NXTAF_Response::error(
				__( 'A hold reason is required before moving this payment to Hold.', 'nxt-affiliate' ),
				array(
					'hold_reason' => __( 'Enter the internal reason for putting this payout on hold.', 'nxt-affiliate' ),
				)
			);
		}

		return NXTAF_Response::success(
			'',
			array(
				'id'          => absint( $id_result['data']['id'] ),
				'hold_reason' => $reason,
			)
		);
	}

	/**
	 * Validate resume-from-hold input.
	 *
	 * @param  mixed $payment_id Payment ID.
	 * @return array<string, mixed>
	 */
	public function validate_resume_request( $payment_id ) {
		return $this->validate_payment_id( $payment_id );
	}

	/**
	 * Validate cancel-payment input.
	 *
	 * @param  mixed $payment_id Payment ID.
	 * @param  mixed $reason     Optional cancellation note.
	 * @return array<string, mixed>
	 */
	public function validate_cancel_request( $payment_id, $reason = '' ) {
		$id_result = $this->validate_payment_id( $payment_id );

		if ( ! NXTAF_Response::is_success( $id_result ) ) {
			return $id_result;
		}

		return NXTAF_Response::success(
			'',
			array(
				'id'     => absint( $id_result['data']['id'] ),
				'reason' => NXTAF_Sanitizer::clean_textarea( $reason ),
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
		$allowed_columns = array_keys( NXTAF_Config::get_payment_columns() );
		$columns         = array_values( array_intersect( NXTAF_Sanitizer::clean_key_array( $columns ), $allowed_columns ) );

		if ( empty( $columns ) ) {
			$columns = NXTAF_Config::get_default_payment_columns();
		}

		if ( ! in_array( 'actions', $columns, true ) ) {
			$columns[] = 'actions';
		}

		return array_values( array_unique( $columns ) );
	}

	/**
	 * Sanitize a list of integer IDs.
	 *
	 * @param  mixed $ids Raw IDs.
	 * @return int[]
	 */
	protected function sanitize_id_list( $ids ) {
		return array_values( array_filter( array_map( 'absint', (array) $ids ) ) );
	}

	/**
	 * Sanitize a decimal value.
	 *
	 * @param  mixed $value Raw decimal.
	 * @return float
	 */
	protected function sanitize_decimal( $value ) {
		if ( is_string( $value ) ) {
			$value = str_replace( ',', '', wp_unslash( $value ) );
		}

		if ( ! is_numeric( $value ) ) {
			return 0.0;
		}

		return round( (float) $value, 6 );
	}

	/**
	 * Validate an optional payment-method value.
	 *
	 * @param  mixed $payment_method Raw payment method.
	 * @param  bool  $allow_blank    Whether an empty value is allowed.
	 * @return array<string, mixed>
	 */
	protected function validate_payment_method_input( $payment_method, $allow_blank = false ) {
		$payment_method = sanitize_key( wp_unslash( (string) $payment_method ) );

		if ( '' === $payment_method && $allow_blank ) {
			return NXTAF_Response::success( '', array( 'payment_method' => '' ) );
		}

		if ( isset( NXTAF_Config::get_payment_methods()[ $payment_method ] ) ) {
			return NXTAF_Response::success( '', array( 'payment_method' => $payment_method ) );
		}

		return NXTAF_Response::error(
			__( 'Select a valid payment method.', 'nxt-affiliate' ),
			array(
				'payment_method' => __( 'Choose a valid payment method or leave it blank for a draft default.', 'nxt-affiliate' ),
			)
		);
	}
}
