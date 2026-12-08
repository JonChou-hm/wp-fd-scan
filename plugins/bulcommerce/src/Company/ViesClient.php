<?php
/**
 * EU VIES VAT-number check over the public REST interface.
 *
 * @package BulCommerce
 */

namespace BulCommerce\Company;

final class ViesClient {

	private const ENDPOINT = 'https://ec.europa.eu/taxation_customs/vies/rest-api/check-vat-number';

	public function check( VatNumber $vat ): ViesResult {
		$cache_key = 'bulcom_vies_' . md5( (string) $vat );
		$cached    = get_transient( $cache_key );
		if ( is_array( $cached ) ) {
			return ViesResult::from_array( $cached );
		}

		$response = wp_remote_post(
			self::ENDPOINT,
			array(
				'timeout'     => 8,
				'httpversion' => '1.1',
				// Asked to close the connection, VIES ends it in a way cURL on OpenSSL 3 refuses.
				'headers'     => array(
					'Content-Type' => 'application/json',
					'Accept'       => 'application/json',
					'Connection'   => 'keep-alive',
				),
				'body'    => wp_json_encode(
					array(
						'countryCode' => $vat->country,
						'vatNumber'   => $vat->number,
					)
				),
			)
		);

		if ( is_wp_error( $response ) ) {
			$result = ViesResult::from_response( null, null, $response->get_error_message() );
		} else {
			$result = ViesResult::from_response( (int) wp_remote_retrieve_response_code( $response ), wp_remote_retrieve_body( $response ) );
		}

		// Only verdicts are cached; an outage is retried on the next attempt.
		if ( ViesResult::UNAVAILABLE !== $result->status ) {
			set_transient( $cache_key, $result->to_array(), ViesResult::VALID === $result->status ? DAY_IN_SECONDS : HOUR_IN_SECONDS );
		}
		return $result;
	}
}
