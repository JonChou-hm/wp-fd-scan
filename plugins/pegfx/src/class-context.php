<?php
/**
 * The active currency for the current request.
 *
 * @package PegFX
 */

namespace PegFX;

use PegFX\Domain\Currency_Config;
use PegFX\Domain\Currency_Resolver;

/**
 * Decides which currency this request shows and charges in, and which currency is the visitor's.
 *
 * Only frontend requests ever leave the base currency: wp-admin, admin-ajax called from
 * wp-admin, REST routes other than the Store API and this plugin's own routes, cron and
 * WP-CLI always use the base currency, so nothing is converted twice or stored converted.
 */
final class Context {

	public const COOKIE      = 'pegfx_currency';
	public const QUERY_ARG   = 'pegfx_currency';
	public const HINT_COOKIE = 'pegfx_resolved';

	/**
	 * Memoized frontend check.
	 *
	 * @var bool|null
	 */
	private ?bool $frontend = null;

	/**
	 * Memoized currency of the visitor.
	 *
	 * @var string|null
	 */
	private ?string $visitor = null;

	/**
	 * Currency forced for this request (order-pay and order-received pages).
	 *
	 * @var string|null
	 */
	private ?string $forced = null;

	/**
	 * Recursion guard: resolving may run filters that ask for the currency again.
	 *
	 * @var bool
	 */
	private bool $resolving = false;

	/**
	 * Whether amounts are being calculated in the base currency right now (shipping methods).
	 *
	 * @var bool
	 */
	private bool $base_precision = false;

	/**
	 * Create the context.
	 *
	 * @param Store    $store    Option storage.
	 * @param Exchange $exchange Offered currencies.
	 */
	public function __construct(
		private readonly Store $store,
		private readonly Exchange $exchange
	) {
	}

	/**
	 * Whether this request may show a non-base currency.
	 *
	 * @return bool
	 */
	public function is_frontend(): bool {
		if ( null === $this->frontend ) {
			$this->frontend = $this->detect_frontend();
		}
		return $this->frontend;
	}

	/**
	 * The active currency code: the one this request shows prices in and charges in.
	 *
	 * In checkout-only mode that is always the base currency; the visitor's own currency
	 * (visitor()) is only shown as an estimate at the cart and checkout.
	 *
	 * @return string
	 */
	public function active(): string {
		$base = $this->exchange->base();
		if ( ! $this->is_frontend() ) {
			return $base;
		}
		if ( null !== $this->forced ) {
			return $this->forced;
		}
		if ( $this->store->settings()->checkout_only() ) {
			return $base;
		}
		return $this->visitor();
	}

	/**
	 * The visitor's currency: their switcher choice, else the currency of their country, else
	 * the base currency.
	 *
	 * @return string
	 */
	public function visitor(): string {
		$base = $this->exchange->base();
		if ( ! $this->is_frontend() ) {
			return $base;
		}
		if ( null !== $this->visitor ) {
			return $this->visitor;
		}
		if ( $this->resolving ) {
			return $base;
		}

		$this->resolving = true;
		$explicit        = $this->explicit_choice();
		// Geolocation only runs when there is no usable explicit choice.
		$country = ( null !== $explicit && $this->is_valid_choice( $explicit ) ) ? null : $this->country();
		$code    = Currency_Resolver::resolve( $explicit, $country, $this->exchange->country_map(), $base );

		/**
		 * Filters the currency resolved for this visitor.
		 *
		 * @param string $code     Resolved currency code (base or an offered currency).
		 * @param string $base     Store base currency.
		 * @param string|null $explicit Code chosen with the switcher (query or cookie), unvalidated.
		 */
		$filtered = apply_filters( 'pegfx_active_currency', $code, $base, $explicit );
		$filtered = is_string( $filtered ) ? $filtered : $code;

		$this->visitor   = $this->is_valid_choice( $filtered ) ? $filtered : $base;
		$this->resolving = false;

		return $this->visitor;
	}

	/**
	 * Whether the active currency is the base currency.
	 *
	 * @return bool
	 */
	public function is_base(): bool {
		return $this->active() === $this->exchange->base();
	}

	/**
	 * Force a currency for the rest of the request, e.g. the currency of the order being paid.
	 *
	 * @param string $code Currency code.
	 * @return void
	 */
	public function force( string $code ): void {
		$code = Currency_Config::normalize_code( $code );
		if ( null !== $code ) {
			$this->forced = $code;
		}
	}

	/**
	 * Whether this request shows an order in its own currency (see force()).
	 *
	 * @return bool
	 */
	public function is_forced(): bool {
		return null !== $this->forced;
	}

	/**
	 * Whether a code is the base currency or an offered currency.
	 *
	 * @param string $code Currency code.
	 * @return bool
	 */
	public function is_valid_choice( string $code ): bool {
		return $code === $this->exchange->base() || $this->exchange->is_offered( $code );
	}

	/**
	 * Code from the query argument, else from the cookie. Unvalidated.
	 *
	 * @return string|null
	 */
	public function explicit_choice(): ?string {
		$from_query = $this->query_choice();
		if ( null !== $from_query ) {
			return $from_query;
		}
		if ( isset( $_COOKIE[ self::COOKIE ] ) && is_string( $_COOKIE[ self::COOKIE ] ) ) {
			return Currency_Config::normalize_code( sanitize_text_field( wp_unslash( $_COOKIE[ self::COOKIE ] ) ) );
		}
		return null;
	}

	/**
	 * Code from the `pegfx_currency` query argument. Unvalidated.
	 *
	 * @return string|null
	 */
	public function query_choice(): ?string {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- A display preference, not a state change on the site.
		if ( isset( $_GET[ self::QUERY_ARG ] ) && is_string( $_GET[ self::QUERY_ARG ] ) ) {
			// phpcs:ignore WordPress.Security.NonceVerification.Recommended
			return Currency_Config::normalize_code( sanitize_text_field( wp_unslash( $_GET[ self::QUERY_ARG ] ) ) );
		}
		return null;
	}

	/**
	 * Apply a visitor's choice for the rest of the request and remember it.
	 *
	 * @param string $code Currency code, unvalidated.
	 * @return bool Whether the code was valid and is now the visitor's currency.
	 */
	public function choose( string $code ): bool {
		$code = Currency_Config::normalize_code( $code );
		if ( null === $code || ! $this->is_frontend() || ! $this->is_valid_choice( $code ) ) {
			return false;
		}
		$this->remember( $code );
		$this->visitor = null;
		return true;
	}

	/**
	 * Remember the visitor's choice for 30 days.
	 *
	 * @param string $code Valid currency code.
	 * @return void
	 */
	public function remember( string $code ): void {
		if ( headers_sent() ) {
			return;
		}
		setcookie(
			self::COOKIE,
			$code,
			array(
				'expires'  => time() + 30 * DAY_IN_SECONDS,
				'path'     => '/',
				'secure'   => is_ssl(),
				'httponly' => true,
				'samesite' => 'Lax',
			)
		);
		$_COOKIE[ self::COOKIE ] = $code;
	}

	/**
	 * Tell the browser which currency this visitor resolved to, so cached pages can skip the refresh request.
	 *
	 * Only call this on responses that are never cached (REST, non-base pages, redirects): a
	 * Set-Cookie header stored in a shared page cache would be replayed to every visitor.
	 *
	 * @param string $code Resolved currency code.
	 * @return void
	 */
	public function remember_resolved( string $code ): void {
		if ( headers_sent() || ( isset( $_COOKIE[ self::HINT_COOKIE ] ) && $_COOKIE[ self::HINT_COOKIE ] === $code ) ) {
			return;
		}
		setcookie(
			self::HINT_COOKIE,
			$code,
			array(
				'expires'  => time() + DAY_IN_SECONDS,
				'path'     => '/',
				'secure'   => is_ssl(),
				'httponly' => false,
				'samesite' => 'Lax',
			)
		);
		$_COOKIE[ self::HINT_COOKIE ] = $code;
	}

	/**
	 * Start or stop calculating in the base currency's precision (shipping methods work in base amounts).
	 *
	 * @param bool $on Whether base precision applies.
	 * @return void
	 */
	public function set_base_precision( bool $on ): void {
		$this->base_precision = $on;
	}

	/**
	 * Whether amounts are currently calculated in the base currency's precision.
	 *
	 * @return bool
	 */
	public function in_base_precision(): bool {
		return $this->base_precision;
	}

	/**
	 * Visitor country from WooCommerce geolocation, when enabled.
	 *
	 * WC_Geolocation reads Cloudflare's CF-IPCountry header and other proxy headers first,
	 * then the MaxMind database when that integration is set up. Its fallbacks that ask
	 * third-party services for the visitor's IP address or country stay off: Peg FX never
	 * contacts another server.
	 *
	 * @return string|null
	 */
	public function country(): ?string {
		if ( ! $this->store->settings()->geolocate || ! class_exists( \WC_Geolocation::class ) ) {
			return null;
		}

		$location = \WC_Geolocation::geolocate_ip( '', false, false );
		$country  = is_array( $location ) && isset( $location['country'] ) ? (string) $location['country'] : '';

		return '' === $country ? null : strtoupper( $country );
	}

	/**
	 * Classify the request.
	 *
	 * Runs before the query is parsed, so REST requests are recognized from the URI, the way
	 * WooCommerce does it.
	 *
	 * @return bool
	 */
	private function detect_frontend(): bool {
		if ( ( defined( 'WP_CLI' ) && WP_CLI ) || wp_doing_cron() ) {
			return false;
		}

		$route = $this->rest_route();
		if ( null !== $route ) {
			return 0 === strpos( $route, '/wc/store/' ) || 0 === strpos( $route, '/pegfx/' );
		}

		// WooCommerce's own frontend AJAX (?wc-ajax=, add to cart, checkout updates) also defines
		// DOING_AJAX but never serves wp-admin, and a no-referrer policy must not change its currency.
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only routing check.
		if ( ! empty( $_GET['wc-ajax'] ) ) {
			return true;
		}

		if ( wp_doing_ajax() ) {
			// Browsers send a referer with frontend admin-ajax calls. Server-to-server calls such as
			// Action Scheduler's async queue runner send none and may carry an admin's cookies, so
			// they stay in the base currency.
			$referer = wp_get_raw_referer();
			return false !== $referer && 0 !== strpos( $referer, admin_url() );
		}

		return ! is_admin();
	}

	/**
	 * The REST route of this request, or null when it is not a REST request.
	 *
	 * @return string|null
	 */
	private function rest_route(): ?string {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only routing check.
		if ( isset( $_GET['rest_route'] ) && is_string( $_GET['rest_route'] ) ) {
			// phpcs:ignore WordPress.Security.NonceVerification.Recommended
			return '/' . ltrim( rawurldecode( sanitize_text_field( wp_unslash( $_GET['rest_route'] ) ) ), '/' );
		}

		if ( empty( $_SERVER['REQUEST_URI'] ) || ! is_string( $_SERVER['REQUEST_URI'] ) ) {
			return null;
		}

		$path   = (string) wp_parse_url( '/' . ltrim( sanitize_text_field( wp_unslash( $_SERVER['REQUEST_URI'] ) ), '/' ), PHP_URL_PATH );
		$prefix = '/' . trim( rest_get_url_prefix(), '/' ) . '/';
		$offset = strpos( $path, $prefix );
		if ( false === $offset ) {
			return null;
		}

		return '/' . substr( $path, $offset + strlen( $prefix ) );
	}
}
