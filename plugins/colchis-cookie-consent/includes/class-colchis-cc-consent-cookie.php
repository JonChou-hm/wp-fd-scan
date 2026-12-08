<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Keeps the consent cookie alive in Safari.
 *
 * Safari's Intelligent Tracking Prevention deletes cookies written by JavaScript
 * (document.cookie) after 7 days, so a visitor who has already made a choice is
 * asked again every week. Cookies set by the server in an HTTP response are not
 * capped that way.
 *
 * This class re-issues the SAME cookie value over HTTP:
 *
 *   - a tiny REST endpoint (POST /wp-json/colchis/v1/refresh-consent) reads the
 *     cookie the browser itself sent and writes it back with a full expiry;
 *   - the endpoint ignores the request body entirely, so nobody can plant or
 *     change someone else's consent (no CSRF surface, no nonce needed);
 *   - a small inline script calls it right after a choice is made, and at most
 *     once a day afterwards.
 *
 * REST requests are never stored by page caches, so this cannot leak one
 * visitor's cookie into a cached page served to another visitor.
 */
class Colchis_CC_Consent_Cookie {

	const COOKIE    = 'colchis_consent';
	const REST_NS   = 'colchis/v1';
	const ROUTE     = '/refresh-consent';
	const CRON_HOOK = 'colchis_cc_refresh_scope';
	// Stored value is 'domain' (the site is registered: cookie shared with subdomains) or 'host'.
	const SCOPE     = 'colchis_cc_cookie_scope';

	/** Matches a percent-encoded JSON value; anything else is not ours. */
	const RAW_VALUE = '/^[A-Za-z0-9%_\-\.~!*\'()]{1,2048}$/';

	public function __construct() {
		add_action( 'rest_api_init', array( $this, 'register_route' ) );
		add_action( 'wp_footer', array( $this, 'print_script' ), 99 );
		// Connected sites re-check once a day how the banner scopes the cookie.
		add_action( self::CRON_HOOK, array( __CLASS__, 'refresh_scope' ) );
		add_action( 'init', array( __CLASS__, 'schedule' ) );
	}

	public static function schedule() {
		$scheduled = wp_next_scheduled( self::CRON_HOOK );
		if ( Colchis_CC_Settings::is_connected() ) {
			if ( ! $scheduled ) {
				wp_schedule_event( time() + HOUR_IN_SECONDS, 'daily', self::CRON_HOOK );
			}
		} elseif ( $scheduled ) {
			wp_clear_scheduled_hook( self::CRON_HOOK );
		}
	}

	/**
	 * The banner writes the cookie with "Domain=<registered domain>" once the platform
	 * knows this site, and host-only before that. The server has to write it exactly the
	 * same way, otherwise the browser keeps two cookies of the same name and a later
	 * change of mind may be shadowed by the stale one.
	 *
	 * The answer is stored in an option so no request to the platform happens while a
	 * visitor waits; it is refreshed daily by cron and whenever the settings page checks
	 * the connection.
	 */
	public static function set_scope( $registered ) {
		update_option( self::SCOPE, $registered ? 'domain' : 'host', false );
	}

	public static function refresh_scope() {
		if ( ! Colchis_CC_Settings::is_connected() ) {
			return; // Not connected: the banner writes a host-only cookie and we never ask the platform.
		}
		$response = wp_remote_get(
			trailingslashit( COLCHIS_CC_API_URL ) . 'v1/banner/' . rawurlencode( Colchis_CC_Settings::site_host() ),
			array(
			'timeout' => 8,
			'headers' => array( 'Accept' => 'application/json' ),
			)
		);
		if ( is_wp_error( $response ) || 200 !== (int) wp_remote_retrieve_response_code( $response ) ) {
			return; // Keep whatever we knew; a failed check must not change how cookies are written.
		}
		$data = json_decode( wp_remote_retrieve_body( $response ), true );
		self::set_scope( is_array( $data ) && ! empty( $data['registered'] ) );
	}

	/**
	 * The Domain attribute to write, or '' for a host-only cookie.
	 */
	public static function cookie_domain() {
		if ( ! Colchis_CC_Settings::is_connected() || 'domain' !== get_option( self::SCOPE, 'host' ) ) {
			return '';
		}
		$domain = Colchis_CC_Settings::site_host();
		$host   = strtolower( (string) wp_parse_url( home_url(), PHP_URL_HOST ) );
		if ( ! $domain || 'localhost' === $domain ) {
			return '';
		}
		// Only a domain this site actually belongs to, exactly as the banner checks it.
		if ( $host !== $domain && substr( $host, - strlen( $domain ) - 1 ) !== '.' . $domain ) {
			return '';
		}
		return $domain;
	}

	public static function enabled() {
		$s = Colchis_CC_Settings::get();
		return ! empty( $s['enabled'] ) && ! empty( $s['safari_cookie'] );
	}

	/**
	 * How long the refreshed cookie should live. Mirrors the banner's own default;
	 * sites that changed it in the dashboard can match it with this filter.
	 */
	public static function expiry_days() {
		$days = (int) apply_filters( 'colchis_cc_consent_expiry_days', 180 );
		return max( 1, min( 395, $days ) );
	}

	public function register_route() {
		register_rest_route(
			self::REST_NS,
			self::ROUTE,
			array(
				'methods'             => 'POST',
				'callback'            => array( $this, 'handle' ),
				'permission_callback' => '__return_true', // Visitors are anonymous; nothing is read from the request.
			)
		);
	}

	/**
	 * The cookie exactly as the browser sent it, still percent-encoded.
	 * PHP's $_COOKIE is already decoded, and re-encoding it would not always
	 * reproduce the original value, so the raw header is parsed instead.
	 */
	public static function raw_cookie_value() {
		if ( empty( $_SERVER['HTTP_COOKIE'] ) ) {
			return '';
		}
		// The raw header must stay byte-for-byte as sent: sanitising here would
		// change the percent-encoded value and break the comparison below. The
		// extracted value is never output or stored; it is accepted only after
		// is_valid() matches it against a strict allow-list pattern.
		// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
		$header = (string) wp_unslash( $_SERVER['HTTP_COOKIE'] );
		foreach ( explode( ';', $header ) as $pair ) {
			$pair = trim( $pair, " \n\r\t\v\0" );
			if ( 0 !== strpos( $pair, self::COOKIE . '=' ) ) {
				continue;
			}
			return substr( $pair, strlen( self::COOKIE ) + 1 );
		}
		return '';
	}

	/**
	 * True only for a value that is safe to send straight back in a Set-Cookie
	 * header AND looks like a consent record the banner wrote.
	 */
	public static function is_valid( $raw ) {
		if ( ! is_string( $raw ) || ! preg_match( self::RAW_VALUE, $raw ) ) {
			return false;
		}
		$data = json_decode( urldecode( $raw ), true );
		if ( ! is_array( $data ) ) {
			return false;
		}
		if ( ! isset( $data['v'], $data['cat'], $data['ts'] ) ) {
			return false;
		}
		return 2 === (int) $data['v'] && is_array( $data['cat'] ) && is_numeric( $data['ts'] );
	}

	public function handle() {
		$response = new WP_REST_Response( array( 'refreshed' => false ) );
		$response->header( 'Cache-Control', 'private, no-store' );

		if ( ! self::enabled() ) {
			return $response;
		}

		$raw = self::raw_cookie_value();
		if ( ! self::is_valid( $raw ) ) {
			return $response;
		}

		$expires = time() + self::expiry_days() * DAY_IN_SECONDS;
		$path    = defined( 'COOKIEPATH' ) && COOKIEPATH ? COOKIEPATH : '/';
		$domain  = self::cookie_domain();

		$options = array(
			'expires'  => $expires,
			'path'     => $path,
			'secure'   => is_ssl(),
			'httponly' => false, // the banner script has to read this cookie
			'samesite' => 'Lax',
		);

		// Writing a domain-wide cookie leaves any host-only copy in place, and the browser
		// would then send both. The banner removes that duplicate the same way.
		if ( $domain ) {
			setrawcookie( self::COOKIE, '', array_merge( $options, array( 'expires' => time() - DAY_IN_SECONDS ) ) );
			$options['domain'] = $domain;
		}

		// setrawcookie: the value is already encoded and validated above, and
		// re-encoding it could change what the banner reads back.
		setrawcookie( self::COOKIE, $raw, $options );

		$response->set_data(
			array(
				'refreshed' => true,
				'expires'   => gmdate( 'c', $expires ),
			)
		);
		return $response;
	}

	public function print_script() {
		if ( ! self::enabled() || ! Colchis_CC_Frontend::should_output() ) {
			return;
		}

		$url = esc_url_raw( rest_url( self::REST_NS . self::ROUTE ) );

		$js = <<<'JS'
(function (w, d) {
	var N = 'colchis_consent', K = 'colchis_refreshed_at', U = %s, DAY = 86400000;
	function hasConsent() { return d.cookie.indexOf(N + '=') > -1; }
	function stamp(v) {
		try { return v === undefined ? w.localStorage.getItem(K) : w.localStorage.setItem(K, v); }
		catch (e) { return null; }
	}
	function refresh(force) {
		if (!hasConsent()) return;
		var last = parseInt(stamp(), 10) || 0;
		if (!force && Date.now() - last < DAY) return;
		try {
			w.fetch(U, { method: 'POST', credentials: 'same-origin', cache: 'no-store' })
				.then(function (r) { if (r && r.ok) stamp(String(Date.now())); })
				['catch'](function () { });
		} catch (e) { }
	}
	w.addEventListener('colchis:consent', function () { stamp('0'); setTimeout(function () { refresh(true); }, 300); });
	if ('loading' === d.readyState) { w.addEventListener('DOMContentLoaded', function () { refresh(false); }); }
	else { refresh(false); }
})(window, document);
JS;

		$js = sprintf( $js, wp_json_encode( $url ) );

		// Same "do not touch" hints the main script carries, so optimizers leave it alone.
		echo "<script data-cfasync=\"false\" data-no-optimize=\"1\" data-no-defer=\"1\" data-no-minify=\"1\" nowprocket>\n"
			. $js // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- only a JSON-encoded URL is interpolated
			. "\n</script>\n";
	}
}
