<?php
/**
 * Tracking validation rules.
 *
 * @package NXT_Affiliate
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class NXTAF_Tracking_Validator
 */
class NXTAF_Tracking_Validator {


	/**
	 * Validate list query arguments.
	 *
	 * @param  array $raw_input Raw request values.
	 * @return array<string, mixed>
	 */
	public function validate_list_args( $raw_input ) {
		$raw_input       = is_array( $raw_input ) ? $raw_input : array();
		$allowed_tabs    = array_keys( NXTAF_Config::get_tracking_tabs() );
		$allowed_status  = array_keys( NXTAF_Config::get_tracking_statuses() );
		$allowed_sources = array_keys( NXTAF_Config::get_tracking_source_types() );
		$allowed_reasons = array_keys( NXTAF_Config::get_tracking_reason_codes() );
		$tab             = isset( $raw_input['tab'] ) ? sanitize_key( wp_unslash( (string) $raw_input['tab'] ) ) : 'coupon_attributions';
		$status          = isset( $raw_input['status'] ) ? sanitize_key( wp_unslash( (string) $raw_input['status'] ) ) : '';
		$source_type     = isset( $raw_input['source_type'] ) ? sanitize_key( wp_unslash( (string) $raw_input['source_type'] ) ) : '';
		$reason_code     = isset( $raw_input['reason_code'] ) ? sanitize_key( wp_unslash( (string) $raw_input['reason_code'] ) ) : '';

		if ( ! in_array( $tab, $allowed_tabs, true ) ) {
			$tab = 'coupon_attributions';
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
			'per_page'     => NXTAF_Config::get_tracking_per_page(),
		);

		if ( ! empty( $args['date_from'] ) && ! empty( $args['date_to'] ) && strtotime( $args['date_from'] ) > strtotime( $args['date_to'] ) ) {
			$temp              = $args['date_from'];
			$args['date_from'] = $args['date_to'];
			$args['date_to']   = $temp;
		}

		return $args;
	}

	/**
	 * Validate a tracking record ID.
	 *
	 * @param  mixed $tracking_id Tracking ID.
	 * @return array<string, mixed>
	 */
	public function validate_tracking_id( $tracking_id ) {
		$tracking_id = absint( $tracking_id );

		if ( $tracking_id < 1 ) {
			return NXTAF_Response::error(
				__( 'Invalid tracking ID.', 'nxt-affiliate' ),
				array(
					'id' => __( 'A valid tracking ID is required.', 'nxt-affiliate' ),
				)
			);
		}

		return NXTAF_Response::success( '', array( 'id' => $tracking_id ) );
	}

	/**
	 * Validate an invalidation request payload.
	 *
	 * @param  mixed $tracking_id Tracking ID.
	 * @param  mixed $reason      Optional reason code.
	 * @param  mixed $notes       Optional notes.
	 * @return array<string, mixed>
	 */
	public function validate_invalidation_request( $tracking_id, $reason = '', $notes = '' ) {
		$id_result = $this->validate_tracking_id( $tracking_id );

		if ( ! NXTAF_Response::is_success( $id_result ) ) {
			return $id_result;
		}

		$reason_code = sanitize_key( wp_unslash( (string) $reason ) );
		$allowed     = array_keys( NXTAF_Config::get_tracking_reason_codes() );

		if ( '' !== $reason_code && ! in_array( $reason_code, $allowed, true ) ) {
			$reason_code = '';
		}

		return NXTAF_Response::success(
			'',
			array(
				'id'          => absint( $id_result['data']['id'] ),
				'reason_code' => $reason_code,
				'notes'       => NXTAF_Sanitizer::clean_textarea( $notes ),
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
		$allowed_columns = array_keys( NXTAF_Config::get_tracking_columns() );
		$columns         = array_values( array_intersect( NXTAF_Sanitizer::clean_key_array( $columns ), $allowed_columns ) );

		if ( empty( $columns ) ) {
			$columns = NXTAF_Config::get_default_tracking_columns();
		}

		if ( ! in_array( 'actions', $columns, true ) ) {
			$columns[] = 'actions';
		}

		return array_values( array_unique( $columns ) );
	}
}
