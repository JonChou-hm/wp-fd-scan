<?php
/**
 * НепоСтоп (nepostop.com) API v1: delivery history of Bulgarian mobile
 * numbers, from parcels its users send with Speedy and Econt.
 *
 * Contract used (https://nepostop.com/api-docs):
 *  - header X-API-Key; JSON in and out; 401 without a valid key; 429 over the rate limit;
 *  - POST /api/v1/phone-check {"phone_number"} → {"phone_number","found","stats":{"total","delivered","undelivered","delivered_percentage","undelivered_percentage"}};
 *  - POST /api/v1/shipments {"phone_number","shipping_number"} registers a shipment the service then tracks.
 * Only the phone number (and a waybill number when reporting) is sent.
 *
 * @package BulCommerce
 */

namespace BulCommerce\Risk;

use BulCommerce\Shipping\Phone;
use BulCommerce\Shipping\Transport\HttpTransport;

final class NepostopClient {

	public const BASE = 'https://nepostop.com/api/v1';

	public function __construct(
		private HttpTransport $transport,
		private string $api_key,
		private ?\Closure $clock = null,
		private int $timeout = 5
	) {}

	/** Bulgarian mobile number in the national form the service documents (08XXXXXXXX), or null. */
	public static function mobile( string $phone ): ?string {
		$international = Phone::international( $phone );
		return $international && preg_match( '/^\+359(8\d{8})$/', $international, $m ) ? '0' . $m[1] : null;
	}

	public function check( string $phone, RiskPolicy $policy ): RiskResult {
		$mobile = self::mobile( $phone );
		$now    = $this->now();
		if ( null === $mobile ) {
			return new RiskResult( RiskResult::UNKNOWN, $phone, error: __( 'not a Bulgarian mobile number', 'bulcommerce' ), checked_at: $now );
		}
		if ( '' === $this->api_key ) {
			return new RiskResult( RiskResult::UNKNOWN, $mobile, error: __( 'the API key is not set', 'bulcommerce' ), checked_at: $now );
		}
		$response = $this->transport->post_json( self::BASE . '/phone-check', (string) json_encode( array( 'phone_number' => $mobile ) ), $this->headers(), $this->timeout ); // phpcs:ignore WordPress.WP.AlternativeFunctions.json_encode_json_encode -- also runs outside WordPress (unit tests).
		$error    = $this->error( $response );
		if ( null !== $error ) {
			return new RiskResult( RiskResult::UNKNOWN, $mobile, error: $error, checked_at: $now );
		}
		$data  = json_decode( (string) $response['body'], true );
		$stats = is_array( $data ) ? ( $data['stats'] ?? null ) : null;
		if ( ! is_array( $data ) || ! array_key_exists( 'found', $data ) || ( true === $data['found'] && ! is_array( $stats ) ) ) {
			return new RiskResult( RiskResult::UNKNOWN, $mobile, error: __( 'the service answered in an unknown format', 'bulcommerce' ), checked_at: $now );
		}
		$total       = (int) ( $stats['total'] ?? 0 );
		$delivered   = (int) ( $stats['delivered'] ?? 0 );
		$undelivered = (int) ( $stats['undelivered'] ?? 0 );
		if ( true !== $data['found'] || $total <= 0 ) {
			return new RiskResult( RiskResult::NO_DATA, $mobile, checked_at: $now );
		}
		$percent = isset( $stats['undelivered_percentage'] ) && is_numeric( $stats['undelivered_percentage'] ) ? (int) round( (float) $stats['undelivered_percentage'] ) : (int) round( 100 * $undelivered / $total );
		return new RiskResult( $policy->is_risky( $total, $undelivered, $percent ) ? RiskResult::RISKY : RiskResult::OK, $mobile, $total, $delivered, $undelivered, $percent, '', $now );
	}

	/**
	 * Register a shipment so the service can follow its outcome.
	 *
	 * @return string|null error text, null on success
	 */
	public function report_shipment( string $phone, string $waybill_number ): ?string {
		$mobile = self::mobile( $phone );
		if ( null === $mobile || '' === $this->api_key || '' === $waybill_number ) {
			return __( 'no Bulgarian mobile number, API key or waybill number', 'bulcommerce' );
		}
		$response = $this->transport->post_json(
			self::BASE . '/shipments',
			(string) json_encode( // phpcs:ignore WordPress.WP.AlternativeFunctions.json_encode_json_encode -- also runs outside WordPress (unit tests).
				array(
					'phone_number'    => $mobile,
					'shipping_number' => mb_substr( $waybill_number, 0, 100 ),
				)
			),
			$this->headers(),
			10
		);
		return $this->error( $response );
	}

	/** @return array<string,string> */
	private function headers(): array {
		return array(
			'X-API-Key' => $this->api_key,
			'Accept'    => 'application/json',
		);
	}

	/** @param array{status:int|null,body:string|null,error:string} $response */
	private function error( array $response ): ?string {
		if ( null === $response['status'] ) {
			return sprintf( /* translators: %s: error */ __( 'the service could not be reached (%s)', 'bulcommerce' ), $response['error'] );
		}
		if ( $response['status'] >= 200 && $response['status'] < 300 ) {
			return null;
		}
		$data    = json_decode( (string) $response['body'], true );
		$message = is_array( $data ) ? trim( (string) ( $data['message'] ?? '' ) ) : '';
		return match ( true ) {
			401 === $response['status'] => __( 'the API key was refused', 'bulcommerce' ) . ( '' !== $message ? ' (' . $message . ')' : '' ),
			429 === $response['status'] => __( 'too many checks right now (rate limit)', 'bulcommerce' ),
			default                     => sprintf( /* translators: %d: HTTP status */ __( 'the service answered HTTP %d', 'bulcommerce' ), $response['status'] ) . ( '' !== $message ? ': ' . $message : '' ),
		};
	}

	private function now(): int {
		return $this->clock ? (int) ( $this->clock )() : time();
	}
}
