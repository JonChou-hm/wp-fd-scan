<?php
/**
 * BOX NOW Bulgaria Partner API transport (Partner API manual 1.65, BG edition).
 *
 * Contract used:
 *  - OAuth 2.0 client credentials: POST /api/v1/auth-sessions returns
 *    access_token + expires_in (seconds); every other call sends it as a
 *    Bearer token. An expired token answers 401, so the token is renewed
 *    once and the call repeated;
 *  - JSON bodies; errors are HTTP 400/401/403/404 (and 402/503 on some
 *    calls) with {"code": "P4xx", "message": "…"} — rely on status and code;
 *  - the locker list is a public JSON file on a separate host, no token.
 *
 * @package BulCommerce
 */

namespace BulCommerce\Couriers\BoxNow;

use BulCommerce\Shipping\CourierError;
use BulCommerce\Shipping\Transport\HttpTransport;
use BulCommerce\Shipping\Transport\TokenStore;

final class BoxNowClient {

	public const API = array(
		'stage'      => 'https://api-stage.boxnow.bg',
		'production' => 'https://api-production.boxnow.bg',
	);

	public const LOCKERS = array(
		'stage'      => 'https://locationapi-stage.boxnow.bg/v1/apms_bg-BG.json',
		'production' => 'https://locationapi-production.boxnow.bg/v1/apms_bg-BG.json',
	);

	public function __construct(
		private HttpTransport $transport,
		private TokenStore $tokens,
		private string $environment,
		private string $client_id,
		private string $client_secret,
		private string $partner_id = '',
		private int $timeout = 20,
		private ?\Closure $clock = null
	) {}

	/**
	 * An authenticated JSON call.
	 *
	 * @return array decoded JSON object; an empty array for a success without body
	 * @throws CourierError
	 */
	public function call( string $method, string $path, ?array $payload = null, array $query = array(), ?int $timeout = null ): array {
		$response = $this->authorised( $method, $path, $payload, $query, $timeout );
		$body     = trim( (string) $response['body'] );
		if ( '' === $body ) {
			return array();
		}
		$data = json_decode( $body, true );
		if ( ! is_array( $data ) ) {
			throw CourierError::unexpected( sprintf( 'BOX NOW answered HTTP %d without JSON.', $response['status'] ) ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- exception messages are escaped where they are displayed.
		}
		return $data;
	}

	/**
	 * Download a label.
	 *
	 * @throws CourierError
	 */
	public function pdf( string $path ): string {
		$response = $this->authorised( 'GET', $path, null, array(), 30, array( 'Accept' => 'application/pdf' ) );
		$body     = (string) $response['body'];
		if ( ! str_starts_with( $body, '%PDF' ) ) {
			throw CourierError::unexpected( 'BOX NOW did not return a PDF label.' );
		}
		return $body;
	}

	/**
	 * The public list of parcel lockers (no token needed).
	 *
	 * @return array<int,array>
	 * @throws CourierError
	 */
	public function lockers(): array {
		$response = $this->transport->get( self::LOCKERS[ $this->env() ], array( 'Accept' => 'application/json' ), 60 );
		if ( null === $response['status'] ) {
			throw CourierError::transport( 'BOX NOW could not be reached: ' . $response['error'] ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- exception messages are escaped where they are displayed.
		}
		if ( 200 !== $response['status'] ) {
			throw CourierError::transport( sprintf( 'The BOX NOW locker list answered HTTP %d.', $response['status'] ) ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- exception messages are escaped where they are displayed.
		}
		$data = json_decode( (string) $response['body'], true );
		if ( ! is_array( $data ) || ! is_array( $data['data'] ?? null ) ) {
			throw CourierError::unexpected( 'The BOX NOW locker list is not in its documented shape.' );
		}
		return array_values( array_filter( $data['data'], 'is_array' ) );
	}

	/** @return array{status:int,body:string} a 2xx response */
	private function authorised( string $method, string $path, ?array $payload, array $query, ?int $timeout, array $extra_headers = array() ): array {
		$url = self::API[ $this->env() ] . '/' . ltrim( $path, '/' ) . ( $query ? '?' . http_build_query( $query ) : '' );
		foreach ( array( false, true ) as $renewed ) {
			$headers = array(
				'Authorization' => 'Bearer ' . $this->token_before_request( $renewed ),
				'Accept'        => 'application/json',
			) + ( '' !== $this->partner_id ? array( 'X-PartnerID' => $this->partner_id ) : array() );
			$headers = $extra_headers + $headers;

			if ( 'GET' === $method ) {
				$response = $this->transport->get( $url, $headers, $timeout ?? $this->timeout );
			} elseif ( 'POST' === $method && null !== $payload ) {
				$response = $this->transport->post_json( $url, $this->encode( $payload ), $headers, $timeout ?? $this->timeout );
			} else {
				$response = $this->transport->send( $method, $url, null !== $payload ? $this->encode( $payload ) : null, $headers + array( 'Content-Type' => 'application/json' ), $timeout ?? $this->timeout );
			}

			if ( 401 === $response['status'] && ! $renewed ) {
				continue; // the stored token expired early: renew once
			}
			return $this->checked( $response );
		}
		throw CourierError::refused( 'BOX NOW refused the access token.' ); // unreachable: the second pass returns or throws
	}

	/**
	 * A token problem means the actual request was never sent.
	 *
	 * @throws CourierError
	 */
	private function token_before_request( bool $renew ): string {
		try {
			return $this->token( $renew );
		} catch ( CourierError $e ) {
			throw new CourierError( $e->kind, $e->getMessage(), CourierError::NOT_SENT ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- exception messages are escaped where they are displayed.
		}
	}

	/** @throws CourierError */
	private function token( bool $renew ): string {
		// The secret is part of the key, so a rotated secret never reuses the old token.
		$key = 'boxnow|' . $this->env() . '|' . $this->client_id . '|' . md5( $this->client_secret );
		if ( $renew ) {
			$this->tokens->forget( $key );
		}
		$token = $this->tokens->get( $key );
		if ( null !== $token ) {
			return $token;
		}
		if ( '' === $this->client_id || '' === $this->client_secret ) {
			throw CourierError::config( 'BOX NOW client ID and secret are not set.' );
		}
		$response = $this->transport->post_json(
			self::API[ $this->env() ] . '/api/v1/auth-sessions',
			$this->encode(
				array(
					'grant_type'    => 'client_credentials',
					'client_id'     => $this->client_id,
					'client_secret' => $this->client_secret,
				)
			),
			array( 'Accept' => 'application/json' ),
			$this->timeout
		);
		if ( in_array( $response['status'], array( 400, 401, 403 ), true ) ) {
			throw CourierError::refused( 'BOX NOW rejected the client ID or secret (or the account is disabled).', (string) $response['status'] ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- exception messages are escaped where they are displayed.
		}
		$data  = $this->checked( $response );
		$data  = json_decode( $data['body'], true );
		$token = is_array( $data ) ? trim( (string) ( $data['access_token'] ?? '' ) ) : '';
		if ( '' === $token ) {
			throw CourierError::unexpected( 'BOX NOW did not return an access token.' );
		}
		$lifetime = is_numeric( $data['expires_in'] ?? null ) ? (int) $data['expires_in'] : 3600;
		$this->tokens->set( $key, $token, $this->now() + max( 60, $lifetime ) );
		return $token;
	}

	/**
	 * @param array{status:int|null,body:string|null,error:string} $response
	 * @return array{status:int,body:string}
	 */
	private function checked( array $response ): array {
		if ( null === $response['status'] ) {
			throw CourierError::transport( 'BOX NOW could not be reached: ' . $response['error'] ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- exception messages are escaped where they are displayed.
		}
		$status = (int) $response['status'];
		$body   = (string) $response['body'];
		if ( $status >= 200 && $status < 300 ) {
			return array(
				'status' => $status,
				'body'   => $body,
			);
		}
		$data    = json_decode( $body, true );
		$message = is_array( $data ) ? self::error_message( $data ) : '';
		if ( CourierError::TRANSPORT === CourierError::kind_for_status( $status ) ) {
			throw CourierError::transport( 'BOX NOW is unavailable' . ( '' !== $message ? ': ' . $message : sprintf( ' (HTTP %d).', $status ) ) ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- exception messages are escaped where they are displayed.
		}
		if ( '' !== $message || in_array( $status, array( 401, 403, 404 ), true ) ) {
			throw CourierError::refused( '' !== $message ? $message : sprintf( 'BOX NOW refused the request (HTTP %d).', $status ), is_array( $data ) && '' !== trim( (string) ( $data['code'] ?? '' ) ) && '?' !== ( $data['code'] ?? '' ) ? (string) $data['code'] : (string) $status ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- exception messages are escaped where they are displayed.
		}
		throw CourierError::unexpected( sprintf( 'BOX NOW answered HTTP %d without a readable error.', $status ) ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- exception messages are escaped where they are displayed.
	}

	/** "P402: message" — the code identifies the problem; the message explains it. */
	public static function error_message( array $data ): string {
		$code    = trim( (string) ( $data['code'] ?? '' ) );
		$message = trim( (string) ( $data['message'] ?? '' ) );
		if ( '?' === $code ) {
			$code = '';
		}
		return trim( $code . ( '' !== $code && '' !== $message ? ': ' : '' ) . $message );
	}

	private function encode( array $payload ): string {
		$json = json_encode( (object) $payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES ); // phpcs:ignore WordPress.WP.AlternativeFunctions.json_encode_json_encode -- also runs outside WordPress (unit tests).
		if ( false === $json ) {
			throw CourierError::config( 'The BOX NOW request could not be encoded.' );
		}
		return $json;
	}

	private function env(): string {
		return 'production' === $this->environment ? 'production' : 'stage';
	}

	private function now(): int {
		return $this->clock ? (int) ( $this->clock )() : time();
	}
}
