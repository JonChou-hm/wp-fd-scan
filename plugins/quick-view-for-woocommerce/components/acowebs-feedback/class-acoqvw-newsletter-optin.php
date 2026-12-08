<?php
/**
 * Newsletter opt-in notice.
 *
 * @package ACOQVW
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Dismissible Acowebs newsletter notice on the dashboard and this plugin's settings page.
 */
class ACOQVW_Newsletter_Optin {

	const ACTION_SUBSCRIBE = 'acoqvw_newsletter_optin';
	const ACTION_DISMISS   = 'acoqvw_newsletter_dismiss';
	const HANDLE           = 'acoqvw-newsletter-optin';

	/** User meta shared by all Acowebs plugins. */
	const META_KEY = 'acowebs_optin_done';

	/** Admin screens where the notice may appear. */
	const SCREENS = array( 'dashboard', 'woocommerce_page_acoqvw-admin-ui' );

	/**
	 * Hooks.
	 */
	public function __construct() {
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue' ) );
		add_action( 'admin_notices', array( $this, 'render' ) );
		add_action( 'wp_ajax_' . self::ACTION_SUBSCRIBE, array( $this, 'ajax_subscribe' ) );
		add_action( 'wp_ajax_' . self::ACTION_DISMISS, array( $this, 'ajax_dismiss' ) );

		// Show the notice again after the plugin is reactivated.
		register_deactivation_hook( ACOQVW_FILE, array( __CLASS__, 'reset_flag' ) );
	}

	/**
	 * Deactivation: clear the opt-in flag for every user so the notice returns on reactivation.
	 */
	public static function reset_flag() {
		delete_metadata( 'user', 0, self::META_KEY, '', true );
	}

	/**
	 * Notice element id.
	 *
	 * @return string
	 */
	private function notice_id() {
		return 'acofb-' . ACOQVW_Feedback::PREFIX . '-newsletter';
	}

	/**
	 * Whether the notice should show on the current screen.
	 *
	 * @return bool
	 */
	private function should_show() {
		if ( ! current_user_can( 'manage_options' ) || get_user_meta( get_current_user_id(), self::META_KEY, true ) ) {
			return false;
		}

		$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;

		return $screen && in_array( $screen->id, self::SCREENS, true );
	}

	/**
	 * Enqueue CSS and JS when the notice shows.
	 */
	public function enqueue() {
		if ( ! $this->should_show() ) {
			return;
		}

		ACOQVW_Feedback::register_ui_style();
		wp_enqueue_style( ACOQVW_Feedback::UI_HANDLE );

		wp_enqueue_script(
			self::HANDLE,
			ACOQVW_Feedback::url() . 'assets/js/acoqvw-newsletter-optin.js',
			array(),
			ACOQVW_VERSION,
			true
		);

		wp_localize_script(
			self::HANDLE,
			'acoqvwNewsletterOptin',
			array(
				'ajaxUrl'        => admin_url( 'admin-ajax.php' ),
				'subscribeNonce' => wp_create_nonce( self::ACTION_SUBSCRIBE ),
				'dismissNonce'   => wp_create_nonce( self::ACTION_DISMISS ),
				'noticeId'       => $this->notice_id(),
				'i18n'           => array(
					'subscribing' => __( 'Subscribing…', 'quick-view-for-woocommerce' ),
					'error'       => __( "We couldn't subscribe you right now. Please try again.", 'quick-view-for-woocommerce' ),
				),
			)
		);
	}

	/**
	 * Print the notice.
	 */
	public function render() {
		// Only one Acowebs opt-in notice per page, even with several Acowebs plugins active.
		if ( ! empty( $GLOBALS['acowebs_optin_notice_printed'] ) || ! $this->should_show() ) {
			return;
		}
		$GLOBALS['acowebs_optin_notice_printed'] = true;

		ACOQVW_Feedback::view(
			'newsletter-notice',
			array(
				'prefix'      => ACOQVW_Feedback::PREFIX,
				'notice_id'   => $this->notice_id(),
				'plugin_name' => ACOQVW_Feedback::display_name(),
				'user_email'  => wp_get_current_user()->user_email,
			)
		);
	}

	/**
	 * AJAX: subscribe to the Acowebs newsletter.
	 */
	public function ajax_subscribe() {
		check_ajax_referer( self::ACTION_SUBSCRIBE, 'nonce' );

		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( array( 'message' => __( 'You are not allowed to do this.', 'quick-view-for-woocommerce' ) ), 403 );
		}

		// phpcs:disable WordPress.Security.NonceVerification.Missing -- verified above.
		$honeypot = sanitize_text_field( wp_unslash( $_POST['website'] ?? '' ) );
		$email    = sanitize_email( wp_unslash( $_POST['email'] ?? '' ) );
		$name     = ACOQVW_Feedback::clip( sanitize_text_field( wp_unslash( $_POST['name'] ?? '' ) ), 255 );
		// phpcs:enable

		if ( '' !== $honeypot ) {
			wp_send_json_success();
		}

		if ( ! $email || ! is_email( $email ) ) {
			wp_send_json_error( array( 'message' => __( 'Please enter a valid email address.', 'quick-view-for-woocommerce' ) ) );
		}

		$plugin = ACOQVW_Feedback::plugin_fields();
		$body   = array_filter(
			array(
				'email'     => ACOQVW_Feedback::clip( $email, 320 ),
				'name'      => $name,
				'list'      => 'quick view for woocommerce',
				'source'    => 'plugin-admin-notice',
				'consent'   => true,
				'plugin'    => $plugin['plugin'],
				'edition'   => $plugin['edition'],
				'site_url'  => home_url(),
				'site_name' => wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES ),
			),
			static function ( $value ) {
				return null !== $value && '' !== $value;
			}
		);

		$client   = new Acowebs_Feedback_Client();
		$response = wp_remote_post(
			$client->api_url() . '/v1/subscribe',
			array(
				'timeout' => 5,
				'headers' => array( 'Content-Type' => 'application/json' ),
				'body'    => wp_json_encode( $body ),
			)
		);

		if ( is_wp_error( $response ) ) {
			wp_send_json_error( array( 'message' => __( "We couldn't reach Acowebs. Please try again.", 'quick-view-for-woocommerce' ) ) );
		}

		$code = (int) wp_remote_retrieve_response_code( $response );
		$json = json_decode( wp_remote_retrieve_body( $response ), true );

		if ( $code >= 200 && $code < 300 && ! empty( $json['ok'] ) ) {
			update_user_meta( get_current_user_id(), self::META_KEY, 1 );
			wp_send_json_success();
		}

		if ( 422 === $code ) {
			$message = __( 'Please check your email address and try again.', 'quick-view-for-woocommerce' );
		} elseif ( 429 === $code ) {
			$message = __( 'Too many attempts. Please wait a minute and try again.', 'quick-view-for-woocommerce' );
		} else {
			$message = __( "We couldn't subscribe you right now. Please try again.", 'quick-view-for-woocommerce' );
		}

		wp_send_json_error( array( 'message' => $message ) );
	}

	/**
	 * AJAX: "Not now" or X. Hide the notice for good.
	 */
	public function ajax_dismiss() {
		check_ajax_referer( self::ACTION_DISMISS, 'nonce' );

		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( null, 403 );
		}

		update_user_meta( get_current_user_id(), self::META_KEY, 1 );
		wp_send_json_success();
	}
}
