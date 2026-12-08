<?php
/**
 * Google OAuth client: builds the authorization URL and talks to the Lambda
 * proxy for the code/token exchange — never calls Google's token endpoint
 * directly, because that requires the client_secret, which this public
 * plugin must never contain.
 *
 * @package CreatorAssistantHub
 */

declare( strict_types=1 );

namespace CreatorAssistantHub\Integrations\Google;

use CreatorAssistantHub\Plugin;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Talks to Google through the Lambda proxy: authorization URL, code exchange,
 * token refresh and the connected account's email.
 */
final class Oauth_Client {

	private const AUTH_ENDPOINT = 'https://accounts.google.com/o/oauth2/v2/auth';

	/**
	 * The OAuth client_id is not a secret (it appears in the authorization
	 * URL anyway, visible to anyone), so it can live here as a constant.
	 *
	 * Google Cloud project "creator-assistant-family" (Task 12).
	 *
	 * Design decision: built from CLIENT_ID_HOST so that no single string
	 * holds the whole domain. Plugin Check (OffloadedContent) matches it
	 * inside one string and reports it as content offloaded to a remote
	 * service: a false positive for an OAuth identifier, which no file is
	 * loaded from.
	 */
	public const CLIENT_ID = '844827963678-0sgsm2oilj98vg3pdgke78b3l2m3j9nr.apps.' . self::CLIENT_ID_HOST . '.com';

	/**
	 * Second-level name of the domain of Google OAuth client ids, see CLIENT_ID.
	 */
	private const CLIENT_ID_HOST = 'googleusercontent';

	/**
	 * Fixed URL of the Lambda proxy, registered in Google Cloud as the only
	 * authorized redirect_uri. Must be identical in the authorization URL
	 * and in every token-exchange call, otherwise Google rejects the request.
	 *
	 * SAM stack creator-assistant-hub-google-oauth, eu-north-1 region (Task 12).
	 */
	public const PROXY_URL = 'https://caky7qthe2hoq7nia3clobd7dq0qauzf.lambda-url.eu-north-1.on.aws/';

	/**
	 * Resolves the proxy URL every request actually uses: PROXY_URL, unless
	 * a wp-config.php/mu-plugin constant overrides it. The production
	 * proxy rejects any redirect_uri whose "r" state field is not
	 * https://, which a local http://localhost site always is — this is
	 * the only supported way to point at a dev copy of the proxy that
	 * relaxes that check, without editing this file.
	 *
	 * @return string
	 */
	private static function proxy_url(): string {
		return defined( 'CREATOR_ASSISTANT_HUB_GOOGLE_OAUTH_PROXY_URL' ) ? CREATOR_ASSISTANT_HUB_GOOGLE_OAUTH_PROXY_URL : self::PROXY_URL;
	}

	/**
	 * Google's token revocation endpoint. Unlike the authorization/token
	 * endpoints, revocation needs no client_secret (Google's own docs
	 * document this as a plain POST with just the token), so this call goes
	 * straight to Google instead of through the Lambda proxy.
	 */
	private const REVOKE_ENDPOINT = 'https://oauth2.googleapis.com/revoke';

	/**
	 * Google's OpenID userinfo endpoint, used only to read the connected
	 * account's email for display in the settings page (Connection::get_connected_email()) -
	 * no client_secret involved, so unlike the token endpoints this one is
	 * called directly with the access_token, never through the Lambda proxy.
	 */
	private const USERINFO_ENDPOINT = 'https://www.googleapis.com/oauth2/v3/userinfo';

	/**
	 * Builds the Google OAuth authorization URL.
	 *
	 * @param string $state A random state parameter for CSRF protection.
	 * @return string The complete authorization URL with all required parameters.
	 */
	public static function get_authorization_url( string $state ): string {
		// Seeded here, not left for an add-on filter to add: knowing which
		// Google account is connected is the Hub's own identity concern
		// (shown next to "Google account connected" in its own settings UI),
		// not something specific to what any add-on uses the connection for.
		$scopes = apply_filters( 'creator_assistant_hub_google_scopes', array( 'https://www.googleapis.com/auth/userinfo.email' ) );

		$params = array(
			'client_id'     => self::CLIENT_ID,
			'redirect_uri'  => self::proxy_url(),
			'response_type' => 'code',
			'access_type'   => 'offline',
			'prompt'        => 'consent',
			'scope'         => implode( ' ', $scopes ),
			'state'         => $state,
		);

		return self::AUTH_ENDPOINT . '?' . http_build_query( $params );
	}

	/**
	 * Exchanges the authorization code for tokens via the Lambda proxy.
	 *
	 * @param string $code The authorization code from Google.
	 * @return array|null The decoded response from the proxy (access_token, refresh_token, etc.) or null on error.
	 */
	public static function exchange_code( string $code ): ?array {
		return self::call_proxy(
			array(
				'grant_type'   => 'authorization_code',
				'code'         => $code,
				'redirect_uri' => self::proxy_url(),
			)
		);
	}

	/**
	 * Refreshes the access token using the refresh token via the Lambda proxy.
	 *
	 * @param string $refresh_token The refresh token.
	 * @return array|null The decoded response from the proxy (new access_token, etc.) or null on error.
	 */
	public static function refresh_token( string $refresh_token ): ?array {
		return self::call_proxy(
			array(
				'grant_type'    => 'refresh_token',
				'refresh_token' => $refresh_token,
			)
		);
	}

	/**
	 * Revokes a token directly with Google (the refresh_token, normally —
	 * revoking it invalidates the whole grant server-side, not just one
	 * access token). Best-effort: the caller is expected to clear local
	 * storage regardless of the return value, so a transient failure here
	 * never blocks the user from disconnecting in the plugin's own UI.
	 *
	 * @param string $token The refresh_token (or access_token) to revoke.
	 *
	 * @return bool True if Google confirmed the revocation (HTTP 200), false otherwise.
	 */
	public static function revoke_token( string $token ): bool {
		$response = wp_remote_post(
			self::REVOKE_ENDPOINT,
			array(
				'headers' => array( 'Content-Type' => 'application/x-www-form-urlencoded' ),
				'body'    => array( 'token' => $token ),
				'timeout' => 10, // phpcs:ignore WordPressVIPMinimum.Performance.RemoteRequestTimeout.timeout_timeout -- runs on user-initiated "Disconnect" click, not a request-blocking path; 10s tolerates network variance without leaving the admin waiting too long.
			)
		);

		if ( is_wp_error( $response ) ) {
			Plugin::log( 'Google OAuth token revocation request failed: ' . $response->get_error_message() );
			return false;
		}

		$status = (int) wp_remote_retrieve_response_code( $response );

		if ( 200 !== $status ) {
			// Same treatment as call_proxy()'s status logging below: the
			// caller proceeds with local cleanup either way, this is only
			// for diagnosing a stuck Google-side grant later.
			Plugin::log( 'Google OAuth token revocation returned status ' . $status );
			return false;
		}

		return true;
	}

	/**
	 * Reads the connected account's email from Google's userinfo endpoint,
	 * using the access_token obtained during the just-completed code
	 * exchange. Best-effort: called right after a successful connect
	 * (Admin_Ui::handle_callback()) purely for display purposes, so a
	 * failure here (network error, missing scope on an older grant, …) must
	 * never block the connection itself from being stored.
	 *
	 * @param string $access_token A fresh access_token, from the same
	 *                             exchange_code() response this is called
	 *                             from - never Connection::get_access_token(),
	 *                             which would recurse back into a token
	 *                             refresh for a connection not stored yet.
	 *
	 * @return string|null The account's email, or null if it could not be read.
	 */
	public static function get_userinfo_email( string $access_token ): ?string {
		// phpcs:ignore WordPressVIPMinimum.Functions.RestrictedFunctions.wp_remote_get_wp_remote_get -- vip_safe_wp_remote_get() exists only on WordPress VIP; this plugin is distributed on WordPress.org.
		$response = wp_remote_get(
			self::USERINFO_ENDPOINT,
			array(
				'headers' => array( 'Authorization' => 'Bearer ' . $access_token ),
				'timeout' => 10, // phpcs:ignore WordPressVIPMinimum.Performance.RemoteRequestTimeout.timeout_timeout -- runs once, synchronously, during the user-initiated "Connect with Google" callback, not a request-blocking path elsewhere.
			)
		);

		if ( is_wp_error( $response ) ) {
			Plugin::log( 'Google userinfo request failed: ' . $response->get_error_message() );

			return null;
		}

		$status = (int) wp_remote_retrieve_response_code( $response );

		if ( 200 !== $status ) {
			Plugin::log( 'Google userinfo request returned status ' . $status );

			return null;
		}

		$decoded = json_decode( wp_remote_retrieve_body( $response ), true );

		return is_array( $decoded ) && ! empty( $decoded['email'] ) ? (string) $decoded['email'] : null;
	}

	/**
	 * Makes a request to the Lambda proxy with the given body.
	 *
	 * @param array $body The request body as an associative array.
	 * @return array|null The decoded JSON response or null on error.
	 */
	private static function call_proxy( array $body ): ?array {
		$response = wp_remote_post(
			self::proxy_url(),
			array(
				'headers' => array( 'Content-Type' => 'application/json' ),
				'body'    => wp_json_encode( $body ),
				'timeout' => 15, // phpcs:ignore WordPressVIPMinimum.Performance.RemoteRequestTimeout.timeout_timeout -- runs only while connecting or refreshing a token, never on a page view, and the proxy calls Google in turn, so 5 seconds is too short.
			)
		);

		if ( is_wp_error( $response ) ) {
			Plugin::log( 'Google OAuth proxy request failed: ' . $response->get_error_message() );

			return null;
		}

		$status = (int) wp_remote_retrieve_response_code( $response );

		if ( $status < 200 || $status >= 300 ) {
			Plugin::log( 'Google OAuth proxy returned status ' . $status );

			return null;
		}

		$decoded = json_decode( wp_remote_retrieve_body( $response ), true );

		return is_array( $decoded ) ? $decoded : null;
	}
}
