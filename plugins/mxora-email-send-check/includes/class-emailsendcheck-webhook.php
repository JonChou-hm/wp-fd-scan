<?php
/**
 * The webhook endpoint. Handles two message types:
 *   verify - pairs this site with a site id (first use), or re-confirms it
 *   test   - sends a test email, only when the site id matches the stored one
 *
 * @package EmailSendCheck
 */

defined( 'ABSPATH' ) || exit;

/**
 * The signed webhook endpoint.
 */
final class EmailSendCheck_Webhook {

	const REST_NAMESPACE = 'mxora-email-send-check/v1';
	const REST_ROUTE     = '/webhook';
	const ID_PATTERN     = '/^[A-Za-z0-9_-]{8,64}$/';

	/**
	 * Registers the webhook route.
	 */
	public static function register_routes() {
		register_rest_route(
			self::REST_NAMESPACE,
			self::REST_ROUTE,
			array(
				'methods'             => 'POST',
				'callback'            => array( __CLASS__, 'handle' ),
				/*
				* Public by design: Email Send Check calls this endpoint without a WordPress
				* login. Every request must carry a valid Ed25519 signature from the
				* Email Send Check key (checked first in handle()); unsigned or altered requests
				* are rejected with 401 before anything else happens. A signed request
				* can only connect the site or send the fixed test email to Email Send Check's
				* own inbox domain. It cannot change settings, read site data or send
				* email anywhere else.
				*/
				'permission_callback' => '__return_true',
			)
		);
	}

	/**
	 * The webhook URL.
	 *
	 * @return string
	 */
	public static function url() {
		return rest_url( self::REST_NAMESPACE . self::REST_ROUTE );
	}

	/**
	 * Handles a webhook: checks size, signature, timestamp, site URL and replay, then dispatches by type.
	 *
	 * @param WP_REST_Request $request Incoming request.
	 * @return WP_REST_Response
	 */
	public static function handle( WP_REST_Request $request ) {
		if ( ! EmailSendCheck_Config::is_configured() ) {
			return self::respond( 503, 'not_configured' );
		}

		$raw = (string) $request->get_body();
		if ( '' === $raw ) {
			return self::respond( 400, 'invalid_payload' );
		}
		if ( strlen( $raw ) > EmailSendCheck_Config::MAX_BODY_BYTES ) {
			return self::respond( 413, 'payload_too_large' );
		}

		$signature = (string) $request->get_header( 'x-emsc-signature' );
		$key_id    = (string) $request->get_header( 'x-emsc-key-id' );
		if ( ! EmailSendCheck_Crypto::verify( $raw, $signature, $key_id ) ) {
			// Not logged: unauthenticated traffic shouldn't be able to fill the log.
			return self::respond( 401, 'invalid_signature' );
		}

		// Below this point the request genuinely came from the service.
		$data = json_decode( $raw, true );
		if ( ! is_array( $data ) ) {
			return self::respond( 400, 'invalid_payload' );
		}

		$type = isset( $data['type'] ) ? (string) $data['type'] : '';

		$timestamp = isset( $data['timestamp'] ) ? (int) $data['timestamp'] : 0;
		if ( abs( time() - $timestamp ) > EmailSendCheck_Config::TIMESTAMP_TOLERANCE ) {
			EmailSendCheck_State::log( $type, 'stale_timestamp', 'Request timestamp outside the allowed window (check server clock).' );
			return self::respond( 401, 'stale_timestamp', array( 'server_time' => time() ) );
		}

		$site_url = isset( $data['site_url'] ) ? (string) $data['site_url'] : '';
		if ( ! self::is_this_site( $site_url ) ) {
			EmailSendCheck_State::log( $type, 'site_url_mismatch', 'Request was addressed to ' . $site_url );
			// Safe to reveal: the request is authenticated and the home URL is public.
			return self::respond( 403, 'site_url_mismatch', array( 'expected_site_url' => self::site_address() ) );
		}

		$message_id = self::id_field( $data, 'message_id' );
		if ( ! $message_id ) {
			return self::respond( 400, 'invalid_message_id' );
		}
		if ( EmailSendCheck_State::is_replay( $message_id ) ) {
			return self::respond( 409, 'replayed' );
		}

		switch ( $type ) {
			case 'verify':
				return self::handle_verify( $data );
			case 'test':
				return self::handle_test( $data );
			case 'unbind':
				return self::handle_unbind( $data );
			default:
				return self::respond( 400, 'unknown_type' );
		}
	}

	/**
	 * Connects the site to a site ID, or re-confirms the existing connection.
	 *
	 * @param array $data Verified request data.
	 * @return WP_REST_Response
	 */
	private static function handle_verify( array $data ) {
		$site_id = self::id_field( $data, 'site_id' );
		if ( ! $site_id ) {
			return self::respond( 400, 'invalid_site_id' );
		}

		$binding = EmailSendCheck_State::get_binding();
		if ( $binding ) {
			if ( hash_equals( (string) $binding['site_id'], $site_id ) ) {
				// Idempotent: a retry after a lost response still succeeds.
				EmailSendCheck_State::log( 'verify', 'confirmed', 'Connection re-confirmed.' );
				return self::respond( 200, 'confirmed' );
			}
			EmailSendCheck_State::log( 'verify', 'already_bound', 'Rejected a connection request with a different site ID.' );
			// Deliberately does not reveal who the site is connected with.
			return self::respond( 409, 'already_bound' );
		}

		if ( ! EmailSendCheck_State::pairing_open() ) {
			EmailSendCheck_State::log( 'verify', 'pairing_closed', 'Rejected a connection request: the connection window is closed.' );
			return self::respond( 403, 'pairing_closed' );
		}

		EmailSendCheck_State::bind( $site_id );
		EmailSendCheck_State::log( 'verify', 'confirmed', 'Connected to site ID ' . $site_id . '.' );

		return self::respond( 200, 'confirmed' );
	}

	/**
	 * Removes the connection when the service no longer uses it: the site was
	 * deleted there, or moved to another address. Only for the site ID this
	 * site is connected to, so nobody can disconnect another account's site.
	 * Doesn't open the connection window: connecting again still needs an
	 * administrator (or a fresh activation).
	 *
	 * @param array $data Verified request data.
	 * @return WP_REST_Response
	 */
	private static function handle_unbind( array $data ) {
		$binding = EmailSendCheck_State::get_binding();
		if ( ! $binding ) {
			return self::respond( 403, 'not_connected' );
		}

		$site_id = self::id_field( $data, 'site_id' );
		if ( ! $site_id || ! hash_equals( (string) $binding['site_id'], $site_id ) ) {
			EmailSendCheck_State::log( 'unbind', 'site_id_mismatch', 'Ignored a disconnect request for a different site ID.' );
			return self::respond( 403, 'site_id_mismatch' );
		}

		EmailSendCheck_State::unbind();
		EmailSendCheck_State::log( 'unbind', 'unbound', 'Disconnected: the site was removed from its ' . EmailSendCheck_Config::SERVICE_NAME . ' account.' );

		return self::respond( 200, 'unbound' );
	}

	/**
	 * Sends the test email, if the site ID matches the connection.
	 *
	 * @param array $data Verified request data.
	 * @return WP_REST_Response
	 */
	private static function handle_test( array $data ) {
		$binding = EmailSendCheck_State::get_binding();
		if ( ! $binding ) {
			return self::respond( 403, 'not_connected' );
		}

		$site_id = self::id_field( $data, 'site_id' );
		if ( ! $site_id || ! hash_equals( (string) $binding['site_id'], $site_id ) ) {
			EmailSendCheck_State::log( 'test', 'site_id_mismatch', 'Rejected a test for a different site ID.' );
			return self::respond( 403, 'site_id_mismatch' );
		}

		$test_id = self::id_field( $data, 'test_id' );
		if ( ! $test_id ) {
			return self::respond( 400, 'invalid_test_id' );
		}

		$recipient = isset( $data['recipient'] ) ? sanitize_email( (string) $data['recipient'] ) : '';
		if ( ! EmailSendCheck_Config::recipient_allowed( $recipient ) ) {
			EmailSendCheck_State::log( 'test', 'invalid_recipient', 'Rejected recipient outside the allowed domains.' );
			return self::respond( 422, 'invalid_recipient' );
		}

		if ( ! EmailSendCheck_State::consume_rate_limit() ) {
			EmailSendCheck_State::log( 'test', 'rate_limited', 'Hourly test limit reached.' );
			return self::respond( 429, 'rate_limited' );
		}

		$result = EmailSendCheck_Mailer::send_test( $recipient, $test_id, $site_id );
		EmailSendCheck_State::record_test();
		EmailSendCheck_State::log(
			'test',
			$result['sent'] ? 'sent' : 'send_failed',
			'Test ' . $test_id . ( $result['error'] ? ': ' . $result['error'] : '' )
		);

		// 200 either way: the webhook was delivered; "sent" says whether mail went out.
		return self::respond(
			200,
			$result['sent'] ? 'sent' : 'send_failed',
			array(
				'test_id' => $test_id,
				'result'  => $result,
			),
			$result['sent']
		);
	}

	/* ---------- Helpers ---------- */

	/**
	 * Builds a JSON reply for the service.
	 *
	 * @param int       $status HTTP status.
	 * @param string    $code   Result code.
	 * @param array     $extra  Extra fields.
	 * @param bool|null $ok     Overrides "ok"; by default it follows the status.
	 * @return WP_REST_Response
	 */
	private static function respond( $status, $code, array $extra = array(), $ok = null ) {
		$body     = array_merge(
			array(
				'ok'             => null === $ok ? ( $status < 300 ) : (bool) $ok,
				'code'           => $code,
				'plugin_version' => EMAILSENDCHECK_VERSION,
			),
			$extra
		);
		$response = new WP_REST_Response( $body, $status );
		$response->header( 'Cache-Control', 'no-store' );
		return $response;
	}

	/**
	 * Reads an ID field, if it matches ID_PATTERN.
	 *
	 * @param array  $data Request data.
	 * @param string $key  Field name.
	 * @return string The ID, or an empty string.
	 */
	private static function id_field( array $data, $key ) {
		$value = isset( $data[ $key ] ) ? (string) $data[ $key ] : '';
		return preg_match( self::ID_PATTERN, $value ) ? $value : '';
	}

	/**
	 * Whether a request's site_url is this site.
	 *
	 * @param string $url The site_url the service sent.
	 * @return bool
	 */
	public static function is_this_site( $url ) {
		$wanted = self::normalize_url( $url );

		if ( '' === $wanted ) {
			return false;
		}

		// home_url() can be filtered, e.g. by a multilingual plugin adding
		// "/en", so the saved Site Address (Settings > General) counts too.
		foreach ( array( home_url(), self::site_address() ) as $candidate ) {
			if ( self::normalize_url( $candidate ) === $wanted ) {
				return true;
			}
		}

		return false;
	}

	/**
	 * The Site Address as saved in Settings > General (or WP_HOME), without
	 * the home_url filter other plugins can change.
	 *
	 * @return string
	 */
	public static function site_address() {
		return untrailingslashit( (string) get_option( 'home' ) );
	}

	/**
	 * host[:port]/path, lowercase host, no scheme, no trailing slash.
	 *
	 * @param string $url URL to normalise.
	 * @return string Empty if the URL has no host.
	 */
	public static function normalize_url( $url ) {
		$parts = wp_parse_url( trim( (string) $url ) );
		if ( empty( $parts['host'] ) ) {
			return '';
		}
		$out = strtolower( $parts['host'] );
		if ( ! empty( $parts['port'] ) ) {
			$out .= ':' . (int) $parts['port'];
		}
		return $out . rtrim( isset( $parts['path'] ) ? $parts['path'] : '', '/' );
	}
}
