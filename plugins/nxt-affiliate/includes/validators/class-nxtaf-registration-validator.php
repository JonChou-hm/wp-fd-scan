<?php
/**
 * Registration submission validation.
 *
 * @package NXT_Affiliate
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class NXTAF_Registration_Validator
 */
class NXTAF_Registration_Validator {


	/**
	 * Validate a shortcode registration submission.
	 *
	 * @param  array $raw_input Raw form input.
	 * @return array<string, mixed>
	 */
	public function validate_submission( $raw_input ) {
		$raw_input = is_array( $raw_input ) ? $raw_input : array();
		$errors    = array();
		$nonce     = isset( $raw_input['nxtaf_registration_nonce'] ) ? NXTAF_Sanitizer::clean_text( $raw_input['nxtaf_registration_nonce'] ) : '';

		if ( empty( $nonce ) || ! wp_verify_nonce( $nonce, 'nxtaf_registration_submit' ) ) {
			return NXTAF_Response::error(
				__( 'Security check failed. Please refresh the page and try again.', 'nxt-affiliate' ),
				array(
					'form' => __( 'The form session has expired.', 'nxt-affiliate' ),
				)
			);
		}

		$website_profile_input = '';

		if ( isset( $raw_input['website_profile_url'] ) && ! is_array( $raw_input['website_profile_url'] ) && ! is_object( $raw_input['website_profile_url'] ) ) {
			$website_profile_input = trim( wp_unslash( (string) $raw_input['website_profile_url'] ) );
		}

		$raw_country_region = isset( $raw_input['country_region'] ) ? NXTAF_Sanitizer::clean_text( $raw_input['country_region'] ) : '';

		$values = array(
			'full_name'               => isset( $raw_input['full_name'] ) ? NXTAF_Sanitizer::clean_text( $raw_input['full_name'] ) : '',
			'email'                   => isset( $raw_input['email'] ) ? NXTAF_Sanitizer::clean_email( $raw_input['email'] ) : '',
			'gender'                  => isset( $raw_input['gender'] ) ? sanitize_key( wp_unslash( (string) $raw_input['gender'] ) ) : '',
			'phone_number'            => isset( $raw_input['phone_number'] ) ? NXTAF_Sanitizer::clean_text( $raw_input['phone_number'] ) : '',
			'whatsapp_number'         => isset( $raw_input['whatsapp_number'] ) ? NXTAF_Sanitizer::clean_text( $raw_input['whatsapp_number'] ) : '',
			'website_profile_url'     => NXTAF_Sanitizer::clean_website_url( $website_profile_input ),
			'address_line_1'          => isset( $raw_input['address_line_1'] ) ? NXTAF_Sanitizer::clean_text( $raw_input['address_line_1'] ) : '',
			'address_line_2'          => isset( $raw_input['address_line_2'] ) ? NXTAF_Sanitizer::clean_text( $raw_input['address_line_2'] ) : '',
			'town_city'               => isset( $raw_input['town_city'] ) ? NXTAF_Sanitizer::clean_text( $raw_input['town_city'] ) : '',
			'state_county'            => isset( $raw_input['state_county'] ) ? NXTAF_Sanitizer::clean_text( $raw_input['state_county'] ) : '',
			'country_region'          => NXTAF_Config::normalize_country_region_value( $raw_country_region ),
			'postcode_zip'            => isset( $raw_input['postcode_zip'] ) ? NXTAF_Sanitizer::clean_text( $raw_input['postcode_zip'] ) : '',
			'promotion_methods'       => isset( $raw_input['promotion_methods'] ) ? NXTAF_Sanitizer::clean_key_array( $raw_input['promotion_methods'] ) : array(),
			'other_promotion_details' => isset( $raw_input['other_promotion_details'] ) ? NXTAF_Sanitizer::clean_textarea( $raw_input['other_promotion_details'] ) : '',
			'terms_accepted'          => ! empty( $raw_input['terms_accepted'] ),
		);

		$allowed_genders   = array_keys( NXTAF_Config::get_gender_options() );
		$allowed_methods   = array_keys( NXTAF_Config::get_promotion_methods() );
		$filtered_methods  = array_values( array_intersect( $values['promotion_methods'], $allowed_methods ) );
		$other_is_selected = in_array( 'other', $filtered_methods, true );

		$values['promotion_methods'] = $filtered_methods;
		$values['other_selected']    = $other_is_selected;

		if ( '' === $values['full_name'] ) {
			$errors['full_name'] = __( 'Full name is required.', 'nxt-affiliate' );
		}

		if ( '' === $values['email'] || ! is_email( $values['email'] ) ) {
			$errors['email'] = __( 'A valid email address is required.', 'nxt-affiliate' );
		}

		if ( '' === $values['gender'] || ! in_array( $values['gender'], $allowed_genders, true ) ) {
			$errors['gender'] = __( 'Please select a valid gender option.', 'nxt-affiliate' );
		}

		if ( '' === $values['state_county'] ) {
			$errors['state_county'] = __( 'State / County is required.', 'nxt-affiliate' );
		}

		if ( '' === $raw_country_region ) {
			$errors['country_region'] = __( 'Country / Region is required.', 'nxt-affiliate' );
		} elseif ( '' === $values['country_region'] ) {
			$errors['country_region'] = __( 'Please select a valid country / region.', 'nxt-affiliate' );
		}

		if ( '' !== $website_profile_input && '' === $values['website_profile_url'] ) {
			$errors['website_profile_url'] = __( 'Enter a valid website or profile URL.', 'nxt-affiliate' );
		}

		if ( empty( $filtered_methods ) ) {
			$errors['promotion_methods'] = __( 'Select at least one promotion method.', 'nxt-affiliate' );
		}

		if ( $other_is_selected && '' === $values['other_promotion_details'] ) {
			$errors['other_promotion_details'] = __( 'Please describe your other promotion methods.', 'nxt-affiliate' );
		}

		if ( ! $values['terms_accepted'] ) {
			$errors['terms_accepted'] = __( 'You must accept the terms and conditions.', 'nxt-affiliate' );
		}

		if ( ! empty( $errors ) ) {
			return NXTAF_Response::error(
				__( 'Please correct the highlighted fields and try again.', 'nxt-affiliate' ),
				$errors,
				array(
					'values' => $values,
				)
			);
		}

		return NXTAF_Response::success(
			__( 'Registration validated successfully.', 'nxt-affiliate' ),
			array(
				'validated' => $values,
			)
		);
	}
}
