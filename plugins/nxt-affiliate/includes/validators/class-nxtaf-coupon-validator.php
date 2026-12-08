<?php
/**
 * Coupon mapping validation rules.
 *
 * @package NXT_Affiliate
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class NXTAF_Coupon_Validator
 */
class NXTAF_Coupon_Validator {


	/**
	 * Validate list query arguments.
	 *
	 * @param  array $raw_input Raw request values.
	 * @return array<string, mixed>
	 */
	public function validate_list_args( $raw_input ) {
		$raw_input        = is_array( $raw_input ) ? $raw_input : array();
		$allowed_tabs     = array_keys( NXTAF_Config::get_coupon_tabs() );
		$allowed_statuses = array_keys( NXTAF_Config::get_coupon_mapping_statuses() );
		$allowed_wc       = array_keys( NXTAF_Config::get_coupon_status_snapshots() );
		$allowed_expiry   = array_keys( NXTAF_Config::get_coupon_expiry_states() );
		$tab              = isset( $raw_input['tab'] ) ? sanitize_key( wp_unslash( (string) $raw_input['tab'] ) ) : 'all';
		$mapping_status   = isset( $raw_input['mapping_status'] ) ? sanitize_key( wp_unslash( (string) $raw_input['mapping_status'] ) ) : '';
		$coupon_status    = isset( $raw_input['coupon_status'] ) ? sanitize_key( wp_unslash( (string) $raw_input['coupon_status'] ) ) : '';
		$expiry_state     = isset( $raw_input['expiry_state'] ) ? sanitize_key( wp_unslash( (string) $raw_input['expiry_state'] ) ) : '';
		$discount_type    = isset( $raw_input['discount_type'] ) ? sanitize_key( wp_unslash( (string) $raw_input['discount_type'] ) ) : '';

		if ( ! in_array( $tab, $allowed_tabs, true ) ) {
			$tab = 'all';
		}

		if ( ! in_array( $mapping_status, $allowed_statuses, true ) ) {
			$mapping_status = '';
		}

		if ( ! in_array( $coupon_status, $allowed_wc, true ) ) {
			$coupon_status = '';
		}

		if ( ! in_array( $expiry_state, $allowed_expiry, true ) ) {
			$expiry_state = '';
		}

		$args = array(
			'tab'            => $tab,
			'search'         => isset( $raw_input['search'] ) ? NXTAF_Sanitizer::clean_text( $raw_input['search'] ) : '',
			'mapping_status' => $mapping_status,
			'coupon_status'  => $coupon_status,
			'affiliate_id'   => isset( $raw_input['affiliate_id'] ) ? absint( $raw_input['affiliate_id'] ) : 0,
			'date_from'      => isset( $raw_input['date_from'] ) ? NXTAF_Sanitizer::clean_date( $raw_input['date_from'] ) : '',
			'date_to'        => isset( $raw_input['date_to'] ) ? NXTAF_Sanitizer::clean_date( $raw_input['date_to'] ) : '',
			'discount_type'  => $discount_type,
			'expiry_state'   => $expiry_state,
			'paged'          => isset( $raw_input['paged'] ) ? max( 1, absint( $raw_input['paged'] ) ) : 1,
			'per_page'       => NXTAF_Config::get_coupons_per_page(),
		);

		if ( ! empty( $args['date_from'] ) && ! empty( $args['date_to'] ) && strtotime( $args['date_from'] ) > strtotime( $args['date_to'] ) ) {
			$temp              = $args['date_from'];
			$args['date_from'] = $args['date_to'];
			$args['date_to']   = $temp;
		}

		return $args;
	}

	/**
	 * Validate a mapping ID.
	 *
	 * @param  mixed $mapping_id Mapping ID.
	 * @return array<string, mixed>
	 */
	public function validate_mapping_id( $mapping_id ) {
		$mapping_id = absint( $mapping_id );

		if ( $mapping_id < 1 ) {
			return NXTAF_Response::error(
				__( 'Invalid coupon mapping ID.', 'nxt-affiliate' ),
				array(
					'id' => __( 'A valid coupon mapping ID is required.', 'nxt-affiliate' ),
				)
			);
		}

		return NXTAF_Response::success( '', array( 'id' => $mapping_id ) );
	}

	/**
	 * Validate an assignment form payload.
	 *
	 * @param  mixed $mapping_id Mapping ID.
	 * @param  mixed $coupon_id  Coupon ID.
	 * @param  array $raw_input  Raw submitted values.
	 * @return array<string, mixed>
	 */
	public function validate_form_payload( $mapping_id, $coupon_id, $raw_input ) {
		$raw_input        = is_array( $raw_input ) ? $raw_input : array();
		$mapping_id       = absint( $mapping_id );
		$coupon_id        = absint( $coupon_id );
		$allowed_statuses = array_keys( NXTAF_Config::get_coupon_editable_mapping_statuses() );

		$values = array(
			'affiliate_id'   => isset( $raw_input['affiliate_id'] ) ? absint( $raw_input['affiliate_id'] ) : 0,
			'coupon_id'      => $coupon_id,
			'mapping_status' => isset( $raw_input['mapping_status'] ) ? sanitize_key( wp_unslash( (string) $raw_input['mapping_status'] ) ) : '',
			'notes'          => isset( $raw_input['notes'] ) ? NXTAF_Sanitizer::clean_textarea( $raw_input['notes'] ) : '',
		);
		$errors = array();

		if ( $coupon_id < 1 ) {
			$errors['coupon'] = __( 'A valid WooCommerce coupon is required.', 'nxt-affiliate' );
		}

		if ( $values['affiliate_id'] < 1 ) {
			$errors['affiliate_id'] = __( 'Select an affiliate for this coupon assignment.', 'nxt-affiliate' );
		}

		if ( ! in_array( $values['mapping_status'], $allowed_statuses, true ) ) {
			$errors['mapping_status'] = __( 'Select a valid mapping status.', 'nxt-affiliate' );
		}

		if ( ! empty( $errors ) ) {
			return NXTAF_Response::error(
				__( 'Please correct the highlighted coupon mapping fields.', 'nxt-affiliate' ),
				$errors,
				array(
					'id'     => $mapping_id,
					'values' => $values,
				)
			);
		}

		return NXTAF_Response::success(
			'',
			array(
				'id'     => $mapping_id,
				'values' => $values,
			)
		);
	}

	/**
	 * Validate a bulk action request.
	 *
	 * @param  mixed $action      Requested action.
	 * @param  mixed $mapping_ids Mapping IDs.
	 * @return array<string, mixed>
	 */
	public function validate_bulk_action( $action, $mapping_ids ) {
		$action      = sanitize_key( wp_unslash( (string) $action ) );
		$allowed     = array_keys( NXTAF_Config::get_coupon_bulk_actions() );
		$mapping_ids = is_array( $mapping_ids ) ? $mapping_ids : array();
		$ids         = array_values( array_filter( array_map( 'absint', $mapping_ids ) ) );

		if ( ! in_array( $action, $allowed, true ) ) {
			return NXTAF_Response::error(
				__( 'Select a valid bulk action.', 'nxt-affiliate' ),
				array(
					'action' => __( 'Select a valid bulk action.', 'nxt-affiliate' ),
				)
			);
		}

		if ( empty( $ids ) ) {
			return NXTAF_Response::error(
				__( 'Select at least one coupon mapping.', 'nxt-affiliate' ),
				array(
					'ids' => __( 'Select at least one coupon mapping.', 'nxt-affiliate' ),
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
	 * Sanitize visible columns.
	 *
	 * @param  mixed $columns Raw columns.
	 * @return string[]
	 */
	public function sanitize_columns( $columns ) {
		$allowed_columns = array_keys( NXTAF_Config::get_coupon_columns() );
		$columns         = array_values( array_intersect( NXTAF_Sanitizer::clean_key_array( $columns ), $allowed_columns ) );

		if ( empty( $columns ) ) {
			$columns = NXTAF_Config::get_default_coupon_columns();
		}

		if ( ! in_array( 'actions', $columns, true ) ) {
			$columns[] = 'actions';
		}

		return array_values( array_unique( $columns ) );
	}
}
