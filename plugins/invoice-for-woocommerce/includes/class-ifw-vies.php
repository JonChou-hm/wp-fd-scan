<?php
/**
 * VAT number validation through the VIES REST API of the European Commission.
 *
 * @package Invoice_For_WooCommerce
 */

defined( 'ABSPATH' ) || exit;

/**
 * VIES client (no SOAP extension required).
 */
class IFW_Vies {

	const ENDPOINT = 'https://ec.europa.eu/taxation_customs/vies/rest-api/check-vat-number';

	const VALID       = 'valid';
	const INVALID     = 'invalid';
	const UNAVAILABLE = 'unavailable';

	/**
	 * VAT prefix for a WooCommerce country code (Greece uses EL, Northern Ireland XI).
	 *
	 * @param string $country Country code.
	 * @param string $postcode Postcode (used to detect Northern Ireland).
	 * @return string
	 */
	public static function prefix_for_country( $country, $postcode = '' ) {
		$country = strtoupper( (string) $country );
		if ( 'GR' === $country ) {
			return 'EL';
		}
		if ( 'GB' === $country && 0 === strpos( strtoupper( trim( (string) $postcode ) ), 'BT' ) ) {
			return 'XI';
		}
		return $country;
	}

	/**
	 * Normalize a VAT number: upper case, no spaces or punctuation, with country prefix.
	 *
	 * @param string $vat     Raw input.
	 * @param string $country Billing country (used when the prefix is missing).
	 * @param string $postcode Billing postcode.
	 * @return string
	 */
	public static function normalize( $vat, $country = '', $postcode = '' ) {
		$vat = strtoupper( (string) $vat );
		$vat = preg_replace( '/[^A-Z0-9+*]/', '', $vat );
		if ( '' !== $vat && ! preg_match( '/^[A-Z]{2}/', $vat ) && '' !== $country ) {
			$vat = self::prefix_for_country( $country, $postcode ) . $vat;
		}
		return substr( $vat, 0, 20 );
	}

	/**
	 * Whether the VAT prefix matches the billing country.
	 *
	 * @param string $vat     Normalized VAT number.
	 * @param string $country Billing country.
	 * @return bool
	 */
	public static function matches_country( $vat, $country ) {
		$prefix  = substr( (string) $vat, 0, 2 );
		$country = strtoupper( (string) $country );
		$map     = array(
			'EL' => 'GR',
			'XI' => 'GB',
		);
		$expected = isset( $map[ $prefix ] ) ? $map[ $prefix ] : $prefix;
		return $expected === $country;
	}

	/**
	 * Basic format check before calling VIES.
	 *
	 * @param string $vat Normalized VAT number.
	 * @return bool
	 */
	public static function looks_valid( $vat ) {
		return (bool) preg_match( '/^[A-Z]{2}[0-9A-Z+*]{2,13}$/', (string) $vat ) && invoice_for_woocommerce_isEU( substr( $vat, 0, 2 ) );
	}

	/**
	 * Check a VAT number with VIES.
	 *
	 * @param string $vat Normalized VAT number (with prefix).
	 * @return string One of the class constants.
	 */
	public static function check( $vat ) {
		$vat = (string) $vat;
		if ( ! self::looks_valid( $vat ) ) {
			return self::INVALID;
		}

		$pre = apply_filters( 'ifw_vies_pre_check', null, $vat );
		if ( in_array( $pre, array( self::VALID, self::INVALID, self::UNAVAILABLE ), true ) ) {
			return $pre;
		}

		$cache_key = 'ifw_vies_' . md5( $vat );
		$cached    = get_transient( $cache_key );
		if ( in_array( $cached, array( self::VALID, self::INVALID ), true ) ) {
			return $cached;
		}

		$response = wp_remote_post(
			self::ENDPOINT,
			array(
				'timeout' => 15,
				'headers' => array(
					'Content-Type' => 'application/json',
					'Accept'       => 'application/json',
				),
				'body'    => wp_json_encode(
					array(
						'countryCode' => substr( $vat, 0, 2 ),
						'vatNumber'   => substr( $vat, 2 ),
					)
				),
			)
		);

		$result = self::UNAVAILABLE;
		if ( ! is_wp_error( $response ) ) {
			$body = json_decode( (string) wp_remote_retrieve_body( $response ), true );
			if ( is_array( $body ) && isset( $body['valid'] ) && empty( $body['errorWrappers'] ) ) {
				$result = $body['valid'] ? self::VALID : self::INVALID;
			} elseif ( is_array( $body ) && ! empty( $body['errorWrappers'][0]['error'] ) && 'INVALID_INPUT' === $body['errorWrappers'][0]['error'] ) {
				$result = self::INVALID;
			}
		}

		if ( self::UNAVAILABLE !== $result ) {
			set_transient( $cache_key, $result, self::VALID === $result ? DAY_IN_SECONDS : HOUR_IN_SECONDS );
		} elseif ( function_exists( 'wc_get_logger' ) ) {
			wc_get_logger()->warning( 'VIES unavailable for ' . $vat . ': ' . ( is_wp_error( $response ) ? $response->get_error_message() : wp_remote_retrieve_body( $response ) ), array( 'source' => 'invoice-for-woocommerce' ) );
		}

		return (string) apply_filters( 'ifw_vies_result', $result, $vat );
	}
}
