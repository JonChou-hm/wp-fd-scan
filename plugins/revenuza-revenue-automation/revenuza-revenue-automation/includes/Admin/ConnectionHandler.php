<?php
/**
 * Admin handler for WhatsApp Connection page actions.
 *
 * @package Revenuza\RevenueAutomation
 */

namespace Revenuza\RevenueAutomation\Admin;

use Revenuza\RevenueAutomation\API\APIResponse;
use Revenuza\RevenueAutomation\API\ConnectionService;
use Revenuza\RevenueAutomation\API\WhatsAppAuth;
use Revenuza\RevenueAutomation\Support\Helpers;

defined( 'ABSPATH' ) || exit;

/**
 * Class ConnectionHandler
 */
final class ConnectionHandler {

	/**
	 * Transient key prefix for admin notices.
	 */
	private const NOTICE_TRANSIENT = 'revenuza_connection_notice_';

	/**
	 * Register admin-post handlers.
	 *
	 * @return void
	 */
	public function init(): void {
		add_action( 'admin_post_revenuza_save_connection', array( $this, 'handle_save_connection' ) );
		add_action( 'admin_post_revenuza_verify_connection', array( $this, 'handle_verify_connection' ) );
		add_action( 'admin_post_revenuza_refresh_connection', array( $this, 'handle_refresh_connection' ) );
		add_action( 'admin_post_revenuza_sync_templates', array( $this, 'handle_sync_templates' ) );
		add_action( 'admin_post_revenuza_send_test_message', array( $this, 'handle_send_test_message' ) );
		add_action( 'admin_post_revenuza_disconnect', array( $this, 'handle_disconnect' ) );
		add_action( 'admin_notices', array( $this, 'render_admin_notice' ) );
	}

	/**
	 * Sync WhatsApp templates from Meta.
	 *
	 * @return void
	 */
	public function handle_sync_templates(): void {
		$this->authorize_request( 'revenuza_sync_templates' );

		$response = ( new \Revenuza\RevenueAutomation\Templates\TemplateSyncService() )->refresh_templates();
		$this->redirect_with_notice( $response );
	}

	/**
	 * Save connection credentials.
	 *
	 * @return void
	 */
	public function handle_save_connection(): void {
		$this->authorize_request( 'revenuza_save_connection' );

		// phpcs:disable WordPress.Security.NonceVerification.Missing -- verified in authorize_request().
		$api_mode = isset( $_POST['revenuza_api_mode'] )
			? sanitize_key( wp_unslash( $_POST['revenuza_api_mode'] ) )
			: WhatsAppAuth::MODE_LIVE;
		// phpcs:enable WordPress.Security.NonceVerification.Missing

		WhatsAppAuth::set_api_mode( $api_mode );

		// phpcs:disable WordPress.Security.NonceVerification.Missing -- verified in authorize_request().
		$waba_id         = $this->sanitize_meta_id(
			sanitize_text_field( wp_unslash( $_POST['revenuza_waba_id'] ?? '' ) )
		);
		$phone_number_id = $this->sanitize_meta_id(
			sanitize_text_field( wp_unslash( $_POST['revenuza_phone_number_id'] ?? '' ) )
		);
		$access_token    = isset( $_POST['revenuza_access_token'] )
			? trim( sanitize_text_field( wp_unslash( $_POST['revenuza_access_token'] ) ) )
			: '';
		// phpcs:enable WordPress.Security.NonceVerification.Missing
		$access_token = '' !== $access_token ? sanitize_text_field( $access_token ) : null;

		$service  = new ConnectionService();
		$response = $service->save_configuration( $waba_id, $phone_number_id, $access_token );

		if ( $response->success && ( WhatsAppAuth::is_test_mode() || null !== $access_token ) ) {
			$verify_response = $service->verify_connection();
			$response        = $verify_response->success ? $verify_response : $response;
		}

		$this->redirect_with_notice( $response );
	}

	/**
	 * Verify the stored connection.
	 *
	 * @return void
	 */
	public function handle_verify_connection(): void {
		$this->authorize_request( 'revenuza_verify_connection' );

		$response = ( new ConnectionService() )->verify_connection();
		$this->redirect_with_notice( $response );
	}

	/**
	 * Refresh account information.
	 *
	 * @return void
	 */
	public function handle_refresh_connection(): void {
		$this->authorize_request( 'revenuza_refresh_connection' );

		$response = ( new ConnectionService() )->refresh_account_information();
		$this->redirect_with_notice( $response );
	}

	/**
	 * Send a test template message.
	 *
	 * @return void
	 */
	public function handle_send_test_message(): void {
		$this->authorize_request( 'revenuza_send_test_message' );

		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- verified in authorize_request().
		$template_id = isset( $_POST['revenuza_test_template_id'] ) ? absint( $_POST['revenuza_test_template_id'] ) : 0;
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- verified in authorize_request().
		$recipient_phone = isset( $_POST['revenuza_test_recipient'] ) ? sanitize_text_field( wp_unslash( $_POST['revenuza_test_recipient'] ) ) : '';
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- verified in authorize_request().
		$template_name = isset( $_POST['revenuza_test_template'] ) ? sanitize_key( wp_unslash( $_POST['revenuza_test_template'] ) ) : '';
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- verified in authorize_request().
		$template_lang = isset( $_POST['revenuza_test_language'] ) ? sanitize_text_field( wp_unslash( $_POST['revenuza_test_language'] ) ) : '';

		$body_params   = array();
		$header_params = array();
		$button_params = array();

		// phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- verified in authorize_request(), elements sanitized in loop below.
		if ( isset( $_POST['revenuza_test_body_params'] ) && is_array( $_POST['revenuza_test_body_params'] ) ) {
			// phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
			$raw_body = wp_unslash( $_POST['revenuza_test_body_params'] );
			foreach ( $raw_body as $bp ) {
				if ( is_scalar( $bp ) ) {
					$body_params[] = sanitize_text_field( (string) $bp );
				}
			}
		}

		// phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- verified in authorize_request(), elements sanitized in loop below.
		if ( isset( $_POST['revenuza_test_header_params'] ) && is_array( $_POST['revenuza_test_header_params'] ) ) {
			// phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
			$raw_header = wp_unslash( $_POST['revenuza_test_header_params'] );
			foreach ( $raw_header as $hp ) {
				if ( is_scalar( $hp ) ) {
					$header_params[] = sanitize_text_field( (string) $hp );
				}
			}
		}

		// phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- verified in authorize_request(), elements sanitized in loop below.
		if ( isset( $_POST['revenuza_test_button_params'] ) && is_array( $_POST['revenuza_test_button_params'] ) ) {
			// phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
			$raw_button = wp_unslash( $_POST['revenuza_test_button_params'] );
			foreach ( $raw_button as $idx => $btnp ) {
				if ( is_scalar( $btnp ) ) {
					$button_params[ sanitize_key( (string) $idx ) ] = sanitize_text_field( (string) $btnp );
				}
			}
		}

		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- verified in authorize_request().
		if ( empty( $body_params ) && isset( $_POST['revenuza_test_parameters'] ) ) {
			// phpcs:ignore WordPress.Security.NonceVerification.Missing -- verified in authorize_request().
			$raw_params = sanitize_textarea_field( wp_unslash( (string) $_POST['revenuza_test_parameters'] ) );
			if ( '' !== trim( $raw_params ) ) {
				$lines = preg_split( '/\r\n|\r|\n/', $raw_params );
				if ( is_array( $lines ) ) {
					foreach ( $lines as $line ) {
						$line = trim( sanitize_text_field( $line ) );
						if ( '' !== $line ) {
							$body_params[] = $line;
						}
					}
				}
			}
		}

		$service    = new ConnectionService();
		$identifier = $template_id > 0 ? (string) $template_id : $template_name;
		$response   = $service->send_test_message( $recipient_phone, $identifier, $template_lang, $body_params, $header_params, $button_params );
		$this->redirect_with_notice( $response );
	}

	/**
	 * Disconnect and remove credentials.
	 *
	 * @return void
	 */
	public function handle_disconnect(): void {
		$this->authorize_request( 'revenuza_disconnect' );

		$response = ( new ConnectionService() )->disconnect();
		$this->redirect_with_notice( $response );
	}

	/**
	 * Render a one-time admin notice after redirect.
	 *
	 * @return void
	 */
	public function render_admin_notice(): void {
		if ( ! $this->is_connection_screen() ) {
			return;
		}

		$notice = get_transient( self::NOTICE_TRANSIENT . get_current_user_id() );

		if ( ! is_array( $notice ) || empty( $notice['message'] ) ) {
			return;
		}

		delete_transient( self::NOTICE_TRANSIENT . get_current_user_id() );

		$class = ! empty( $notice['success'] ) ? 'notice-success' : 'notice-error';

		printf(
			'<div class="notice %1$s is-dismissible"><p>%2$s</p></div>',
			esc_attr( $class ),
			esc_html( (string) $notice['message'] )
		);
	}

	/**
	 * Authorize an admin-post request.
	 *
	 * @param string $action Action name.
	 * @return void
	 */
	private function authorize_request( string $action ): void {
		if ( ! current_user_can( Menu::CAPABILITY ) ) {
			wp_die( esc_html__( 'You do not have permission to perform this action.', 'revenuza-revenue-automation' ) );
		}

		check_admin_referer( $action, '_revenuza_connection_nonce' );
	}

	/**
	 * Redirect back to the connection page with a notice.
	 *
	 * @param APIResponse $response Action response.
	 * @return void
	 */
	private function redirect_with_notice( APIResponse $response ): void {
		$message = $response->success
			? (string) ( $response->data['message'] ?? __( 'Action completed successfully.', 'revenuza-revenue-automation' ) )
			: $response->get_admin_message();

		set_transient(
			self::NOTICE_TRANSIENT . get_current_user_id(),
			array(
				'success' => $response->success,
				'message' => $message,
			),
			30
		);

		Helpers::redirect_and_exit( admin_url( 'admin.php?page=revenuza-connection' ) );
	}

	/**
	 * Sanitize Meta resource IDs.
	 *
	 * @param string $value Raw value.
	 * @return string
	 */
	private function sanitize_meta_id( string $value ): string {
		return preg_replace( '/[^0-9]/', '', $value ) ?? '';
	}

	/**
	 * Whether the current admin screen is the connection page.
	 *
	 * @return bool
	 */
	private function is_connection_screen(): bool {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- screen detection only.
		$page = isset( $_GET['page'] ) ? sanitize_key( wp_unslash( $_GET['page'] ) ) : '';

		return 'revenuza-connection' === $page;
	}
}
