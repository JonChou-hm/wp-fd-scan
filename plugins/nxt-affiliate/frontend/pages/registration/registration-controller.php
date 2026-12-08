<?php
// phpcs:ignoreFile WordPress.Files.FileName.InvalidClassFileName -- Project architecture uses controller/view filenames without class- prefixes.
/**
 * Registration shortcode controller.
 *
 * @package NXT_Affiliate
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class NXTAF_Registration_Controller
 */
class NXTAF_Registration_Controller {

	/**
	 * Registration service.
	 *
	 * @var NXTAF_Registration_Service
	 */
	protected $registration_service;

	/**
	 * Assets manager.
	 *
	 * @var NXTAF_Assets
	 */
	protected $assets;

	/**
	 * Constructor.
	 *
	 * @param NXTAF_Registration_Service $registration_service Registration service.
	 * @param NXTAF_Assets               $assets Assets manager.
	 */
	public function __construct( $registration_service, $assets ) {
		$this->registration_service = $registration_service;
		$this->assets               = $assets;
	}

	/**
	 * Render the registration shortcode.
	 *
	 * @param array  $atts Shortcode attributes.
	 * @param string $content Shortcode content.
	 * @param string $shortcode_tag Shortcode tag.
	 * @return string
	 */
	public function render( $atts = array(), $content = null, $shortcode_tag = '' ) {
		unset( $atts, $content, $shortcode_tag );

		$this->assets->enqueue_registration_assets();
		$shortcode_context = $this->registration_service->get_shortcode_context();

		$view_data = array(
			'message'           => '',
			'errors'            => array(),
			'success'           => false,
			'values'            => isset( $shortcode_context['values'] ) && is_array( $shortcode_context['values'] ) ? $shortcode_context['values'] : $this->registration_service->get_default_form_values(),
			'country_region_options' => NXTAF_Config::get_country_region_options(),
			'gender_options'    => NXTAF_Config::get_gender_options(),
			'promotion_methods' => NXTAF_Config::get_promotion_methods(),
			'terms_page_url'    => NXTAF_Config::get_terms_conditions_page_url(),
			'render_mode'       => isset( $shortcode_context['render_mode'] ) ? $shortcode_context['render_mode'] : 'form',
			'status_title'      => isset( $shortcode_context['status_title'] ) ? $shortcode_context['status_title'] : '',
			'status_message'    => isset( $shortcode_context['status_message'] ) ? $shortcode_context['status_message'] : '',
			'action_label'      => isset( $shortcode_context['action_label'] ) ? $shortcode_context['action_label'] : '',
			'action_url'        => isset( $shortcode_context['action_url'] ) ? $shortcode_context['action_url'] : '',
			'lock_email'        => ! empty( $shortcode_context['lock_email'] ),
		);

		if ( $this->is_form_submission() ) {
			// phpcs:ignore WordPress.Security.NonceVerification.Missing -- Nonce verified in is_form_submission() and again in the validator.
			$result = $this->registration_service->process_shortcode_submission( $_POST );

			$view_data['message'] = isset( $result['message'] ) ? $result['message'] : '';
			$view_data['success'] = NXTAF_Response::is_success( $result );
			$view_data['errors']  = isset( $result['errors'] ) && is_array( $result['errors'] ) ? $result['errors'] : array();

			if ( isset( $result['data']['values'] ) && is_array( $result['data']['values'] ) ) {
				$view_data['values'] = $result['data']['values'];
			}
		}

		ob_start();
		NXTAF_Registration_Page::render( $view_data );
		return (string) ob_get_clean();
	}

	/**
	 * Determine whether the current request is a registration submission.
	 *
	 * @return bool
	 */
	protected function is_form_submission() {
		$request_method = isset( $_SERVER['REQUEST_METHOD'] )
			? sanitize_text_field( wp_unslash( $_SERVER['REQUEST_METHOD'] ) )
			: 'GET';

		if ( 'POST' !== strtoupper( $request_method ) ) {
			return false;
		}

		$nonce = isset( $_POST['nxtaf_registration_nonce'] )
			? sanitize_text_field( wp_unslash( (string) $_POST['nxtaf_registration_nonce'] ) )
			: '';

		if ( '' === $nonce || ! wp_verify_nonce( $nonce, 'nxtaf_registration_submit' ) ) {
			return false;
		}

		if ( ! isset( $_POST['nxtaf_registration_action'] ) ) {
			return false;
		}

		$action = sanitize_key( wp_unslash( (string) $_POST['nxtaf_registration_action'] ) );
		return 'submit' === $action;
	}
}
