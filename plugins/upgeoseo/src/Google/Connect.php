<?php
/**
 * Connecting the site to UPGeoSEO, and disconnecting it.
 *
 * @package UPGeoSEO
 */

namespace UPGeoSEO\Google;

use UPGeoSEO\Admin\SettingsPage;
use UPGeoSEO\Visibility\Store;
use WP_Error;

defined( 'ABSPATH' ) || exit;

/**
 * The connect handshake (PKCE S256 plus a state bound to the WordPress user), the return from app.upgeoseo.com, and
 * disconnecting.
 *
 * The code verifier stays in a transient on this server. The browser only ever carries the challenge, the state and
 * the one-time code, so a stolen code is useless. The state is single-use and belongs to the user who started the
 * handshake: that is the return's CSRF check.
 */
final class Connect {

	/**
	 * Transient prefix of a pending handshake: upgeoseo_connect_<state>.
	 */
	const TRANSIENT = 'upgeoseo_connect_';

	/**
	 * Lifetime of a pending handshake, in seconds.
	 */
	const TTL = 600;

	/**
	 * Query argument that marks the return from app.upgeoseo.com.
	 */
	const RETURN_ARG = 'upgeoseo_connect';

	/**
	 * Query argument that carries the outcome to the settings screen.
	 */
	const OUTCOME_ARG = 'upgeoseo_connected';

	/**
	 * Registers the return handler. It runs when the settings screen loads, before anything is printed.
	 */
	public static function register(): void {
		add_action( 'load-settings_page_' . SettingsPage::SLUG, array( self::class, 'maybe_handle_return' ) );
	}

	/**
	 * Where app.upgeoseo.com sends the browser back.
	 */
	public static function return_url(): string {
		return add_query_arg( self::RETURN_ARG, 'return', self::settings_url() );
	}

	/**
	 * Starts the handshake for the current user.
	 *
	 * @return string|WP_Error The connect URL to send the browser to.
	 */
	public static function start() {
		$verifier = wp_generate_password( 64, false, false );
		$state    = wp_generate_password( 32, false, false );
		set_transient(
			self::TRANSIENT . $state,
			array(
				'verifier' => $verifier,
				'user_id'  => get_current_user_id(),
			),
			self::TTL
		);
		$result = Api::connect_start(
			array(
				'home_url'              => Connection::current_home(),
				'admin_url'             => admin_url(),
				'return_url'            => self::return_url(),
				'code_challenge'        => self::challenge( $verifier ),
				'code_challenge_method' => 'S256',
				'state'                 => $state,
				'plugin_version'        => defined( 'UPGEOSEO_VERSION' ) ? UPGEOSEO_VERSION : '',
				'wp_version'            => (string) get_bloginfo( 'version' ),
				'locale'                => get_user_locale(),
			)
		);
		if ( is_wp_error( $result ) ) {
			delete_transient( self::TRANSIENT . $state );
			return $result;
		}
		$url = isset( $result['body']['connect_url'] ) && is_string( $result['body']['connect_url'] )
			? esc_url_raw( $result['body']['connect_url'] )
			: '';
		if ( '' === $url || ! self::same_host( $url, Api::base() ) ) {
			delete_transient( self::TRANSIENT . $state );
			return new WP_Error( 'upgeoseo_bad_connect_url', __( 'UPGeoSEO returned an unexpected connect address.', 'upgeoseo' ) );
		}
		return $url;
	}

	/**
	 * The PKCE S256 challenge: base64url( sha256( verifier ) ), without padding (RFC 7636).
	 *
	 * @param string $verifier Code verifier.
	 */
	public static function challenge( string $verifier ): string {
		// phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode -- RFC 7636 (PKCE) defines the challenge as base64url; nothing is obfuscated.
		return rtrim( strtr( base64_encode( hash( 'sha256', $verifier, true ) ), '+/', '-_' ), '=' );
	}

	/**
	 * Handles the return from app.upgeoseo.com on the settings screen, then redirects to the Indexing tab.
	 */
	public static function maybe_handle_return(): void {
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- the single-use state bound to the user is the CSRF check (complete()).
		if ( ! isset( $_GET[ self::RETURN_ARG ] ) || 'return' !== $_GET[ self::RETURN_ARG ] ) {
			return;
		}
		$state = isset( $_GET['state'] ) ? (string) preg_replace( '/[^A-Za-z0-9_-]/', '', wp_unslash( $_GET['state'] ) ) : ''; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- reduced to [A-Za-z0-9_-] by the regex.
		$code  = isset( $_GET['code'] ) ? sanitize_text_field( wp_unslash( $_GET['code'] ) ) : '';
		// phpcs:enable WordPress.Security.NonceVerification.Recommended
		wp_safe_redirect( add_query_arg( self::OUTCOME_ARG, self::complete( $state, $code ), self::settings_url( 'indexing' ) ) );
		exit;
	}

	/**
	 * Completes the handshake.
	 *
	 * @param string $state State from the return URL.
	 * @param string $code  Code from the return URL.
	 * @return string The outcome: connected, forbidden, invalid_state or exchange_failed.
	 */
	public static function complete( string $state, string $code ): string {
		if ( ! current_user_can( 'manage_options' ) ) {
			return 'forbidden';
		}
		$pending = '' === $state ? false : get_transient( self::TRANSIENT . $state );
		if ( '' !== $state ) {
			delete_transient( self::TRANSIENT . $state ); // Single use, whatever happens next.
		}
		if ( ! is_array( $pending ) || empty( $pending['verifier'] ) || (int) ( $pending['user_id'] ?? 0 ) !== get_current_user_id() || '' === $code ) {
			return 'invalid_state';
		}
		$result = Api::connect_token( $code, (string) $pending['verifier'] );
		if ( is_wp_error( $result ) || empty( $result['body']['site_id'] ) || empty( $result['body']['site_token'] ) ) {
			return 'exchange_failed';
		}
		$body = $result['body'];
		Connection::save(
			(string) $body['site_id'],
			(string) $body['site_token'],
			isset( $body['property'] ) ? sanitize_text_field( (string) $body['property'] ) : '',
			isset( $body['plan'] ) ? sanitize_key( (string) $body['plan'] ) : ''
		);
		Inventory::start_full_push();
		Sync::schedule();
		return 'connected';
	}

	/**
	 * Disconnects: revokes the token on the backend when the connection is usable (best effort), then forgets
	 * everything the connection brought. A stale connection is only forgotten: its token belongs to another URL.
	 *
	 * @return array{revoked: bool, message: string}
	 */
	public static function disconnect(): array {
		$revoked = false;
		$message = '';
		if ( Connection::is_usable() ) {
			$result  = Api::revoke();
			$revoked = ! is_wp_error( $result );
			$message = is_wp_error( $result ) ? $result->get_error_message() : '';
		}
		self::forget();
		return array(
			'revoked' => $revoked,
			'message' => $message,
		);
	}

	/**
	 * Removes every local trace of the connection: the connection, cached statuses and AI visibility results, queues,
	 * sync state and Google cron events. IndexNow's settings, key and log stay.
	 */
	public static function forget(): void {
		Connection::clear();
		Store::clear();
		delete_post_meta_by_key( Sync::META );
		delete_post_meta_by_key( Sync::ISSUES_META );
		foreach ( array( Inventory::QUEUE_OPTION, Inventory::FULL_PUSH_OPTION, Sync::STATE_OPTION, Sync::SITE_OPTION ) as $option ) {
			delete_option( $option );
		}
		foreach ( array( Inventory::PUSH_EVENT, Inventory::FULL_PUSH_EVENT, Sync::EVENT ) as $hook ) {
			wp_unschedule_hook( $hook );
		}
	}

	/**
	 * The settings screen, on a tab.
	 *
	 * @param string $tab Tab name, or '' for the default.
	 */
	public static function settings_url( string $tab = '' ): string {
		$url = admin_url( 'options-general.php?page=' . SettingsPage::SLUG );
		return '' === $tab ? $url : add_query_arg( 'tab', $tab, $url );
	}

	/**
	 * Whether two URLs share a host.
	 *
	 * @param string $url  URL.
	 * @param string $base Other URL.
	 */
	private static function same_host( string $url, string $base ): bool {
		$host = wp_parse_url( $url, PHP_URL_HOST );
		return is_string( $host ) && '' !== $host && strtolower( $host ) === strtolower( (string) wp_parse_url( $base, PHP_URL_HOST ) );
	}
}
