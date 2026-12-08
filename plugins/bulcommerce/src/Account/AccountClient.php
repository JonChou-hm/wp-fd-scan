<?php
/**
 * HTTP client for verifying a free BulCommerce licence key on the shared network server
 * (wpsupporting.com/api/wp — the same namespace BulCommerce Guard and the Pro licence already use).
 *
 * The merchant registers for a free key on the BulCommerce site; this client only verifies the key
 * they paste and binds it to the site's domain. The paid edition has its own key (its Pro licence),
 * so a Pro site never needs a free one. Every call is fail-closed for activation (a failure means
 * "not activated", never a made-up key) and reports a clear reason.
 *
 * @package BulCommerce
 */

namespace BulCommerce\Account;

use BulCommerce\Shipping\Transport\HttpTransport;
use BulCommerce\Shipping\Transport\WpHttpTransport;

final class AccountClient {

	private const TIMEOUT = 10;

	private static ?HttpTransport $transport = null;

	/** Tests can swap the transport. */
	public static function use_transport( ?HttpTransport $transport ): void {
		self::$transport = $transport;
	}

	private static function transport(): HttpTransport {
		return self::$transport ?? new WpHttpTransport();
	}

	/** The shared network API; the same base Guard uses, overridable with BULC_API_BASE for testing. */
	private static function base(): string {
		$base = defined( 'BULC_API_BASE' ) ? (string) BULC_API_BASE : 'https://wpsupporting.com/api/wp';
		return untrailingslashit( $base );
	}

	private static function domain(): string {
		$host = (string) ( wp_parse_url( home_url(), PHP_URL_HOST ) ?: '' );
		return preg_replace( '/^www\./i', '', $host ) ?? $host;
	}

	private static function plugin_version(): string {
		return BULCOMMERCE_VERSION . ( \BulCommerce\Edition::is_pro() ? '-pro' : '-free' );
	}

	/**
	 * Verify a free licence key the merchant pasted and bind it to this site's domain.
	 *
	 * @return array{ok:bool,error:string,email:string}
	 */
	public static function verify( string $key ): array {
		$payload  = array(
			'license_key'    => $key,
			'domain'         => self::domain(),
			'plugin_version' => self::plugin_version(),
		);
		$response = self::transport()->post_json(
			self::base() . '/free-verify',
			(string) wp_json_encode( $payload, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE ), // phpcs:ignore WordPress.WP.AlternativeFunctions.json_encode_json_encode -- consistent with the plugin's other HTTP clients.
			array(),
			self::TIMEOUT
		);
		$result = self::decode( $response );
		if ( ! $result['ok'] ) {
			return array( 'ok' => false, 'error' => '' !== $result['error'] ? $result['error'] : __( 'This licence key was not accepted. Check it and try again.', 'bulcommerce' ), 'email' => '' );
		}
		// Fail-closed: a 2xx activates only when the body says so (ok or valid true). A body that says
		// nothing either way — {} or an error object a proxy answered 200 with — is a rejection.
		$data = $result['data'];
		if ( true !== ( $data['ok'] ?? null ) && true !== ( $data['valid'] ?? null ) ) {
			return array( 'ok' => false, 'error' => (string) ( $data['error'] ?? $data['message'] ?? __( 'This licence key was not accepted. Check it and try again.', 'bulcommerce' ) ), 'email' => '' );
		}
		return array( 'ok' => true, 'error' => '', 'email' => (string) ( $data['email'] ?? '' ) );
	}

	/** Tell the server the site is no longer using its free key. Best-effort; the local key is
	 * cleared regardless by the caller. */
	public static function deactivate( string $key ): void {
		if ( '' === $key ) {
			return;
		}
		self::transport()->post_json(
			self::base() . '/free-deactivate',
			(string) wp_json_encode( array( 'license_key' => $key, 'domain' => self::domain() ) ), // phpcs:ignore WordPress.WP.AlternativeFunctions.json_encode_json_encode -- consistent with the plugin's other HTTP clients.
			array(),
			self::TIMEOUT
		);
	}

	/**
	 * @param array{status:int|null,body:string|null,error:string} $response
	 * @return array{ok:bool,data:array<string,mixed>,error:string}
	 */
	private static function decode( array $response ): array {
		$status = $response['status'] ?? null;
		if ( null === $status ) {
			return array( 'ok' => false, 'data' => array(), 'error' => __( 'Could not reach the BulCommerce server. Check the site\'s internet connection and try again.', 'bulcommerce' ) );
		}
		$decoded = is_string( $response['body'] ?? null ) ? json_decode( $response['body'], true ) : null;
		if ( (int) $status >= 200 && (int) $status < 300 ) {
			// A 2xx is trusted only when the body is the JSON the API promises: a captive portal or a proxy
			// answering 200 with an HTML page must not be read as a valid activation (fail-closed, as the class
			// contract requires — the same rule the paid edition's own HTTP client applies).
			if ( ! is_array( $decoded ) ) {
				return array( 'ok' => false, 'data' => array(), 'error' => __( 'The BulCommerce server gave an unexpected answer. Please try again in a moment.', 'bulcommerce' ) );
			}
			return array( 'ok' => true, 'data' => $decoded, 'error' => '' );
		}
		$data = is_array( $decoded ) ? $decoded : array();
		// A message the server sent takes precedence over the generic one for the status.
		$server = is_string( $data['error'] ?? null ) ? (string) $data['error'] : ( is_string( $data['message'] ?? null ) ? (string) $data['message'] : '' );
		$generic = match ( (int) $status ) {
			400     => __( 'The request was incomplete (no key or site address). Try again.', 'bulcommerce' ),
			401, 403, 404 => __( 'This licence key was not accepted. Check it and try again.', 'bulcommerce' ),
			409     => __( 'This key is already in use on another site. Deactivate it there first, or contact support.', 'bulcommerce' ),
			429     => __( 'Too many attempts. Wait a moment and try again.', 'bulcommerce' ),
			503     => __( 'The BulCommerce server is temporarily unavailable. Try again in a moment.', 'bulcommerce' ),
			default => sprintf( /* translators: %d: HTTP status code */ __( 'The server answered with an error (%d).', 'bulcommerce' ), (int) $status ),
		};
		return array( 'ok' => false, 'data' => $data, 'error' => '' !== $server ? $server : $generic );
	}
}
