<?php
/**
 * Affiliate portal validator.
 *
 * @package NXT_Affiliate
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class NXTAF_Affiliate_Portal_Validator
 */
class NXTAF_Affiliate_Portal_Validator {


	/**
	 * Validate portal request arguments.
	 *
	 * @param  array $raw_input Raw request values.
	 * @return array<string, mixed>
	 */
	public function validate_request_args( $raw_input ) {
		$tabs            = array_values(
			array_unique(
				array_map(
					'sanitize_key',
					(array) apply_filters(
						'nxtaf_portal_allowed_tabs',
						array( 'overview', 'commissions', 'payments', 'coupons', 'profile' ),
						$raw_input,
						$this
					)
				)
			)
		);
		$commission_tabs = array_keys( NXTAF_Config::get_commission_tabs() );
		$payment_tabs    = array_keys( NXTAF_Config::get_payment_tabs() );
		$coupon_tabs     = array( 'all' => true ) + array_fill_keys( array_keys( NXTAF_Config::get_coupon_mapping_statuses() ), true );
		$tab             = isset( $raw_input['nxtaf_tab'] ) ? sanitize_key( wp_unslash( (string) $raw_input['nxtaf_tab'] ) ) : 'overview';
		$paged           = isset( $raw_input['nxtaf_page'] ) ? absint( $raw_input['nxtaf_page'] ) : 1;
		$commission_tab  = isset( $raw_input['nxtaf_commission_status'] ) ? sanitize_key( wp_unslash( (string) $raw_input['nxtaf_commission_status'] ) ) : 'all';
		$payment_tab     = isset( $raw_input['nxtaf_payment_status'] ) ? sanitize_key( wp_unslash( (string) $raw_input['nxtaf_payment_status'] ) ) : 'all';
		$coupon_tab      = isset( $raw_input['nxtaf_coupon_status'] ) ? sanitize_key( wp_unslash( (string) $raw_input['nxtaf_coupon_status'] ) ) : 'all';
		$currency        = isset( $raw_input['nxtaf_currency'] ) ? $this->sanitize_currency_code( $raw_input['nxtaf_currency'] ) : '';

		if ( ! in_array( $tab, $tabs, true ) ) {
			$tab = 'overview';
		}

		if ( ! in_array( $commission_tab, $commission_tabs, true ) ) {
			$commission_tab = 'all';
		}

		if ( ! in_array( $payment_tab, $payment_tabs, true ) ) {
			$payment_tab = 'all';
		}

		if ( ! isset( $coupon_tabs[ $coupon_tab ] ) ) {
			$coupon_tab = 'all';
		}

		$args = array(
			'tab'               => $tab,
			'paged'             => max( 1, $paged ),
			'commission_status' => $commission_tab,
			'payment_status'    => $payment_tab,
			'coupon_status'     => $coupon_tab,
			'currency'          => $currency,
		);

		return (array) apply_filters( 'nxtaf_portal_request_args', $args, $raw_input, $this );
	}

	/**
	 * Sanitize a currency code from request input.
	 *
	 * @param  mixed $currency Raw currency value.
	 * @return string
	 */
	protected function sanitize_currency_code( $currency ) {
		$currency = strtoupper( sanitize_text_field( wp_unslash( (string) $currency ) ) );
		$currency = preg_replace( '/[^A-Z0-9_-]/', '', $currency );

		return is_string( $currency ) ? substr( $currency, 0, 10 ) : '';
	}

	/**
	 * Validate payment preference submission values.
	 *
	 * @param  array $raw_input       Raw submitted values.
	 * @param  array $allowed_methods Allowed payment methods.
	 * @return array<string, mixed>
	 */
	public function validate_payment_preferences( $raw_input, $allowed_methods ) {
		$allowed_methods  = array_map( 'sanitize_key', array_keys( (array) $allowed_methods ) );
		$preferred_method = isset( $raw_input['preferred_payment_method'] ) ? sanitize_key( wp_unslash( (string) $raw_input['preferred_payment_method'] ) ) : '';
		$payout_paypal    = isset( $raw_input['payout_paypal_email'] ) ? sanitize_email( wp_unslash( (string) $raw_input['payout_paypal_email'] ) ) : '';
		$payout_upi       = isset( $raw_input['payout_upi_id'] ) ? trim( sanitize_text_field( wp_unslash( (string) $raw_input['payout_upi_id'] ) ) ) : '';
		$bank_name        = isset( $raw_input['payout_bank_name'] ) ? sanitize_text_field( wp_unslash( (string) $raw_input['payout_bank_name'] ) ) : '';
		$bank_ifsc        = isset( $raw_input['payout_bank_ifsc_code'] ) ? strtoupper( sanitize_text_field( wp_unslash( (string) $raw_input['payout_bank_ifsc_code'] ) ) ) : '';
		$bank_holder      = isset( $raw_input['payout_bank_account_name'] ) ? sanitize_text_field( wp_unslash( (string) $raw_input['payout_bank_account_name'] ) ) : '';
		$bank_account     = isset( $raw_input['payout_bank_account_number'] ) ? sanitize_text_field( wp_unslash( (string) $raw_input['payout_bank_account_number'] ) ) : '';
		$errors           = array();
		$sanitized_values = array(
			'preferred_payment_method'   => $preferred_method,
			'payout_paypal_email'        => $payout_paypal,
			'payout_upi_id'              => $payout_upi,
			'payout_bank_name'           => $bank_name,
			'payout_bank_ifsc_code'      => $bank_ifsc,
			'payout_bank_account_name'   => $bank_holder,
			'payout_bank_account_number' => $bank_account,
		);

		if ( ! in_array( $preferred_method, $allowed_methods, true ) ) {
			$errors['preferred_payment_method'] = __( 'Select a valid payment method.', 'nxt-affiliate' );
		}

		if ( 'paypal' === $preferred_method && '' === $payout_paypal ) {
			$errors['payout_paypal_email'] = __( 'Enter a valid PayPal email address.', 'nxt-affiliate' );
		}

		if ( 'paypal' === $preferred_method && ! is_email( $payout_paypal ) ) {
			$errors['payout_paypal_email'] = __( 'Enter a valid PayPal email address.', 'nxt-affiliate' );
		}

		if ( 'upi' === $preferred_method && '' === $payout_upi ) {
			$errors['payout_upi_id'] = __( 'Enter your UPI ID.', 'nxt-affiliate' );
		}

		if ( 'upi' === $preferred_method && '' !== $payout_upi && ! $this->is_valid_upi_id( $payout_upi ) ) {
			$errors['payout_upi_id'] = __( 'Enter a valid UPI ID in the format name@bank.', 'nxt-affiliate' );
		}

		if ( 'bank_transfer' === $preferred_method ) {
			if ( '' === $bank_holder ) {
				$errors['payout_bank_account_name'] = __( 'Enter the account holder name.', 'nxt-affiliate' );
			}

			if ( '' === $bank_account ) {
				$errors['payout_bank_account_number'] = __( 'Enter the bank account number.', 'nxt-affiliate' );
			}

			if ( '' === $bank_name ) {
				$errors['payout_bank_name'] = __( 'Enter the bank name.', 'nxt-affiliate' );
			}

			if ( '' === $bank_ifsc ) {
				$errors['payout_bank_ifsc_code'] = __( 'Enter the IFSC or routing code.', 'nxt-affiliate' );
			}
		}

		if ( ! empty( $errors ) ) {
			return NXTAF_Response::error(
				__( 'Payment preferences could not be saved.', 'nxt-affiliate' ),
				$errors,
				array(
					'values' => $sanitized_values,
				)
			);
		}

		return NXTAF_Response::success(
			'',
			array(
				'values' => $sanitized_values,
			)
		);
	}

	/**
	 * Validate a UPI ID format.
	 *
	 * @param  string $upi_id Submitted UPI ID.
	 * @return bool
	 */
	protected function is_valid_upi_id( $upi_id ) {
		$upi_id = trim( (string) $upi_id );

		if ( '' === $upi_id || strlen( $upi_id ) > 190 ) {
			return false;
		}

		return 1 === preg_match( '/^[A-Za-z0-9._-]{2,}@[A-Za-z][A-Za-z0-9_-]{1,}$/', $upi_id );
	}
}
