<?php
/**
 * Reports validation rules.
 *
 * @package NXT_Affiliate
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class NXTAF_Report_Validator
 */
class NXTAF_Report_Validator {


	/**
	 * Validate report filters.
	 *
	 * @param  array $raw_input Raw request values.
	 * @return array<string, mixed>
	 */
	public function validate_filters( $raw_input ) {
		$raw_input        = is_array( $raw_input ) ? $raw_input : array();
		$allowed_tabs     = array_keys( NXTAF_Config::get_report_tabs() );
		$allowed_presets  = array_keys( NXTAF_Config::get_report_date_presets() );
		$allowed_reasons  = array_keys( NXTAF_Config::get_tracking_reason_codes() );
		$allowed_sources  = array_keys( NXTAF_Config::get_tracking_source_types() );
		$allowed_statuses = array_values(
			array_unique(
				array_merge(
					array_keys( NXTAF_Config::get_tracking_statuses() ),
					array_keys( NXTAF_Config::get_commission_statuses() )
				)
			)
		);
		$allowed_payments = array_keys( NXTAF_Config::get_payment_statuses() );
		$allowed_methods  = array_keys( NXTAF_Config::get_payment_methods() );
		$tab              = isset( $raw_input['tab'] ) ? sanitize_key( wp_unslash( (string) $raw_input['tab'] ) ) : 'overview';
		$date_range       = isset( $raw_input['date_range'] ) ? sanitize_key( wp_unslash( (string) $raw_input['date_range'] ) ) : 'last_30_days';
		$status           = isset( $raw_input['status'] ) ? sanitize_key( wp_unslash( (string) $raw_input['status'] ) ) : '';
		$reason_code      = isset( $raw_input['reason_code'] ) ? sanitize_key( wp_unslash( (string) $raw_input['reason_code'] ) ) : '';
		$source_type      = isset( $raw_input['source_type'] ) ? sanitize_key( wp_unslash( (string) $raw_input['source_type'] ) ) : '';
		$payment_status   = isset( $raw_input['payment_status'] ) ? sanitize_key( wp_unslash( (string) $raw_input['payment_status'] ) ) : '';
		$payment_method   = isset( $raw_input['payment_method'] ) ? sanitize_key( wp_unslash( (string) $raw_input['payment_method'] ) ) : '';
		$currency         = isset( $raw_input['currency'] ) ? strtoupper( preg_replace( '/[^A-Za-z0-9_-]/', '', sanitize_text_field( wp_unslash( (string) $raw_input['currency'] ) ) ) ) : '';

		if ( ! in_array( $tab, $allowed_tabs, true ) ) {
			$tab = 'overview';
		}

		if ( ! in_array( $date_range, $allowed_presets, true ) ) {
			$date_range = 'last_30_days';
		}

		if ( ! in_array( $status, $allowed_statuses, true ) ) {
			$status = '';
		}

		if ( ! in_array( $reason_code, $allowed_reasons, true ) ) {
			$reason_code = '';
		}

		if ( ! in_array( $source_type, $allowed_sources, true ) ) {
			$source_type = '';
		}

		if ( ! in_array( $payment_status, $allowed_payments, true ) ) {
			$payment_status = '';
		}

		if ( ! in_array( $payment_method, $allowed_methods, true ) ) {
			$payment_method = '';
		}

		return array(
			'tab'            => $tab,
			'date_range'     => $date_range,
			'date_from'      => isset( $raw_input['date_from'] ) ? NXTAF_Sanitizer::clean_date( $raw_input['date_from'] ) : '',
			'date_to'        => isset( $raw_input['date_to'] ) ? NXTAF_Sanitizer::clean_date( $raw_input['date_to'] ) : '',
			'affiliate_id'   => isset( $raw_input['affiliate_id'] ) ? absint( $raw_input['affiliate_id'] ) : 0,
			'status'         => $status,
			'reason_code'    => $reason_code,
			'source_type'    => $source_type,
			'payment_status' => $payment_status,
			'payment_method' => $payment_method,
			'currency'       => $currency,
		);
	}
}
