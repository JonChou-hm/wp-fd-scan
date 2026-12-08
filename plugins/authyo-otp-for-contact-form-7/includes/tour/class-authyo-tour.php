<?php
/**
 * Plugin Tour Module
 *
 * Self-contained guided-tour for the Authyo OTP admin settings page.
 * To remove this module entirely: delete the includes/tour/ folder and
 * remove the two lines that load it in the main plugin file.
 *
 * @package Authyo_OTP_CF7
 * @since   1.0.29
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class CF7_Authyo_Tour {

	/** WordPress option key that stores tour completion state. */
	const OPTION_COMPLETED = 'authyo_cf7_tour_completed';

	/** Transient set on activation to auto-start the tour. */
	const TRANSIENT_SHOW   = 'authyo_cf7_show_tour';

	/** Nonce action shared between PHP and JS. */
	const NONCE_ACTION     = 'authyo_cf7_tour';

	/**
	 * Constructor — hooks everything.
	 */
	public function __construct() {
		// Only load on admin pages.
		if ( ! is_admin() ) {
			return;
		}

		add_action( 'admin_enqueue_scripts', [ $this, 'enqueue_assets' ] );
		add_action( 'wp_ajax_authyo_cf7_tour_complete', [ $this, 'ajax_complete' ] );
		add_action( 'wp_ajax_authyo_cf7_tour_reset', [ $this, 'ajax_reset' ] );
	}

	/**
	 * Enqueue tour JS + CSS only on the Authyo OTP settings page.
	 *
	 * @param string $hook Current admin page hook suffix.
	 */
	public function enqueue_assets( string $hook ): void {
		// The menu page registered in CF7_Authyo_Admin::menu() uses slug 'authyo-cf7'
		// which produces hook 'toplevel_page_authyo-cf7'.
		if ( $hook !== 'toplevel_page_authyo-cf7' ) {
			return;
		}

		$base_url = AUTHYO_CF7_URL . 'includes/tour/';
		$version  = AUTHYO_CF7_VERSION;

		wp_enqueue_style(
			'authyo-cf7-tour',
			$base_url . 'tour.css',
			[],
			$version
		);

		wp_enqueue_script(
			'authyo-cf7-tour',
			$base_url . 'tour.js',
			[], // No dependencies — vanilla JS
			$version,
			true // Load in footer
		);

		// Determine whether to auto-start the tour.
		$should_start = false;

		// Auto-start on first visit after activation (transient is set in activation hook).
		$activation_flag = get_transient( self::TRANSIENT_SHOW );
		if ( $activation_flag ) {
			delete_transient( self::TRANSIENT_SHOW );
			$should_start = true;
		}

		// Also auto-start if user has never completed the tour.
		if ( ! get_option( self::OPTION_COMPLETED ) ) {
			$should_start = true;
		}

		// Load step definitions.
		require_once __DIR__ . '/tour-steps.php';
		$steps = authyo_cf7_get_tour_steps();

		// Sanitize step content for safe use in innerHTML on the JS side.
		// wp_kses_post() allows safe HTML tags (strong, code, a, br, em)
		// while stripping anything dangerous (script, iframe, on* attributes).
		foreach ( $steps as $i => $step ) {
			$steps[ $i ]['title']   = wp_kses_post( $step['title'] );
			$steps[ $i ]['content'] = wp_kses_post( $step['content'] );
			$steps[ $i ]['target']  = sanitize_text_field( $step['target'] );
			$steps[ $i ]['tab']     = sanitize_text_field( $step['tab'] );
		}

		wp_localize_script( 'authyo-cf7-tour', 'AUTHYO_CF7_TOUR', [
			'should_start' => $should_start ? 1 : 0,
			'ajax_url'     => admin_url( 'admin-ajax.php' ),
			'nonce'        => wp_create_nonce( self::NONCE_ACTION ),
			'steps'        => $steps,
			'i18n'         => [
				'next'       => __( 'Next', 'authyo-otp-for-contact-form-7' ),
				'previous'   => __( 'Previous', 'authyo-otp-for-contact-form-7' ),
				'skip'       => __( 'Skip Tour', 'authyo-otp-for-contact-form-7' ),
				'finish'     => __( 'Finish', 'authyo-otp-for-contact-form-7' ),
				'start'      => __( 'Start Tour', 'authyo-otp-for-contact-form-7' ),
				'step_of'    => __( 'of', 'authyo-otp-for-contact-form-7' ),
				'close'      => __( 'Close', 'authyo-otp-for-contact-form-7' ),
			],
		] );
	}

	/**
	 * AJAX: mark tour as completed (or skipped).
	 */
	public function ajax_complete(): void {
		check_ajax_referer( self::NONCE_ACTION, 'nonce' );

		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( [ 'message' => 'Permission denied.' ] );
		}

		update_option( self::OPTION_COMPLETED, 1 );
		wp_send_json_success();
	}

	/**
	 * AJAX: reset tour so it can be restarted.
	 */
	public function ajax_reset(): void {
		check_ajax_referer( self::NONCE_ACTION, 'nonce' );

		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( [ 'message' => 'Permission denied.' ] );
		}

		delete_option( self::OPTION_COMPLETED );
		wp_send_json_success();
	}

	/**
	 * Called from register_activation_hook — resets tour state so it
	 * auto-starts for the admin who activates the plugin.
	 */
	public static function on_activation(): void {
		delete_option( self::OPTION_COMPLETED );
		set_transient( self::TRANSIENT_SHOW, 1, DAY_IN_SECONDS );
	}

	/**
	 * Called from uninstall.php — removes all tour data.
	 */
	public static function on_uninstall(): void {
		delete_option( self::OPTION_COMPLETED );
		delete_transient( self::TRANSIENT_SHOW );
	}
}
