<?php
/**
 * Econt JSON API transport: endpoints, authentication and error decoding.
 *
 * Observed contract (public docs + demo environment, 2026-09-14):
 *  - every call is POST <base>/<Package>/<Service>.<method>.json with HTTP Basic auth;
 *  - success is HTTP 200 with the documented result object;
 *  - failures come back as an Error object {type, message, fields, innerErrors}
 *    — typically with HTTP 517 — whose useful text may sit several levels down
 *    in innerErrors.
 *
 * @package BulCommerce
 */

namespace BulCommerce\Couriers\Econt;

use BulCommerce\Shipping\CourierError;
use BulCommerce\Shipping\Transport\HttpTransport;

final class EcontClient {

	public const DEMO_URL       = 'https://demo.econt.com/ee/services';
	public const PRODUCTION_URL = 'https://ee.econt.com/services';

	/** Credentials Econt publishes for its demo environment. */
	public const DEMO_USERNAME = 'iasp-dev';
	public const DEMO_PASSWORD = '1Asp-dev';

	public function __construct(
		private HttpTransport $transport,
		private bool $demo,
		private string $username,
		private string $password,
		private int $timeout = 20
	) {}

	public static function base_url( bool $demo ): string {
		return $demo ? self::DEMO_URL : self::PRODUCTION_URL;
	}

	/** Floats of the payload as marked text, written back as bare numbers after encoding. */
	private static function numbers_marked( array $payload ): array {
		array_walk_recursive(
			$payload,
			static function ( &$value ): void {
				if ( is_float( $value ) && is_finite( $value ) ) {
					$value = "\x01" . (string) $value . "\x01";
				}
			}
		);
		return $payload;
	}

	/**
	 * @return array<string,mixed> decoded success body
	 * @throws CourierError
	 */
	public function call( string $path, array $payload, ?int $timeout = null ): array {
		if ( '' === $this->username || '' === $this->password ) {
			throw CourierError::config( 'Econt username and password are not set.' );
		}
		// Amounts as written (0.29, not 0.28999999999999998 on hosts with an old serialize_precision):
		// each number goes out as PHP writes it, not as json_encode expands it.
		$json = json_encode( self::numbers_marked( $payload ), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES ); // phpcs:ignore WordPress.WP.AlternativeFunctions.json_encode_json_encode -- also runs outside WordPress (unit tests).
		$json = is_string( $json ) ? (string) preg_replace( '/"\\\\u0001(-?[0-9.]+(?:E[+-]?[0-9]+)?)\\\\u0001"/', '$1', $json ) : false;
		if ( false === $json ) {
			throw CourierError::config( 'The Econt request could not be encoded.' );
		}

		$response = $this->transport->post_json(
			self::base_url( $this->demo ) . '/' . ltrim( $path, '/' ),
			$json,
			array( 'Authorization' => 'Basic ' . base64_encode( $this->username . ':' . $this->password ) ), // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode -- HTTP Basic authentication header required by the courier API.
			$timeout ?? $this->timeout
		);

		if ( null === $response['status'] ) {
			throw CourierError::transport( 'Econt could not be reached: ' . $response['error'] ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- exception messages are escaped where they are displayed.
		}

		$data = is_string( $response['body'] ) ? json_decode( $response['body'], true ) : null;

		if ( is_array( $data ) && self::is_error_object( $data ) ) {
			$flat    = self::flatten_error( $data );
			$message = '' !== $flat ? $flat : 'Econt rejected the request.';
			self::log_failure( $path, $payload, $message, (string) ( $data['type'] ?? '' ), $this->demo );
			$hint = self::config_hint( $message, $payload );
			if ( '' !== $hint ) {
				// A settings problem the merchant can fix, not a broken connection: say plainly what to change,
				// instead of leaving Econt's raw wording (and without flagging the credentials as refused).
				throw CourierError::config( $message . ' - ' . $hint ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- exception messages are escaped where they are displayed.
			}
			throw CourierError::refused( $message, (string) ( $data['type'] ?? '' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- exception messages are escaped where they are displayed.
		}
		if ( 200 !== $response['status'] ) {
			self::log_failure( $path, $payload, sprintf( 'HTTP %d without a readable error.', $response['status'] ), 'http_' . $response['status'], $this->demo );
			$kind = CourierError::kind_for_status( (int) $response['status'] );
			throw new CourierError( $kind, sprintf( 'Econt answered HTTP %d without a readable error.', $response['status'] ) ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- exception messages are escaped where they are displayed.
		}
		if ( ! is_array( $data ) ) {
			throw CourierError::unexpected( 'Econt answered with something that is not JSON.' );
		}
		return $data;
	}

	/**
	 * Download a label PDF from the URL Econt returned for the waybill.
	 *
	 * @throws CourierError
	 */
	public function fetch_pdf( string $url ): string {
		if ( ! preg_match( '#^https?://([a-z0-9-]+\.)*econt\.com/#i', $url ) ) {
			throw CourierError::unexpected( 'The label address is not an Econt URL.' );
		}
		// Econt returns its label address as http://: asked over https first, and as given only when
		// Econt's server does not answer over https (its demo does not for labels).
		$secure   = (string) preg_replace( '#^http://#i', 'https://', $url );
		// This label PDF carries no credentials, so following a redirect (a CDN or http->https hop) is safe.
		$response = $this->transport->get( $secure, array(), 30, 3 );
		if ( null === $response['status'] && $secure !== $url ) {
			$response = $this->transport->get( $url, array(), 30, 3 );
		}
		if ( null === $response['status'] ) {
			throw CourierError::transport( 'The Econt label could not be downloaded: ' . $response['error'] ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- exception messages are escaped where they are displayed.
		}
		if ( 200 !== $response['status'] || ! str_starts_with( (string) $response['body'], '%PDF' ) ) {
			throw CourierError::unexpected( sprintf( 'Econt did not return a PDF label (HTTP %d).', $response['status'] ) ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- exception messages are escaped where they are displayed.
		}
		return (string) $response['body'];
	}

	/** An Error object at the top level, as opposed to a result that merely contains "error" fields. */
	public static function is_error_object( array $data ): bool {
		return isset( $data['type'] ) && is_string( $data['type'] ) && array_key_exists( 'message', $data ) && ( array_key_exists( 'innerErrors', $data ) || array_key_exists( 'fields', $data ) );
	}

	/**
	 * Join the meaningful messages of an Error tree: "подател: Името на клиента не може да бъде празно".
	 */
	public static function flatten_error( ?array $error ): string {
		if ( ! $error ) {
			return '';
		}
		$messages = array();
		$walk     = static function ( array $node, string $prefix ) use ( &$walk, &$messages ): void {
			$text   = trim( (string) ( $node['message'] ?? '' ) );
			$text   = rtrim( $text, ': ' );
			$nested = array_filter( (array) ( $node['innerErrors'] ?? array() ), 'is_array' );
			$path   = '' !== $text ? ( '' !== $prefix ? $prefix . ': ' . $text : $text ) : $prefix;
			if ( ! $nested ) {
				if ( '' !== $path ) {
					$messages[] = $path;
				}
				return;
			}
			foreach ( $nested as $child ) {
				$walk( $child, $path );
			}
		};
		$walk( $error, '' );
		return implode( '; ', array_unique( $messages ) );
	}

	/**
	 * A plain, actionable hint for an Econt rejection the merchant can fix in the settings, or '' when the
	 * message is not one we recognise (then Econt's own wording is shown as-is).
	 *
	 * @param array<string,mixed> $payload what was sent, so the hint names the setting that asked for it
	 */
	private static function config_hint( string $message, array $payload = array() ): string {
		// "Посочили сте грешен клиентски номер за платец подател …": Econt will not bill the sender on this
		// account. Three settings can ask for it, and we know which of them this request carried, so the
		// hint names that one instead of listing all three and leaving the merchant to guess which applies.
		if ( false === mb_stripos( $message, 'платец подател' ) && false === mb_stripos( $message, 'клиентски номер за платец' ) ) {
			return '';
		}
		$label = (array) ( $payload['label'] ?? array() );
		if ( 'credit' === ( $label['paymentSenderMethod'] ?? '' ) ) {
			// Only some waybills carry this, which is what makes it so hard to see: the shop pays the
			// courier on an order whose delivery is free, and on those alone the contract is asked for.
			return __( 'Econt will not bill the courier service to your contract: this account has no credit agreement. In the Econt settings set "How we pay the courier" to "default". Only orders the shop pays the courier for are refused - an order with free delivery, or one you set to be paid by the shop - which is why other waybills are created.', 'bulcommerce' );
		}
		if ( isset( $label['paymentReceiverAmount'] ) ) {
			return __( 'Econt does not allow this account to split the courier fee: with "the receiver, at your fixed price" the rest of the fee is billed to you, and that needs a third-party-payer agreement. In the Econt settings set "Courier fee paid by" to "the receiver" or "us (the sender)", or ask Econt for the agreement.', 'bulcommerce' );
		}
		if ( '' !== (string) ( $label['services']['cdPayOptionsTemplate'] ?? '' ) ) {
			return __( 'The cash-on-delivery agreement chosen in the Econt settings is not one this account owns, so Econt will not pay the money out to it. Choose another agreement in the Econt settings.', 'bulcommerce' );
		}
		return __( 'Econt refused to bill the sender (wrong client number for the payer). Check these Econt settings: "Courier fee paid by" should be "us (the sender)" or "the receiver" - "your fixed price" needs a third-party-payer agreement; "How we pay the courier" should be "default" unless your Econt account has a credit (on-contract) agreement; and the chosen cash-on-delivery agreement must be one your account owns.', 'bulcommerce' );
	}

	/**
	 * Record a rejected Econt call in the WooCommerce log (source "bulcommerce-econt"), so a waybill
	 * error can be traced to exactly what was sent — the sender, its contract client and cash-on-delivery
	 * agreement, and the payment side. The buyer's personal data (receiver name, phone, e-mail, address)
	 * is redacted, and no credentials are ever in the payload (they travel in the Authorization header).
	 *
	 * @param array<string,mixed> $payload
	 */
	private static function log_failure( string $path, array $payload, string $message, string $type, bool $demo = false ): void {
		if ( ! function_exists( 'wc_get_logger' ) ) {
			return;
		}
		$redacted = self::redact( $payload );
		$json     = wp_json_encode( $redacted, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES );
		wc_get_logger()->error(
			sprintf( 'Econt rejected %1$s [%2$s] env=%3$s: %4$s | sent: %5$s', $path, '' !== $type ? $type : 'error', $demo ? 'demo' : 'production', $message, is_string( $json ) ? $json : '(unencodable)' ),
			array( 'source' => 'bulcommerce-econt' )
		);
	}

	/**
	 * A copy of a request payload safe to log: the buyer's personal data is replaced with "[hidden]",
	 * everything else (sender, office codes, services, payment) is kept for diagnosis.
	 *
	 * @param mixed $value
	 * @return mixed
	 */
	private static function redact( $value ) {
		$hide = array( 'receiverClient', 'receiverAddress', 'receiverAgent', 'email', 'phones', 'phone' );
		if ( ! is_array( $value ) ) {
			return $value;
		}
		$out = array();
		foreach ( $value as $key => $inner ) {
			$out[ $key ] = in_array( (string) $key, $hide, true ) ? '[hidden]' : self::redact( $inner );
		}
		return $out;
	}
}
