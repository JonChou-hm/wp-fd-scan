<?php
// phpcs:ignoreFile WordPress.Files.FileName.InvalidClassFileName -- Project architecture uses controller/view filenames without class- prefixes.
/**
 * Affiliate portal shortcode controller.
 *
 * @package NXT_Affiliate
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class NXTAF_Portal_Controller
 */
class NXTAF_Portal_Controller {

	/**
	 * Portal service.
	 *
	 * @var NXTAF_Affiliate_Portal_Service
	 */
	protected $portal_service;

	/**
	 * Assets manager.
	 *
	 * @var NXTAF_Assets
	 */
	protected $assets;

	/**
	 * Constructor.
	 *
	 * @param NXTAF_Affiliate_Portal_Service $portal_service Portal service.
	 * @param NXTAF_Assets                   $assets Assets manager.
	 */
	public function __construct( $portal_service, $assets ) {
		$this->portal_service = $portal_service;
		$this->assets         = $assets;

		add_action( 'wp_ajax_nxtaf_portal_filter_tab', array( $this, 'handle_filter_ajax' ) );
	}

	/**
	 * Render the affiliate portal shortcode.
	 *
	 * @param array  $atts Shortcode attributes.
	 * @param string $content Shortcode content.
	 * @param string $shortcode_tag Shortcode tag.
	 * @return string
	 */
	public function render( $atts = array(), $content = null, $shortcode_tag = '' ) {
		unset( $content, $shortcode_tag );

		$atts = shortcode_atts(
			array(
				'default_tab' => 'overview',
			),
			(array) $atts,
			'nxtaf_affiliate_dashboard'
		);

		$this->assets->enqueue_dashboard_assets();

		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only GET routing for frontend tabs and filters.
		$request = is_array( $_GET ) ? $_GET : array();

		if ( empty( $request['nxtaf_tab'] ) ) {
			$request['nxtaf_tab'] = isset( $atts['default_tab'] ) ? $atts['default_tab'] : 'overview';
		}

		$notice = array(
			'message' => '',
			'success' => false,
			'errors'  => array(),
		);

		if ( $this->is_payment_preferences_submission() ) {
			// phpcs:ignore WordPress.Security.NonceVerification.Missing -- Nonce is verified in is_payment_preferences_submission().
			$result = $this->portal_service->save_payment_preferences( $_POST );

			$request['nxtaf_tab'] = 'profile';
			$notice['message']    = isset( $result['message'] ) ? (string) $result['message'] : '';
			$notice['success']    = NXTAF_Response::is_success( $result );
			$notice['errors']     = isset( $result['errors'] ) && is_array( $result['errors'] ) ? $result['errors'] : array();
			$form_values          = isset( $result['data']['values'] ) && is_array( $result['data']['values'] ) ? $result['data']['values'] : array();
		}

		$view_data = $this->portal_service->get_portal_context( $request );
		$view_data['notice'] = $notice;

		if ( ! empty( $form_values ) && 'profile' === ( isset( $view_data['active_tab'] ) ? $view_data['active_tab'] : '' ) && isset( $view_data['tab_data']['payment_preference_values'] ) ) {
			$view_data['tab_data']['payment_preference_values'] = $form_values;
			$view_data['tab_data']['form_errors']               = $notice['errors'];
		}

		ob_start();
		NXTAF_Portal_Page::render( $view_data );
		return (string) ob_get_clean();
	}

	/**
	 * Handle AJAX filter requests for the free affiliate portal.
	 *
	 * @return void
	 */
	public function handle_filter_ajax() {
		$nonce = isset( $_POST['nonce'] ) ? sanitize_text_field( wp_unslash( (string) $_POST['nonce'] ) ) : '';

		if ( '' === $nonce || ! wp_verify_nonce( $nonce, 'nxtaf_portal_filter_tab' ) ) {
			wp_send_json_error(
				array(
					'message' => __( 'Your session expired. Refresh the page and try again.', 'nxt-affiliate' ),
				),
				403
			);
		}

		$request = is_array( $_POST ) ? wp_unslash( $_POST ) : array();
		unset( $request['action'], $request['nonce'] );

		$view_data = $this->portal_service->get_portal_context( $request );
		$view_data['notice'] = array(
			'message' => '',
			'success' => false,
			'errors'  => array(),
		);

		if ( 'granted' !== ( isset( $view_data['access_state'] ) ? (string) $view_data['access_state'] : '' ) ) {
			wp_send_json_error(
				array(
					'message' => isset( $view_data['access_message'] ) ? (string) $view_data['access_message'] : __( 'The affiliate dashboard is not available right now.', 'nxt-affiliate' ),
				),
				403
			);
		}

		ob_start();
		NXTAF_Portal_Page::render_active_tab_content( $view_data );
		$html = (string) ob_get_clean();

		wp_send_json_success(
			array(
				'html'      => $html,
				'activeTab' => isset( $view_data['active_tab'] ) ? (string) $view_data['active_tab'] : 'overview',
			)
		);
	}

	/**
	 * Determine whether the current request is a payment-preferences submission.
	 *
	 * @return bool
	 */
	protected function is_payment_preferences_submission() {
		$request_method = isset( $_SERVER['REQUEST_METHOD'] )
			? sanitize_text_field( wp_unslash( $_SERVER['REQUEST_METHOD'] ) )
			: 'GET';

		if ( 'POST' !== strtoupper( $request_method ) ) {
			return false;
		}

		$action = isset( $_POST['nxtaf_portal_action'] )
			? sanitize_key( wp_unslash( (string) $_POST['nxtaf_portal_action'] ) )
			: '';
		$nonce  = isset( $_POST['nxtaf_portal_nonce'] )
			? sanitize_text_field( wp_unslash( (string) $_POST['nxtaf_portal_nonce'] ) )
			: '';

		if ( 'save_payment_preferences' !== $action ) {
			return false;
		}

		if ( '' === $nonce || ! wp_verify_nonce( $nonce, 'nxtaf_save_payment_preferences' ) ) {
			return false;
		}

		return true;
	}
}
