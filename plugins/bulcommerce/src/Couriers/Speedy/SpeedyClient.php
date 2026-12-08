<?php
/**
 * Speedy Web API transport (https://api.speedy.bg/api/docs/).
 *
 * Contract used (public documentation, 2026-09-14, plus one call with invalid
 * credentials to observe the error shape):
 *  - every method is POST BASE_URL/<path> with a JSON body carrying userName,
 *    password and language;
 *  - failures are an "error" object {context, message, id, code, component}
 *    inside an otherwise normal response — typically with HTTP 200 — so a
 *    200 status alone never means success;
 *  - the print method answers with PDF bytes, or JSON with an error.
 *
 * @package BulCommerce
 */

namespace BulCommerce\Couriers\Speedy;

use BulCommerce\Shipping\CourierError;
use BulCommerce\Shipping\Transport\HttpTransport;

final class SpeedyClient {

	public const BASE_URL = 'https://api.speedy.bg/v1';

	/** Speedy's numeric country id for Bulgaria (ISO 3166-1 numeric). */
	public const BULGARIA = 100;

	public function __construct(
		private HttpTransport $transport,
		private string $username,
		private string $password,
		private int $timeout = 20
	) {}

	/**
	 * @return array<string,mixed> decoded success body
	 * @throws CourierError
	 */
	public function call( string $path, array $payload, ?int $timeout = null ): array {
		$response = $this->send( $path, $payload, $timeout );
		$data     = is_string( $response['body'] ) ? json_decode( $response['body'], true ) : null;

		// Speedy's own refusal: the documented Error object, which it sends with HTTP 200 as often as not.
		// A bare string under the same name is not that - it is the label of the layer in front of Speedy
		// ("Bad Request"), which says nothing; such an answer is read below, where the reason is.
		if ( is_array( $data ) && is_array( $data['error'] ?? null ) && array() !== $data['error'] ) {
			throw CourierError::refused( self::error_message( $data['error'] ), (string) ( $data['error']['code'] ?? '' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- exception messages are escaped where they are displayed.
		}
		if ( is_array( $data ) && 200 === $response['status'] && is_string( $data['error'] ?? null ) && '' !== trim( $data['error'] ) ) {
			throw CourierError::refused( trim( $data['error'] ) ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- exception messages are escaped where they are displayed.
		}
		if ( 200 !== $response['status'] ) {
			// An answer that carries an "error" at all is a refusal, whatever shape that error is in and
			// whatever the status says - which is how this read before the wording was improved, and what
			// the callers that look at the kind expect: the courier settings hint, and the one that turns
			// Speedy's own words about a money transfer into what to change.
			$kind = is_array( $data ) && isset( $data['error'] ) ? CourierError::REFUSED : CourierError::kind_for_status( (int) $response['status'] );
			throw new CourierError( $kind, sprintf( 'Speedy answered HTTP %1$d: %2$s', $response['status'], self::body_message( (string) $response['body'] ) ) ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- exception messages are escaped where they are displayed.
		}
		if ( ! is_array( $data ) ) {
			throw CourierError::unexpected( 'Speedy answered with something that is not JSON.' );
		}
		return $data;
	}

	/**
	 * A method that answers with a file (PDF labels, CSV nomenclature).
	 *
	 * @return array{body:string,content_type:string}
	 * @throws CourierError
	 */
	public function call_raw( string $path, array $payload, ?int $timeout = null ): array {
		$response = $this->send( $path, $payload, $timeout );
		$body     = (string) $response['body'];
		$type     = strtolower( (string) ( $response['content_type'] ?? '' ) );

		if ( str_contains( $type, 'json' ) || ( '' !== $body && '{' === $body[0] ) ) {
			$data = json_decode( $body, true );
			if ( is_array( $data ) && is_array( $data['error'] ?? null ) ) {
				throw CourierError::refused( self::error_message( $data['error'] ), (string) ( $data['error']['code'] ?? '' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- exception messages are escaped where they are displayed.
			}
			throw CourierError::unexpected( 'Speedy answered with JSON where a file was expected.' );
		}
		if ( 200 !== $response['status'] || '' === $body ) {
			$kind = CourierError::kind_for_status( (int) $response['status'] );
			throw new CourierError( $kind, sprintf( 'Speedy did not return the file (HTTP %1$d): %2$s', $response['status'], self::body_message( $body ) ) ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- exception messages are escaped where they are displayed.
		}
		return array(
			'body'         => $body,
			'content_type' => $type,
		);
	}

	/** @return array{status:int|null,body:string|null,error:string,content_type?:string} */
	private function send( string $path, array $payload, ?int $timeout ): array {
		if ( '' === $this->username || '' === $this->password ) {
			throw CourierError::config( 'Speedy username and password are not set.' );
		}
		$json = json_encode( // phpcs:ignore WordPress.WP.AlternativeFunctions.json_encode_json_encode -- also runs outside WordPress (unit tests).
			array(
				'userName' => $this->username,
				'password' => $this->password,
				'language' => 'BG',
			) + $payload,
			JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES
		);
		if ( false === $json ) {
			throw CourierError::config( 'The Speedy request could not be encoded.' );
		}
		$response = $this->transport->post_json( self::BASE_URL . '/' . ltrim( $path, '/' ), $json, array(), $timeout ?? $this->timeout );
		if ( null === $response['status'] ) {
			throw CourierError::transport( 'Speedy could not be reached: ' . $response['error'] ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- exception messages are escaped where they are displayed.
		}
		// The whole answer of a refusal goes to the log - never the request, which carries the password.
		// Speedy's own wording is sometimes in a shape the message above cannot read, and then the log is
		// the only place left to look; a merchant should not have to guess what the courier objected to.
		if ( 200 !== $response['status'] && function_exists( 'wc_get_logger' ) ) {
			wc_get_logger()->error(
				sprintf( 'Speedy %1$s answered HTTP %2$d: %3$s', $path, $response['status'], mb_substr( trim( (string) $response['body'] ), 0, 2000 ) ),
				array( 'source' => 'bulcommerce' )
			);
		}
		return $response;
	}

	/**
	 * What a failed answer actually says, whatever shape it came in.
	 *
	 * Speedy's own refusals are an "error" object and are read before this; what reaches here is the
	 * answer of the layer in front of it - a body it could not parse, a method it does not know - which
	 * carries its own wording under other names, or none at all. Saying "HTTP 400 without a readable
	 * error" left the merchant with nowhere to go; whatever the answer does say is worth more.
	 */
	public static function body_message( string $body ): string {
		$body = trim( $body );
		if ( '' === $body ) {
			return 'it sent no explanation. See the WooCommerce log (source "bulcommerce").';
		}
		$data = json_decode( $body, true );
		if ( is_array( $data ) ) {
			// An "error" that is a plain string, and the names the layer in front of Speedy uses.
			// A reason first; "error" last, because that is where a bare label like "Bad Request" sits.
			foreach ( array( 'message', 'detail', 'error_description', 'title', 'error' ) as $name ) {
				$value = $data[ $name ] ?? null;
				if ( is_array( $value ) ) {
					$value = self::error_message( $value );
				}
				if ( is_string( $value ) && '' !== trim( $value ) ) {
					return trim( $value );
				}
			}
			// A list of them: say every one, so a rejected field is named rather than counted.
			$listed = array();
			foreach ( array( 'errors', 'violations' ) as $name ) {
				foreach ( (array) ( $data[ $name ] ?? array() ) as $one ) {
					$text = is_array( $one ) ? self::error_message( $one ) : (string) $one;
					if ( '' !== trim( $text ) && 'Speedy rejected the request.' !== $text ) {
						$listed[] = trim( $text );
					}
				}
			}
			if ( $listed ) {
				return implode( '; ', array_slice( array_unique( $listed ), 0, 5 ) );
			}
		}
		// Not a shape we know: the answer itself, short enough to read in a notice.
		$plain = trim( preg_replace( '/\s+/', ' ', wp_strip_all_tags( $body ) ) ?? '' );
		return '' !== $plain ? mb_substr( $plain, 0, 300 ) : 'it sent no explanation. See the WooCommerce log (source "bulcommerce").';
	}

	/** "message (context)" without Speedy's internal reference id noise. */
	public static function error_message( array $error ): string {
		$message = trim( (string) ( $error['message'] ?? '' ) );
		$id      = (string) ( $error['id'] ?? '' );
		if ( '' !== $id ) {
			$message = trim( str_replace( '(' . $id . ')', '', $message ) );
		}
		if ( 'bg.error.invalid.credentials' === $message ) {
			$message = 'Invalid Speedy username or password.';
		}
		$context = trim( (string) ( $error['context'] ?? $error['component'] ?? '' ) );
		return '' !== $context ? $message . ' (' . $context . ')' : ( '' !== $message ? $message : 'Speedy rejected the request.' );
	}
}
