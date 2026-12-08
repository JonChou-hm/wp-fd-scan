<?php
/**
 * Stewie connection handshake.
 *
 * @package Stewie_AI_Chatbot
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Handles connecting and disconnecting the site.
 */
class Stewie_Connect {

	/**
	 * Registers WordPress hooks.
	 *
	 * @return void
	 */
	public static function init() {
		add_action( 'admin_post_stewie_connect_start', array( __CLASS__, 'start' ) );
		add_action( 'admin_post_stewie_connect_callback', array( __CLASS__, 'callback' ) );
		add_action( 'admin_post_stewie_disconnect', array( __CLASS__, 'disconnect' ) );
		add_action( 'admin_notices', array( __CLASS__, 'render_notice' ) );
		add_filter( 'allowed_redirect_hosts', array( __CLASS__, 'allow_stewie_redirect_host' ) );
	}

	/**
	 * Adds the configured Stewie host to WordPress's safe redirect list.
	 *
	 * @param string[] $hosts Allowed redirect hosts.
	 * @return string[]
	 */
	public static function allow_stewie_redirect_host( $hosts ) {
		$host = wp_parse_url( stewie_get_origin(), PHP_URL_HOST );

		if ( is_string( $host ) && '' !== $host && ! in_array( $host, $hosts, true ) ) {
			$hosts[] = $host;
		}

		return $hosts;
	}

	/**
	 * Starts the browser redirect to Stewie.
	 *
	 * @return void
	 */
	public static function start() {
		if ( ! current_user_can( 'manage_options' ) ) {
			self::redirect_with_notice( 'permission_denied' );
		}

		if ( ! self::has_valid_nonce( 'stewie_connect_start' ) ) {
			self::redirect_with_notice( 'invalid_request' );
		}

		check_admin_referer( 'stewie_connect_start' );

		$site_origin = stewie_get_site_origin();
		if ( 0 !== strpos( $site_origin, 'https://' ) ) {
			self::redirect_with_notice( 'requires_https' );
		}

		$callback_url    = admin_url( 'admin-post.php?action=stewie_connect_callback' );
		$callback_origin = stewie_normalize_url_origin( $callback_url );

		if ( '' === $callback_origin || $site_origin !== $callback_origin ) {
			self::redirect_with_notice( 'origin_mismatch' );
		}

		$state = wp_generate_password( 32, false );
		if ( 1 !== preg_match( '/^[A-Za-z0-9_-]{16,128}$/', $state ) ) {
			self::redirect_with_notice( 'connection_unavailable' );
		}

		set_transient(
			self::state_transient_name(),
			$state,
			10 * MINUTE_IN_SECONDS
		);

		$connect_url = add_query_arg(
			array(
				'cms'    => 'wordpress',
				'site'   => $site_origin,
				'state'  => $state,
				'return' => $callback_url,
			),
			stewie_get_origin() . '/connect/cms'
		);

		if ( ! wp_safe_redirect( $connect_url ) ) {
			delete_transient( self::state_transient_name() );
			self::redirect_with_notice( 'connection_unavailable' );
		}

		exit;
	}

	/**
	 * Completes the callback and immediately exchanges the short-lived code.
	 *
	 * @return void
	 */
	public static function callback() {
		if ( ! current_user_can( 'manage_options' ) ) {
			self::redirect_with_notice( 'permission_denied' );
		}

		$transient_name = self::state_transient_name();
		$stored_state   = get_transient( $transient_name );

		// The state is one-shot: consume it before inspecting any callback input.
		delete_transient( $transient_name );

		// A top-level callback cannot carry a WordPress nonce. The one-shot state is its CSRF token.
		// phpcs:disable WordPress.Security.NonceVerification.Recommended
		$returned_state = isset( $_GET['state'] ) && is_string( $_GET['state'] )
			? sanitize_text_field( wp_unslash( $_GET['state'] ) )
			: '';
		$code           = isset( $_GET['code'] ) && is_string( $_GET['code'] )
			? sanitize_text_field( wp_unslash( $_GET['code'] ) )
			: '';
		// phpcs:enable WordPress.Security.NonceVerification.Recommended

		if ( '' === $code ) {
			self::redirect_with_notice( 'not_completed' );
		}

		if ( ! is_string( $stored_state ) || '' === $stored_state || ! hash_equals( $stored_state, $returned_state ) ) {
			self::redirect_with_notice( 'invalid_state' );
		}

		$site_origin = stewie_get_site_origin();
		if ( 0 !== strpos( $site_origin, 'https://' ) ) {
			self::redirect_with_notice( 'requires_https' );
		}

		$body = wp_json_encode(
			array(
				'code'  => $code,
				'site'  => $site_origin,
				'state' => $stored_state,
			)
		);

		if ( ! is_string( $body ) ) {
			self::redirect_with_notice( 'connection_unavailable' );
		}

		$response = wp_remote_post(
			stewie_get_origin() . '/api/cms/exchange',
			array(
				'headers'     => array(
					'Accept'       => 'application/json',
					'Content-Type' => 'application/json',
				),
				'body'        => $body,
				'data_format' => 'body',
				'timeout'     => 10,
			)
		);

		if ( is_wp_error( $response ) ) {
			self::redirect_with_notice( 'connection_unavailable' );
		}

		$status = wp_remote_retrieve_response_code( $response );

		if ( 429 === $status ) {
			self::redirect_with_notice( 'rate_limited' );
		}

		if ( 503 === $status ) {
			self::redirect_with_notice( 'service_unavailable' );
		}

		if ( 200 !== $status ) {
			self::redirect_with_notice( 'invalid_link' );
		}

		$data       = json_decode( wp_remote_retrieve_body( $response ), true );
		$company_id = is_array( $data ) && isset( $data['companyId'] ) && is_string( $data['companyId'] )
			? trim( sanitize_text_field( $data['companyId'] ) )
			: '';

		if (
			! is_array( $data ) ||
			! isset( $data['ok'], $data['cms'] ) ||
			true !== $data['ok'] ||
			'wordpress' !== $data['cms'] ||
			'' === $company_id
		) {
			self::redirect_with_notice( 'connection_unavailable' );
		}

		update_option( STEWIE_COMPANY_ID_OPTION, $company_id, false );
		update_option( STEWIE_CONNECTED_AT_OPTION, time(), false );
		Stewie_Health::clear_cache();

		self::redirect_with_notice( 'connected' );
	}

	/**
	 * Removes the local connection options.
	 *
	 * @return void
	 */
	public static function disconnect() {
		if ( ! current_user_can( 'manage_options' ) ) {
			self::redirect_with_notice( 'permission_denied' );
		}

		if ( ! self::has_valid_nonce( 'stewie_disconnect' ) ) {
			self::redirect_with_notice( 'invalid_request' );
		}

		check_admin_referer( 'stewie_disconnect' );

		Stewie_Health::clear_cache();
		delete_option( STEWIE_COMPANY_ID_OPTION );
		delete_option( STEWIE_CONNECTED_AT_OPTION );
		delete_transient( self::state_transient_name() );

		self::redirect_with_notice( 'disconnected' );
	}

	/**
	 * Renders a fixed settings-screen notice selected by its query flag.
	 *
	 * @return void
	 */
	public static function render_notice() {
		$screen = get_current_screen();
		if ( ! $screen || 'settings_page_' . Stewie_Admin::PAGE_SLUG !== $screen->id ) {
			return;
		}

		// The value only selects fixed copy and never performs a mutation.
		// phpcs:disable WordPress.Security.NonceVerification.Recommended
		$notice = isset( $_GET['stewie_notice'] ) && is_string( $_GET['stewie_notice'] )
			? sanitize_key( wp_unslash( $_GET['stewie_notice'] ) )
			: '';
		// phpcs:enable WordPress.Security.NonceVerification.Recommended

		$notices = array(
			'connected'              => array( 'success', __( 'Stewie connected successfully.', 'stewie-ai-chatbot' ) ),
			'disconnected'           => array( 'success', __( 'Stewie was disconnected from this site.', 'stewie-ai-chatbot' ) ),
			'not_completed'          => array( 'warning', __( 'The connection was not completed. It may have been cancelled, or your Stewie plan may already use its allowed website slot.', 'stewie-ai-chatbot' ) ),
			'invalid_state'          => array( 'error', __( 'The connection could not be verified. Start again from this page.', 'stewie-ai-chatbot' ) ),
			'invalid_link'           => array( 'error', __( 'This connect link is invalid or has expired. Start the connection again from this page.', 'stewie-ai-chatbot' ) ),
			'rate_limited'           => array( 'warning', __( 'Too many connection attempts were made. Wait a minute, then try again.', 'stewie-ai-chatbot' ) ),
			'service_unavailable'    => array( 'error', __( 'The Stewie connection service is temporarily unavailable. Try again shortly.', 'stewie-ai-chatbot' ) ),
			'connection_unavailable' => array( 'error', __( 'WordPress could not complete the connection. Try again.', 'stewie-ai-chatbot' ) ),
			'requires_https'         => array( 'error', __( 'Stewie requires a public HTTPS site. HTTP-only and intranet sites cannot connect.', 'stewie-ai-chatbot' ) ),
			'origin_mismatch'        => array( 'error', __( 'The WordPress home and admin URLs must use the same HTTPS origin to connect.', 'stewie-ai-chatbot' ) ),
			'invalid_request'        => array( 'error', __( 'That request could not be verified. Refresh the page and try again.', 'stewie-ai-chatbot' ) ),
			'permission_denied'      => array( 'error', __( 'You do not have permission to manage Stewie settings.', 'stewie-ai-chatbot' ) ),
		);

		if ( ! isset( $notices[ $notice ] ) ) {
			return;
		}

		$type    = $notices[ $notice ][0];
		$message = $notices[ $notice ][1];
		?>
		<div class="notice notice-<?php echo esc_attr( $type ); ?> is-dismissible">
			<p><?php echo esc_html( $message ); ?></p>
		</div>
		<?php
	}

	/**
	 * Checks a POST action nonce without allowing check_admin_referer() to show a die screen.
	 *
	 * @param string $action Nonce action.
	 * @return bool
	 */
	private static function has_valid_nonce( $action ) {
		$nonce = isset( $_POST['_wpnonce'] ) && is_string( $_POST['_wpnonce'] )
			? sanitize_text_field( wp_unslash( $_POST['_wpnonce'] ) )
			: '';

		return false !== wp_verify_nonce( $nonce, $action );
	}

	/**
	 * Returns the current user's state transient name.
	 *
	 * @return string
	 */
	private static function state_transient_name() {
		return STEWIE_CONNECT_STATE_PREFIX . get_current_user_id();
	}

	/**
	 * Redirects to the settings page with a fixed notice flag.
	 *
	 * @param string $notice Notice key.
	 * @return void
	 */
	private static function redirect_with_notice( $notice ) {
		$url = add_query_arg(
			array(
				'page'          => Stewie_Admin::PAGE_SLUG,
				'stewie_notice' => sanitize_key( $notice ),
			),
			admin_url( 'options-general.php' )
		);

		wp_safe_redirect( $url );
		exit;
	}
}
