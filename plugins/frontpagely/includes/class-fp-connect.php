<?php
/**
 * One-click "Connect to Frontpagely" (1.3.0).
 *
 * 1. The admin presses Connect. We store a random `state` bound to that
 *    wp-admin user (single use, 15 minutes) and send the browser to
 *    Frontpagely with the site address, the state and the wp-admin return URL.
 *    No key is in that URL.
 * 2. In Frontpagely they pick the business and press Approve. Frontpagely then
 *    calls POST /wp-json/frontpagely/v1/connect on this site, server to server,
 *    with {state, code}.
 * 3. We check the state, make a fresh site key and redeem the code at the
 *    configured Frontpagely address (never an address from the request) with
 *    that site key. Frontpagely answers with the business id, its name and a
 *    fresh read-only plugin key. We save all three plus the site key's hash.
 * 4. The browser lands back on the settings screen, which runs both checks.
 *
 * Keys only travel in the two server-to-server POST bodies (HTTPS); they are
 * never put in a URL, the browser or the log.
 *
 * @package Frontpagely
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class FRONTPAGELY_Connect {

	/** How long the admin has to press Approve in Frontpagely. */
	const STATE_TTL = 15 * MINUTE_IN_SECONDS;

	/** Transient prefix for a pending state (keyed by the state's hash). */
	const STATE_PREFIX = 'frontpagely_connect_';

	/** Plugin keys Frontpagely mints for this site. */
	const PLUGIN_KEY_RE = '/^(?:frontpagely|prearrive)_(?:live|test)_pk_[A-Za-z0-9_\-]{20,}$/';

	public static function init() {
		add_action( 'admin_post_frontpagely_start_connect', array( __CLASS__, 'handle_start' ) );
	}

	/**
	 * REST route Frontpagely calls after the admin presses Approve.
	 */
	public static function register_routes() {
		register_rest_route(
			FRONTPAGELY_REST_NS,
			'/connect',
			array(
				'methods'             => 'POST',
				'callback'            => array( __CLASS__, 'rest_connect' ),
				// Public by design: the single-use state below is the credential,
				// and the keys only come from Frontpagely's own address.
				'permission_callback' => '__return_true',
			)
		);
	}

	// ------------------------------------------------------------ step 1

	/**
	 * "Connect to Frontpagely" button: make a state, go to Frontpagely.
	 */
	public static function handle_start() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You do not have permission to do this.', 'frontpagely' ), 403 );
		}
		check_admin_referer( 'frontpagely_start_connect' );

		$user_id = get_current_user_id();
		$state   = self::base64url( random_bytes( 32 ) );

		// One pending connect per admin: a new press cancels the previous link.
		$previous = get_user_meta( $user_id, 'frontpagely_connect_pending', true );
		if ( is_string( $previous ) && '' !== $previous ) {
			delete_transient( self::STATE_PREFIX . $previous );
		}
		$hash = self::state_hash( $state );
		set_transient(
			self::STATE_PREFIX . $hash,
			array(
				'user_id' => $user_id,
				'at'      => time(),
			),
			self::STATE_TTL
		);
		update_user_meta( $user_id, 'frontpagely_connect_pending', $hash );

		FRONTPAGELY_Logger::log( 'connection.connect_started', array( 'object_type' => 'connection', 'actor' => 'operator' ) );

		$return = add_query_arg(
			array(
				'page'      => FRONTPAGELY_Settings::SETTINGS_SLUG,
				'frontpagely_notice' => 'connected',
			),
			admin_url( 'admin.php' )
		);
		$url = add_query_arg(
			array(
				'view'   => 'connect-wordpress',
				'site'   => rawurlencode( FRONTPAGELY_Settings::site_origin() ),
				'state'  => rawurlencode( $state ),
				'return' => rawurlencode( $return ),
			),
			FRONTPAGELY_Settings::app_url( '/app/' )
		);

		// Frontpagely is another host; allow exactly that host for this redirect.
		$app_host = wp_parse_url( FRONTPAGELY_Settings::app_url( '/' ), PHP_URL_HOST );
		add_filter(
			'allowed_redirect_hosts',
			static function ( $hosts ) use ( $app_host ) {
				$hosts[] = $app_host;
				return $hosts;
			}
		);
		wp_safe_redirect( $url );
		exit;
	}

	// ------------------------------------------------------------ steps 2-3

	/**
	 * POST /frontpagely/v1/connect {state, code}.
	 *
	 * @param WP_REST_Request $request
	 * @return WP_REST_Response|WP_Error
	 */
	public static function rest_connect( $request ) {
		$state = (string) $request->get_param( 'state' );
		$code  = (string) $request->get_param( 'code' );
		if ( ! self::is_token( $state ) || ! self::is_token( $code ) ) {
			return new WP_Error( 'invalid_state', __( 'This connect request is not valid.', 'frontpagely' ), array( 'status' => 400 ) );
		}

		// Single use: the state is consumed before anything else happens.
		$hash    = self::state_hash( $state );
		$pending = get_transient( self::STATE_PREFIX . $hash );
		delete_transient( self::STATE_PREFIX . $hash );
		if ( ! is_array( $pending ) || empty( $pending['user_id'] ) || ( time() - (int) $pending['at'] ) > self::STATE_TTL ) {
			FRONTPAGELY_Logger::log( 'connection.connect_rejected', array( 'object_type' => 'connection', 'actor' => 'generator', 'detail' => array( 'reason' => 'state' ) ) );
			return new WP_Error( 'invalid_state', __( 'This connect link has expired or was already used.', 'frontpagely' ), array( 'status' => 400 ) );
		}
		$user_id = (int) $pending['user_id'];
		delete_user_meta( $user_id, 'frontpagely_connect_pending' );
		// Bound to the wp-admin user who pressed Connect: they must still be an admin.
		if ( ! user_can( $user_id, 'manage_options' ) ) {
			return new WP_Error( 'invalid_state', __( 'The user who started this connection can no longer manage this site.', 'frontpagely' ), array( 'status' => 403 ) );
		}

		$site_key = self::base64url( random_bytes( 32 ) );
		$res      = wp_remote_post(
			FRONTPAGELY_Settings::app_url( '/api/wordpress/handshake' ),
			array(
				'timeout'     => 25,
				'redirection' => 0,
				'headers'     => array(
					'Content-Type' => 'application/json',
					'Accept'       => 'application/json',
				),
				'body'        => wp_json_encode(
					array(
						'code'     => $code,
						'site'     => FRONTPAGELY_Settings::site_origin(),
						'site_key' => $site_key,
					)
				),
			)
		);

		$status = is_wp_error( $res ) ? 0 : (int) wp_remote_retrieve_response_code( $res );
		$body   = is_wp_error( $res ) ? null : json_decode( (string) wp_remote_retrieve_body( $res ), true );
		$saved  = 200 === $status && is_array( $body ) ? self::save( $body, $site_key, $user_id ) : false;

		if ( ! $saved ) {
			FRONTPAGELY_Logger::log( 'connection.connect_failed', array( 'object_type' => 'connection', 'actor' => 'generator', 'detail' => array( 'status' => $status ) ) );
			return new WP_Error( 'handshake_failed', __( 'This site could not finish the handshake with Frontpagely.', 'frontpagely' ), array( 'status' => 502 ) );
		}

		return new WP_REST_Response( array( 'ok' => true ), 200 );
	}

	/**
	 * Validate Frontpagely's answer and store the connection.
	 *
	 * @param array  $body     Handshake response.
	 * @param string $site_key Plaintext site key (stored as a hash only).
	 * @param int    $user_id  wp-admin user who approved.
	 * @return bool
	 */
	public static function save( array $body, $site_key, $user_id ) {
		$entity = isset( $body['entity_id'] ) ? (string) $body['entity_id'] : '';
		$key    = isset( $body['plugin_key'] ) ? (string) $body['plugin_key'] : '';
		$name   = isset( $body['entity_name'] ) ? sanitize_text_field( (string) $body['entity_name'] ) : '';
		if ( ! preg_match( '/^[A-Za-z0-9_\-]{1,64}$/', $entity ) || ! preg_match( self::PLUGIN_KEY_RE, $key ) ) {
			return false;
		}

		FRONTPAGELY_Settings::set_site_key( $site_key );
		FRONTPAGELY_Settings::update(
			array(
				'entity_id'         => $entity,
				'metrics_key'       => $key,
				'connected_name'    => substr( $name, 0, 120 ),
				'connected_at'      => time(),
				'connected_user_id' => (int) $user_id,
			)
		);
		delete_transient( FRONTPAGELY_Metrics::CACHE_KEY );
		delete_transient( 'frontpagely_metrics_status' );

		FRONTPAGELY_Logger::log( 'connection.connected', array( 'object_type' => 'connection', 'actor' => 'generator', 'detail' => array( 'entity' => $entity ) ) );
		return true;
	}

	// ------------------------------------------------------------ disconnect

	/**
	 * Tell Frontpagely this site is leaving (1.3.1): POST /api/wordpress/disconnect
	 * at the configured app address with the plugin key as the bearer. Frontpagely
	 * removes the site's connection for that business and revokes the key. Best
	 * effort: the caller clears the local keys either way.
	 *
	 * @return bool True when Frontpagely acknowledged.
	 */
	public static function notify_disconnect() {
		$key = (string) FRONTPAGELY_Settings::get( 'metrics_key', '' );
		if ( '' === $key ) {
			return false;
		}
		$res = wp_remote_post(
			FRONTPAGELY_Settings::app_url( '/api/wordpress/disconnect' ),
			array(
				'timeout'     => 15,
				'redirection' => 0,
				'headers'     => array(
					'Authorization' => 'Bearer ' . $key,
					'Content-Type'  => 'application/json',
					'Accept'        => 'application/json',
				),
				'body'        => wp_json_encode( array( 'site' => FRONTPAGELY_Settings::site_origin() ) ),
			)
		);
		if ( is_wp_error( $res ) ) {
			return false;
		}
		$body = json_decode( (string) wp_remote_retrieve_body( $res ), true );
		return 200 === (int) wp_remote_retrieve_response_code( $res ) && is_array( $body ) && ! empty( $body['ok'] );
	}

	// ------------------------------------------------------------ helpers

	/**
	 * @param string $value
	 * @return bool True for a 32–128 char base64url token.
	 */
	public static function is_token( $value ) {
		return 1 === preg_match( '/^[A-Za-z0-9_\-]{32,128}$/', (string) $value );
	}

	/**
	 * @param string $state
	 * @return string
	 */
	private static function state_hash( $state ) {
		return substr( hash( 'sha256', (string) $state ), 0, 40 );
	}

	/**
	 * @param string $bytes
	 * @return string
	 */
	private static function base64url( $bytes ) {
		return rtrim( strtr( base64_encode( $bytes ), '+/', '-_' ), '=' );
	}
}
