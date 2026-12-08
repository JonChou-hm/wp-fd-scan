<?php
/**
 * "Google Connection" settings UI and the three admin-post handlers
 * (connect/callback/disconnect). Isolated in this namespace together with
 * the rest of the Google integration to stay extractable in the future.
 *
 * @package CreatorAssistantHub
 */

declare( strict_types=1 );

namespace CreatorAssistantHub\Integrations\Google;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The "Google" tab of Hub's settings and the admin-post handlers behind its
 * connect and disconnect buttons.
 */
final class Admin_Ui {

	private const SETTINGS_PAGE                = 'creator-assistant-hub';
	private const SETTINGS_SECTION             = 'creator_assistant_hub_google_section';
	private const OAUTH_STATE_TRANSIENT_PREFIX = 'creator_assistant_hub_google_oauth_';
	private const OAUTH_STATE_TTL              = 600;

	/**
	 * Registers the settings section, the tab and the three admin-post handlers.
	 *
	 * @return void
	 */
	public static function init(): void {
		add_action( 'creator_assistant_hub_after_register_settings', array( self::class, 'register_settings_section' ) );
		add_filter( 'creator_assistant_hub_settings_tabs', array( self::class, 'add_tab' ) );
		add_action( 'admin_post_creator_assistant_hub_google_connect', array( self::class, 'handle_connect' ) );
		add_action( 'admin_post_creator_assistant_hub_google_callback', array( self::class, 'handle_callback' ) );
		add_action( 'admin_post_creator_assistant_hub_google_disconnect', array( self::class, 'handle_disconnect' ) );
	}

	/**
	 * Registers the "Google Connection" settings section.
	 *
	 * @return void
	 */
	public static function register_settings_section(): void {
		add_settings_section(
			self::SETTINGS_SECTION,
			__( 'Google Connection', 'creator-assistant-hub' ),
			array( self::class, 'render_section' ),
			self::SETTINGS_PAGE
		);
	}

	/**
	 * Adds the "Google" tab, which has no saveable field and so hides the
	 * Save button.
	 *
	 * @param array $tabs Tabs collected so far, keyed by slug.
	 *
	 * @return array The same tabs plus "google".
	 */
	public static function add_tab( array $tabs ): array {
		$tabs['google'] = array(
			'label'       => __( 'Google', 'creator-assistant-hub' ),
			'sections'    => array( self::SETTINGS_SECTION ),
			'hide_submit' => true,
		);

		return $tabs;
	}

	/**
	 * Renders the "Google Connection" settings section: a generic
	 * description, the list of add-on services that use the connection (if
	 * any registered via filter), and the connect/disconnect control.
	 */
	public static function render_section(): void {
		self::render_connection_notice();

		echo '<p>' . esc_html__( 'Connecting your Google account lets Creator Assistant plugins read data from your connected Google services. Nothing is shared beyond the Creator Assistant plugins active on this site.', 'creator-assistant-hub' ) . '</p>';

		// Add-ons that use the Google connection describe here, in plain
		// language, what they use it for and why it is worth enabling —
		// otherwise the site owner only sees a generic connect button with
		// no concrete reason to click it.
		$connected_services = apply_filters( 'creator_assistant_hub_google_connected_services', array() );

		if ( ! empty( $connected_services ) ) {
			echo '<p>' . esc_html__( 'These are the services that require the connection:', 'creator-assistant-hub' ) . '</p>';
			echo '<ul style="margin:0 0 0 1.2em; list-style:disc;">';
			foreach ( $connected_services as $service ) {
				echo '<li>' . esc_html( $service ) . '</li>';
			}
			echo '</ul>';
		}

		if ( Connection::is_connected() ) {
			$url   = wp_nonce_url( admin_url( 'admin-post.php?action=creator_assistant_hub_google_disconnect' ), 'creator_assistant_hub_google_disconnect' );
			$email = Connection::get_connected_email();

			// Null (an older grant made before this plugin requested the
			// email scope, or the userinfo call simply failed at connect
			// time) falls back to the generic sentence rather than showing
			// a broken/empty placeholder - re-connecting is the only way to
			// pick up the email at that point, since it's read once, at
			// connect time, never re-fetched afterwards.
			$text = null !== $email
				// translators: %s is the connected Google account's email address.
				? sprintf( __( 'Google account connected (%s).', 'creator-assistant-hub' ), $email )
				: __( 'Google account connected.', 'creator-assistant-hub' );

			echo '<p style="margin-top:1em; font-weight:bold;">' . esc_html( $text ) . '</p>';
			echo '<a class="button" href="' . esc_url( $url ) . '">' . esc_html__( 'Disconnect', 'creator-assistant-hub' ) . '</a>';

			return;
		}

		$url = wp_nonce_url( admin_url( 'admin-post.php?action=creator_assistant_hub_google_connect' ), 'creator_assistant_hub_google_connect' );
		echo '<a class="button button-primary" href="' . esc_url( $url ) . '">' . esc_html__( 'Connect with Google', 'creator-assistant-hub' ) . '</a>';
	}

	/**
	 * Shows a notice for the `creator_assistant_hub_google` query arg handle_callback() redirects
	 * with. Without this, a failed connection (Google denied consent, the
	 * Lambda proxy is down, the response had no refresh_token, …) bounced the
	 * admin back to this same "Connect with Google" button with no
	 * indication anything went wrong — the only trace was a log line, and
	 * only with WP_DEBUG on.
	 *
	 * @return void
	 */
	private static function render_connection_notice(): void {
		// Read-only: only selects which notice to show after handle_callback()'s own nonce-verified redirect, no state change here.
		// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized, WordPress.Security.NonceVerification.Recommended
		$status = isset( $_GET['creator_assistant_hub_google'] ) ? sanitize_key( wp_unslash( $_GET['creator_assistant_hub_google'] ) ) : '';

		if ( 'error' === $status ) {
			echo '<div class="notice notice-error"><p>' . esc_html__( 'Something went wrong while connecting your Google account. Please try again; if it keeps failing, enable WP_DEBUG to see the reason in the error log.', 'creator-assistant-hub' ) . '</p></div>';
		}
	}

	/**
	 * Admin-post handler for "Connect with Google": remembers a one-time state
	 * and sends the browser to Google's consent page.
	 *
	 * @return void
	 */
	public static function handle_connect(): void {
		self::guard_request( 'creator_assistant_hub_google_connect' );

		$nonce        = wp_generate_password( 32, false );
		$callback_url = admin_url( 'admin-post.php?action=creator_assistant_hub_google_callback' );

		set_transient( self::OAUTH_STATE_TRANSIENT_PREFIX . $nonce, $callback_url, self::OAUTH_STATE_TTL );

		$state = base64_encode(
			wp_json_encode(
				array(
					'n' => $nonce,
					'r' => $callback_url,
				)
			)
		);

		self::redirect( Oauth_Client::get_authorization_url( $state ), true );
	}

	/**
	 * Admin-post handler for the return from Google (through the Lambda proxy):
	 * exchanges the code for tokens, stores the refresh token, and sends the
	 * browser back to the settings page.
	 *
	 * @return void
	 */
	public static function handle_callback(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Not authorized.', 'creator-assistant-hub' ) );
		}

		// This request comes back from Google, so it cannot carry a WordPress
		// nonce: the one-time "state" transient checked below plays that role.
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$state = isset( $_GET['state'] ) ? sanitize_text_field( wp_unslash( $_GET['state'] ) ) : '';

		$decoded_state = json_decode( base64_decode( $state ), true );
		$nonce         = is_array( $decoded_state ) ? ( $decoded_state['n'] ?? '' ) : '';

		$transient_key = self::OAUTH_STATE_TRANSIENT_PREFIX . $nonce;
		$callback_url  = ( '' !== $nonce ) ? get_transient( $transient_key ) : false;

		if ( false === $callback_url ) {
			wp_die( esc_html__( 'Invalid or expired Google connection request.', 'creator-assistant-hub' ) );
		}

		// $callback_url (the value stored in the transient by handle_connect(),
		// never the "r" field declared by the caller in state) only proves
		// this request corresponds to a flow genuinely started by this site,
		// not as the redirect destination: otherwise anyone able to observe a
		// still-valid "n" nonce (e.g. via Referer leakage across the
		// Google->Lambda->browser hop) could forge their own "r" and get a
		// redirect to an arbitrary URL (open redirect). The "r" field still
		// lives in the state format, because the Lambda proxy (a future
		// component, another plugin) needs it to know where to bounce the
		// browser back to: only this method stops trusting it.
		//
		// The browser's final destination is always the settings page, never
		// $callback_url itself: redirecting back to
		// admin-post.php?action=creator_assistant_hub_google_callback would trigger this same
		// handler a second time, without a valid "state" this time — a real
		// bug found during end-to-end verification (Task 13).
		delete_transient( $transient_key ); // One-time use, even if the exchange fails.

		$settings_url = admin_url( 'admin.php?page=' . self::SETTINGS_PAGE . '&tab=google' );

		// Same reason as "state" above: authenticated by that transient.
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$code = isset( $_GET['code'] ) ? sanitize_text_field( wp_unslash( $_GET['code'] ) ) : '';

		if ( '' === $code ) {
			self::redirect( $settings_url . '&creator_assistant_hub_google=error' );

			return;
		}

		$tokens = Oauth_Client::exchange_code( $code );

		if ( null === $tokens || empty( $tokens['refresh_token'] ) ) {
			self::redirect( $settings_url . '&creator_assistant_hub_google=error' );

			return;
		}

		// Best-effort, display-only (see Connection::get_connected_email()):
		// a failure here must never block storing the connection itself,
		// which is why it isn't folded into the empty()-check above.
		$email = ! empty( $tokens['access_token'] )
			? Oauth_Client::get_userinfo_email( $tokens['access_token'] )
			: null;

		Connection::store_refresh_token( $tokens['refresh_token'], $email );

		self::redirect( $settings_url . '&creator_assistant_hub_google=connected' );
	}

	/**
	 * Admin-post handler for "Disconnect": forgets the stored tokens and goes
	 * back to the settings page.
	 *
	 * @return void
	 */
	public static function handle_disconnect(): void {
		self::guard_request( 'creator_assistant_hub_google_disconnect' );

		Connection::disconnect();

		self::redirect( admin_url( 'admin.php?page=' . self::SETTINGS_PAGE . '&tab=google' ) );
	}

	/**
	 * Stops the request unless the user may manage options and the link
	 * carries the nonce of the given action.
	 *
	 * @param string $nonce_action Nonce action of the button that was clicked.
	 *
	 * @return void
	 */
	private static function guard_request( string $nonce_action ): void {
		$nonce = isset( $_GET['_wpnonce'] ) ? sanitize_text_field( wp_unslash( $_GET['_wpnonce'] ) ) : '';

		if ( ! current_user_can( 'manage_options' ) || ! wp_verify_nonce( $nonce, $nonce_action ) ) {
			wp_die( esc_html__( 'Unauthorized request.', 'creator-assistant-hub' ) );
		}
	}

	/**
	 * Sends the browser to a URL and returns, without exit.
	 *
	 * The admin-post.php request produces no further output once the action
	 * returns, and returning instead of exit() keeps the handlers testable in
	 * PHPUnit without terminating the test runner process.
	 *
	 * @param string $url      Destination.
	 * @param bool   $external True for a URL outside this site (Google's consent
	 *                         page), which wp_safe_redirect() would refuse and
	 *                         send to the dashboard instead.
	 *
	 * @return void
	 */
	private static function redirect( string $url, bool $external = false ): void {
		if ( $external ) {
			// phpcs:ignore WordPress.Security.SafeRedirect.wp_redirect_wp_redirect, WordPressVIPMinimum.Security.ExitAfterRedirect.NoExit -- fixed Google consent URL built by Oauth_Client; see the method docblock for the missing exit.
			wp_redirect( $url );

			return;
		}

		// phpcs:ignore WordPressVIPMinimum.Security.ExitAfterRedirect.NoExit -- see the method docblock.
		wp_safe_redirect( $url );
	}
}
