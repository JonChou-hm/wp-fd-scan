<?php
/**
 * Outcome of a VIES check. "Unavailable" is always distinct from "invalid":
 * a failed or unrecognised response never counts as a verdict.
 *
 * @package BulCommerce
 */

namespace BulCommerce\Company;

final class ViesResult {

	public const VALID       = 'valid';
	public const INVALID     = 'invalid';
	public const UNAVAILABLE = 'unavailable';

	private function __construct(
		public string $status,
		public string $name = '',
		public string $address = '',
		public string $detail = ''
	) {}

	public static function unavailable( string $detail ): self {
		return new self( self::UNAVAILABLE, '', '', $detail );
	}

	/**
	 * Interpret a response from POST /check-vat-number.
	 *
	 * @param int|null    $http_status null when the request never completed
	 * @param string|null $body
	 * @param string      $transport_error
	 */
	public static function from_response( ?int $http_status, ?string $body, string $transport_error = '' ): self {
		if ( null === $http_status ) {
			return self::unavailable( '' !== $transport_error ? $transport_error : 'No response from VIES.' );
		}
		$data = is_string( $body ) ? json_decode( $body, true ) : null;

		$code = is_array( $data ) ? (string) ( $data['errorWrappers'][0]['error'] ?? '' ) : '';
		// Format rejections are verdicts about the number, not outages. VIES reports
		// them as INVALID_INPUT (with HTTP 200 or 400) or VOW-ERR-* validation codes.
		if ( 'INVALID_INPUT' === $code || ( 400 === $http_status && str_starts_with( $code, 'VOW-ERR-' ) ) ) {
			return new self( self::INVALID, '', '', $code );
		}

		if ( 200 !== $http_status ) {
			return self::unavailable( trim( sprintf( 'VIES HTTP %d %s', $http_status, $code ) ) );
		}

		if ( ! is_array( $data ) || ! array_key_exists( 'valid', $data ) || ! is_bool( $data['valid'] ) ) {
			return self::unavailable( '' !== $code ? 'VIES error ' . $code : 'Unrecognised VIES response.' );
		}

		// VIES also answers an outage of a member state's register with HTTP 200 and valid:false, naming
		// the reason in userError (MS_UNAVAILABLE, TIMEOUT, SERVICE_UNAVAILABLE, the request limits…).
		// Only VALID and INVALID are verdicts about the number; the rest is "could not check".
		$user_error = strtoupper( trim( (string) ( $data['userError'] ?? '' ) ) );
		if ( 'INVALID_INPUT' === $user_error ) {
			return new self( self::INVALID, '', '', $user_error );
		}
		if ( ! in_array( $user_error, array( '', 'VALID', 'INVALID' ), true ) ) {
			return self::unavailable( 'VIES ' . $user_error );
		}

		if ( ! $data['valid'] ) {
			return new self( self::INVALID );
		}

		$clean = static fn( $v ): string => is_string( $v ) && '---' !== trim( $v ) ? trim( preg_replace( '/\s+/', ' ', $v ) ?? '' ) : '';
		return new self( self::VALID, $clean( $data['name'] ?? '' ), $clean( $data['address'] ?? '' ) );
	}

	public function to_array(): array {
		return array(
			'status'  => $this->status,
			'name'    => $this->name,
			'address' => $this->address,
			'detail'  => $this->detail,
		);
	}

	public static function from_array( array $data ): self {
		return new self( (string) ( $data['status'] ?? self::UNAVAILABLE ), (string) ( $data['name'] ?? '' ), (string) ( $data['address'] ?? '' ), (string) ( $data['detail'] ?? '' ) );
	}
}
