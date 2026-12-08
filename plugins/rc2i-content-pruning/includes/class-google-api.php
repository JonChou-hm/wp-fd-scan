<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
/**
 * Google API Integration Class
 *
 * Gère la connexion directe aux API Google (Search Console)
 *
 * @package    Outbound_Links_Manager
 * @subpackage Outbound_Links_Manager/includes
 */

class Outbound_Links_Manager_Google_API {

	/**
	 * URL de l'API Search Console
	 */
	const SEARCH_CONSOLE_API_URL = 'https://searchconsole.googleapis.com/v1/urlTestingTools/mobileFriendlyTest:run';
	const SEARCH_CONSOLE_WEBMASTERS_URL = 'https://www.googleapis.com/webmasters/v3/sites';

	/**
	 * Access Token
	 */
	private $access_token;

	/**
	 * Site URL
	 */
	private $site_url;

	/**
	 * Authentication mode: 'simple' (proxy) or 'advanced' (direct credentials)
	 */
	private $auth_mode;

	/**
	 * Constructor
	 */
	public function __construct() {
		$this->site_url = get_site_url();
		$this->access_token = get_option( 'contpr_google_access_token', '' );
		$this->auth_mode = get_option( 'contpr_google_auth_mode', 'simple' );
	}

	/**
	 * Get the current authentication mode.
	 *
	 * @return string 'simple' or 'advanced'
	 */
	public function get_auth_mode() {
		return $this->auth_mode;
	}

	/**
	 * Get the OAuth relay server URL.
	 *
	 * @return string
	 */
	private function get_relay_url() {
		return rtrim( CONTPR_OAUTH_RELAY_URL, '/' );
	}

	/**
	 * Vérifier si l'API est configurée
	 *
	 * @return bool
	 */
	public function is_configured() {
		if ( 'simple' === $this->auth_mode ) {
			// Simple mode is always configured — the proxy handles credentials.
			return true;
		}
		// Advanced mode: requires user-provided credentials.
		$client_id = get_option( 'contpr_google_client_id', '' );
		$client_secret = get_option( 'contpr_google_client_secret', '' );

		return ! empty( $client_id ) && ! empty( $client_secret );
	}

	/**
	 * Vérifier si l'utilisateur est authentifié
	 *
	 * @return bool
	 */
	public function is_authenticated() {
		return ! empty( $this->access_token );
	}

	/**
	 * Obtenir l'URL d'authentification OAuth
	 *
	 * @return string
	 */
	public function get_auth_url() {
		if ( 'simple' === $this->auth_mode ) {
			// Simple mode: redirect through relay server (which forwards to Google OAuth).
			// The relay callback URL is the fixed redirect_uri registered in Google Cloud Console.
			$wp_callback = $this->get_redirect_uri();
			$state_data = base64_encode( wp_json_encode( array(
				'nonce'    => wp_create_nonce( 'contpr_google_oauth' ),
				'redirect' => $wp_callback,
			) ) );

			$params = array(
				'client_id'     => CONTPR_GOOGLE_CLIENT_ID,
				'redirect_uri'  => $this->get_relay_url() . '/callback',
				'response_type' => 'code',
				'scope'         => 'https://www.googleapis.com/auth/webmasters.readonly',
				'access_type'   => 'offline',
				'prompt'        => 'consent',
				'state'         => $state_data,
			);

			return 'https://accounts.google.com/o/oauth2/v2/auth?' . http_build_query( $params );
		}

		// Advanced mode: direct Google OAuth with user-provided credentials.
		$client_id = get_option( 'contpr_google_client_id', '' );
		$redirect_uri = $this->get_redirect_uri();

		$params = array(
			'client_id'     => $client_id,
			'redirect_uri'  => $redirect_uri,
			'response_type' => 'code',
			'scope'         => 'https://www.googleapis.com/auth/webmasters.readonly',
			'access_type'   => 'offline',
			'prompt'        => 'consent',
			'state'         => wp_create_nonce( 'contpr_google_oauth' ),
		);

		return 'https://accounts.google.com/o/oauth2/v2/auth?' . http_build_query( $params );
	}

	/**
	 * Obtenir l'URI de redirection OAuth (normalisée)
	 *
	 * @return string
	 */
	public function get_redirect_uri() {
		// Construire l'URI de redirection en évitant les doubles slashes
		$redirect_uri = admin_url( 'admin.php?page=rc2i-content-pruning&tab=settings&google_auth=callback' );

		// Normaliser l'URI pour éviter les doubles slashes
		$redirect_uri = preg_replace( '#(?<!:)//+#', '/', $redirect_uri );

		return $redirect_uri;
	}

	/**
	 * Échanger le code d'autorisation contre un access token
	 *
	 * @param string $code The authorization code (advanced mode) or exchange_token (simple mode).
	 * @return bool|WP_Error
	 */
	public function exchange_code_for_token( $code ) {
		if ( 'simple' === $this->auth_mode ) {
			return $this->exchange_token_via_relay( $code );
		}

		// Advanced mode: exchange directly with Google.
		$client_id     = get_option( 'contpr_google_client_id', '' );
		$client_secret = get_option( 'contpr_google_client_secret', '' );
		$redirect_uri  = $this->get_redirect_uri();

		$response = wp_remote_post( 'https://oauth2.googleapis.com/token', array(
			'body' => array(
				'code'          => $code,
				'client_id'     => $client_id,
				'client_secret' => $client_secret,
				'redirect_uri'  => $redirect_uri,
				'grant_type'    => 'authorization_code',
			),
		) );

		if ( is_wp_error( $response ) ) {
			return $response;
		}

		$body = json_decode( wp_remote_retrieve_body( $response ), true );

		return $this->handle_token_response( $body );
	}

	/**
	 * Exchange the temporary exchange_token via the relay server to get actual tokens.
	 *
	 * @param string $exchange_token The one-time exchange token from the relay.
	 * @return bool|WP_Error
	 */
	private function exchange_token_via_relay( $exchange_token ) {
		$response = wp_remote_post( $this->get_relay_url() . '/api/token', array(
			'body'    => array(
				'exchange_token' => $exchange_token,
			),
			'timeout' => 30,
		) );

		if ( is_wp_error( $response ) ) {
			return $response;
		}

		$body = json_decode( wp_remote_retrieve_body( $response ), true );

		if ( ! is_array( $body ) || isset( $body['error'] ) ) {
			$error_msg = __( 'Unable to obtain access token.', 'rc2i-content-pruning' );
			if ( isset( $body['error'] ) ) {
				$error_msg .= ' ' . sanitize_text_field( $body['error'] );
			}
			return new WP_Error( 'token_error', $error_msg );
		}

		return $this->handle_token_response( $body );
	}

	/**
	 * Process a token response (from Google or from the relay) and store tokens.
	 *
	 * @param array $body The decoded JSON response.
	 * @return bool|WP_Error
	 */
	private function handle_token_response( $body ) {
		if ( isset( $body['access_token'] ) ) {
			update_option( 'contpr_google_access_token', $body['access_token'] );

			if ( isset( $body['refresh_token'] ) ) {
				update_option( 'contpr_google_refresh_token', $body['refresh_token'] );
			}

			$this->access_token = $body['access_token'];
			return true;
		}

		$error_msg = __( 'Unable to obtain access token.', 'rc2i-content-pruning' );
		if ( isset( $body['error'] ) ) {
			$error_msg .= ' Google: ' . sanitize_text_field( $body['error'] );
			if ( isset( $body['error_description'] ) ) {
				$error_msg .= ' - ' . sanitize_text_field( $body['error_description'] );
			}
		}
		return new WP_Error( 'token_error', $error_msg );
	}

	/**
	 * Rafraîchir le token d'accès
	 *
	 * @return bool|WP_Error
	 */
	public function refresh_access_token() {
		$refresh_token = get_option( 'contpr_google_refresh_token', '' );

		if ( empty( $refresh_token ) ) {
			return new WP_Error( 'no_refresh_token', __( 'No refresh token available', 'rc2i-content-pruning' ) );
		}

		if ( 'simple' === $this->auth_mode ) {
			return $this->refresh_token_via_relay( $refresh_token );
		}

		// Advanced mode: refresh directly with Google.
		$client_id     = get_option( 'contpr_google_client_id', '' );
		$client_secret = get_option( 'contpr_google_client_secret', '' );

		$response = wp_remote_post( 'https://oauth2.googleapis.com/token', array(
			'body' => array(
				'client_id'     => $client_id,
				'client_secret' => $client_secret,
				'refresh_token' => $refresh_token,
				'grant_type'    => 'refresh_token',
			),
		) );

		if ( is_wp_error( $response ) ) {
			return $response;
		}

		$body = json_decode( wp_remote_retrieve_body( $response ), true );

		if ( isset( $body['access_token'] ) ) {
			update_option( 'contpr_google_access_token', $body['access_token'] );
			$this->access_token = $body['access_token'];
			return true;
		}

		$error_msg = __( 'Unable to refresh token.', 'rc2i-content-pruning' );
		if ( isset( $body['error'] ) ) {
			$error_msg .= ' Google: ' . sanitize_text_field( $body['error'] );
			if ( isset( $body['error_description'] ) ) {
				$error_msg .= ' - ' . sanitize_text_field( $body['error_description'] );
			}
		}
		return new WP_Error( 'refresh_error', $error_msg );
	}

	/**
	 * Refresh the access token via the relay server.
	 *
	 * @param string $refresh_token The refresh token.
	 * @return bool|WP_Error
	 */
	private function refresh_token_via_relay( $refresh_token ) {
		$response = wp_remote_post( $this->get_relay_url() . '/api/refresh', array(
			'body'    => array(
				'refresh_token' => $refresh_token,
			),
			'timeout' => 30,
		) );

		if ( is_wp_error( $response ) ) {
			return $response;
		}

		$body = json_decode( wp_remote_retrieve_body( $response ), true );

		if ( ! is_array( $body ) || isset( $body['error'] ) ) {
			$error_msg = __( 'Unable to refresh token.', 'rc2i-content-pruning' );
			if ( isset( $body['error'] ) ) {
				$error_msg .= ' ' . sanitize_text_field( $body['error'] );
			}
			return new WP_Error( 'refresh_error', $error_msg );
		}

		if ( isset( $body['access_token'] ) ) {
			update_option( 'contpr_google_access_token', $body['access_token'] );
			$this->access_token = $body['access_token'];
			return true;
		}

		return new WP_Error( 'refresh_error', __( 'Unable to refresh token.', 'rc2i-content-pruning' ) );
	}

	/**
	 * Récupérer les données Search Console pour une URL
	 *
	 * @param string $url L'URL relative de la page
	 * @param int $days Nombre de jours à récupérer (par défaut 28)
	 * @return array|WP_Error
	 */
	public function get_search_console_data( $url, $days = 28 ) {
		if ( ! $this->is_authenticated() ) {
			return new WP_Error( 'not_authenticated', __( 'Not authenticated', 'rc2i-content-pruning' ) );
		}

		// Utiliser l'URL configurée dans les paramètres, ou fallback sur get_site_url()
		$site_url = get_option( 'contpr_google_search_console_url', '' );
		if ( empty( $site_url ) ) {
			$site_url = get_site_url();
		}

		$end_date = gmdate( 'Y-m-d' );
		$start_date = gmdate( 'Y-m-d', strtotime( "-{$days} days" ) );

		// Préparer la requête
		$api_url = self::SEARCH_CONSOLE_WEBMASTERS_URL . '/' . urlencode( $site_url ) . '/searchAnalytics/query';

		$request_body = array(
			'startDate' => $start_date,
			'endDate' => $end_date,
			'dimensions' => array( 'page' ),
			'dimensionFilterGroups' => array(
				array(
					'filters' => array(
						array(
							'dimension' => 'page',
							'expression' => rtrim( $site_url, '/' ) . '/' . ltrim( $url, '/' ),
							'operator' => 'equals'
						)
					)
				)
			)
		);

		$response = wp_remote_post( $api_url, array(
			'headers' => array(
				'Authorization' => 'Bearer ' . $this->access_token,
				'Content-Type' => 'application/json'
			),
			'body' => wp_json_encode( $request_body ),
			'timeout' => 30
		) );

		if ( is_wp_error( $response ) ) {
			return $response;
		}

		$status_code = wp_remote_retrieve_response_code( $response );
		$body = wp_remote_retrieve_body( $response );

		// Si le token a expiré, essayer de le rafraîchir
		if ( $status_code === 401 ) {
			$refresh_result = $this->refresh_access_token();
			if ( ! is_wp_error( $refresh_result ) ) {
				// Réessayer la requête avec le nouveau token
				return $this->get_search_console_data( $url, $days );
			}
			return new WP_Error( 'auth_expired', __( 'Authentication token expired', 'rc2i-content-pruning' ) );
		}

		$body_decoded = json_decode( $body, true );

		if ( isset( $body_decoded['rows'] ) && is_array( $body_decoded['rows'] ) ) {
			$total_impressions = 0;
			$total_clicks = 0;

			foreach ( $body_decoded['rows'] as $row ) {
				$total_impressions += isset( $row['impressions'] ) ? intval( $row['impressions'] ) : 0;
				$total_clicks += isset( $row['clicks'] ) ? intval( $row['clicks'] ) : 0;
			}

			return array(
				'impressions' => $total_impressions,
				'clicks' => $total_clicks
			);
		}

		return array(
			'impressions' => 0,
			'clicks' => 0
		);
	}

	/**
	 * Récupérer TOUTES les URLs avec du trafic depuis Search Console
	 *
	 * @param int $days Nombre de jours à récupérer (par défaut 28)
	 * @param int $row_limit Nombre maximum d'URLs à récupérer (par défaut 1000)
	 * @return array|WP_Error Array of URLs with their data or WP_Error
	 */
	public function get_all_urls_from_search_console( $days = 28, $row_limit = 1000 ) {
		if ( ! $this->is_authenticated() ) {
			return new WP_Error( 'not_authenticated', __( 'Not authenticated', 'rc2i-content-pruning' ) );
		}

		// Utiliser l'URL configurée dans les paramètres, ou fallback sur get_site_url()
		$site_url = get_option( 'contpr_google_search_console_url', '' );
		if ( empty( $site_url ) ) {
			$site_url = get_site_url();
		}

		$end_date = gmdate( 'Y-m-d' );
		$start_date = gmdate( 'Y-m-d', strtotime( "-{$days} days" ) );

		// Préparer la requête pour récupérer TOUTES les pages
		$api_url = self::SEARCH_CONSOLE_WEBMASTERS_URL . '/' . urlencode( $site_url ) . '/searchAnalytics/query';

		$request_body = array(
			'startDate' => $start_date,
			'endDate' => $end_date,
			'dimensions' => array( 'page' ),
			'rowLimit' => $row_limit
		);

		$response = wp_remote_post( $api_url, array(
			'headers' => array(
				'Authorization' => 'Bearer ' . $this->access_token,
				'Content-Type' => 'application/json'
			),
			'body' => wp_json_encode( $request_body ),
			'timeout' => 30
		) );

		if ( is_wp_error( $response ) ) {
			return $response;
		}

		$status_code = wp_remote_retrieve_response_code( $response );
		$body_raw = wp_remote_retrieve_body( $response );

		// Si le token a expiré, essayer de le rafraîchir
		if ( $status_code === 401 ) {
			$refresh_result = $this->refresh_access_token();
			if ( ! is_wp_error( $refresh_result ) ) {
				// Réessayer la requête avec le nouveau token
				return $this->get_all_urls_from_search_console( $days, $row_limit );
			}
			return new WP_Error( 'auth_expired', __( 'Authentication token expired', 'rc2i-content-pruning' ) );
		}

		$body = json_decode( $body_raw, true );

		$urls_data = array();

		if ( isset( $body['rows'] ) && is_array( $body['rows'] ) ) {
			foreach ( $body['rows'] as $row ) {
				if ( isset( $row['keys'][0] ) ) {
					$full_url = $row['keys'][0];

					// Extraire le path de l'URL complète
					$parsed_url = wp_parse_url( $full_url );
					$url_path = isset( $parsed_url['path'] ) ? $parsed_url['path'] : '/';

					$urls_data[] = array(
						'url' => $url_path,
						'full_url' => $full_url,
						'impressions' => isset( $row['impressions'] ) ? intval( $row['impressions'] ) : 0,
						'clicks' => isset( $row['clicks'] ) ? intval( $row['clicks'] ) : 0,
						'ctr' => isset( $row['ctr'] ) ? floatval( $row['ctr'] ) : 0,
						'position' => isset( $row['position'] ) ? floatval( $row['position'] ) : 0
					);
				}
			}
		}

		return $urls_data;
	}

	/**
	 * Récupérer les mots-clés (requêtes) pour une URL spécifique depuis Search Console
	 *
	 * @param string $page_url L'URL complète de la page
	 * @param int $days Nombre de jours à récupérer (par défaut 28)
	 * @param int $row_limit Nombre maximum de mots-clés (par défaut 50)
	 * @return array|WP_Error
	 */
	public function get_keywords_for_url( $page_url, $days = 28, $row_limit = 50 ) {
		if ( ! $this->is_authenticated() ) {
			return new WP_Error( 'not_authenticated', __( 'Not authenticated', 'rc2i-content-pruning' ) );
		}

		$site_url = get_option( 'contpr_google_search_console_url', '' );
		if ( empty( $site_url ) ) {
			$site_url = get_site_url();
		}

		$end_date = gmdate( 'Y-m-d' );
		$start_date = gmdate( 'Y-m-d', strtotime( "-{$days} days" ) );

		$api_url = self::SEARCH_CONSOLE_WEBMASTERS_URL . '/' . urlencode( $site_url ) . '/searchAnalytics/query';

		$request_body = array(
			'startDate'  => $start_date,
			'endDate'    => $end_date,
			'dimensions' => array( 'query' ),
			'dimensionFilterGroups' => array(
				array(
					'filters' => array(
						array(
							'dimension'  => 'page',
							'expression' => $page_url,
							'operator'   => 'equals'
						)
					)
				)
			),
			'rowLimit' => $row_limit
		);

		$response = wp_remote_post( $api_url, array(
			'headers' => array(
				'Authorization' => 'Bearer ' . $this->access_token,
				'Content-Type'  => 'application/json'
			),
			'body'    => wp_json_encode( $request_body ),
			'timeout' => 30
		) );

		if ( is_wp_error( $response ) ) {
			return $response;
		}

		$status_code = wp_remote_retrieve_response_code( $response );

		if ( $status_code === 401 ) {
			$refresh_result = $this->refresh_access_token();
			if ( ! is_wp_error( $refresh_result ) ) {
				return $this->get_keywords_for_url( $page_url, $days, $row_limit );
			}
			return new WP_Error( 'auth_expired', __( 'Authentication token expired', 'rc2i-content-pruning' ) );
		}

		$body = json_decode( wp_remote_retrieve_body( $response ), true );

		$keywords = array();

		if ( isset( $body['rows'] ) && is_array( $body['rows'] ) ) {
			foreach ( $body['rows'] as $row ) {
				$keywords[] = array(
					'query'       => isset( $row['keys'][0] ) ? $row['keys'][0] : '',
					'clicks'      => isset( $row['clicks'] ) ? intval( $row['clicks'] ) : 0,
					'impressions' => isset( $row['impressions'] ) ? intval( $row['impressions'] ) : 0,
					'ctr'         => isset( $row['ctr'] ) ? round( floatval( $row['ctr'] ) * 100, 2 ) : 0,
					'position'    => isset( $row['position'] ) ? round( floatval( $row['position'] ), 1 ) : 0,
				);
			}
		}

		return $keywords;
	}

	/**
	 * Déconnecter (supprimer les tokens)
	 */
	public function disconnect() {
		delete_option( 'contpr_google_access_token' );
		delete_option( 'contpr_google_refresh_token' );
		$this->access_token = '';
	}
}
