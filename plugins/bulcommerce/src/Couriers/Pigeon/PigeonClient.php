<?php
/**
 * Pigeon Express API transport (OpenAPI 3.0.3, last updated 2026-08-21).
 *
 * Contract used:
 *  - base URL is supplied by Pigeon Express per account (sandbox / production);
 *  - authentication with X-API-Key and X-API-Secret headers;
 *  - success: {"success": true, "data": …} (HTTP 200/201);
 *  - errors: {"success": false, "message": "…", "errors"?: {field: [messages]}}
 *    with 400/401/404/422 — rely on status and `errors` keys, not message text.
 *
 * @package BulCommerce
 */

namespace BulCommerce\Couriers\Pigeon;

use BulCommerce\Shipping\CourierError;
use BulCommerce\Shipping\Transport\HttpTransport;

final class PigeonClient {

	public function __construct(
		private HttpTransport $transport,
		private string $base_url,
		private string $api_key,
		private string $api_secret,
		private int $timeout = 20
	) {}

	/**
	 * @return array{data:mixed,meta:array} decoded success envelope
	 * @throws CourierError
	 */
	public function get( string $path, array $query = array(), ?int $timeout = null ): array {
		$url = $this->url( $path ) . ( $query ? '?' . http_build_query( $query ) : '' );
		return $this->envelope( $this->transport->get( $url, $this->headers(), $timeout ?? $this->timeout ) );
	}

	/**
	 * @return array{data:mixed,meta:array}
	 * @throws CourierError
	 */
	public function post( string $path, array $payload, ?int $timeout = null ): array {
		$json = json_encode( (object) $payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES ); // phpcs:ignore WordPress.WP.AlternativeFunctions.json_encode_json_encode -- also runs outside WordPress (unit tests).
		if ( false === $json ) {
			throw CourierError::config( 'The Pigeon Express request could not be encoded.' );
		}
		return $this->envelope( $this->transport->post_json( $this->url( $path ), $json, $this->headers(), $timeout ?? $this->timeout ) );
	}

	/**
	 * Download a file (label).
	 *
	 * @throws CourierError
	 */
	public function get_file( string $path, array $query = array() ): string {
		$response = $this->transport->get( $this->url( $path ) . ( $query ? '?' . http_build_query( $query ) : '' ), $this->headers(), 30 );
		if ( null === $response['status'] ) {
			throw CourierError::transport( 'Pigeon Express could not be reached: ' . $response['error'] ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- exception messages are escaped where they are displayed.
		}
		$body = (string) $response['body'];
		if ( 200 === $response['status'] && str_starts_with( $body, '%PDF' ) ) {
			return $body;
		}
		$data = json_decode( $body, true );
		if ( is_array( $data ) && false === ( $data['success'] ?? null ) ) {
			throw CourierError::refused( self::error_message( $data ) ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- exception messages are escaped where they are displayed.
		}
		throw new CourierError( CourierError::kind_for_status( (int) $response['status'] ), sprintf( 'Pigeon Express did not return a PDF label (HTTP %d).', $response['status'] ) ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- exception messages are escaped where they are displayed.
	}

	private function url( string $path ): string {
		if ( ! preg_match( '#^https://#i', $this->base_url ) ) {
			throw CourierError::config( 'Set the Pigeon Express API address (https://…) provided by Pigeon Express.' );
		}
		if ( '' === $this->api_key || '' === $this->api_secret ) {
			throw CourierError::config( 'Pigeon Express API key and secret are not set.' );
		}
		$base = rtrim( $this->base_url, '/' );
		$path = ltrim( $path, '/' );
		// The documented paths start with v1/; tolerate a base address that already ends in /v1.
		if ( str_ends_with( $base, '/v1' ) && str_starts_with( $path, 'v1/' ) ) {
			$path = substr( $path, 3 );
		}
		return $base . '/' . $path;
	}

	/** @return array<string,string> */
	private function headers(): array {
		return array(
			'X-API-Key'    => $this->api_key,
			'X-API-Secret' => $this->api_secret,
			'Accept'       => 'application/json',
		);
	}

	/**
	 * @param array{status:int|null,body:string|null,error:string} $response
	 * @return array{data:mixed,meta:array}
	 */
	private function envelope( array $response ): array {
		if ( null === $response['status'] ) {
			throw CourierError::transport( 'Pigeon Express could not be reached: ' . $response['error'] ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- exception messages are escaped where they are displayed.
		}
		$data = is_string( $response['body'] ) ? json_decode( $response['body'], true ) : null;

		if ( is_array( $data ) && false === ( $data['success'] ?? null ) ) {
			if ( $response['status'] >= 500 ) {
				throw CourierError::transport( 'Pigeon Express is unavailable: ' . self::error_message( $data ) ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- exception messages are escaped where they are displayed.
			}
			throw CourierError::refused( self::error_message( $data ), (string) $response['status'] ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- exception messages are escaped where they are displayed.
		}
		if ( ! in_array( $response['status'], array( 200, 201 ), true ) ) {
			throw new CourierError( CourierError::kind_for_status( (int) $response['status'] ), sprintf( 'Pigeon Express answered HTTP %d without a readable error.', $response['status'] ) ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- exception messages are escaped where they are displayed.
		}
		if ( ! is_array( $data ) || true !== ( $data['success'] ?? null ) || ! array_key_exists( 'data', $data ) ) {
			throw CourierError::unexpected( 'Pigeon Express answered without its documented success envelope.' );
		}
		return array(
			'data' => $data['data'],
			'meta' => is_array( $data['meta'] ?? null ) ? $data['meta'] : array(),
		);
	}

	/** "message: field message; field message" */
	public static function error_message( array $data ): string {
		$message = trim( (string) ( $data['message'] ?? '' ) );
		$details = array();
		foreach ( (array) ( $data['errors'] ?? array() ) as $field => $messages ) {
			foreach ( (array) $messages as $text ) {
				$details[] = $field . ': ' . $text;
			}
		}
		$out = trim( $message . ( $details ? ' - ' . implode( '; ', $details ) : '' ) );
		return '' !== $out ? $out : 'Pigeon Express rejected the request.';
	}
}
