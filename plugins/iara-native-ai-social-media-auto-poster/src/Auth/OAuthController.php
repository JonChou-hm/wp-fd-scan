<?php
/**
 * OAuth onboarding and destination discovery.
 *
 * @package IaraNativeAISocialMediaAutoPoster
 */
namespace IaraNativeAISocialMediaAutoPoster\Auth;

use IaraNativeAISocialMediaAutoPoster\Support\Crypto;
use IaraNativeAISocialMediaAutoPoster\Support\Http;
use IaraNativeAISocialMediaAutoPoster\Support\Settings;
use Throwable;
use WP_REST_Request;
use WP_REST_Response;

if ( ! defined( 'ABSPATH' ) ) { exit; }

final class OAuthController {
	const REST_NAMESPACE = 'iara-native-ai-social-media-auto-poster/v1';
	const REST_ROUTE     = '/oauth/callback';

	public function register() {
		add_action( 'admin_post_inaismap_oauth_connect', array( $this, 'connect' ) );
		add_action( 'admin_post_inaismap_oauth_disconnect', array( $this, 'disconnect' ) );
		add_action( 'admin_post_inaismap_oauth_refresh', array( $this, 'refresh' ) );
		add_action( 'rest_api_init', array( $this, 'register_rest_route' ) );
	}

	public function register_rest_route() {
		register_rest_route(
			self::REST_NAMESPACE,
			self::REST_ROUTE,
			array(
				'methods'             => 'GET',
				'callback'            => array( $this, 'callback' ),
				'permission_callback' => '__return_true',
			)
		);
	}

	/** @return string */
	public static function callback_url() {
		return rest_url( ltrim( self::REST_NAMESPACE . self::REST_ROUTE, '/' ) );
	}

	public function connect() {
		if ( ! current_user_can( 'manage_options' ) ) { wp_die( esc_html__( 'You are not allowed to manage social connections.', 'iara-native-ai-social-media-auto-poster' ) ); }
		$network = isset( $_GET['network'] ) ? sanitize_key( wp_unslash( $_GET['network'] ) ) : '';
		if ( ! in_array( $network, array( 'meta', 'meta_business', 'threads', 'linkedin', 'pinterest', 'tumblr', 'x' ), true ) ) { wp_die( esc_html__( 'Unsupported social connection.', 'iara-native-ai-social-media-auto-poster' ) ); }
		check_admin_referer( 'inaismap_oauth_connect_' . $network );
		if ( ! Crypto::available() ) { wp_die( esc_html__( 'This server cannot securely encrypt authorization tokens.', 'iara-native-ai-social-media-auto-poster' ) ); }
		try {
			$state              = 'inaismap_' . wp_generate_password( 64, false, false );
			$connection_network = 'meta_business' === $network ? 'meta' : $network;
			$provider           = 'meta_business' === $network ? 'meta' : $network;
			$verifier = 'x' === $network ? wp_generate_password( 80, false, false ) : '';
			$flow = array( 'network' => $connection_network, 'provider' => $provider, 'user_id' => get_current_user_id() );
			if ( '' !== $verifier ) {
				$flow['code_verifier'] = Crypto::encrypt( $verifier );
			}
			set_transient( 'inaismap_oauth_' . hash( 'sha256', $state ), $flow, 15 * MINUTE_IN_SECONDS );
			wp_redirect( esc_url_raw( $this->authorization_url( $network, $state, $verifier ) ) ); // phpcs:ignore WordPress.Security.SafeRedirect.wp_redirect_wp_redirect -- Destination is a hard-coded provider authorization host.
			exit;
		} catch ( Throwable $error ) { $this->redirect_with_notice( 'oauth-error', $error->getMessage() ); }
	}

	public function disconnect() {
		if ( ! current_user_can( 'manage_options' ) ) { wp_die( esc_html__( 'You are not allowed to manage social connections.', 'iara-native-ai-social-media-auto-poster' ) ); }
		$network = isset( $_GET['network'] ) ? sanitize_key( wp_unslash( $_GET['network'] ) ) : '';
		if ( ! in_array( $network, array( 'meta', 'threads', 'linkedin', 'pinterest', 'tumblr', 'x' ), true ) ) { wp_die( esc_html__( 'Unsupported social connection.', 'iara-native-ai-social-media-auto-poster' ) ); }
		check_admin_referer( 'inaismap_oauth_disconnect_' . $network );
		ConnectionStore::clear( $network );
		$this->redirect_with_notice( 'oauth-disconnected', '' );
	}

	/** Refresh publishing destinations using the stored authorization. */
	public function refresh() {
		if ( ! current_user_can( 'manage_options' ) ) { wp_die( esc_html__( 'You are not allowed to manage social connections.', 'iara-native-ai-social-media-auto-poster' ) ); }
		$network = isset( $_GET['network'] ) ? sanitize_key( wp_unslash( $_GET['network'] ) ) : '';
		if ( ! in_array( $network, array( 'meta', 'threads', 'linkedin', 'pinterest', 'tumblr', 'x' ), true ) ) { wp_die( esc_html__( 'Unsupported social connection.', 'iara-native-ai-social-media-auto-poster' ) ); }
		check_admin_referer( 'inaismap_oauth_refresh_' . $network );
		try {
			$connection = ConnectionStore::get( $network );
			$token      = 'x' === $network && ! empty( $connection['access_token'] ) ? AccessTokens::get( 'x' ) : ( ! empty( $connection['access_token'] ) ? (string) $connection['access_token'] : '' );
			if ( '' === $token ) { throw new \RuntimeException( __( 'Reconnect this account before refreshing destinations.', 'iara-native-ai-social-media-auto-poster' ) ); }
			$warning = $this->discover_resources( $network, $token );
			if ( '' !== $warning ) { $this->redirect_with_notice( 'oauth-warning', $warning ); }
			$this->redirect_with_notice( 'destinations-refreshed', '' );
		} catch ( Throwable $error ) {
			if ( 'threads' === $network && false !== stripos( $error->getMessage(), 'threads_basic' ) ) {
				ConnectionStore::clear( 'threads' );
				$settings = Settings::all();
				$settings['threads_user_id'] = '';
				update_option( Settings::OPTION, $settings, false );
			}
			$this->redirect_with_notice( 'oauth-error', $error->getMessage() );
		}
	}

	/** @param WP_REST_Request $request Request. @return WP_REST_Response */
	public function callback( WP_REST_Request $request ) {
		$state = sanitize_text_field( (string) $request->get_param( 'state' ) );
		if ( 0 !== strpos( $state, 'inaismap_' ) ) { return new WP_REST_Response( array( 'message' => __( 'Invalid authorization state.', 'iara-native-ai-social-media-auto-poster' ) ), 400 ); }
		$key  = 'inaismap_oauth_' . hash( 'sha256', $state );
		$flow = get_transient( $key );
		delete_transient( $key );
		if ( ! is_array( $flow ) || empty( $flow['network'] ) || empty( $flow['user_id'] ) ) { return new WP_REST_Response( array( 'message' => __( 'The authorization session expired. Return to WordPress and connect again.', 'iara-native-ai-social-media-auto-poster' ) ), 403 ); }

		$params = $request->get_query_params();
		$error  = isset( $params['error'] ) ? sanitize_key( (string) $params['error'] ) : '';
		if ( '' !== $error ) {
			$description = isset( $params['error_description'] ) ? sanitize_text_field( (string) $params['error_description'] ) : '';
			$provider    = ! empty( $flow['provider'] ) ? sanitize_key( (string) $flow['provider'] ) : sanitize_key( (string) $flow['network'] );
			$this->redirect_with_notice( 'oauth-error', $this->provider_error_message( $provider, $error, $description ) );
		}
		$code = isset( $params['code'] ) ? sanitize_text_field( (string) $params['code'] ) : '';
		if ( '' === $code ) {
			$this->redirect_with_notice( 'oauth-error', __( 'Authorization ended without a code. Reconnect the account and, if the provider shows an error, follow the setup instruction shown beside the connector.', 'iara-native-ai-social-media-auto-poster' ) );
		}
		try {
			$network  = sanitize_key( $flow['network'] );
			$provider = ! empty( $flow['provider'] ) ? sanitize_key( $flow['provider'] ) : $network;
			$verifier = 'x' === $provider && ! empty( $flow['code_verifier'] ) ? Crypto::decrypt( (string) $flow['code_verifier'] ) : '';
			$warning = $this->exchange_and_discover( $provider, $code, $verifier );
			if ( '' !== $warning ) {
				$this->redirect_with_notice( 'oauth-warning', $warning );
			}
			$this->redirect_with_notice( 'oauth-connected', '' );
		} catch ( Throwable $error_object ) { $this->redirect_with_notice( 'oauth-error', $error_object->getMessage() ); }
		return new WP_REST_Response( null, 302 );
	}

	/** @return string */
	private function authorization_url( $network, $state, $verifier = '' ) {
		$s = Settings::all(); $callback = self::callback_url();
		switch ( $network ) {
			case 'meta':
				$this->require_value( $s['meta_app_id'], __( 'Meta App ID', 'iara-native-ai-social-media-auto-poster' ) );
				$this->require_value( Settings::secret( 'meta_app_secret' ), __( 'Meta App Secret', 'iara-native-ai-social-media-auto-poster' ) );
				return add_query_arg( array( 'client_id' => $s['meta_app_id'], 'redirect_uri' => $callback, 'response_type' => 'code', 'scope' => 'pages_show_list,pages_read_engagement,pages_manage_posts,instagram_basic,instagram_content_publish', 'auth_type' => 'rerequest', 'return_scopes' => 'true', 'state' => $state ), 'https://www.facebook.com/' . rawurlencode( $s['meta_graph_version'] ) . '/dialog/oauth' );
			case 'meta_business':
				$this->require_value( $s['meta_app_id'], __( 'Meta App ID', 'iara-native-ai-social-media-auto-poster' ) );
				$this->require_value( Settings::secret( 'meta_app_secret' ), __( 'Meta App Secret', 'iara-native-ai-social-media-auto-poster' ) );
				return add_query_arg( array( 'client_id' => $s['meta_app_id'], 'redirect_uri' => $callback, 'response_type' => 'code', 'scope' => 'pages_show_list,pages_read_engagement,pages_manage_posts,instagram_basic,instagram_content_publish,business_management', 'auth_type' => 'rerequest', 'return_scopes' => 'true', 'state' => $state ), 'https://www.facebook.com/' . rawurlencode( $s['meta_graph_version'] ) . '/dialog/oauth' );
			case 'threads':
				$this->require_value( $s['threads_app_id'], __( 'Threads App ID', 'iara-native-ai-social-media-auto-poster' ) );
				$this->require_value( Settings::secret( 'threads_app_secret' ), __( 'Threads App Secret', 'iara-native-ai-social-media-auto-poster' ) );
				return add_query_arg( array( 'client_id' => $s['threads_app_id'], 'redirect_uri' => $callback, 'scope' => 'threads_basic,threads_content_publish', 'response_type' => 'code', 'state' => $state ), 'https://threads.net/oauth/authorize' );
			case 'x':
				$this->require_value( $s['x_client_id'], __( 'X OAuth 2.0 Client ID', 'iara-native-ai-social-media-auto-poster' ) );
				$this->require_value( Settings::secret( 'x_client_secret' ), __( 'X OAuth 2.0 Client Secret', 'iara-native-ai-social-media-auto-poster' ) );
				if ( '' === $verifier ) {
					throw new \RuntimeException( __( 'X PKCE authorization could not be initialized.', 'iara-native-ai-social-media-auto-poster' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Exception message is data and must be escaped only when rendered.
				}
				$challenge = rtrim( strtr( base64_encode( hash( 'sha256', $verifier, true ) ), '+/', '-_' ), '=' );
				return add_query_arg( array( 'response_type' => 'code', 'client_id' => $s['x_client_id'], 'redirect_uri' => $callback, 'scope' => 'tweet.read tweet.write users.read media.write offline.access', 'state' => $state, 'code_challenge' => $challenge, 'code_challenge_method' => 'S256' ), 'https://x.com/i/oauth2/authorize' );
			case 'linkedin':
				$this->require_value( $s['linkedin_client_id'], __( 'LinkedIn Client ID', 'iara-native-ai-social-media-auto-poster' ) );
				$this->require_value( Settings::secret( 'linkedin_client_secret' ), __( 'LinkedIn Client Secret', 'iara-native-ai-social-media-auto-poster' ) );
				return add_query_arg( array( 'response_type' => 'code', 'client_id' => $s['linkedin_client_id'], 'redirect_uri' => $callback, 'scope' => 'rw_organization_admin w_organization_social', 'state' => $state ), 'https://www.linkedin.com/oauth/v2/authorization' );
			case 'pinterest':
				$this->require_value( $s['pinterest_app_id'], __( 'Pinterest App ID', 'iara-native-ai-social-media-auto-poster' ) );
				$this->require_value( Settings::secret( 'pinterest_app_secret' ), __( 'Pinterest App Secret', 'iara-native-ai-social-media-auto-poster' ) );
				return add_query_arg( array( 'client_id' => $s['pinterest_app_id'], 'redirect_uri' => $callback, 'response_type' => 'code', 'scope' => 'boards:read,boards:write,pins:read,pins:write', 'state' => $state ), 'https://www.pinterest.com/oauth/' );
			case 'tumblr':
				$this->require_value( $s['tumblr_consumer_key'], __( 'Tumblr OAuth consumer key', 'iara-native-ai-social-media-auto-poster' ) );
				$this->require_value( Settings::secret( 'tumblr_consumer_secret' ), __( 'Tumblr consumer secret', 'iara-native-ai-social-media-auto-poster' ) );
				return add_query_arg( array( 'client_id' => $s['tumblr_consumer_key'], 'response_type' => 'code', 'scope' => 'basic write offline_access', 'state' => $state, 'redirect_uri' => $callback ), 'https://www.tumblr.com/oauth2/authorize' );
		}
		throw new \RuntimeException( __( 'Unsupported social connection.', 'iara-native-ai-social-media-auto-poster' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Exception text is data; escape only when rendering in HTML.
	}

	private function exchange_and_discover( $network, $code, $verifier = '' ) {
		$s = Settings::all(); $callback = self::callback_url(); $body = array();
		switch ( $network ) {
			case 'meta':
				$response = Http::request( 'GET', add_query_arg( array( 'client_id' => $s['meta_app_id'], 'client_secret' => Settings::secret( 'meta_app_secret' ), 'redirect_uri' => $callback, 'code' => $code ), 'https://graph.facebook.com/' . rawurlencode( $s['meta_graph_version'] ) . '/oauth/access_token' ) );
				$body = $response['body'];
				if ( ! empty( $body['access_token'] ) ) {
					try {
						$long = Http::request( 'GET', add_query_arg( array( 'grant_type' => 'fb_exchange_token', 'client_id' => $s['meta_app_id'], 'client_secret' => Settings::secret( 'meta_app_secret' ), 'fb_exchange_token' => $body['access_token'] ), 'https://graph.facebook.com/' . rawurlencode( $s['meta_graph_version'] ) . '/oauth/access_token' ) );
						if ( ! empty( $long['body']['access_token'] ) ) { $body = array_merge( $body, $long['body'] ); }
					} catch ( Throwable $ignored ) { unset( $ignored ); }
				}
				break;
			case 'threads':
				$response = Http::request( 'POST', 'https://graph.threads.net/oauth/access_token', array( 'body' => array( 'client_id' => $s['threads_app_id'], 'client_secret' => Settings::secret( 'threads_app_secret' ), 'grant_type' => 'authorization_code', 'redirect_uri' => $callback, 'code' => $code ) ) );
				$body = $response['body'];
				if ( ! empty( $body['access_token'] ) ) {
					try {
						$long = Http::request( 'GET', add_query_arg( array( 'grant_type' => 'th_exchange_token', 'client_secret' => Settings::secret( 'threads_app_secret' ), 'access_token' => $body['access_token'] ), 'https://graph.threads.net/access_token' ) );
						if ( ! empty( $long['body']['access_token'] ) ) { $body = array_merge( $body, $long['body'] ); }
					} catch ( Throwable $ignored ) { unset( $ignored ); }
				}
				break;
			case 'x':
				if ( '' === $verifier ) {
					throw new \RuntimeException( __( 'X authorization expired or the PKCE verifier is missing. Reconnect X.', 'iara-native-ai-social-media-auto-poster' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Exception message is data and must be escaped only when rendered.
				}
				$response = Http::request(
					'POST',
					'https://api.x.com/2/oauth2/token',
					array(
						'headers' => array(
							'Authorization' => 'Basic ' . base64_encode( $s['x_client_id'] . ':' . Settings::secret( 'x_client_secret' ) ),
							'Content-Type'  => 'application/x-www-form-urlencoded',
						),
						'body' => array(
							'grant_type'    => 'authorization_code',
							'code'          => $code,
							'redirect_uri'  => $callback,
							'code_verifier' => $verifier,
						),
					)
				);
				$body = $response['body'];
				break;
			case 'linkedin':
				$response = Http::request( 'POST', 'https://www.linkedin.com/oauth/v2/accessToken', array( 'headers' => array( 'Content-Type' => 'application/x-www-form-urlencoded' ), 'body' => array( 'grant_type' => 'authorization_code', 'code' => $code, 'client_id' => $s['linkedin_client_id'], 'client_secret' => Settings::secret( 'linkedin_client_secret' ), 'redirect_uri' => $callback ) ) ); $body = $response['body']; break;
			case 'pinterest':
				$response = Http::request( 'POST', 'https://api.pinterest.com/v5/oauth/token', array( 'headers' => array( 'Authorization' => 'Basic ' . base64_encode( $s['pinterest_app_id'] . ':' . Settings::secret( 'pinterest_app_secret' ) ), 'Content-Type' => 'application/x-www-form-urlencoded' ), 'body' => array( 'grant_type' => 'authorization_code', 'code' => $code, 'redirect_uri' => $callback ) ) ); $body = $response['body']; break;
			case 'tumblr':
				$response = Http::request( 'POST', 'https://api.tumblr.com/v2/oauth2/token', array( 'headers' => array( 'Content-Type' => 'application/x-www-form-urlencoded' ), 'body' => array( 'grant_type' => 'authorization_code', 'code' => $code, 'client_id' => $s['tumblr_consumer_key'], 'client_secret' => Settings::secret( 'tumblr_consumer_secret' ), 'redirect_uri' => $callback ) ) ); $body = $response['body']; break;
		}
		if ( empty( $body['access_token'] ) ) {
			throw new \RuntimeException( __( 'The provider did not return an access token.', 'iara-native-ai-social-media-auto-poster' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Exception text is data; escape only when rendering in HTML.
		}

		$access_token = (string) $body['access_token'];
		$token_data   = array(
			'access_token'  => $access_token,
			'refresh_token' => ! empty( $body['refresh_token'] ) ? (string) $body['refresh_token'] : '',
			'expires_at'    => ! empty( $body['expires_in'] ) ? time() + (int) $body['expires_in'] : 0,
			'connected_at'  => time(),
		);

		if ( 'x' === $network ) {
			$me = Http::request( 'GET', 'https://api.x.com/2/users/me?user.fields=name,username', array( 'headers' => array( 'Authorization' => 'Bearer ' . $access_token ) ) );
			$user = ! empty( $me['body']['data'] ) && is_array( $me['body']['data'] ) ? $me['body']['data'] : array();
			$id = ! empty( $user['id'] ) ? preg_replace( '/[^0-9]/', '', (string) $user['id'] ) : '';
			if ( '' === $id ) {
				throw new \RuntimeException( __( 'X did not return a valid authenticated account. Reconnect and grant users.read.', 'iara-native-ai-social-media-auto-poster' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Exception message is data and must be escaped only when rendered.
			}
			$label = ! empty( $user['username'] ) ? '@' . sanitize_text_field( (string) $user['username'] ) : $id;
			ConnectionStore::save( 'x', array_merge( $token_data, array( 'resources' => array( $id => $label ), 'validated_at' => time() ) ) );
			$this->select_first_resource( 'x_user_id', array( $id => $label ) );
			return '';
		}

		
		if ( 'threads' === $network ) {
			ConnectionStore::clear( 'threads' );
			$warning = $this->discover_resources( 'threads', $access_token );
			ConnectionStore::save( 'threads', $token_data );
			return $warning;
		}

		ConnectionStore::save( $network, $token_data );
		return $this->discover_resources( $network, $access_token );
	}

	private function discover_resources( $network, $token ) {
		$s = Settings::all();
		if ( 'meta' === $network ) {
			$pages              = array();
			$instagram          = array();
			$tokens             = array();
			$parents            = array();
			$page_tasks         = array();
			$granted            = array();
			$declined           = array();
			$granular_page_ids  = array();
			$businesses         = array();
			$business_page_ids  = array();
			$discovery_errors   = array();
			$account            = '';
			$after              = '';
			$graph_base         = 'https://graph.facebook.com/' . rawurlencode( $s['meta_graph_version'] );

			try {
				$me = Http::request(
					'GET',
					add_query_arg(
						array( 'fields' => 'id,name', 'access_token' => $token ),
						$graph_base . '/me'
					)
				);
				$account = ! empty( $me['body']['name'] ) ? sanitize_text_field( (string) $me['body']['name'] ) : '';
			} catch ( Throwable $error ) {
				$discovery_errors[] = sanitize_text_field( $error->getMessage() );
			}

			try {
				$permissions = Http::request(
					'GET',
					add_query_arg(
						array( 'access_token' => $token ),
						$graph_base . '/me/permissions'
					)
				);
				foreach ( isset( $permissions['body']['data'] ) ? (array) $permissions['body']['data'] : array() as $permission ) {
					$name   = isset( $permission['permission'] ) ? sanitize_key( (string) $permission['permission'] ) : '';
					$status = isset( $permission['status'] ) ? sanitize_key( (string) $permission['status'] ) : '';
					if ( '' === $name ) { continue; }
					if ( 'granted' === $status ) { $granted[] = $name; } else { $declined[] = $name; }
				}
			} catch ( Throwable $error ) {
				$discovery_errors[] = sanitize_text_field( $error->getMessage() );
			}

			
			try {
				$app_secret = Settings::secret( 'meta_app_secret' );
				if ( '' !== trim( (string) $s['meta_app_id'] ) && '' !== trim( $app_secret ) ) {
					$debug = Http::request(
						'GET',
						add_query_arg( array( 'input_token' => $token ), $graph_base . '/debug_token' ),
						array( 'headers' => array( 'Authorization' => 'Bearer ' . $s['meta_app_id'] . '|' . $app_secret ) )
					);
					$debug_data = isset( $debug['body']['data'] ) && is_array( $debug['body']['data'] ) ? $debug['body']['data'] : array();
					foreach ( isset( $debug_data['granular_scopes'] ) ? (array) $debug_data['granular_scopes'] : array() as $granular ) {
						$scope = isset( $granular['scope'] ) ? sanitize_key( (string) $granular['scope'] ) : '';
						if ( 0 !== strpos( $scope, 'pages_' ) ) { continue; }
						foreach ( isset( $granular['target_ids'] ) ? (array) $granular['target_ids'] : array() as $target_id ) {
							$target_id = preg_replace( '/[^0-9]/', '', (string) $target_id );
							if ( '' !== $target_id ) { $granular_page_ids[ $target_id ] = $target_id; }
						}
					}
				}
			} catch ( Throwable $error ) {
				$discovery_errors[] = sanitize_text_field( $error->getMessage() );
			}

			
			do {
				$args = array(
					'fields'       => 'id,name,access_token,tasks',
					'limit'        => 100,
					'access_token' => $token,
				);
				if ( '' !== $after ) { $args['after'] = $after; }
				try {
					$response = Http::request( 'GET', add_query_arg( $args, $graph_base . '/me/accounts' ) );
				} catch ( Throwable $error ) {
					$discovery_errors[] = sanitize_text_field( $error->getMessage() );
					break;
				}
				foreach ( isset( $response['body']['data'] ) ? (array) $response['body']['data'] : array() as $page ) {
					$this->collect_meta_page( $page, $token, $graph_base, $pages, $tokens, $page_tasks, $instagram, $parents );
				}
				$after = isset( $response['body']['paging']['cursors']['after'] ) && ! empty( $response['body']['paging']['next'] ) ? sanitize_text_field( (string) $response['body']['paging']['cursors']['after'] ) : '';
			} while ( '' !== $after );

			
			if ( in_array( 'business_management', $granted, true ) ) {
				$business_after = '';
				do {
					$business_args = array(
						'fields'       => 'id,name',
						'limit'        => 100,
						'access_token' => $token,
					);
					if ( '' !== $business_after ) { $business_args['after'] = $business_after; }
					try {
						$business_response = Http::request( 'GET', add_query_arg( $business_args, $graph_base . '/me/businesses' ) );
					} catch ( Throwable $error ) {
						$discovery_errors[] = sanitize_text_field( $error->getMessage() );
						break;
					}

					foreach ( isset( $business_response['body']['data'] ) ? (array) $business_response['body']['data'] : array() as $business ) {
						$business_id = isset( $business['id'] ) ? preg_replace( '/[^0-9]/', '', (string) $business['id'] ) : '';
						if ( '' === $business_id ) { continue; }
						$businesses[ $business_id ] = ! empty( $business['name'] ) ? sanitize_text_field( (string) $business['name'] ) : $business_id;

						foreach ( array( 'owned_pages', 'client_pages' ) as $edge ) {
							$page_after = '';
							do {
								$page_args = array(
									'fields'       => 'id,name,access_token,tasks',
									'limit'        => 100,
									'access_token' => $token,
								);
								if ( '' !== $page_after ) { $page_args['after'] = $page_after; }
								try {
									$business_pages = Http::request( 'GET', add_query_arg( $page_args, $graph_base . '/' . rawurlencode( $business_id ) . '/' . $edge ) );
								} catch ( Throwable $error ) {
									$discovery_errors[] = sanitize_text_field( $error->getMessage() );
									break;
								}
								foreach ( isset( $business_pages['body']['data'] ) ? (array) $business_pages['body']['data'] : array() as $page ) {
									$page_id = isset( $page['id'] ) ? preg_replace( '/[^0-9]/', '', (string) $page['id'] ) : '';
									if ( '' !== $page_id ) { $business_page_ids[ $page_id ] = $page_id; }
									$this->collect_meta_page( $page, $token, $graph_base, $pages, $tokens, $page_tasks, $instagram, $parents );
								}
								$page_after = isset( $business_pages['body']['paging']['cursors']['after'] ) && ! empty( $business_pages['body']['paging']['next'] ) ? sanitize_text_field( (string) $business_pages['body']['paging']['cursors']['after'] ) : '';
							} while ( '' !== $page_after );
						}
					}

					$business_after = isset( $business_response['body']['paging']['cursors']['after'] ) && ! empty( $business_response['body']['paging']['next'] ) ? sanitize_text_field( (string) $business_response['body']['paging']['cursors']['after'] ) : '';
				} while ( '' !== $business_after );
			}

			
			foreach ( $granular_page_ids as $page_id ) {
				if ( isset( $pages[ $page_id ] ) ) { continue; }
				try {
					$page_response = Http::request(
						'GET',
						add_query_arg(
							array(
								'fields'       => 'id,name,access_token,tasks',
								'access_token' => $token,
							),
							$graph_base . '/' . rawurlencode( $page_id )
						)
					);
					$this->collect_meta_page( $page_response['body'], $token, $graph_base, $pages, $tokens, $page_tasks, $instagram, $parents );
				} catch ( Throwable $error ) {
					$discovery_errors[] = sanitize_text_field( $error->getMessage() );
				}
			}

			ConnectionStore::save(
				'meta',
				array(
					'resources'            => $pages,
					'instagram_resources'  => $instagram,
					'instagram_parents'    => $parents,
					'resource_tokens'       => $tokens,
					'page_tasks'            => $page_tasks,
					'account_name'          => $account,
					'granted_scopes'        => array_values( array_unique( $granted ) ),
					'declined_scopes'       => array_values( array_unique( $declined ) ),
					'granular_page_ids'     => array_values( $granular_page_ids ),
					'businesses'             => $businesses,
					'business_page_ids'      => array_values( $business_page_ids ),
					'discovery_error_count' => count( array_unique( array_filter( $discovery_errors ) ) ),
					'discovered_at'         => time(),
				)
			);
			$this->select_first_resource( 'meta_page_id', $pages );
			$this->select_first_resource( 'instagram_user_id', $instagram );

			
			return '';
		}

		if ( 'threads' === $network ) {
			$scopes = $this->threads_token_scopes( $token );
			$required_scopes = array( 'threads_basic', 'threads_content_publish' );
			if ( ! empty( $scopes ) ) {
				$missing = array_values( array_diff( $required_scopes, $scopes ) );
				if ( ! empty( $missing ) ) {
					throw new \RuntimeException(
						sprintf(
							/* translators: %s: comma-separated Threads permissions. */
							__( 'Threads did not grant the required permission(s): %s. If the app is still in testing, add this exact Threads account as a Threads Tester and accept the invitation in Threads → Settings → Account → Website permissions → Invites, then reconnect.', 'iara-native-ai-social-media-auto-poster' ), // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Exception text is data; escape only when rendering in HTML.
							sanitize_text_field( implode( ', ', $missing ) ) // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Exception text is data; escape only when rendering in HTML.
						)
					);
				}
			}

			try {
				$me = Http::request(
					'GET',
					add_query_arg( array( 'fields' => 'id,username', 'access_token' => $token ), 'https://graph.threads.net/v1.0/me' )
				);
			} catch ( Throwable $error ) {
				if ( false !== stripos( $error->getMessage(), 'threads_basic' ) ) {
					throw new \RuntimeException( __( 'This Threads token does not have threads_basic. “Ready for testing” in Meta only means the permission may be tested; the Threads account must also be added as a Threads Tester and must accept the invitation under Threads → Settings → Account → Website permissions → Invites. Reconnect only after the invitation is accepted.', 'iara-native-ai-social-media-auto-poster' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Exception text is data; escape only when rendering in HTML.
				}
				throw $error;
			}

			$id = ! empty( $me['body']['id'] ) ? sanitize_text_field( (string) $me['body']['id'] ) : '';
			if ( '' === $id ) {
				throw new \RuntimeException( __( 'Threads authorization returned a token, but the authorized Threads profile could not be validated.', 'iara-native-ai-social-media-auto-poster' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Exception text is data; escape only when rendering in HTML.
			}
			$resources = array( $id => ! empty( $me['body']['username'] ) ? '@' . sanitize_text_field( (string) $me['body']['username'] ) : $id );
			ConnectionStore::save(
				'threads',
				array(
					'resources'       => $resources,
					'granted_scopes'  => $scopes,
					'validated_at'    => time(),
					'validation_error'=> '',
				)
			);
			$this->select_first_resource( 'threads_user_id', $resources );
			return '';
		}
		if ( 'linkedin' === $network ) {
			$headers = array( 'Authorization' => 'Bearer ' . $token, 'Linkedin-Version' => $s['linkedin_version'], 'X-Restli-Protocol-Version' => '2.0.0', 'Content-Type' => 'application/json' );
			$pages = array(); $start = 0;
			do {
				$acl = Http::request( 'GET', 'https://api.linkedin.com/rest/organizationAcls?q=roleAssignee&role=ADMINISTRATOR&state=APPROVED&count=100&start=' . absint( $start ), array( 'headers' => $headers ) ); $elements = isset( $acl['body']['elements'] ) ? (array) $acl['body']['elements'] : array();
				foreach ( $elements as $item ) { $urn = isset( $item['organization'] ) ? (string) $item['organization'] : ( isset( $item['organizationTarget'] ) ? (string) $item['organizationTarget'] : '' ); if ( ! preg_match( '/^urn:li:organization:(\d+)$/', $urn, $match ) ) { continue; } $name = $urn; try { $org = Http::request( 'GET', 'https://api.linkedin.com/rest/organizations/' . rawurlencode( $match[1] ), array( 'headers' => $headers ) ); if ( ! empty( $org['body']['localizedName'] ) ) { $name = sanitize_text_field( (string) $org['body']['localizedName'] ); } } catch ( Throwable $ignored ) { unset( $ignored ); } $pages[ $urn ] = $name; }
				$start += count( $elements );
			} while ( 100 === count( $elements ) );
			ConnectionStore::save( 'linkedin', array( 'resources' => $pages ) ); $this->select_first_resource( 'linkedin_author_urn', $pages ); return '';
		}
		if ( 'pinterest' === $network ) {
			$resources = array(); $bookmark = '';
			do { $url = 'https://api.pinterest.com/v5/boards?page_size=100' . ( '' !== $bookmark ? '&bookmark=' . rawurlencode( $bookmark ) : '' ); $boards = Http::request( 'GET', $url, array( 'headers' => array( 'Authorization' => 'Bearer ' . $token, 'Content-Type' => 'application/json' ) ) ); foreach ( isset( $boards['body']['items'] ) ? (array) $boards['body']['items'] : array() as $board ) { if ( ! empty( $board['id'] ) ) { $resources[ sanitize_text_field( (string) $board['id'] ) ] = ! empty( $board['name'] ) ? sanitize_text_field( (string) $board['name'] ) : sanitize_text_field( (string) $board['id'] ); } } $bookmark = ! empty( $boards['body']['bookmark'] ) ? sanitize_text_field( (string) $boards['body']['bookmark'] ) : ''; } while ( '' !== $bookmark );
			ConnectionStore::save( 'pinterest', array( 'resources' => $resources ) ); $this->select_first_resource( 'pinterest_board_id', $resources ); return '';
		}
		if ( 'x' === $network ) {
			$me = Http::request( 'GET', 'https://api.x.com/2/users/me?user.fields=name,username', array( 'headers' => array( 'Authorization' => 'Bearer ' . $token ) ) );
			$user = ! empty( $me['body']['data'] ) && is_array( $me['body']['data'] ) ? $me['body']['data'] : array();
			$id = ! empty( $user['id'] ) ? preg_replace( '/[^0-9]/', '', (string) $user['id'] ) : '';
			if ( '' === $id ) {
				throw new \RuntimeException( __( 'X failed to verify the publishing account.', 'iara-native-ai-social-media-auto-poster' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Exception message is data and must be escaped only when rendered.
			}
			$resources = array( $id => ! empty( $user['username'] ) ? '@' . sanitize_text_field( (string) $user['username'] ) : $id );
			ConnectionStore::save( 'x', array( 'resources' => $resources, 'validated_at' => time() ) );
			$this->select_first_resource( 'x_user_id', $resources );
			return '';
		}
		if ( 'tumblr' === $network ) {
			$info = Http::request( 'GET', 'https://api.tumblr.com/v2/user/info', array( 'headers' => array( 'Authorization' => 'Bearer ' . $token ) ) ); $resources = array();
			foreach ( isset( $info['body']['response']['user']['blogs'] ) ? (array) $info['body']['response']['user']['blogs'] : array() as $blog ) { $name = ! empty( $blog['name'] ) ? sanitize_text_field( (string) $blog['name'] ) : ''; if ( '' !== $name ) { $resources[ $name ] = ! empty( $blog['title'] ) ? sanitize_text_field( (string) $blog['title'] ) . ' (' . $name . ')' : $name; } }
			ConnectionStore::save( 'tumblr', array( 'resources' => $resources ) ); $this->select_first_resource( 'tumblr_blog_identifier', $resources ); return '';
		}
		return '';
	}

	/**
	 * Inspect a Threads user token and return the permissions actually granted to it.
	 * Failure to use the debugger does not invalidate an otherwise working token; /me is
	 * still the authoritative validation performed immediately afterwards.
	 *
	 * @param string $user_token Threads user access token.
	 * @return array
	 */
	private function threads_token_scopes( $user_token ) {
		$s = Settings::all();
		try {
			$app = Http::request(
				'GET',
				add_query_arg(
					array(
						'grant_type'    => 'client_credentials',
						'client_id'     => $s['threads_app_id'],
						'client_secret' => Settings::secret( 'threads_app_secret' ),
					),
					'https://graph.threads.net/oauth/access_token'
				)
			);
			$app_token = ! empty( $app['body']['access_token'] ) ? (string) $app['body']['access_token'] : '';
			if ( '' === $app_token ) {
				return array();
			}

			$debug = Http::request(
				'GET',
				add_query_arg(
					array(
						'input_token'  => $user_token,
						'access_token' => $app_token,
					),
					'https://graph.threads.net/debug_token'
				)
			);
			$data   = isset( $debug['body']['data'] ) && is_array( $debug['body']['data'] ) ? $debug['body']['data'] : array();
			$scopes = isset( $data['scopes'] ) && is_array( $data['scopes'] ) ? $data['scopes'] : array();
			return array_values( array_unique( array_filter( array_map( 'sanitize_key', $scopes ) ) ) );
		} catch ( Throwable $ignored ) {
			unset( $ignored );
			return array();
		}
	}

	/**
	 * Normalize one Meta Page record and its linked Instagram professional account.
	 *
	 * @param array  $page       Page response.
	 * @param string $user_token User access token.
	 * @param string $graph_base Versioned Graph API base URL.
	 * @param array  $pages      Page labels, by reference.
	 * @param array  $tokens     Page access tokens, by reference.
	 * @param array  $page_tasks Page tasks, by reference.
	 * @param array  $instagram  Instagram labels, by reference.
	 * @param array  $parents    Instagram-to-Page map, by reference.
	 * @return void
	 */
	private function collect_meta_page( $page, $user_token, $graph_base, &$pages, &$tokens, &$page_tasks, &$instagram, &$parents ) {
		if ( ! is_array( $page ) ) { return; }
		$id = isset( $page['id'] ) ? preg_replace( '/[^0-9]/', '', (string) $page['id'] ) : '';
		if ( '' === $id ) { return; }

		$name       = ! empty( $page['name'] ) ? sanitize_text_field( (string) $page['name'] ) : $id;
		$page_token = ! empty( $page['access_token'] ) ? trim( (string) $page['access_token'] ) : '';

		if ( '' === $page_token ) {
			try {
				$specific = Http::request(
					'GET',
					add_query_arg(
						array( 'fields' => 'id,name,access_token,tasks', 'access_token' => $user_token ),
						$graph_base . '/' . rawurlencode( $id )
					)
				);
				if ( ! empty( $specific['body']['name'] ) ) { $name = sanitize_text_field( (string) $specific['body']['name'] ); }
				if ( ! empty( $specific['body']['access_token'] ) ) { $page_token = trim( (string) $specific['body']['access_token'] ); }
				if ( empty( $page['tasks'] ) && ! empty( $specific['body']['tasks'] ) ) { $page['tasks'] = $specific['body']['tasks']; }
			} catch ( Throwable $ignored ) {
				unset( $ignored );
			}
		}

		if ( '' === $page_token ) { return; }

		$pages[ $id ]      = $name;
		$tokens[ $id ]     = $page_token;
		$page_tasks[ $id ] = array_values( array_map( 'sanitize_text_field', isset( $page['tasks'] ) ? (array) $page['tasks'] : array() ) );

		if ( empty( $page['instagram_business_account'] ) ) {
			try {
				$ig_link = Http::request(
					'GET',
					add_query_arg(
						array( 'fields' => 'instagram_business_account', 'access_token' => $page_token ),
						$graph_base . '/' . rawurlencode( $id )
					)
				);
				if ( ! empty( $ig_link['body']['instagram_business_account'] ) ) { $page['instagram_business_account'] = $ig_link['body']['instagram_business_account']; }
			} catch ( Throwable $ignored ) {
				unset( $ignored );
			}
		}

		$ig_id = ! empty( $page['instagram_business_account']['id'] ) ? preg_replace( '/[^0-9]/', '', (string) $page['instagram_business_account']['id'] ) : '';
		if ( '' === $ig_id ) { return; }

		$username = '';
		try {
			$ig_lookup = Http::request(
				'GET',
				add_query_arg(
					array( 'fields' => 'id,username', 'access_token' => $page_token ),
					$graph_base . '/' . rawurlencode( $ig_id )
				)
			);
			$username = ! empty( $ig_lookup['body']['username'] ) ? sanitize_text_field( (string) $ig_lookup['body']['username'] ) : '';
		} catch ( Throwable $ignored ) {
			unset( $ignored );
		}

		$instagram[ $ig_id ] = '' !== $username ? '@' . $username . ' — ' . $name : $name . ' — ' . $ig_id;
		$parents[ $ig_id ]   = $id;
	}

	/**
	 * Turn OAuth provider errors into actionable admin messages without exposing internal option names.
	 *
	 * @param string $provider    Provider key.
	 * @param string $error       Provider error code.
	 * @param string $description Provider description.
	 * @return string
	 */
	private function provider_error_message( $provider, $error, $description ) {
		if ( 'linkedin' === $provider && in_array( $error, array( 'invalid_scope_error', 'invalid_scope' ), true ) ) {
			return __( 'LinkedIn rejected the requested permissions. In the LinkedIn Developer Portal, enable or obtain access to Community Management API, then reconnect. Iara Native AI Social Media Auto Poster requests rw_organization_admin to list administered Pages and w_organization_social to publish to the selected Page.', 'iara-native-ai-social-media-auto-poster' );
		}
		if ( 'meta' === $provider && in_array( $error, array( 'access_denied', 'permissions_error' ), true ) ) {
			return __( 'Meta did not grant the requested Page/Instagram permissions. Confirm that the app has the required permissions and that the Facebook account can manage the selected Page, then reconnect.', 'iara-native-ai-social-media-auto-poster' );
		}
		if ( 'threads' === $provider && ( false !== stripos( $description, 'threads_basic' ) || false !== stripos( $description, 'permission' ) || in_array( $error, array( 'access_denied', 'invalid_scope', 'invalid_scope_error' ), true ) ) ) {
			return __( 'Threads authorization was not granted. While the Threads app is in development, add this account as a Threads tester and accept the invitation, or obtain App Review approval for threads_basic and threads_content_publish. Facebook and Instagram remain connected independently.', 'iara-native-ai-social-media-auto-poster' );
		}
		if ( 'x' === $provider && in_array( $error, array( 'invalid_scope', 'access_denied', 'invalid_request' ), true ) ) {
			return __( 'X authorization was rejected. Confirm OAuth 2.0 is enabled, the redirect URL matches exactly, your app has Read and Write permissions, and its API access includes the requested scopes.', 'iara-native-ai-social-media-auto-poster' );
		}
		if ( '' !== $description ) {
			return $description;
		}
		return sprintf( /* translators: %s: OAuth provider error code. */ __( 'Authorization failed: %s', 'iara-native-ai-social-media-auto-poster' ), $error );
	}

	private function select_first_resource( $setting_key, $resources ) { $settings = Settings::all(); if ( empty( $resources ) ) { if ( ! empty( $settings[ $setting_key ] ) ) { $settings[ $setting_key ] = ''; update_option( Settings::OPTION, $settings, false ); } return; } if ( empty( $settings[ $setting_key ] ) || ! isset( $resources[ $settings[ $setting_key ] ] ) ) { $settings[ $setting_key ] = (string) array_key_first( $resources ); update_option( Settings::OPTION, $settings, false ); } }
	private function require_value( $value, $label ) { if ( '' === trim( (string) $value ) ) { throw new \RuntimeException( sprintf( /* translators: %s: human-readable credential label */ __( 'Save %s before connecting.', 'iara-native-ai-social-media-auto-poster' ), $label ) ); } } // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Exception text is data; escape only when rendering in HTML.
	private function user_agent( $provider ) { return 'wordpress:iara-native-ai-social-media-auto-poster:' . INAISMAP_VERSION . ' (' . home_url( '/' ) . '; ' . $provider . ')'; }
	private function redirect_with_notice( $notice, $message ) { $args = array( 'page' => 'iara-native-ai-social-media-auto-poster', 'inaismap_notice' => sanitize_key( $notice ) ); if ( '' !== $message ) { $args['inaismap_message'] = wp_strip_all_tags( $message ); } wp_safe_redirect( add_query_arg( $args, admin_url( 'options-general.php' ) ) ); exit; }
}
