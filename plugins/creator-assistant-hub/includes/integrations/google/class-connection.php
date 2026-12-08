<?php
/**
 * Public API that add-ons will use in-process: Connection::get_access_token().
 * Owns the single option holding the (encrypted) refresh_token and the
 * short-lived access_token cache, so no other add-on needs to know how the
 * storage or the refresh works.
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
 * The site's Google connection: stored (encrypted) refresh token, cached
 * access token, and the connected account's email.
 */
final class Connection {

	public const OPTION_NAME = 'creator_assistant_hub_google_connection';

	private const ACCESS_TOKEN_TRANSIENT = 'creator_assistant_hub_google_access_token';

	/**
	 * Whether a Google account is connected.
	 *
	 * @return bool
	 */
	public static function is_connected(): bool {
		$stored = get_option( self::OPTION_NAME, array() );

		return ! empty( $stored['refresh_token'] ?? null );
	}

	/**
	 * Stores the refresh token, encrypted, replacing any previous connection.
	 *
	 * @param string      $refresh_token The refresh_token from a just-completed code exchange.
	 * @param string|null $email         The connected account's email, from
	 *                                   Oauth_Client::get_userinfo_email() -
	 *                                   display-only (see get_connected_email()),
	 *                                   null when it could not be read (e.g.
	 *                                   an older grant made before this
	 *                                   plugin requested the email scope).
	 *
	 * @return void
	 */
	public static function store_refresh_token( string $refresh_token, ?string $email = null ): void {
		$key = Token_Cipher::derive_key();

		update_option(
			self::OPTION_NAME,
			array(
				'refresh_token' => Token_Cipher::encrypt( $refresh_token, $key ),
				'email'         => $email,
				'connected_at'  => time(),
			)
		);

		// Lets add-ons that cache data behind the connection (e.g. property
		// lists fetched with the previous account's token) drop that cache
		// instead of serving it stale until its own TTL expires.
		do_action( 'creator_assistant_hub_google_connected' );
	}

	/**
	 * The connected account's email, for display next to "Google account
	 * connected" in the settings page - not used for anything else (never
	 * compared, never sent anywhere), so a stale or missing value has no
	 * functional consequence beyond that label.
	 *
	 * @return string|null
	 */
	public static function get_connected_email(): ?string {
		$stored = get_option( self::OPTION_NAME, array() );
		$email  = $stored['email'] ?? null;

		return is_string( $email ) && '' !== $email ? $email : null;
	}

	/**
	 * Disconnects the Google account: revokes the refresh_token with Google
	 * (so the grant is actually gone on Google's side, not just locally),
	 * then clears local storage regardless of whether the revocation call
	 * succeeded — a network hiccup talking to Google must never leave the
	 * user unable to disconnect in this plugin's own UI.
	 *
	 * @return void
	 */
	public static function disconnect(): void {
		$stored = get_option( self::OPTION_NAME, array() );

		if ( ! empty( $stored['refresh_token'] ?? null ) ) {
			$refresh_token = Token_Cipher::decrypt( $stored['refresh_token'], Token_Cipher::derive_key() );

			if ( null === $refresh_token ) {
				// Oauth_Client::revoke_token() logs its own failure reason
				// (network error / non-200 status); this is a separate
				// failure mode - the stored value couldn't even be
				// decrypted (e.g. salts rotated since it was saved) - so it
				// needs its own log line or it vanishes without a trace.
				Plugin::log( '[creator-assistant-hub] Connection::disconnect: stored refresh_token could not be decrypted, skipping Google-side revocation' );
			} else {
				Oauth_Client::revoke_token( $refresh_token );
			}
		}

		delete_option( self::OPTION_NAME );
		delete_transient( self::ACCESS_TOKEN_TRANSIENT );

		// Same rationale as the "connected" action: an add-on's cache of
		// data read through the connection is now for an account that is no
		// longer connected, so it must not outlive the connection itself.
		do_action( 'creator_assistant_hub_google_disconnected' );
	}

	/**
	 * Returns a live access_token, refreshing it via Google if the cached one
	 * is missing or expired. The transient cache holds the access_token
	 * encrypted, not in clear text: unlike the refresh_token (stored inside
	 * OPTION_NAME, an array — hidden as "SERIALIZED DATA" on WordPress core's
	 * own wp-admin/options.php), a transient is a single plain-string option
	 * row, so it would otherwise be readable there. Encrypting it too closes
	 * that gap: an access_token is a bearer token, directly usable against
	 * Google's APIs by itself, unlike the refresh_token which additionally
	 * needs the site's own AUTH_KEY-derived cipher key to decrypt — the
	 * access_token was the weaker of the two secrets before this.
	 *
	 * @return string|null
	 */
	public static function get_access_token(): ?string {
		$key    = Token_Cipher::derive_key();
		$cached = get_transient( self::ACCESS_TOKEN_TRANSIENT );

		if ( is_string( $cached ) && '' !== $cached ) {
			$decrypted = Token_Cipher::decrypt( $cached, $key );

			if ( null !== $decrypted ) {
				return $decrypted;
			}

			// Undecryptable (e.g. salts rotated since it was cached): fall
			// through to a fresh refresh instead of returning garbage.
		}

		$stored = get_option( self::OPTION_NAME, array() );

		if ( empty( $stored['refresh_token'] ?? null ) ) {
			return null;
		}

		$refresh_token = Token_Cipher::decrypt( $stored['refresh_token'], $key );

		if ( null === $refresh_token ) {
			return null;
		}

		$result = Oauth_Client::refresh_token( $refresh_token );

		if ( null === $result || empty( $result['access_token'] ) ) {
			return null;
		}

		$ttl = max( 60, (int) ( $result['expires_in'] ?? 3600 ) - 60 );

		set_transient( self::ACCESS_TOKEN_TRANSIENT, Token_Cipher::encrypt( $result['access_token'], $key ), $ttl );

		return $result['access_token'];
	}
}
