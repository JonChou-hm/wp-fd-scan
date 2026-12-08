<?php
/**
 * Deactivation feedback modal (plugins.php).
 *
 * @package ACOQVW
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Shows the Acowebs feedback modal when this plugin's "Deactivate" link is clicked.
 */
class ACOQVW_Deactivation_Feedback {

	const ACTION = 'acoqvw_deactivation_feedback';
	const HANDLE = 'acoqvw-deactivation-feedback';

	/**
	 * Hooks.
	 */
	public function __construct() {
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue' ) );
		add_action( 'admin_footer', array( $this, 'render' ) );
		add_action( 'wp_ajax_' . self::ACTION, array( $this, 'ajax_submit' ) );
	}

	/**
	 * Modal element id.
	 *
	 * @return string
	 */
	private function modal_id() {
		return 'acofb-' . ACOQVW_Feedback::PREFIX . '-deactivation';
	}

	/**
	 * Enqueue CSS and JS on plugins.php only.
	 *
	 * @param string $hook Current admin page.
	 */
	public function enqueue( $hook ) {
		if ( 'plugins.php' !== $hook || ! current_user_can( 'activate_plugins' ) ) {
			return;
		}

		ACOQVW_Feedback::register_ui_style();
		wp_enqueue_style( ACOQVW_Feedback::UI_HANDLE );

		wp_enqueue_script(
			self::HANDLE,
			ACOQVW_Feedback::url() . 'assets/js/acoqvw-deactivation-feedback.js',
			array(),
			ACOQVW_VERSION,
			true
		);

		wp_localize_script(
			self::HANDLE,
			'acoqvwDeactivationFeedback',
			array(
				'ajaxUrl' => admin_url( 'admin-ajax.php' ),
				'action'  => self::ACTION,
				'nonce'   => wp_create_nonce( self::ACTION ),
				'plugin'  => plugin_basename( ACOQVW_FILE ),
				'modalId' => $this->modal_id(),
				'i18n'    => array(
					'sending' => __( 'Sending…', 'quick-view-for-woocommerce' ),
				),
			)
		);
	}

	/**
	 * Print the modal markup in the footer of plugins.php.
	 */
	public function render() {
		if ( ! wp_script_is( self::HANDLE, 'enqueued' ) ) {
			return;
		}

		$user = wp_get_current_user();

		ACOQVW_Feedback::view(
			'deactivation-modal',
			array(
				'prefix'      => ACOQVW_Feedback::PREFIX,
				'plugin_name' => ACOQVW_Feedback::display_name(),
				'user_name'   => $user->display_name,
				'user_email'  => $user->user_email,
				'reasons'     => $this->reasons(),
			)
		);
	}

	/**
	 * Reasons: value (sent to the API, always English) => label and placeholder.
	 *
	 * @return array
	 */
	private function reasons() {
		return array(
			"I couldn't get it to work"                         => array(
				'label'       => __( "I couldn't get it to work", 'quick-view-for-woocommerce' ),
				'placeholder' => __( 'What went wrong? Any error message helps.', 'quick-view-for-woocommerce' ),
			),
			'I found a better plugin'                           => array(
				'label'       => __( 'I found a better plugin', 'quick-view-for-woocommerce' ),
				'placeholder' => __( 'Which plugin did you switch to? What does it do better?', 'quick-view-for-woocommerce' ),
			),
			"It's missing a feature I need"                     => array(
				'label'       => __( "It's missing a feature I need", 'quick-view-for-woocommerce' ),
				'placeholder' => __( 'Which feature were you looking for?', 'quick-view-for-woocommerce' ),
			),
			'It broke my site or conflicts with another plugin' => array(
				'label'       => __( 'It broke my site or conflicts with another plugin', 'quick-view-for-woocommerce' ),
				'placeholder' => __( 'What broke, or which plugin does it conflict with?', 'quick-view-for-woocommerce' ),
			),
			'I only needed it for a short time'                 => array(
				'label'       => __( 'I only needed it for a short time', 'quick-view-for-woocommerce' ),
				'placeholder' => __( 'Thanks! Anything we could improve?', 'quick-view-for-woocommerce' ),
			),
			'Other'                                             => array(
				'label'       => __( 'Other', 'quick-view-for-woocommerce' ),
				'placeholder' => __( 'Please tell us a little more.', 'quick-view-for-woocommerce' ),
			),
		);
	}

	/**
	 * AJAX: send the feedback, then let the JS continue to deactivate.
	 */
	public function ajax_submit() {
		check_ajax_referer( self::ACTION, 'nonce' );

		if ( ! current_user_can( 'activate_plugins' ) ) {
			wp_send_json_error( null, 403 );
		}

		// phpcs:disable WordPress.Security.NonceVerification.Missing -- verified above.
		$consent = isset( $_POST['consent'] ) ? rest_sanitize_boolean( wp_unslash( $_POST['consent'] ) ) : false;

		$args                   = ACOQVW_Feedback::plugin_fields();
		$args['reason']         = ACOQVW_Feedback::clip( sanitize_text_field( wp_unslash( $_POST['reason'] ?? '' ) ), 500 );
		$args['reason_details'] = ACOQVW_Feedback::clip( sanitize_textarea_field( wp_unslash( $_POST['reason_details'] ?? '' ) ), 5000 );
		$args['consent']        = (bool) $consent;

		if ( $consent ) {
			$email         = sanitize_email( wp_unslash( $_POST['email'] ?? '' ) );
			$args['name']  = ACOQVW_Feedback::clip( sanitize_text_field( wp_unslash( $_POST['name'] ?? '' ) ), 255 );
			$args['email'] = ( $email && is_email( $email ) ) ? ACOQVW_Feedback::clip( $email, 320 ) : '';
		}
		// phpcs:enable

		try {
			$client = new Acowebs_Feedback_Client();
			$client->send_deactivation( $args );
		} catch ( \Throwable $e ) { // phpcs:ignore Generic.CodeAnalysis.EmptyStatement.DetectedCatch
			// Never block deactivation.
		}

		wp_send_json_success();
	}
}
