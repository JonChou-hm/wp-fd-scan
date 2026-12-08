<?php

defined( 'ABSPATH' ) || exit;

/**
 * Knows which affiliate sent the current visitor.
 *
 * Everything happens on the server when a page is opened with ?ref=: one visit is recorded and two cookies are
 * set. No JavaScript and no public endpoint, so nothing for an ad blocker to stop or for anyone to call.
 */
class Meow_MWAFF_Tracking {

	const COOKIE_AFFILIATE = 'mwaff_ref';
	const COOKIE_VISIT     = 'mwaff_visit';

	/**
	 * Cookies set by the plugins we import from (affiliate => visit). A visitor who arrived just before the
	 * switch still credits their affiliate.
	 */
	const IMPORTED_COOKIES = array(
		'affwp_ref' => 'affwp_ref_visit_id',
		'maff_ref'  => 'maff_ref_visit_id',
	);

	private $core;

	public function __construct( $core ) {
		$this->core = $core;
		add_action( 'template_redirect', array( $this, 'maybe_record_visit' ), 1 );
	}

	/** The name of the URL parameter: example.com/?ref=12. */
	public function variable() {
		$variable = sanitize_key( $this->core->get_option( 'variable' ) );
		return $variable ? $variable : 'ref';
	}

	public function maybe_record_visit() {
		$variable = $this->variable();
		// A referral link is public and changes nothing but our own visit log: there is no nonce to check.
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$value = isset( $_GET[ $variable ] ) ? sanitize_text_field( wp_unslash( $_GET[ $variable ] ) ) : '';
		if ( '' === $value || $this->is_bot() ) {
			return;
		}
		$affiliate = $this->find_affiliate( $value );
		if ( ! $this->can_refer( $affiliate ) ) {
			return;
		}

		// Never let a cache keep this response: the next visitor would get this one's cookies.
		nocache_headers();

		$current = $this->current();
		if ( $current['affiliate_id'] === (int) $affiliate->id ) {
			return; // Same affiliate again: one visit is enough.
		}
		if ( $current['affiliate_id'] && ! $this->core->get_option( 'last_wins' ) ) {
			return; // The first affiliate keeps the visitor.
		}

		$visit_id = $this->core->db->insert_visit( (int) $affiliate->id, $this->current_url(), wp_get_raw_referer() ? esc_url_raw( wp_get_raw_referer() ) : '' );
		$this->set_cookie( $this->cookie( self::COOKIE_AFFILIATE ), (int) $affiliate->id );
		$this->set_cookie( $this->cookie( self::COOKIE_VISIT ), $visit_id );
	}

	/**
	 * The affiliate and the visit the current visitor carries, both checked against the database.
	 *
	 * @return array { affiliate_id: int, visit_id: int } Zeros when there is none.
	 */
	public function current() {
		$affiliate_id = 0;
		$visit_id     = 0;
		foreach ( array( $this->cookie( self::COOKIE_AFFILIATE ) => $this->cookie( self::COOKIE_VISIT ) ) + self::IMPORTED_COOKIES as $affiliate_cookie => $visit_cookie ) {
			if ( ! empty( $_COOKIE[ $affiliate_cookie ] ) ) {
				$affiliate_id = absint( $_COOKIE[ $affiliate_cookie ] );
				$visit_id     = isset( $_COOKIE[ $visit_cookie ] ) ? absint( $_COOKIE[ $visit_cookie ] ) : 0;
				break;
			}
		}
		if ( ! $affiliate_id || ! $this->can_refer( $this->core->db->get_affiliate( $affiliate_id ) ) ) {
			return array( 'affiliate_id' => 0, 'visit_id' => 0 );
		}
		return array(
			'affiliate_id' => $affiliate_id,
			'visit_id'     => $this->core->db->visit_matches( $visit_id, $affiliate_id ) ? $visit_id : 0,
		);
	}

	/**
	 * The cookie's name on this site. The sites of a network share their cookies (one path, often one domain) but
	 * each has its own affiliates, so a site other than the main one adds its ID: affiliate #2 of one site is not
	 * affiliate #2 of another.
	 */
	private function cookie( $name ) {
		return is_multisite() && ! is_main_site() ? $name . '_' . get_current_blog_id() : $name;
	}

	/** An active affiliate who is not the person browsing. */
	public function can_refer( $affiliate ) {
		if ( ! $affiliate || 'active' !== $affiliate->status ) {
			return false;
		}
		return ! is_user_logged_in() || get_current_user_id() !== (int) $affiliate->user_id;
	}

	/** By affiliate ID, or by the affiliate's username. */
	private function find_affiliate( $value ) {
		if ( ctype_digit( $value ) ) {
			return $this->core->db->get_affiliate( (int) $value );
		}
		$user = get_user_by( 'login', sanitize_user( $value, true ) );
		return $user ? $this->core->db->get_affiliate_by_user( $user->ID ) : null;
	}

	private function is_bot() {
		$agent = isset( $_SERVER['HTTP_USER_AGENT'] ) ? sanitize_text_field( wp_unslash( $_SERVER['HTTP_USER_AGENT'] ) ) : '';
		return '' === $agent || (bool) preg_match( '/bot|crawl|spider|slurp|preview|monitor|curl|wget|python|headless/i', $agent );
	}

	private function current_url() {
		$uri = isset( $_SERVER['REQUEST_URI'] ) ? esc_url_raw( wp_unslash( $_SERVER['REQUEST_URI'] ) ) : '/';
		// The request path already holds the folder of a site installed in one (example.com/shop/): drop it, home_url() adds it back.
		$folder = untrailingslashit( (string) wp_parse_url( home_url(), PHP_URL_PATH ) );
		if ( '' !== $folder && 0 === strpos( $uri, $folder . '/' ) ) {
			$uri = substr( $uri, strlen( $folder ) );
		}
		return home_url( remove_query_arg( $this->variable(), $uri ) );
	}

	private function set_cookie( $name, $value ) {
		$days = max( 1, (int) $this->core->get_option( 'cookie_days' ) );
		if ( ! headers_sent() ) {
			setcookie( $name, (string) $value, array(
				'expires'  => time() + $days * DAY_IN_SECONDS,
				'path'     => COOKIEPATH ? COOKIEPATH : '/',
				'domain'   => COOKIE_DOMAIN,
				'secure'   => is_ssl(),
				'httponly' => true,
				'samesite' => 'Lax',
			) );
		}
		$_COOKIE[ $name ] = (string) $value;
	}
}
