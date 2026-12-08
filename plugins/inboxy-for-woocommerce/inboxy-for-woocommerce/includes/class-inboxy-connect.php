<?php
/**
 * "Connect with Inboxy" — the one-click alternative to pasting an API token.
 *
 * STAB-WP-003. Pasting a token means the merchant has to open another site,
 * find Developer → API, choose the right scopes, and copy a durable
 * company-wide credential through their clipboard. A merchant who picks the
 * wrong scopes gets a plugin that connects and then fails on the first feature
 * they try, with nothing on screen saying why. A merchant who pastes it into a
 * support chat to ask for help has given away their whole company.
 *
 * THE ROUND TRIP
 * --------------
 *  1. The merchant presses Connect here. We mint a `state` nonce, park it in a
 *     transient bound to this admin user, and send them to
 *     app.inboxy.chat/connect/woocommerce with our site URL and a return
 *     address on this site.
 *  2. They approve the store there. Inboxy issues a single-use code and
 *     redirects back to our return address with `code` and `state`.
 *  3. `maybe_handle_return()` runs on the settings page load, compares `state`
 *     with the transient, spends the transient, and exchanges the code for an
 *     API token over a public Inboxy endpoint.
 *  4. The token goes through exactly the same connect sequence the paste path
 *     uses (`Inboxy_For_WooCommerce::connect_with_token`).
 *
 * WHO CHECKS WHAT
 * ---------------
 * `state` is ours and we are the only ones who can check it: Inboxy round-trips
 * it untouched, because whoever presents the code also presents the state, so a
 * server-side comparison there would prove nothing. It stops a third party from
 * walking a logged-in admin through `?inboxy_connect=1&code=…` with a code of
 * the attacker's choosing and quietly attaching this store to the attacker's
 * Inboxy company.
 *
 * The code's own defences are Inboxy's: single-use, five minutes, and bound to
 * the site URL that approved it, so a code captured from one store cannot
 * connect another.
 *
 * Neither the code nor the token is ever echoed, logged, or written into a
 * redirect we generate.
 *
 * @package Inboxy_For_WooCommerce
 */

defined( 'ABSPATH' ) || exit;

/**
 * Starts and finishes the one-click connect handshake with Inboxy.
 */
class Inboxy_Connect {

	/**
	 * Transient holding the pending handshake. One at a time, per site.
	 */
	const STATE_TRANSIENT = 'inboxy_connect_state';

	/**
	 * How long the merchant has to finish the round trip.
	 *
	 * Ten minutes rather than Inboxy's own five: this side has to survive the
	 * merchant logging in to Inboxy, and possibly registering, in the middle of
	 * the trip. The code itself still expires in five, so a slow merchant gets
	 * an honest "that took too long, press Connect again" rather than a
	 * mismatched-state error that reads like something is broken.
	 */
	const STATE_TTL = 10 * MINUTE_IN_SECONDS;

	/**
	 * Query argument that marks a return from Inboxy.
	 */
	const RETURN_FLAG = 'inboxy_connect';

	/**
	 * Where the merchant approves the store.
	 */
	const APP_URL = 'https://app.inboxy.chat/connect/woocommerce';

	/**
	 * Register the two hooks this feature needs.
	 *
	 * @return void
	 */
	public static function init() {
		add_action( 'admin_post_inboxy_connect_start', array( __CLASS__, 'handle_start' ) );
		// `admin_init` and not the settings-page render: the return handler
		// redirects, and a redirect from inside a rendered page is a headers-
		// already-sent error on any site with a stray newline in a theme file.
		add_action( 'admin_init', array( __CLASS__, 'maybe_handle_return' ) );
	}

	/**
	 * Whether the last handshake left an error to show on the settings page.
	 *
	 * @return string Human-readable error, or '' when there is nothing to report.
	 */
	public static function last_error() {
		// Read-only display state, carried in the URL by our own redirect.
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$code = isset( $_GET['inboxy_connect_error'] ) ? sanitize_key( wp_unslash( $_GET['inboxy_connect_error'] ) ) : '';

		$messages = array(
			'state'    => __( 'That connection link did not match the one this site started. Press “Connect with Inboxy” again and complete it in the same browser.', 'inboxy-for-woocommerce' ),
			'expired'  => __( 'The connection took too long and the code expired. Press “Connect with Inboxy” again.', 'inboxy-for-woocommerce' ),
			'site'     => __( 'Inboxy issued that connection for a different site address. Check that your WordPress Address matches the site you approved, then try again.', 'inboxy-for-woocommerce' ),
			'network'  => __( 'Inboxy could not be reached. Check that this server can make outbound HTTPS requests, then try again.', 'inboxy-for-woocommerce' ),
			'exchange' => __( 'Inboxy refused the connection code. Press “Connect with Inboxy” again, or paste an API token below instead.', 'inboxy-for-woocommerce' ),
			'connect'  => __( 'Inboxy accepted the connection but this store could not finish setting itself up. The reason is shown above; you can also paste an API token below.', 'inboxy-for-woocommerce' ),
		);

		return $messages[ $code ] ?? '';
	}

	/**
	 * The detail line accompanying `last_error()`, when one was carried back.
	 *
	 * Kept separate so the message above stays a stable, translatable sentence
	 * and the provider's own wording is clearly the provider's.
	 *
	 * @return string Provider-supplied detail, already sanitised, or ''.
	 */
	public static function last_error_detail() {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$detail = isset( $_GET['inboxy_connect_detail'] ) ? sanitize_text_field( wp_unslash( $_GET['inboxy_connect_detail'] ) ) : '';
		return mb_substr( $detail, 0, 300 );
	}

	/**
	 * The URL the "Connect with Inboxy" button posts to.
	 *
	 * `admin_post.php` and not a link straight to Inboxy: starting the
	 * handshake WRITES a transient, and a state-changing action behind a plain
	 * GET link is exactly what a nonce is for.
	 *
	 * @return string Nonced admin-post URL.
	 */
	public static function start_url() {
		return wp_nonce_url(
			admin_url( 'admin-post.php?action=inboxy_connect_start' ),
			'inboxy_connect_start'
		);
	}

	/**
	 * Begin the handshake: mint the state, park it, and hand off to Inboxy.
	 *
	 * @return void
	 */
	public static function handle_start() {
		check_admin_referer( 'inboxy_connect_start' );

		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			wp_die(
				esc_html__( 'You do not have permission to connect this store.', 'inboxy-for-woocommerce' ),
				'',
				array( 'response' => 403 )
			);
		}

		$state = bin2hex( random_bytes( 32 ) );

		set_transient(
			self::STATE_TRANSIENT,
			array(
				'state'   => $state,
				'user_id' => get_current_user_id(),
			),
			self::STATE_TTL
		);

		$return_url = add_query_arg(
			array(
				'page'            => Inboxy_Admin::PAGE_SLUG,
				'tab'             => 'connection',
				self::RETURN_FLAG => '1',
			),
			admin_url( 'admin.php' )
		);

		// Deliberately off-site, and the destination is a class constant, not
		// anything a request can influence. `wp_safe_redirect` still, with the
		// one host allowed for the duration of this call: the alternative is a
		// bare `wp_redirect` that no longer benefits from the guard if this
		// code is ever edited to build the URL from input.
		add_filter( 'allowed_redirect_hosts', array( __CLASS__, 'allow_app_host' ) );
		wp_safe_redirect(
			add_query_arg(
				array(
					'site'   => rawurlencode( home_url() ),
					'name'   => rawurlencode( get_bloginfo( 'name' ) ),
					'state'  => $state,
					'return' => rawurlencode( $return_url ),
				),
				self::APP_URL
			)
		);
		exit;
	}

	/**
	 * Permit exactly the Inboxy app host as a redirect target.
	 *
	 * @param array $hosts Hostnames WordPress will redirect to without complaint.
	 * @return array The same list plus the Inboxy app host.
	 */
	public static function allow_app_host( $hosts ) {
		$host = wp_parse_url( self::APP_URL, PHP_URL_HOST );
		if ( $host ) {
			$hosts[] = $host;
		}
		return $hosts;
	}

	/**
	 * Finish the handshake when the merchant lands back on the settings page.
	 *
	 * @return void
	 */
	public static function maybe_handle_return() {
		// Reading the marker is not form processing; the `state` comparison a
		// few lines down IS this request's CSRF check, and it is stricter than
		// a nonce because the value also had to survive a round trip through
		// Inboxy.
		// phpcs:disable WordPress.Security.NonceVerification.Recommended
		if ( empty( $_GET[ self::RETURN_FLAG ] ) ) {
			return;
		}
		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			return;
		}

		$code  = isset( $_GET['code'] ) ? sanitize_text_field( wp_unslash( $_GET['code'] ) ) : '';
		$state = isset( $_GET['state'] ) ? sanitize_text_field( wp_unslash( $_GET['state'] ) ) : '';
		// phpcs:enable WordPress.Security.NonceVerification.Recommended

		$pending = get_transient( self::STATE_TRANSIENT );
		if (
			! is_array( $pending )
			|| empty( $pending['state'] )
			|| empty( $state )
			|| ! hash_equals( (string) $pending['state'], $state )
			|| (int) ( $pending['user_id'] ?? 0 ) !== get_current_user_id()
		) {
			self::finish( 'state' );
		}

		// Only the initiating administrator presenting the correct state can consume it.
		delete_transient( self::STATE_TRANSIENT );

		if ( ! preg_match( '/^[a-f0-9]{64}$/', $code ) ) {
			self::finish( 'exchange' );
		}

		$token = self::exchange( $code );

		if ( is_wp_error( $token ) ) {
			self::finish( $token->get_error_code(), $token->get_error_message() );
		}

		$connected = Inboxy_For_WooCommerce::connect_with_token( $token );

		if ( is_wp_error( $connected ) ) {
			self::finish( 'connect', $connected->get_error_message() );
		}

		self::finish( '' );
	}

	/**
	 * Trade the single-use code for an API token.
	 *
	 * @param string $code The 64-hex single-use code Inboxy put in the return URL.
	 * @return string|WP_Error The API token in plain text, or a WP_Error whose code is one of the keys `last_error()` knows.
	 */
	private static function exchange( $code ) {
		$response = wp_remote_post(
			INBOXY_API_URL . '/api/v1/woocommerce/connect-grants/exchange',
			array(
				'timeout' => 20,
				'headers' => array(
					'Content-Type' => 'application/json',
					'Accept'       => 'application/json',
					'User-Agent'   => 'Inboxy-WooCommerce-Plugin/' . INBOXY_WC_VERSION,
				),
				'body'    => wp_json_encode(
					array(
						// `home_url()` and not `get_site_url()`: it is the value
						// sent when the handshake started, and Inboxy compares
						// the two after normalising both.
						'code'    => $code,
						'siteUrl' => home_url(),
					)
				),
			)
		);

		if ( is_wp_error( $response ) ) {
			// The transport failed; the merchant's network or DNS, not Inboxy's
			// verdict. Say so, because "code rejected" would send them looking
			// in the wrong place.
			Inboxy_Log::debug( 'connect-grant exchange transport failure: ' . $response->get_error_message() );
			return new WP_Error( 'network', $response->get_error_message() );
		}

		$status = wp_remote_retrieve_response_code( $response );
		$data   = json_decode( wp_remote_retrieve_body( $response ), true );

		if ( 200 !== $status || empty( $data['token'] ) ) {
			$remote_code = is_array( $data ) && isset( $data['code'] ) ? (string) $data['code'] : '';
			$detail      = is_array( $data ) && isset( $data['error'] ) ? (string) $data['error'] : '';

			// Inboxy's own reason codes, mapped onto the three things a
			// merchant can actually do something about.
			$mapped = 'exchange';
			if ( 'CODE_EXPIRED' === $remote_code || 'CODE_ALREADY_USED' === $remote_code ) {
				$mapped = 'expired';
			} elseif ( 'SITE_URL_MISMATCH' === $remote_code || 'INVALID_SITE_URL' === $remote_code ) {
				$mapped = 'site';
			}

			// The code is deliberately absent from this line.
			Inboxy_Log::debug( 'connect-grant exchange refused: HTTP ' . $status . ' ' . $remote_code );
			return new WP_Error( $mapped, $detail );
		}

		return (string) $data['token'];
	}

	/**
	 * Redirect back to the settings page with the outcome, and stop.
	 *
	 * Always a redirect, never a rendered message: it strips `code` and
	 * `state` out of the address bar, so a merchant who bookmarks the page or
	 * pastes the URL into a support ticket is not handing over a connect code.
	 *
	 * @param string $error  One of the keys `last_error()` knows, or '' for success.
	 * @param string $detail Optional provider-supplied detail to show alongside it.
	 * @return void
	 */
	private static function finish( $error, $detail = '' ) {
		$args = array(
			'page' => Inboxy_Admin::PAGE_SLUG,
			'tab'  => 'connection',
		);

		if ( '' === $error ) {
			$args['inboxy_connected'] = '1';
		} else {
			$args['inboxy_connect_error'] = $error;
			if ( '' !== $detail ) {
				$args['inboxy_connect_detail'] = mb_substr( $detail, 0, 300 );
			}
		}

		wp_safe_redirect( add_query_arg( $args, admin_url( 'admin.php' ) ) );
		exit;
	}
}
