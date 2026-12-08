<?php
/**
 * OAuth 2 connection to FreeAgent with the merchant's own FreeAgent developer app.
 *
 * @package SKM_SFA
 */

defined( 'ABSPATH' ) || exit;

/**
 * Connect, callback, token storage and refresh.
 */
class SKM_SFA_OAuth {

	const LIVE_BASE    = 'https://api.freeagent.com/v2';
	const SANDBOX_BASE = 'https://api.sandbox.freeagent.com/v2';

	/**
	 * Register hooks.
	 */
	public static function init() {
		add_action( 'admin_post_skm_sfa_connect', array( __CLASS__, 'handle_connect' ) );
		add_action( 'admin_post_skm_sfa_disconnect', array( __CLASS__, 'handle_disconnect' ) );
		add_action( 'admin_init', array( __CLASS__, 'maybe_handle_callback' ) );
		add_filter( 'allowed_redirect_hosts', array( __CLASS__, 'allowed_hosts' ) );
		add_action( 'update_option_skm_sfa_sandbox', array( __CLASS__, 'on_environment_change' ), 10, 2 );
		add_action( 'update_option_skm_sfa_client_id', array( __CLASS__, 'on_environment_change' ), 10, 2 );
	}

	/**
	 * Whether the sandbox is selected.
	 *
	 * @return bool
	 */
	public static function is_sandbox() {
		return 'yes' === get_option( 'skm_sfa_sandbox', 'no' );
	}

	/**
	 * API base URL for the selected environment.
	 *
	 * @return string
	 */
	public static function base() {
		return self::is_sandbox() ? self::SANDBOX_BASE : self::LIVE_BASE;
	}

	/**
	 * Allow the redirect to the FreeAgent approval page.
	 *
	 * @param array $hosts Hosts.
	 * @return array
	 */
	public static function allowed_hosts( $hosts ) {
		$hosts[] = 'api.freeagent.com';
		$hosts[] = 'api.sandbox.freeagent.com';
		return $hosts;
	}

	/**
	 * Tokens belong to one app and one environment, so switching either forgets them.
	 *
	 * @param mixed $old_value Old value.
	 * @param mixed $value     New value.
	 */
	public static function on_environment_change( $old_value, $value ) {
		if ( $old_value !== $value && self::get_tokens() ) {
			self::disconnect();
		}
	}

	/**
	 * The redirect URI the merchant registers in their FreeAgent app. FreeAgent appends ?code=..&state=..
	 *
	 * @return string
	 */
	public static function redirect_uri() {
		return admin_url( 'admin.php' );
	}

	/**
	 * Settings screen URL.
	 *
	 * @param array $args Extra query args.
	 * @return string
	 */
	public static function settings_url( $args = array() ) {
		return add_query_arg( $args, admin_url( 'admin.php?page=wc-settings&tab=skm_sfa' ) );
	}

	/**
	 * Build the FreeAgent approval URL and remember the state.
	 *
	 * @return string Empty when no client id is saved.
	 */
	public static function authorize_url() {
		$client_id = (string) get_option( 'skm_sfa_client_id', '' );
		if ( '' === $client_id ) {
			return '';
		}
		$state = wp_generate_password( 32, false );
		set_transient( 'skm_sfa_state_' . md5( $state ), get_current_user_id(), 15 * MINUTE_IN_SECONDS );
		return add_query_arg(
			array(
				'client_id'     => rawurlencode( $client_id ),
				'response_type' => 'code',
				'redirect_uri'  => rawurlencode( self::redirect_uri() ),
				'state'         => rawurlencode( $state ),
			),
			self::base() . '/approve_app'
		);
	}

	/**
	 * Start the connection: redirect to FreeAgent.
	 */
	public static function handle_connect() {
		if ( ! current_user_can( 'manage_woocommerce' ) ) { // phpcs:ignore WordPress.WP.Capabilities.Unknown -- WooCommerce capability.
			wp_die( esc_html__( 'You are not allowed to do this.', 'skillmerc-sync-for-freeagent' ) );
		}
		check_admin_referer( 'skm_sfa_connect' );
		$url = self::authorize_url();
		if ( '' === $url ) {
			wp_safe_redirect( self::settings_url( array( 'skm_sfa_msg' => 'no_client' ) ) );
			exit;
		}
		wp_safe_redirect( $url );
		exit;
	}

	/**
	 * Forget the tokens.
	 */
	public static function handle_disconnect() {
		if ( ! current_user_can( 'manage_woocommerce' ) ) { // phpcs:ignore WordPress.WP.Capabilities.Unknown -- WooCommerce capability.
			wp_die( esc_html__( 'You are not allowed to do this.', 'skillmerc-sync-for-freeagent' ) );
		}
		check_admin_referer( 'skm_sfa_disconnect' );
		self::disconnect();
		wp_safe_redirect( self::settings_url( array( 'skm_sfa_msg' => 'disconnected' ) ) );
		exit;
	}

	/**
	 * Clear tokens and company details.
	 */
	public static function disconnect() {
		delete_option( 'skm_sfa_tokens' );
		delete_option( 'skm_sfa_company_name' );
		delete_option( 'skm_sfa_company_currency' );
		delete_option( 'skm_sfa_vat_registered' );
		delete_transient( 'skm_sfa_lists' );
		SKM_SFA_Logger::log( 'Disconnected from FreeAgent.' );
	}

	/**
	 * Handle the redirect back from FreeAgent on admin.php?code=..&state=..
	 */
	public static function maybe_handle_callback() {
		// The state value is the CSRF check here (FreeAgent cannot send a WordPress nonce back).
		// phpcs:disable WordPress.Security.NonceVerification.Recommended
		if ( ! isset( $_GET['state'] ) || ( ! isset( $_GET['code'] ) && ! isset( $_GET['error'] ) ) ) {
			return;
		}
		$state = sanitize_text_field( wp_unslash( $_GET['state'] ) );
		$key   = 'skm_sfa_state_' . md5( $state );
		$user  = get_transient( $key );
		if ( false === $user ) {
			return;
		}
		delete_transient( $key );
		if ( get_current_user_id() !== (int) $user || ! current_user_can( 'manage_woocommerce' ) ) { // phpcs:ignore WordPress.WP.Capabilities.Unknown -- WooCommerce capability.
			return;
		}
		if ( isset( $_GET['error'] ) ) {
			SKM_SFA_Logger::log( 'FreeAgent authorisation refused: ' . sanitize_text_field( wp_unslash( $_GET['error'] ) ), 'warning' );
			wp_safe_redirect( self::settings_url( array( 'skm_sfa_msg' => 'refused' ) ) );
			exit;
		}
		$code = sanitize_text_field( wp_unslash( $_GET['code'] ) );
		// phpcs:enable WordPress.Security.NonceVerification.Recommended

		$result = self::exchange_code( $code );
		$msg    = is_wp_error( $result ) ? 'connect_failed' : 'connected';
		wp_safe_redirect( self::settings_url( array( 'skm_sfa_msg' => $msg ) ) );
		exit;
	}

	/**
	 * Exchange an authorisation code for tokens, then load the company.
	 *
	 * @param string $code Authorisation code.
	 * @return true|WP_Error
	 */
	public static function exchange_code( $code ) {
		$tokens = self::token_request(
			array(
				'grant_type'   => 'authorization_code',
				'code'         => $code,
				'redirect_uri' => self::redirect_uri(),
			)
		);
		if ( is_wp_error( $tokens ) ) {
			return $tokens;
		}
		return self::load_company();
	}

	/**
	 * Read the company name, currency and VAT registration after connecting.
	 *
	 * @return true|WP_Error
	 */
	public static function load_company() {
		$res = SKM_SFA_API::request( 'GET', '/company' );
		if ( is_wp_error( $res ) ) {
			return $res;
		}
		$c = isset( $res['company'] ) && is_array( $res['company'] ) ? $res['company'] : array();
		if ( empty( $c ) ) {
			return new WP_Error( 'skm_sfa_no_company', 'FreeAgent returned no company.' );
		}
		update_option( 'skm_sfa_company_name', sanitize_text_field( isset( $c['name'] ) ? $c['name'] : '' ), false );
		update_option( 'skm_sfa_company_currency', sanitize_text_field( isset( $c['currency'] ) ? $c['currency'] : '' ), false );
		$vat = isset( $c['sales_tax_registration_status'] ) ? (string) $c['sales_tax_registration_status'] : '';
		update_option( 'skm_sfa_vat_registered', 'Registered' === $vat ? 'yes' : 'no', false );
		delete_transient( 'skm_sfa_lists' );
		SKM_SFA_Logger::log( 'Connected to FreeAgent company ' . get_option( 'skm_sfa_company_name' ) . '.' );
		return true;
	}

	/**
	 * POST to the token endpoint (HTTP Basic client authentication) and store the result.
	 *
	 * @param array $params Grant parameters.
	 * @return array|WP_Error Stored tokens.
	 */
	public static function token_request( $params ) {
		$client_id = (string) get_option( 'skm_sfa_client_id', '' );
		$secret    = (string) get_option( 'skm_sfa_client_secret', '' );
		$res       = wp_remote_post(
			self::base() . '/token_endpoint',
			array(
				'timeout' => 20,
				'headers' => array(
					'Accept'        => 'application/json',
					// Base64 is the HTTP Basic encoding required by the OAuth token endpoint, not obfuscation.
					'Authorization' => 'Basic ' . base64_encode( $client_id . ':' . $secret ), // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode
				),
				'body'    => $params,
			)
		);
		if ( is_wp_error( $res ) ) {
			SKM_SFA_Logger::log( 'Token request failed: ' . $res->get_error_message(), 'error' );
			return new WP_Error( 'skm_sfa_token', $res->get_error_message(), array( 'retry' => true ) );
		}
		$code = (int) wp_remote_retrieve_response_code( $res );
		$body = json_decode( wp_remote_retrieve_body( $res ), true );
		if ( 200 !== $code || empty( $body['access_token'] ) ) {
			$err = is_array( $body ) && isset( $body['error'] ) && is_string( $body['error'] ) ? sanitize_text_field( $body['error'] ) : 'HTTP ' . $code;
			SKM_SFA_Logger::log( 'Token request (' . $params['grant_type'] . ') refused: ' . $err, 'error' );
			if ( 'invalid_grant' === $err && 'refresh_token' === $params['grant_type'] ) {
				delete_option( 'skm_sfa_tokens' );
			}
			return new WP_Error( 'skm_sfa_token', $err, array( 'retry' => $code >= 500 || 429 === $code ) );
		}
		$now    = time();
		$old    = self::get_tokens();
		$tokens = array(
			'access_token'       => (string) $body['access_token'],
			'refresh_token'      => ! empty( $body['refresh_token'] ) ? (string) $body['refresh_token'] : ( isset( $old['refresh_token'] ) ? $old['refresh_token'] : '' ),
			'expires_at'         => $now + ( isset( $body['expires_in'] ) ? (int) $body['expires_in'] : 3600 ),
			'refresh_expires_at' => ! empty( $body['refresh_token_expires_in'] ) ? $now + (int) $body['refresh_token_expires_in'] : 0,
			'env'                => self::is_sandbox() ? 'sandbox' : 'live',
		);
		update_option( 'skm_sfa_tokens', $tokens, false );
		return $tokens;
	}

	/**
	 * Stored tokens.
	 *
	 * @return array
	 */
	public static function get_tokens() {
		$t = get_option( 'skm_sfa_tokens', array() );
		return is_array( $t ) ? $t : array();
	}

	/**
	 * Whether a usable refresh token is stored for the selected environment.
	 *
	 * @return bool
	 */
	public static function is_connected() {
		$t = self::get_tokens();
		if ( empty( $t['refresh_token'] ) ) {
			return false;
		}
		if ( isset( $t['env'] ) && ( self::is_sandbox() ? 'sandbox' : 'live' ) !== $t['env'] ) {
			return false;
		}
		return empty( $t['refresh_expires_at'] ) || $t['refresh_expires_at'] > time();
	}

	/**
	 * A valid access token, refreshing it first when it expires within 60 seconds.
	 * FreeAgent returns a new refresh token on every refresh, so only one request may refresh at a time.
	 *
	 * @param bool $force Refresh even if the current token looks valid.
	 * @return string|WP_Error
	 */
	public static function access_token( $force = false ) {
		if ( ! self::is_connected() ) {
			return new WP_Error( 'skm_sfa_not_connected', 'Not connected to FreeAgent.', array( 'retry' => false ) );
		}
		$t = self::get_tokens();
		if ( ! $force && ! empty( $t['access_token'] ) && $t['expires_at'] - 60 > time() ) {
			return $t['access_token'];
		}
		$stale = isset( $t['access_token'] ) ? $t['access_token'] : '';
		if ( ! add_option( 'skm_sfa_refresh_lock', time(), '', false ) ) {
			$since = (int) get_option( 'skm_sfa_refresh_lock' );
			if ( $since > time() - 30 ) {
				// Another request is refreshing: wait for it and reuse its token.
				for ( $i = 0; $i < 10; $i++ ) {
					sleep( 1 );
					wp_cache_delete( 'skm_sfa_tokens', 'options' );
					wp_cache_delete( 'alloptions', 'options' );
					$t = self::get_tokens();
					if ( ! empty( $t['access_token'] ) && $t['access_token'] !== $stale ) {
						return $t['access_token'];
					}
				}
				return new WP_Error( 'skm_sfa_refresh_busy', 'Token refresh in progress.', array( 'retry' => true ) );
			}
			update_option( 'skm_sfa_refresh_lock', time(), false );
		}
		$new = self::token_request(
			array(
				'grant_type'    => 'refresh_token',
				'refresh_token' => $t['refresh_token'],
			)
		);
		delete_option( 'skm_sfa_refresh_lock' );
		if ( is_wp_error( $new ) ) {
			return $new;
		}
		return $new['access_token'];
	}
}
