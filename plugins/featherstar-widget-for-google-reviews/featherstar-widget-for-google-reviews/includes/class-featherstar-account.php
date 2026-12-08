<?php
/**
 * The site's connection to a Featherstar account, through Featherstar's own OAuth server (the one Zapier and AI
 * assistants sign in with). The site registers itself there as an app, the owner signs in at Featherstar in a window of
 * its own and allows it, and the plugin keeps a token that can only list the account's widgets and change how they
 * look (scope featherstar:widgets). With it, Featherstar → Reviews widget offers the account's widgets to choose from,
 * and their main settings, saved at Featherstar. No password is ever entered here.
 */

defined( 'ABSPATH' ) || exit;

final class Featherstar_Account {

	/** The connection: tokens, and the account's email and plan for the settings page. Not autoloaded. */
	const OPTION = 'featherstar_account';

	/** This site's registration at Featherstar's OAuth server: its client ID and the address it was registered with. */
	const CLIENT = 'featherstar_oauth_client';

	/** The one permission the plugin asks for: see the account's widgets and change how they look. */
	const SCOPE = 'featherstar:widgets';

	/** Prefix of the record of one sign-in in progress: its state, PKCE verifier and user. */
	const PENDING = 'featherstar_oauth_';

	/** Featherstar's API as this server reaches it: FEATHERSTAR_APP, or FEATHERSTAR_API where a test setup differs. */
	private static function api() {
		return untrailingslashit( defined( 'FEATHERSTAR_API' ) ? FEATHERSTAR_API : FEATHERSTAR_APP );
	}

	/** Where Featherstar sends the owner back after Allow. Registered with the client, so it must stay the same. */
	public static function redirect_uri() {
		return admin_url( 'admin.php?page=featherstar&featherstar_oauth=1' );
	}

	/**
	 * Whether this site can connect: Featherstar sends a sign-in back only to an https address, or to http on this
	 * computer for a local test site, as OAuth 2.1 asks.
	 */
	public static function can_connect() {
		$u      = wp_parse_url( self::redirect_uri() );
		$scheme = isset( $u['scheme'] ) ? strtolower( $u['scheme'] ) : '';
		$host   = isset( $u['host'] ) ? strtolower( trim( $u['host'], '[]' ) ) : '';
		if ( 'https' === $scheme ) {
			return '' !== $host;
		}
		return 'http' === $scheme && ( 'localhost' === $host || '::1' === $host || 0 === strpos( $host, '127.' ) );
	}

	/** The connection, or null when this site is not connected. */
	public static function get() {
		$a = get_option( self::OPTION );
		return is_array( $a ) && ! empty( $a['refresh_token'] ) ? $a : null;
	}

	/**
	 * The account the connection ended for, when Featherstar no longer accepted it (disconnected there, or unused for 90
	 * days): its email, or '' when there was none. Null when nothing ended.
	 */
	public static function lost() {
		$a = get_option( self::OPTION );
		return is_array( $a ) && ! empty( $a['lost'] ) ? ( isset( $a['email'] ) ? (string) $a['email'] : '' ) : null;
	}

	/**
	 * Step 1, in the window the Connect button opens: register this site at Featherstar if needed, remember a one-time
	 * state with its PKCE verifier for this user, and give Featherstar's sign-in address.
	 *
	 * @return string|WP_Error
	 */
	public static function authorize_url() {
		$client = self::client();
		if ( is_wp_error( $client ) ) {
			return $client;
		}
		$verifier = wp_generate_password( 64, false );
		$state    = wp_generate_password( 32, false );
		set_transient( self::PENDING . $state, array( 'verifier' => $verifier, 'user' => get_current_user_id() ), HOUR_IN_SECONDS );
		$args = array(
			'response_type'         => 'code',
			'client_id'             => $client,
			'redirect_uri'          => self::redirect_uri(),
			'scope'                 => self::SCOPE,
			'state'                 => $state,
			'code_challenge'        => self::b64url( hash( 'sha256', $verifier, true ) ),
			'code_challenge_method' => 'S256',
			// Where a new account came from, as with the plugin's other links to Featherstar.
			'ref'                   => 'wp-plugin',
		);
		return untrailingslashit( FEATHERSTAR_APP ) . '/authorize?' . http_build_query( $args, '', '&', PHP_QUERY_RFC3986 );
	}

	/**
	 * Step 2, in the same window when Featherstar sends the owner back: check the state, exchange the code for tokens,
	 * and keep them.
	 *
	 * @param string $code  The authorization code.
	 * @param string $state The state sent in step 1.
	 * @return true|WP_Error
	 */
	public static function finish( $code, $state ) {
		delete_transient( 'featherstar_block_widgets' );
		$pending = self::take_state( $state );
		if ( ! $pending ) {
			return new WP_Error( 'featherstar_state', __( 'This sign-in had expired or was started in another browser, so nothing was connected. Click Connect again.', 'featherstar-widget-for-google-reviews' ) );
		}
		$client = get_option( self::CLIENT );
		$tokens = self::post(
			'/oauth/token',
			array(
				'grant_type'    => 'authorization_code',
				'code'          => $code,
				'redirect_uri'  => self::redirect_uri(),
				'client_id'     => is_array( $client ) && isset( $client['id'] ) ? $client['id'] : '',
				'code_verifier' => $pending['verifier'],
			)
		);
		if ( is_wp_error( $tokens ) ) {
			return $tokens;
		}
		return self::keep_tokens(
			$tokens,
			array(
				'connected_at' => time(),
				'connected_by' => get_current_user_id(),
			)
		);
	}

	/**
	 * The state's record, used up: only the user who started this sign-in, only once.
	 *
	 * @param string $state The state Featherstar sent back.
	 * @return array|null The PKCE verifier and the user, or null.
	 */
	public static function take_state( $state ) {
		if ( ! is_string( $state ) || ! preg_match( '/^[A-Za-z0-9]{32}$/', $state ) ) {
			return null;
		}
		$pending = get_transient( self::PENDING . $state );
		delete_transient( self::PENDING . $state );
		return is_array( $pending ) && isset( $pending['verifier'], $pending['user'] ) && (int) $pending['user'] === get_current_user_id() ? $pending : null;
	}

	/**
	 * The account's widgets that this site can show, with their settings. Also keeps the account's email and plan.
	 *
	 * @return array|WP_Error Each with id, title, source, status, config, updated and problem.
	 */
	public static function widgets() {
		$d = self::request( 'GET', '/api/v1/site/widgets' );
		if ( is_wp_error( $d ) ) {
			return $d;
		}
		$a = self::get();
		if ( $a && isset( $d['account'] ) && is_array( $d['account'] ) ) {
			$email = isset( $d['account']['email'] ) ? (string) $d['account']['email'] : '';
			$plan  = isset( $d['account']['plan'] ) ? (string) $d['account']['plan'] : '';
			if ( ( isset( $a['email'] ) ? $a['email'] : null ) !== $email || ( isset( $a['plan'] ) ? $a['plan'] : null ) !== $plan ) {
				$a['email'] = $email;
				$a['plan']  = $plan;
				update_option( self::OPTION, $a, false );
			}
		}
		return isset( $d['widgets'] ) && is_array( $d['widgets'] ) ? array_values( array_filter( $d['widgets'], 'is_array' ) ) : array();
	}

	/**
	 * Changes how a widget looks, at Featherstar: it publishes the widget again right away.
	 *
	 * @param string $id     The widget ID.
	 * @param array  $config Only the settings to change.
	 * @return array|WP_Error Featherstar's answer: published, error and the widget.
	 */
	public static function update_widget( $id, $config ) {
		return self::request( 'PATCH', '/api/v1/site/widgets/' . rawurlencode( $id ), array( 'config' => $config ) );
	}

	/** Ends the connection: Featherstar forgets the token (as far as it can be reached), then this site does. */
	public static function disconnect() {
		delete_transient( 'featherstar_block_widgets' );
		$a      = self::get();
		$client = get_option( self::CLIENT );
		if ( $a && is_array( $client ) && ! empty( $client['id'] ) ) {
			// Token revocation (RFC 7009) at the token endpoint: the refresh token's whole grant goes.
			self::post(
				'/oauth/token',
				array(
					'token'           => $a['refresh_token'],
					'token_type_hint' => 'refresh_token',
					'client_id'       => $client['id'],
				)
			);
		}
		delete_option( self::OPTION );
	}

	/**
	 * This site's client ID at Featherstar: registered once (dynamic client registration, RFC 7591), and again when the
	 * admin address changes, for example after a move to https.
	 *
	 * @return string|WP_Error
	 */
	private static function client() {
		$saved = get_option( self::CLIENT );
		if ( is_array( $saved ) && ! empty( $saved['id'] ) && isset( $saved['redirect_uri'] ) && self::redirect_uri() === $saved['redirect_uri'] ) {
			return (string) $saved['id'];
		}
		$host = (string) wp_parse_url( home_url(), PHP_URL_HOST );
		$r    = self::post(
			'/oauth/register',
			array(
				'client_name'                => 'WordPress: ' . $host,
				'client_uri'                 => home_url( '/' ),
				'redirect_uris'              => array( self::redirect_uri() ),
				'grant_types'                => array( 'authorization_code', 'refresh_token' ),
				'response_types'             => array( 'code' ),
				'token_endpoint_auth_method' => 'none',
				'scope'                      => self::SCOPE,
			),
			true
		);
		if ( is_wp_error( $r ) ) {
			return $r;
		}
		if ( empty( $r['client_id'] ) ) {
			return new WP_Error( 'featherstar_register', __( 'Featherstar did not register this site. Try again in a few minutes.', 'featherstar-widget-for-google-reviews' ) );
		}
		update_option( self::CLIENT, array( 'id' => (string) $r['client_id'], 'redirect_uri' => self::redirect_uri() ), false );
		return (string) $r['client_id'];
	}

	/**
	 * Keeps new tokens. The access token lasts an hour; the refresh token keeps the connection for 90 days after its
	 * last use, and comes back new with each refresh.
	 *
	 * @param array $t     The token endpoint's answer.
	 * @param array $extra More to keep with them.
	 * @return true|WP_Error
	 */
	private static function keep_tokens( $t, $extra = array() ) {
		if ( empty( $t['access_token'] ) || empty( $t['refresh_token'] ) ) {
			return new WP_Error( 'featherstar_tokens', __( 'Featherstar sent no access back. Click Connect again.', 'featherstar-widget-for-google-reviews' ) );
		}
		$a = self::get();
		$a = array_merge(
			$a ? $a : array(),
			$extra,
			array(
				'access_token'  => (string) $t['access_token'],
				'refresh_token' => (string) $t['refresh_token'],
				// A minute early, so a token is never used in its last seconds.
				'expires'       => time() + max( 120, isset( $t['expires_in'] ) ? (int) $t['expires_in'] : 3600 ) - 60,
			)
		);
		unset( $a['lost'] );
		update_option( self::OPTION, $a, false );
		return true;
	}

	/**
	 * An access token that works: the stored one, or a new one from the refresh token. When Featherstar no longer accepts
	 * the refresh token, the connection is over here too, and the page says so (lost()).
	 *
	 * @param bool $renew Get a new one even if the stored one has not expired.
	 * @return string|WP_Error
	 */
	private static function access_token( $renew = false ) {
		$a = self::get();
		if ( ! $a ) {
			return new WP_Error( 'featherstar_not_connected', __( 'This site is not connected to a Featherstar account.', 'featherstar-widget-for-google-reviews' ) );
		}
		if ( ! $renew && ! empty( $a['access_token'] ) && isset( $a['expires'] ) && (int) $a['expires'] > time() ) {
			return (string) $a['access_token'];
		}
		$client = get_option( self::CLIENT );
		$t      = self::post(
			'/oauth/token',
			array(
				'grant_type'    => 'refresh_token',
				'refresh_token' => $a['refresh_token'],
				'client_id'     => is_array( $client ) && isset( $client['id'] ) ? $client['id'] : '',
			)
		);
		if ( is_wp_error( $t ) ) {
			if ( in_array( $t->get_error_code(), array( 'featherstar_oauth_invalid_grant', 'featherstar_oauth_invalid_client' ), true ) ) {
				update_option( self::OPTION, array( 'lost' => 1, 'email' => isset( $a['email'] ) ? $a['email'] : '' ), false );
				return new WP_Error( 'featherstar_not_connected', __( 'The connection to Featherstar has ended. Connect again.', 'featherstar-widget-for-google-reviews' ) );
			}
			return $t;
		}
		$kept = self::keep_tokens( $t );
		return is_wp_error( $kept ) ? $kept : (string) $t['access_token'];
	}

	/**
	 * Calls Featherstar's API for site plugins with the access token. An access token refused before its time is
	 * renewed once.
	 *
	 * @return array|WP_Error The answer.
	 */
	private static function request( $method, $path, $body = null ) {
		for ( $try = 0; $try < 2; $try++ ) {
			$token = self::access_token( $try > 0 );
			if ( is_wp_error( $token ) ) {
				return $token;
			}
			$args = array(
				'method'  => $method,
				// Reading the widgets holds up Featherstar → Reviews widget while it loads: less waiting when Featherstar
				// cannot be reached.
				'timeout' => 'GET' === $method ? 8 : 15,
				'headers' => array(
					'Authorization' => 'Bearer ' . $token,
					'Accept'        => 'application/json',
				),
			);
			if ( null !== $body ) {
				$args['headers']['Content-Type'] = 'application/json';
				$args['body']                    = wp_json_encode( $body );
			}
			$r = wp_remote_request( self::api() . $path, $args );
			if ( is_wp_error( $r ) ) {
				return self::network_error( $r );
			}
			$code = (int) wp_remote_retrieve_response_code( $r );
			if ( 401 === $code && 0 === $try ) {
				continue;
			}
			$data = json_decode( wp_remote_retrieve_body( $r ), true );
			if ( $code >= 200 && $code < 300 && is_array( $data ) ) {
				return $data;
			}
			return new WP_Error(
				'featherstar_api_' . $code,
				is_array( $data ) && ! empty( $data['error'] ) && is_string( $data['error'] )
					? $data['error']
					/* translators: %d: HTTP status code */
					: sprintf( __( 'Featherstar answered with HTTP %d. Try again in a few minutes.', 'featherstar-widget-for-google-reviews' ), $code )
			);
		}
		return new WP_Error( 'featherstar_not_connected', __( 'Featherstar did not accept this site’s access. Connect again.', 'featherstar-widget-for-google-reviews' ) );
	}

	/**
	 * A POST to Featherstar's OAuth server: a form, or JSON for the registration. OAuth errors come back as
	 * featherstar_oauth_<error> with Featherstar's description.
	 *
	 * @return array|WP_Error
	 */
	private static function post( $path, $fields, $json = false ) {
		$r = wp_remote_post(
			self::api() . $path,
			array(
				'timeout' => 15,
				'headers' => $json ? array( 'Content-Type' => 'application/json', 'Accept' => 'application/json' ) : array( 'Accept' => 'application/json' ),
				'body'    => $json ? wp_json_encode( $fields ) : $fields,
			)
		);
		if ( is_wp_error( $r ) ) {
			return self::network_error( $r );
		}
		$code = (int) wp_remote_retrieve_response_code( $r );
		$data = json_decode( wp_remote_retrieve_body( $r ), true );
		if ( $code >= 200 && $code < 300 ) {
			return is_array( $data ) ? $data : array();
		}
		$error = is_array( $data ) && isset( $data['error'] ) && is_string( $data['error'] ) ? $data['error'] : 'http_' . $code;
		$text  = is_array( $data ) && ! empty( $data['error_description'] ) && is_string( $data['error_description'] )
			? $data['error_description']
			/* translators: %d: HTTP status code */
			: sprintf( __( 'Featherstar answered with HTTP %d. Try again in a few minutes.', 'featherstar-widget-for-google-reviews' ), $code );
		return new WP_Error( 'featherstar_oauth_' . sanitize_key( $error ), $text );
	}

	private static function network_error( WP_Error $e ) {
		if ( 'http_request_not_executed' === $e->get_error_code() ) {
			return new WP_Error(
				'featherstar_blocked',
				/* translators: %s: Featherstar's host name */
				sprintf( __( 'This site blocks requests to other servers (WP_HTTP_BLOCK_EXTERNAL). Add %s to WP_ACCESSIBLE_HOSTS in wp-config.php.', 'featherstar-widget-for-google-reviews' ), (string) wp_parse_url( self::api(), PHP_URL_HOST ) )
			);
		}
		/* translators: %s: the error from WordPress */
		return new WP_Error( 'featherstar_network', sprintf( __( 'Could not reach Featherstar: %s', 'featherstar-widget-for-google-reviews' ), $e->get_error_message() ) );
	}

	/** Base64url without padding (RFC 7636 code challenge). */
	private static function b64url( $bytes ) {
		// phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode -- PKCE needs the base64url form of a SHA-256 hash.
		return rtrim( strtr( base64_encode( $bytes ), '+/', '-_' ), '=' );
	}
}
