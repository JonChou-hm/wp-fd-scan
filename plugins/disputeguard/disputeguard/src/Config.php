<?php
/**
 * Static configuration: URLs, identifiers and option names.
 *
 * @package DisputeGuard\WooCommerce
 */

namespace DisputeGuard\WooCommerce;

defined( 'ABSPATH' ) || exit;

/**
 * Plugin-wide configuration.
 */
final class Config {

	const DEFAULT_APP_URL = 'https://app.disputeguard.com';
	const PLATFORM        = 'woocommerce';
	const TEXT_DOMAIN     = 'disputeguard';
	const REST_NAMESPACE  = 'disputeguard/v1';
	const REST_EVIDENCE   = '/evidence';
	const AS_GROUP        = 'disputeguard';
	const LOG_SOURCE      = 'disputeguard';
	const ADMIN_PAGE_SLUG = 'disputeguard';
	const CAPABILITY      = 'manage_woocommerce';

	/**
	 * Plugin version.
	 */
	public static function version(): string {
		return defined( 'DISPUTEGUARD_WC_VERSION' ) ? (string) DISPUTEGUARD_WC_VERSION : '0.0.0';
	}

	/**
	 * DisputeGuard app base URL (no trailing slash). Override with the DISPUTEGUARD_APP_URL constant.
	 */
	public static function app_url(): string {
		$url = defined( 'DISPUTEGUARD_APP_URL' ) && DISPUTEGUARD_APP_URL ? (string) DISPUTEGUARD_APP_URL : self::DEFAULT_APP_URL;

		/**
		 * Filters the DisputeGuard app base URL.
		 *
		 * @param string $url App URL without trailing slash.
		 */
		$url = (string) apply_filters( 'disputeguard_app_url', $url );

		return rtrim( $url, '/' );
	}

	/**
	 * Connect API base URL, e.g. https://app.disputeguard.com/api/v1.
	 */
	public static function api_base(): string {
		return self::app_url() . '/api/v1';
	}

	/**
	 * Connect handshake URL (connect-protocol.md §2).
	 *
	 * @param array<string, string> $params site_url, site_name, return_url, state.
	 */
	public static function connect_url( array $params ): string {
		return self::app_url() . '/connect/' . self::PLATFORM . '?' . http_build_query( $params, '', '&', PHP_QUERY_RFC3986 );
	}

	/**
	 * Dashboard URL of a dispute.
	 *
	 * @param string $dispute_id DisputeGuard dispute id.
	 */
	public static function dispute_url( string $dispute_id ): string {
		return self::app_url() . '/disputes/' . rawurlencode( $dispute_id );
	}

	/**
	 * Host of the app URL (used to allow safe redirects to it).
	 */
	public static function app_host(): string {
		$host = wp_parse_url( self::app_url(), PHP_URL_HOST );
		return is_string( $host ) ? $host : '';
	}

	/**
	 * Public REST callback URL for runtime evidence requests.
	 */
	public static function callback_url(): string {
		return rest_url( self::REST_NAMESPACE . self::REST_EVIDENCE );
	}

	/**
	 * Settings page URL.
	 *
	 * @param array<string, string> $args Extra query args.
	 */
	public static function settings_url( array $args = array() ): string {
		return add_query_arg( array_merge( array( 'page' => self::ADMIN_PAGE_SLUG ), $args ), admin_url( 'admin.php' ) );
	}

	/**
	 * User-Agent header sent to the Connect API.
	 */
	public static function user_agent(): string {
		return 'DisputeGuard-WooCommerce/' . self::version();
	}
}
