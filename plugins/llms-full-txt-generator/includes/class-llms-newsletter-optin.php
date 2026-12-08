<?php
/**
 * Newsletter opt-in notice.
 *
 * @package LLMS_Full_TXT_Generator
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Dismissible Acowebs newsletter notice on the dashboard and this plugin's settings page.
 */
class LLMS_Newsletter_Optin {

	const ACTION_SUBSCRIBE = 'llms_newsletter_optin';
	const ACTION_DISMISS   = 'llms_newsletter_dismiss';
	const HANDLE           = 'llms-newsletter-optin';

	/** Acowebs Feedback API list this plugin's subscribers join. */
	const LIST_NAME = 'llms';

	/** User meta set once the notice is submitted or dismissed. Cleared on deactivation. */
	const META_KEY = 'llms_newsletter_optin_done';

	/** Admin screens where the notice may appear. */
	const SCREENS = array( 'dashboard', 'settings_page_llms-full-txt-generator' );

	/**
	 * Hooks.
	 */
	public function __construct() {
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue' ) );
		add_action( 'admin_notices', array( $this, 'render' ) );
		add_action( 'wp_ajax_' . self::ACTION_SUBSCRIBE, array( $this, 'ajax_subscribe' ) );
		add_action( 'wp_ajax_' . self::ACTION_DISMISS, array( $this, 'ajax_dismiss' ) );
	}

	/**
	 * Notice element id.
	 *
	 * @return string
	 */
	private function notice_id() {
		return 'acofb-' . LLMS_Feedback::PREFIX . '-newsletter';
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

		LLMS_Feedback::register_ui_style();
		wp_enqueue_style( LLMS_Feedback::UI_HANDLE );

		wp_enqueue_script(
			self::HANDLE,
			LLMS_PLUGIN_URL . 'assets/js/llms-newsletter-optin.js',
			array(),
			LLMS_PLUGIN_VERSION,
			true
		);

		wp_localize_script(
			self::HANDLE,
			'llmsNewsletterOptin',
			array(
				'ajaxUrl'        => admin_url( 'admin-ajax.php' ),
				'subscribeNonce' => wp_create_nonce( self::ACTION_SUBSCRIBE ),
				'dismissNonce'   => wp_create_nonce( self::ACTION_DISMISS ),
				'noticeId'       => $this->notice_id(),
				'i18n'           => array(
					'subscribing' => __( 'Subscribing…', 'llms-full-txt-generator' ),
					'error'       => __( "We couldn't subscribe you right now. Please try again.", 'llms-full-txt-generator' ),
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

		LLMS_Feedback::view(
			'newsletter-notice',
			array(
				'prefix'      => LLMS_Feedback::PREFIX,
				'notice_id'   => $this->notice_id(),
				'plugin_name' => LLMS_Feedback::display_name(),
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
			wp_send_json_error( array( 'message' => __( 'You are not allowed to do this.', 'llms-full-txt-generator' ) ), 403 );
		}

		// phpcs:disable WordPress.Security.NonceVerification.Missing -- verified above.
		$honeypot = sanitize_text_field( wp_unslash( $_POST['website'] ?? '' ) );
		$email    = sanitize_email( wp_unslash( $_POST['email'] ?? '' ) );
		$name     = LLMS_Feedback::clip( sanitize_text_field( wp_unslash( $_POST['name'] ?? '' ) ), 255 );
		// phpcs:enable

		if ( '' !== $honeypot ) {
			wp_send_json_success();
		}

		if ( ! $email || ! is_email( $email ) ) {
			wp_send_json_error( array( 'message' => __( 'Please enter a valid email address.', 'llms-full-txt-generator' ) ) );
		}

		$plugin = LLMS_Feedback::plugin_fields();
		$body   = array_filter(
			array(
				'email'     => LLMS_Feedback::clip( $email, 320 ),
				'name'      => $name,
				'list'      => self::LIST_NAME,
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
			wp_send_json_error( array( 'message' => __( "We couldn't reach Acowebs. Please try again.", 'llms-full-txt-generator' ) ) );
		}

		$code = (int) wp_remote_retrieve_response_code( $response );
		$json = json_decode( wp_remote_retrieve_body( $response ), true );

		if ( $code >= 200 && $code < 300 && ! empty( $json['ok'] ) ) {
			update_user_meta( get_current_user_id(), self::META_KEY, 1 );
			wp_send_json_success();
		}

		if ( 422 === $code ) {
			$message = __( 'Please check your email address and try again.', 'llms-full-txt-generator' );
		} elseif ( 429 === $code ) {
			$message = __( 'Too many attempts. Please wait a minute and try again.', 'llms-full-txt-generator' );
		} else {
			$message = __( "We couldn't subscribe you right now. Please try again.", 'llms-full-txt-generator' );
		}

		wp_send_json_error( array( 'message' => $message ) );
	}

	/**
	 * AJAX: "Not now" or X. Hide the notice until the plugin is deactivated.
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
