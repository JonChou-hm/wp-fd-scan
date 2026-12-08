<?php
/** CaseKit managed service client. Provider credentials never live in WordPress. */

defined( 'ABSPATH' ) || exit;

final class CaseKit_Managed {
	private const OPTION   = 'casekit_replies_connection';
	private const API_BASE = 'https://api.casekit.app';
	private const ROUTE    = 'casekit-replies/v1';

	public static function init(): void {
		add_action( 'rest_api_init', array( __CLASS__, 'proof_route' ) );
	}

	public static function proof_route(): void {
		register_rest_route(
			self::ROUTE,
			'/proof',
			array(
				'methods'             => WP_REST_Server::READABLE,
				'callback'            => array( __CLASS__, 'proof' ),
				'permission_callback' => '__return_true',
			)
		);
	}

	/** A public one-time challenge proves that the plugin controls this site. */
	public static function proof( $request ) {
		$nonce = $request->get_param( 'nonce' );
		if ( ! is_string( $nonce ) || ! preg_match( '/^[a-f0-9]{32}$/', $nonce ) ) {
			return new WP_Error( 'casekit_invalid_proof', __( 'Invalid CaseKit verification request.', 'casekit-order-replies' ), array( 'status' => 400 ) );
		}
		$secret = self::secret( false );
		if ( '' === $secret ) {
			return new WP_Error( 'casekit_no_proof', __( 'CaseKit is not connected.', 'casekit-order-replies' ), array( 'status' => 404 ) );
		}
		$site     = untrailingslashit( site_url() );
		$material = 'casekit-woo-connect:v1:' . $site . ':' . $nonce;
		$response = rest_ensure_response( array( 'proof' => hash_hmac( 'sha256', $material, $secret ) ) );
		$response->header( 'Cache-Control', 'no-store' );
		return $response;
	}

	/** @return array{site_id:string,secret:string} */
	private static function connection(): array {
		$value = get_option( self::OPTION, array() );
		if ( ! is_array( $value ) ) {
			$value = array();
		}
		return array(
			'site_id' => isset( $value['site_id'] ) && is_string( $value['site_id'] ) ? $value['site_id'] : '',
			'secret'  => isset( $value['secret'] ) && is_string( $value['secret'] ) ? $value['secret'] : '',
		);
	}

	/** Reading a plan must not create a service connection on first page view. */
	public static function is_connected(): bool {
		$connection = self::connection();
		return (bool) preg_match( '/^woo_[a-f0-9]{24}$/', $connection['site_id'] );
	}

	/** A historical billing hint preserves cancellation access, never Pro access. */
	public static function has_paid_billing(): bool {
		$value = get_option( self::OPTION, array() );
		return self::is_connected() && is_array( $value ) && isset( $value['billing_source'] ) && 'paypal' === $value['billing_source'];
	}

	private static function remember_billing_source( array $data ): void {
		if ( ! isset( $data['planSource'] ) || 'paypal' !== $data['planSource'] || ! self::is_connected() ) {
			return;
		}
		$value = get_option( self::OPTION, array() );
		if ( is_array( $value ) && ( ! isset( $value['billing_source'] ) || 'paypal' !== $value['billing_source'] ) ) {
			$value['billing_source'] = 'paypal';
			update_option( self::OPTION, $value, false );
		}
	}

	private static function secret( bool $generate ): string {
		$value = self::connection();
		if ( preg_match( '/^[a-f0-9]{64}$/', $value['secret'] ) ) {
			return $value['secret'];
		}
		if ( ! $generate ) {
			return '';
		}
		$secret = bin2hex( random_bytes( 32 ) );
		update_option( self::OPTION, array( 'site_id' => '', 'secret' => $secret ), false );
		return $secret;
	}

	/** Called only for a merchant action that needs a CaseKit service request. */
	private static function connect() {
		$connection = self::connection();
		if ( preg_match( '/^woo_[a-f0-9]{24}$/', $connection['site_id'] ) ) {
			return $connection;
		}
		$secret = self::secret( true );
		$body   = wp_json_encode( array(
			'siteUrl' => untrailingslashit( site_url() ),
			'proofUrl' => rest_url( self::ROUTE . '/proof' ),
			'secret' => $secret,
		) );
		$response = wp_remote_post(
			self::API_BASE . '/v1/woo/connect',
			array(
				'timeout'     => 12,
				'redirection' => 0,
				'headers'     => array( 'Content-Type' => 'application/json', 'Accept' => 'application/json' ),
				'body'        => $body,
			)
		);
		if ( is_wp_error( $response ) ) {
			return new WP_Error( 'casekit_connect_unavailable', __( 'CaseKit could not connect. Check that this site and its WordPress REST API are reachable over HTTPS.', 'casekit-order-replies' ), array( 'status' => 503 ) );
		}
		$data = json_decode( wp_remote_retrieve_body( $response ), true );
		$site_id = is_array( $data ) && isset( $data['siteId'] ) && is_string( $data['siteId'] ) ? $data['siteId'] : '';
		if ( 200 !== wp_remote_retrieve_response_code( $response ) || ! preg_match( '/^woo_[a-f0-9]{24}$/', $site_id ) ) {
			return new WP_Error( 'casekit_connect_failed', __( 'CaseKit could not verify this site. Make sure its REST API is public and try again.', 'casekit-order-replies' ), array( 'status' => 503 ) );
		}
		$connection = array( 'site_id' => $site_id, 'secret' => $secret );
		update_option( self::OPTION, $connection, false );
		return $connection;
	}

	/** Signed, replay-protected server-to-server request to CaseKit. */
	private static function request( string $method, string $path, array $payload = array() ) {
		$connection = self::connect();
		if ( is_wp_error( $connection ) ) {
			return $connection;
		}
		$body      = 'GET' === $method ? '' : wp_json_encode( $payload );
		$timestamp = (string) time();
		$nonce     = bin2hex( random_bytes( 16 ) );
		$material  = $method . "\n" . $path . "\n" . $timestamp . "\n" . $nonce . "\n" . hash( 'sha256', $body );
		$payload_nonce = '';
		// V2 drafts delegate identity checks to the established Woo connection.
		// Bind the complete draft body to that one-time authentication proof.
		if ( 'POST' === $method && '/v1/woo/draft' === $path && isset( $payload['serviceVersion'] ) && 2 === $payload['serviceVersion'] ) {
			$payload_nonce = $nonce;
			$nonce = substr( hash( 'sha256', $timestamp . "\n" . $payload_nonce . "\n" . hash( 'sha256', $body ) ), 0, 32 );
			$material = "GET\n/v1/woo/entitlements\n" . $timestamp . "\n" . $nonce . "\n" . hash( 'sha256', '' );
		}
		$signature = hash_hmac( 'sha256', $material, $connection['secret'] );
		$headers = array(
			'Accept'                  => 'application/json',
			'Content-Type'            => 'application/json',
			'X-CaseKit-Woo-Site'      => $connection['site_id'],
			'X-CaseKit-Woo-Timestamp' => $timestamp,
			'X-CaseKit-Woo-Nonce'     => $nonce,
			'X-CaseKit-Woo-Signature' => $signature,
		);
		if ( '' !== $payload_nonce ) {
			$headers['X-CaseKit-Woo-Payload-Nonce'] = $payload_nonce;
		}
		$response  = wp_remote_request(
			self::API_BASE . $path,
			array(
				'method'      => $method,
				'timeout'     => ( 'POST' === $method && '/v1/woo/draft' === $path && isset( $payload['serviceVersion'] ) && 2 === $payload['serviceVersion'] ) ? 30 : 20,
				'redirection' => 0,
				'headers'     => $headers,
				'body'        => $body,
			)
		);
		if ( is_wp_error( $response ) ) {
			return new WP_Error( 'casekit_service_unavailable', __( 'CaseKit is temporarily unavailable. Please try again.', 'casekit-order-replies' ), array( 'status' => 503 ) );
		}
		$code = wp_remote_retrieve_response_code( $response );
		$data = json_decode( wp_remote_retrieve_body( $response ), true );
		if ( ! is_array( $data ) ) {
			return new WP_Error( 'casekit_invalid_response', __( 'CaseKit returned an invalid response. Please try again.', 'casekit-order-replies' ), array( 'status' => 503 ) );
		}
		if ( $code < 200 || $code >= 300 ) {
			$message = isset( $data['error']['message'] ) && is_string( $data['error']['message'] )
				? sanitize_text_field( $data['error']['message'] )
				: __( 'CaseKit could not complete the request.', 'casekit-order-replies' );
			return new WP_Error( 'casekit_service_error', $message, array( 'status' => $code ) );
		}
		return $data;
	}

	public static function draft( array $payload ) {
		return self::request( 'POST', '/v1/woo/draft', $payload );
	}

	/** Only an explicit WooCommerce manager action starts hosted billing. */
	public static function billing_session() {
		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			return new WP_Error( 'casekit_billing_forbidden', __( 'Only a store manager can manage CaseKit Pro.', 'casekit-order-replies' ), array( 'status' => 403 ) );
		}
		$data = self::request( 'POST', '/v1/woo/billing/session', array( 'source' => 'wordpress' ) );
		if ( is_wp_error( $data ) ) {
			return $data;
		}
		$url = array_key_exists( 'checkoutUrl', $data ) ? $data['checkoutUrl'] : ( isset( $data['upgradeUrl'] ) ? $data['upgradeUrl'] : '' );
		// A billing response must never redirect WordPress staff to another host,
		// path, query string or credential-bearing URL. The token stays in a hash.
		if ( ! is_string( $url ) || ! preg_match( '~\Ahttps://casekit\.app/woocommerce/pro/\#token=[a-f0-9]{64}\z~', $url ) || ( array_key_exists( 'upgradeUrl', $data ) && $data['upgradeUrl'] !== $url ) ) {
			return new WP_Error( 'casekit_billing_invalid', __( 'CaseKit returned an invalid billing link. Please try again.', 'casekit-order-replies' ), array( 'status' => 503 ) );
		}
		$data['checkoutUrl'] = $url;
		return $data;
	}

	public static function commit( string $draft_id ) {
		return self::request( 'POST', '/v1/woo/commit', array( 'draftId' => $draft_id ) );
	}

	/** Delete the remote connection and its usage records on merchant request. */
	public static function disconnect() {
		$connection = self::connection();
		if ( preg_match( '/^woo_[a-f0-9]{24}$/', $connection['site_id'] ) ) {
			$result = self::request( 'POST', '/v1/woo/disconnect', array() );
			if ( is_wp_error( $result ) ) {
				return $result;
			}
		}
		delete_option( self::OPTION );
		delete_transient( 'casekit_replies_plan_state' );
		return true;
	}

	/** Return cached usage without contacting the service on every admin page. */
	public static function entitlements( bool $refresh = false ) {
		$cached = get_transient( 'casekit_replies_plan_state' );
		if ( ! $refresh && is_array( $cached ) ) {
			self::remember_billing_source( $cached );
			return $cached;
		}
		$data = self::request( 'GET', '/v1/woo/entitlements' );
		if ( ! is_wp_error( $data ) ) {
			self::remember_billing_source( $data );
			set_transient( 'casekit_replies_plan_state', $data, 5 * MINUTE_IN_SECONDS );
		}
		return $data;
	}

	public static function remember_plan( array $data ): void {
		self::remember_billing_source( $data );
		$state = array();
		foreach ( array( 'month', 'plan', 'planSource', 'planExpiresAt', 'used', 'limit', 'remaining', 'aiCalls', 'inputTokens', 'outputTokens', 'estimatedCostUsd' ) as $key ) {
			if ( array_key_exists( $key, $data ) ) {
				$state[ $key ] = $data[ $key ];
			}
		}
		set_transient( 'casekit_replies_plan_state', $state, 5 * MINUTE_IN_SECONDS );
	}
}
