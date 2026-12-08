<?php
/**
 * Login protection: country checks on logins, which the front-end country
 * blocking (template_redirect) never sees.
 *
 * Covers every way WordPress checks a password: wp-login.php (and renamed login
 * URLs, which still load it), login forms that call wp_signon() such as the
 * WooCommerce My Account form, XML-RPC, and application passwords (REST API).
 * Optionally also blocks viewing wp-login.php from countries that can't log in.
 *
 * Built to keep API use low (bots hammer wp-login.php): the country is only looked
 * up when someone actually submits a username, and lookups use the plugin's
 * 30-day per-IP cache. It never locks the owner out by accident: whitelisted IPs
 * always pass, a failed lookup lets the login through, and
 * define( 'EDZNET_GEO_LOGIN_UNLOCK', true ); in wp-config.php switches it off.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class EDZNET_Geo_Login_Guard {

	/** Seconds to wait for a lookup during a login, so a slow API never stalls logins for long. */
	const LOOKUP_TIMEOUT = 5;

	/** Shared with the settings page, which uses evaluate() to warn about lockouts. */
	private static $api;
	private static $blocker;

	/** Per-request result, so one login doesn't look the same IP up twice. */
	private $decision = null;

	public function __construct( $api, $blocker ) {
		self::$api     = $api;
		self::$blocker = $blocker;
		if ( 'off' === self::mode() || self::unlocked() ) {
			return;
		}
		// Late, so the result stands whatever the password checks returned; a blocked
		// visitor gets the same answer with a right or wrong password.
		add_filter( 'authenticate', array( $this, 'check_authenticate' ), 99, 3 );
		add_action( 'wp_authenticate_application_password_errors', array( $this, 'check_application_password' ), 10, 2 );
		if ( get_option( 'edznet_geo_login_page', 0 ) ) {
			add_action( 'login_init', array( $this, 'check_login_page' ), 1 );
		}
	}

	/** 'off', 'rules' (the site's blocking rules also apply to logins) or 'allow' (only listed countries). */
	public static function mode() {
		$mode = get_option( 'edznet_geo_login_mode', 'off' );
		return in_array( $mode, array( 'off', 'rules', 'allow' ), true ) ? $mode : 'off';
	}

	/** Emergency switch: define( 'EDZNET_GEO_LOGIN_UNLOCK', true ); in wp-config.php. */
	public static function unlocked() {
		return defined( 'EDZNET_GEO_LOGIN_UNLOCK' ) && EDZNET_GEO_LOGIN_UNLOCK;
	}

	/** Countries allowed to log in ('allow' mode), as upper-case ISO codes. */
	public static function allowed_countries() {
		$list = get_option( 'edznet_geo_login_countries', array() );
		return is_array( $list ) ? array_values( array_filter( array_map( 'strtoupper', $list ) ) ) : array();
	}

	/**
	 * @param WP_User|WP_Error|null $user     Result so far.
	 * @param string                $username Submitted username or email.
	 * @return WP_User|WP_Error|null
	 */
	public function check_authenticate( $user, $username, $password = '' ) {
		// Nothing submitted (the login form just being shown, or a cookie check): no lookup.
		if ( ! is_string( $username ) || '' === trim( $username ) ) {
			return $user;
		}
		$verdict = $this->verdict();
		if ( $verdict['blocked'] ) {
			EDZNET_Geo_Debug::log( 'login blocked for ' . $verdict['ip'] . ' (' . $verdict['reason'] . ')' );
			return new WP_Error( 'edznet_geo_login_blocked', esc_html__( 'Logins from your location are not allowed on this site.', 'edznet-geolocation' ) );
		}
		return $user;
	}

	/**
	 * Application passwords (REST API / XML-RPC clients) are checked outside the
	 * authenticate filter; adding an error here refuses them.
	 *
	 * @param WP_Error $errors Errors so far.
	 * @param WP_User  $user   User the password belongs to.
	 */
	public function check_application_password( $errors, $user = null ) {
		$verdict = $this->verdict();
		if ( $verdict['blocked'] && $errors instanceof WP_Error ) {
			EDZNET_Geo_Debug::log( 'application password blocked for ' . $verdict['ip'] . ' (' . $verdict['reason'] . ')' );
			$errors->add( 'edznet_geo_login_blocked', __( 'Logins from your location are not allowed on this site.', 'edznet-geolocation' ) );
		}
	}

	/** Optional: refuse the login, lost-password and registration screens themselves. */
	public function check_login_page() {
		$action = isset( $_REQUEST['action'] ) ? sanitize_key( wp_unslash( $_REQUEST['action'] ) ) : 'login'; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- only picks which screen is shown.
		// Logging out and password-protected posts must keep working.
		if ( in_array( $action, array( 'logout', 'postpass', 'confirmaction' ), true ) ) {
			return;
		}
		$verdict = $this->verdict();
		if ( $verdict['blocked'] ) {
			EDZNET_Geo_Debug::log( 'login page blocked for ' . $verdict['ip'] . ' (' . $verdict['reason'] . ')' );
			wp_die(
				'<h1>' . esc_html__( 'Access Restricted', 'edznet-geolocation' ) . '</h1><p>' . esc_html__( 'Logins from your location are not allowed on this site.', 'edznet-geolocation' ) . '</p>',
				esc_html__( 'Access Restricted', 'edznet-geolocation' ),
				array( 'response' => 403 )
			);
		}
	}

	/**
	 * Whether the current visitor may log in.
	 *
	 * @return array { blocked: bool, ip: string, reason: string }
	 */
	private function verdict() {
		if ( null === $this->decision ) {
			$ip             = self::visitor_ip();
			$this->decision = array_merge( array( 'ip' => $ip ), self::evaluate( $ip ) );
		}
		return $this->decision;
	}

	/**
	 * The login rules applied to one IP. Also used by the settings page to warn
	 * an administrator who would lock themselves out.
	 *
	 * @param string           $ip      Visitor IP.
	 * @param string|null      $mode    Mode to test (default: the saved one).
	 * @param array|null       $allowed Allowed countries to test (default: the saved ones).
	 * @return array { blocked: bool, reason: string, country: string }
	 */
	public static function evaluate( $ip, $mode = null, $allowed = null ) {
		$api     = self::$api;
		$blocker = self::$blocker;
		if ( ! $api || ! $blocker ) {
			return array( 'blocked' => false, 'reason' => 'not loaded', 'country' => '' );
		}
		$mode    = null === $mode ? self::mode() : $mode;
		$allowed = null === $allowed ? self::allowed_countries() : $allowed;
		$pass    = function ( $reason, $country = '' ) {
			return array( 'blocked' => false, 'reason' => $reason, 'country' => $country );
		};
		$block = function ( $reason, $country = '' ) {
			return array( 'blocked' => true, 'reason' => $reason, 'country' => $country );
		};

		if ( 'off' === $mode || self::unlocked() ) {
			return $pass( 'off' );
		}
		if ( $blocker->whitelisted( $ip ) ) {
			return $pass( 'whitelisted IP' );
		}
		$blocklist = get_option( 'edznet_geo_ip_blocklist', array() );
		if ( is_array( $blocklist ) && $blocker->ip_in_list( $ip, $blocklist ) ) {
			return $block( 'blocked IP' );
		}

		$countries  = get_option( 'edznet_geo_blocked_countries', array() );
		$continents = get_option( 'edznet_geo_blocked_continents', array() );
		if ( 'rules' === $mode && empty( $countries ) && empty( $continents ) ) {
			return $pass( 'no country rules' );
		}
		if ( 'allow' === $mode && ! $allowed ) {
			return $pass( 'no allowed countries set' ); // never lock everyone out
		}
		if ( ! self::is_public_ip( $ip ) ) {
			return $pass( 'private IP' );
		}

		$data = $api->lookup( $ip, false, self::LOOKUP_TIMEOUT );
		if ( is_wp_error( $data ) || ! is_array( $data ) ) {
			// Fail open: an API problem must never lock the owner out.
			return $pass( 'lookup failed: ' . ( is_wp_error( $data ) ? $data->get_error_message() : 'invalid response' ) );
		}
		$country   = strtoupper( (string) ( $data['country_code'] ?? $data['country'] ?? '' ) );
		$continent = strtoupper( (string) ( $data['continent'] ?? '' ) );
		if ( '' === $country || 2 !== strlen( $country ) ) {
			return $pass( 'country unknown' );
		}

		if ( 'allow' === $mode ) {
			return in_array( $country, $allowed, true ) ? $pass( 'allowed country', $country ) : $block( 'country ' . $country . ' not allowed', $country );
		}
		if ( is_array( $continents ) && '' !== $continent && in_array( $continent, $continents, true ) ) {
			return $block( 'continent ' . $continent, $country );
		}
		if ( is_array( $countries ) && in_array( $country, $countries, true ) ) {
			return $block( 'country ' . $country, $country );
		}
		return $pass( 'country ' . $country . ' not blocked', $country );
	}

	/**
	 * The visitor's IP for login checks: edznet_geo_visitor_ip(), which only believes
	 * forwarding headers from Cloudflare, a local proxy or a listed trusted proxy.
	 *
	 * @param bool $refresh Work it out again (tests).
	 * @return string
	 */
	public static function visitor_ip( $refresh = false ) {
		$ip     = edznet_geo_visitor_ip( $refresh );
		$remote = isset( $_SERVER['REMOTE_ADDR'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) ) : '';

		/**
		 * Filters the IP used for login protection only (see also edznet_geo_visitor_ip).
		 *
		 * @param string $ip     IP that will be checked.
		 * @param string $remote The connecting address (REMOTE_ADDR).
		 */
		$filtered = apply_filters( 'edznet_geo_login_ip', $ip, $remote );
		return filter_var( $filtered, FILTER_VALIDATE_IP ) ? $filtered : $ip;
	}

	/** True for an address on the public internet (not private, loopback or reserved). */
	public static function is_public_ip( $ip ) {
		return edznet_geo_is_public_ip( $ip );
	}
}
