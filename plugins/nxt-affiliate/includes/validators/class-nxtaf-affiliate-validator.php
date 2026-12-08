<?php
/**
 * Affiliate validation rules.
 *
 * @package NXT_Affiliate
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class NXTAF_Affiliate_Validator
 */
class NXTAF_Affiliate_Validator {


	/**
	 * Validate list query arguments.
	 *
	 * @param  array $raw_input Raw request values.
	 * @return array<string, mixed>
	 */
	public function validate_list_args( $raw_input ) {
		$raw_input        = is_array( $raw_input ) ? $raw_input : array();
		$allowed_statuses = array_merge( array_keys( NXTAF_Config::get_affiliate_statuses() ), array( 'all', 'trash' ) );
		$allowed_portal   = array_keys( NXTAF_Config::get_portal_statuses() );
		$allowed_source   = array_keys( NXTAF_Config::get_affiliate_source_types() );
		$allowed_linked   = array( '', 'linked', 'unlinked' );
		$status           = isset( $raw_input['affiliate_status'] ) ? sanitize_key( wp_unslash( (string) $raw_input['affiliate_status'] ) ) : 'all';
		$portal_status    = isset( $raw_input['portal_status'] ) ? sanitize_key( wp_unslash( (string) $raw_input['portal_status'] ) ) : '';
		$source_type      = isset( $raw_input['source_type'] ) ? sanitize_key( wp_unslash( (string) $raw_input['source_type'] ) ) : '';
		$linked_user      = isset( $raw_input['linked_user'] ) ? sanitize_key( wp_unslash( (string) $raw_input['linked_user'] ) ) : '';

		if ( ! in_array( $status, $allowed_statuses, true ) ) {
			$status = 'all';
		}

		if ( ! in_array( $portal_status, $allowed_portal, true ) ) {
			$portal_status = '';
		}

		if ( ! in_array( $source_type, $allowed_source, true ) ) {
			$source_type = '';
		}

		if ( ! in_array( $linked_user, $allowed_linked, true ) ) {
			$linked_user = '';
		}

		$args = array(
			'affiliate_status' => $status,
			'search'           => isset( $raw_input['search'] ) ? NXTAF_Sanitizer::clean_text( $raw_input['search'] ) : '',
			'portal_status'    => $portal_status,
			'country_region'   => isset( $raw_input['country_region'] ) ? NXTAF_Sanitizer::clean_text( $raw_input['country_region'] ) : '',
			'source_type'      => $source_type,
			'linked_user'      => $linked_user,
			'date_from'        => isset( $raw_input['date_from'] ) ? NXTAF_Sanitizer::clean_date( $raw_input['date_from'] ) : '',
			'date_to'          => isset( $raw_input['date_to'] ) ? NXTAF_Sanitizer::clean_date( $raw_input['date_to'] ) : '',
			'paged'            => isset( $raw_input['paged'] ) ? max( 1, absint( $raw_input['paged'] ) ) : 1,
			'per_page'         => NXTAF_Config::get_affiliates_per_page(),
		);

		if ( ! empty( $args['date_from'] ) && ! empty( $args['date_to'] ) && strtotime( $args['date_from'] ) > strtotime( $args['date_to'] ) ) {
			$temp              = $args['date_from'];
			$args['date_from'] = $args['date_to'];
			$args['date_to']   = $temp;
		}

		return $args;
	}

	/**
	 * Validate an affiliate ID.
	 *
	 * @param  mixed $affiliate_id Affiliate ID.
	 * @return array<string, mixed>
	 */
	public function validate_affiliate_id( $affiliate_id ) {
		$affiliate_id = absint( $affiliate_id );

		if ( $affiliate_id < 1 ) {
			return NXTAF_Response::error(
				__( 'Invalid affiliate ID.', 'nxt-affiliate' ),
				array(
					'id' => __( 'A valid affiliate ID is required.', 'nxt-affiliate' ),
				)
			);
		}

		return NXTAF_Response::success( '', array( 'id' => $affiliate_id ) );
	}

	/**
	 * Validate an edit form payload.
	 *
	 * @param  mixed $affiliate_id Affiliate ID.
	 * @param  array $raw_input    Raw submitted data.
	 * @return array<string, mixed>
	 */
	public function validate_edit_payload( $affiliate_id, $raw_input ) {
		$id_validation = $this->validate_affiliate_id( $affiliate_id );

		if ( ! NXTAF_Response::is_success( $id_validation ) ) {
			return $id_validation;
		}

		$raw_input = is_array( $raw_input ) ? $raw_input : array();
		$errors    = array();
		$statuses  = array_keys( NXTAF_Config::get_affiliate_statuses() );
		$portals   = array_keys( NXTAF_Config::get_portal_statuses() );

		$values = array(
			'full_name'           => isset( $raw_input['full_name'] ) ? NXTAF_Sanitizer::clean_text( $raw_input['full_name'] ) : '',
			'email'               => isset( $raw_input['email'] ) ? strtolower( NXTAF_Sanitizer::clean_email( $raw_input['email'] ) ) : '',
			'username'            => isset( $raw_input['username'] ) ? $this->sanitize_username( $raw_input['username'] ) : '',
			'website_profile_url' => isset( $raw_input['website_profile_url'] ) ? NXTAF_Sanitizer::clean_website_url( $raw_input['website_profile_url'] ) : '',
			'phone_number'        => isset( $raw_input['phone_number'] ) ? NXTAF_Sanitizer::clean_text( $raw_input['phone_number'] ) : '',
			'whatsapp_number'     => isset( $raw_input['whatsapp_number'] ) ? NXTAF_Sanitizer::clean_text( $raw_input['whatsapp_number'] ) : '',
			'address_line_1'      => isset( $raw_input['address_line_1'] ) ? NXTAF_Sanitizer::clean_text( $raw_input['address_line_1'] ) : '',
			'address_line_2'      => isset( $raw_input['address_line_2'] ) ? NXTAF_Sanitizer::clean_text( $raw_input['address_line_2'] ) : '',
			'town_city'           => isset( $raw_input['town_city'] ) ? NXTAF_Sanitizer::clean_text( $raw_input['town_city'] ) : '',
			'state_county'        => isset( $raw_input['state_county'] ) ? NXTAF_Sanitizer::clean_text( $raw_input['state_county'] ) : '',
			'country_region'      => isset( $raw_input['country_region'] ) ? NXTAF_Sanitizer::clean_text( $raw_input['country_region'] ) : '',
			'postcode_zip'        => isset( $raw_input['postcode_zip'] ) ? NXTAF_Sanitizer::clean_text( $raw_input['postcode_zip'] ) : '',
			'referral_code'       => isset( $raw_input['referral_code'] ) ? $this->sanitize_referral_code( $raw_input['referral_code'] ) : '',
			'affiliate_status'    => isset( $raw_input['affiliate_status'] ) ? sanitize_key( wp_unslash( (string) $raw_input['affiliate_status'] ) ) : '',
			'portal_status'       => isset( $raw_input['portal_status'] ) ? sanitize_key( wp_unslash( (string) $raw_input['portal_status'] ) ) : '',
			'notes'               => isset( $raw_input['notes'] ) ? NXTAF_Sanitizer::clean_textarea( $raw_input['notes'] ) : '',
		);

		if ( '' === $values['full_name'] ) {
			$errors['full_name'] = __( 'Full name is required.', 'nxt-affiliate' );
		}

		if ( '' === $values['email'] || ! is_email( $values['email'] ) ) {
			$errors['email'] = __( 'A valid email address is required.', 'nxt-affiliate' );
		}

		if ( isset( $raw_input['username'] ) && '' !== trim( wp_unslash( (string) $raw_input['username'] ) ) && '' === $values['username'] ) {
			$errors['username'] = __( 'Enter a valid username.', 'nxt-affiliate' );
		}

		if ( isset( $raw_input['website_profile_url'] ) && '' !== trim( wp_unslash( (string) $raw_input['website_profile_url'] ) ) && '' === $values['website_profile_url'] ) {
			$errors['website_profile_url'] = __( 'Enter a valid website or profile URL.', 'nxt-affiliate' );
		}

		if ( ! in_array( $values['affiliate_status'], $statuses, true ) ) {
			$errors['affiliate_status'] = __( 'Select a valid affiliate status.', 'nxt-affiliate' );
		}

		if ( ! in_array( $values['portal_status'], $portals, true ) ) {
			$errors['portal_status'] = __( 'Select a valid portal status.', 'nxt-affiliate' );
		}

		$referral_validation = $this->validate_referral_code( $values['referral_code'] );

		if ( ! NXTAF_Response::is_success( $referral_validation ) ) {
			$errors['referral_code'] = $referral_validation['message'];
		} else {
			$values['referral_code'] = $referral_validation['data']['referral_code'];
		}

		if ( ! empty( $errors ) ) {
			return NXTAF_Response::error(
				__( 'Please correct the highlighted affiliate fields.', 'nxt-affiliate' ),
				$errors,
				array(
					'id'     => $id_validation['data']['id'],
					'values' => $values,
				)
			);
		}

		return NXTAF_Response::success(
			'',
			array(
				'id'     => $id_validation['data']['id'],
				'values' => $values,
			)
		);
	}

	/**
	 * Validate a quick edit payload.
	 *
	 * @param  mixed $affiliate_id Affiliate ID.
	 * @param  array $raw_input    Quick edit data.
	 * @return array<string, mixed>
	 */
	public function validate_quick_edit_payload( $affiliate_id, $raw_input ) {
		$id_validation = $this->validate_affiliate_id( $affiliate_id );

		if ( ! NXTAF_Response::is_success( $id_validation ) ) {
			return $id_validation;
		}

		$raw_input        = is_array( $raw_input ) ? $raw_input : array();
		$affiliate_status = isset( $raw_input['affiliate_status'] ) ? sanitize_key( wp_unslash( (string) $raw_input['affiliate_status'] ) ) : '';
		$portal_status    = isset( $raw_input['portal_status'] ) ? sanitize_key( wp_unslash( (string) $raw_input['portal_status'] ) ) : '';

		if ( ! in_array( $affiliate_status, array_keys( NXTAF_Config::get_affiliate_statuses() ), true ) ) {
			return NXTAF_Response::error(
				__( 'Select a valid affiliate status.', 'nxt-affiliate' ),
				array(
					'affiliate_status' => __( 'Select a valid affiliate status.', 'nxt-affiliate' ),
				)
			);
		}

		if ( ! in_array( $portal_status, array_keys( NXTAF_Config::get_portal_statuses() ), true ) ) {
			return NXTAF_Response::error(
				__( 'Select a valid portal status.', 'nxt-affiliate' ),
				array(
					'portal_status' => __( 'Select a valid portal status.', 'nxt-affiliate' ),
				)
			);
		}

		return NXTAF_Response::success(
			'',
			array(
				'id'               => $id_validation['data']['id'],
				'affiliate_status' => $affiliate_status,
				'portal_status'    => $portal_status,
			)
		);
	}

	/**
	 * Validate a bulk action request.
	 *
	 * @param  mixed $action        Requested action.
	 * @param  mixed $affiliate_ids Affiliate IDs.
	 * @return array<string, mixed>
	 */
	public function validate_bulk_action( $action, $affiliate_ids ) {
		$action        = sanitize_key( wp_unslash( (string) $action ) );
		$allowed       = array_keys( NXTAF_Config::get_affiliate_bulk_actions() );
		$affiliate_ids = is_array( $affiliate_ids ) ? $affiliate_ids : array();
		$ids           = array_values( array_filter( array_map( 'absint', $affiliate_ids ) ) );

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
				__( 'Select at least one affiliate.', 'nxt-affiliate' ),
				array(
					'ids' => __( 'Select at least one affiliate.', 'nxt-affiliate' ),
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
	 * Validate a list of affiliate IDs.
	 *
	 * @param  mixed $affiliate_ids Affiliate IDs.
	 * @return array<string, mixed>
	 */
	public function validate_affiliate_ids( $affiliate_ids ) {
		$affiliate_ids = is_array( $affiliate_ids ) ? $affiliate_ids : array();
		$ids           = array_values( array_filter( array_map( 'absint', $affiliate_ids ) ) );

		if ( empty( $ids ) ) {
			return NXTAF_Response::error(
				__( 'Select at least one affiliate.', 'nxt-affiliate' ),
				array(
					'ids' => __( 'Select at least one affiliate.', 'nxt-affiliate' ),
				)
			);
		}

		return NXTAF_Response::success(
			'',
			array(
				'ids' => $ids,
			)
		);
	}

	/**
	 * Validate a referral code.
	 *
	 * @param  string $referral_code Referral code.
	 * @return array<string, mixed>
	 */
	public function validate_referral_code( $referral_code ) {
		$referral_code = $this->sanitize_referral_code( $referral_code );
		$min_length    = NXTAF_Config::get_referral_code_min_length();
		$max_length    = NXTAF_Config::get_referral_code_max_length();

		if ( '' === $referral_code ) {
			return NXTAF_Response::error( __( 'Referral code is required.', 'nxt-affiliate' ) );
		}

		if ( ! preg_match( '/^[a-z0-9-]+$/', $referral_code ) ) {
			return NXTAF_Response::error( __( 'Referral code may contain only lowercase letters, numbers, and hyphens.', 'nxt-affiliate' ) );
		}

		if ( strlen( $referral_code ) < $min_length || strlen( $referral_code ) > $max_length ) {
			return NXTAF_Response::error(
				sprintf(
				/* translators: 1: min length, 2: max length */
					__( 'Referral code must be between %1$d and %2$d characters.', 'nxt-affiliate' ),
					$min_length,
					$max_length
				)
			);
		}

		return NXTAF_Response::success( '', array( 'referral_code' => $referral_code ) );
	}

	/**
	 * Sanitize visible columns.
	 *
	 * @param  mixed $columns Raw columns.
	 * @return string[]
	 */
	public function sanitize_columns( $columns ) {
		$allowed_columns = array_keys( NXTAF_Config::get_affiliate_columns() );
		$columns         = array_values( array_intersect( NXTAF_Sanitizer::clean_key_array( $columns ), $allowed_columns ) );

		if ( empty( $columns ) ) {
			$columns = NXTAF_Config::get_default_affiliate_columns();
		}

		if ( ! in_array( 'actions', $columns, true ) ) {
			$columns[] = 'actions';
		}

		return array_values( array_unique( $columns ) );
	}

	/**
	 * Sanitize a referral code.
	 *
	 * @param  mixed $referral_code Raw referral code.
	 * @return string
	 */
	public function sanitize_referral_code( $referral_code ) {
		$referral_code = NXTAF_Sanitizer::clean_referral_code( $referral_code );

		return substr( $referral_code, 0, NXTAF_Config::get_referral_code_max_length() );
	}

	/**
	 * Sanitize a username for canonical storage.
	 *
	 * @param  mixed $username Raw username.
	 * @return string
	 */
	public function sanitize_username( $username ) {
		return NXTAF_Sanitizer::clean_affiliate_username( $username );
	}
}
