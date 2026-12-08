<?php
// phpcs:ignoreFile WordPress.Files.FileName.InvalidClassFileName -- Project architecture uses controller/view filenames without class- prefixes.
/**
 * Settings admin controller.
 *
 * @package NXT_Affiliate
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class NXTAF_Settings_Controller
 */
class NXTAF_Settings_Controller {

	/**
	 * Settings service.
	 *
	 * @var NXTAF_Settings_Service
	 */
	protected $settings_service;

	/**
	 * Assets manager.
	 *
	 * @var NXTAF_Assets
	 */
	protected $assets;

	/**
	 * Notification service.
	 *
	 * @var NXTAF_Notification_Service|null
	 */
	protected $notification_service;

	/**
	 * Email settings validator.
	 *
	 * @var NXTAF_Email_Settings_Validator|null
	 */
	protected $email_settings_validator;

	/**
	 * Notification registry.
	 *
	 * @var NXTAF_Notification_Registry|null
	 */
	protected $notification_registry;

	/**
	 * Constructor.
	 *
	 * @param NXTAF_Settings_Service         $settings_service Settings service.
	 * @param NXTAF_Assets                   $assets Assets manager.
	 * @param NXTAF_Notification_Service     $notification_service Notification service.
	 * @param NXTAF_Email_Settings_Validator $email_settings_validator Email settings validator.
	 * @param NXTAF_Notification_Registry    $notification_registry Notification registry.
	 */
	public function __construct( $settings_service, $assets, $notification_service = null, $email_settings_validator = null, $notification_registry = null ) {
		$this->settings_service         = $settings_service;
		$this->assets                   = $assets;
		$this->notification_service     = $notification_service;
		$this->email_settings_validator = $email_settings_validator;
		$this->notification_registry    = $notification_registry;
	}

	/**
	 * Register settings hooks.
	 *
	 * @param NXTAF_Loader $loader Loader instance.
	 * @return void
	 */
	public function register( $loader ) {
		$loader->add_action( 'admin_enqueue_scripts', $this, 'enqueue_assets', 20 );
		$loader->add_action( 'admin_post_nxtaf_save_settings', $this, 'handle_save' );
		$loader->add_action( 'admin_post_nxtaf_send_test_notification_email', $this, 'handle_send_test_email' );
	}

	/**
	 * Enqueue settings assets only on the Settings screen.
	 *
	 * @param string $hook_suffix Hook suffix.
	 * @return void
	 */
	public function enqueue_assets( $hook_suffix = '' ) {
		unset( $hook_suffix );

		if ( ! $this->is_settings_screen() ) {
			return;
		}

		$this->assets->enqueue_admin_settings_assets();
	}

	/**
	 * Render the Settings page.
	 *
	 * @return void
	 */
	public function render_page() {
		if ( ! current_user_can( NXTAF_Config::get_capability() ) ) {
			wp_die( esc_html__( 'You are not allowed to manage affiliate settings.', 'nxt-affiliate' ) );
		}

		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only tab selection from the admin page query string.
		$raw_tab = isset( $_GET['tab'] ) ? wp_unslash( (string) $_GET['tab'] ) : 'general';

		$active_tab = $this->settings_service->get_active_tab( $raw_tab );
		$settings   = $this->settings_service->get_settings();
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only settings section selection from query args.
		$section = isset( $_GET['section'] ) ? sanitize_key( wp_unslash( (string) $_GET['section'] ) ) : '';

		NXTAF_Settings_Page::render(
			array(
				'page_title'       => __( 'Settings', 'nxt-affiliate' ),
				'page_slug'        => NXTAF_Config::get_settings_page_slug(),
				'tabs'             => NXTAF_Config::get_settings_tabs(),
				'active_tab'       => $active_tab,
				'settings'         => $settings,
				'settings_updated' => isset( $_GET['settings-updated'] ) && absint( $_GET['settings-updated'] ),
				'active_section'   => $section,
				'email_context'    => 'email' === $active_tab && $this->notification_service instanceof NXTAF_Notification_Service
					? $this->notification_service->get_email_settings_context( $settings, $section )
					: array(),
				'admin_notice'     => $this->get_admin_notice(),
			)
		);
	}

	/**
	 * Handle settings submission.
	 *
	 * @return void
	 */
	public function handle_save() {
		if ( ! current_user_can( NXTAF_Config::get_capability() ) ) {
			wp_die( esc_html__( 'You are not allowed to manage affiliate settings.', 'nxt-affiliate' ) );
		}

		check_admin_referer( 'nxtaf_save_settings', 'nxtaf_settings_nonce' );

		$tab          = isset( $_POST['nxtaf_settings_tab'] ) ? sanitize_text_field( wp_unslash( (string) $_POST['nxtaf_settings_tab'] ) ) : 'general';
		$section      = isset( $_POST['nxtaf_settings_section'] ) ? sanitize_key( wp_unslash( (string) $_POST['nxtaf_settings_section'] ) ) : '';
		// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Nested settings array is sanitized by the settings service.
		$raw_settings = isset( $_POST['nxtaf_settings'] ) && is_array( $_POST['nxtaf_settings'] )
			? wp_unslash( $_POST['nxtaf_settings'] )
			: array();

		$tab = $this->settings_service->get_active_tab( $tab );
		$this->settings_service->save_settings( $tab, $raw_settings );

		$redirect_url = add_query_arg(
			array(
				'page'             => NXTAF_Config::get_settings_page_slug(),
				'tab'              => $tab,
				'settings-updated' => 1,
			),
			admin_url( 'admin.php' )
		);

		if ( '' !== $section && 'email' === $tab ) {
			$redirect_url = add_query_arg(
				array(
					'section' => $section,
				),
				$redirect_url
			);
		}

		wp_safe_redirect( $redirect_url );
		exit;
	}

	/**
	 * Handle a test email request from the Email settings tab.
	 *
	 * @return void
	 */
	public function handle_send_test_email() {
		if ( ! current_user_can( NXTAF_Config::get_capability() ) ) {
			wp_die( esc_html__( 'You are not allowed to manage affiliate settings.', 'nxt-affiliate' ) );
		}

		check_admin_referer( 'nxtaf_send_test_notification_email', 'nxtaf_test_notification_nonce' );

		$event_key = isset( $_REQUEST['nxtaf_notification_event_key'] ) ? sanitize_key( wp_unslash( (string) $_REQUEST['nxtaf_notification_event_key'] ) ) : '';
		$current_user = wp_get_current_user();
		$recipient    = $current_user instanceof WP_User ? $current_user->user_email : '';
		$redirect  = add_query_arg(
			array(
				'page'    => NXTAF_Config::get_settings_page_slug(),
				'tab'     => 'email',
				'section' => $event_key,
			),
			admin_url( 'admin.php' )
		);

		if ( ! $this->notification_service instanceof NXTAF_Notification_Service || ! $this->email_settings_validator instanceof NXTAF_Email_Settings_Validator || ! $this->notification_registry instanceof NXTAF_Notification_Registry ) {
			wp_safe_redirect(
				add_query_arg(
					array(
						'notification-test-error' => rawurlencode( __( 'Email notifications are not available right now.', 'nxt-affiliate' ) ),
					),
					$redirect
				)
			);
			exit;
		}

		$validation = $this->email_settings_validator->validate_test_request( $event_key, $recipient, $this->notification_registry );

		if ( ! NXTAF_Response::is_success( $validation ) ) {
			wp_safe_redirect(
				add_query_arg(
					array(
						'notification-test-error' => rawurlencode( isset( $validation['message'] ) ? $validation['message'] : __( 'The test email could not be sent.', 'nxt-affiliate' ) ),
					),
					$redirect
				)
			);
			exit;
		}

		$result = $this->notification_service->send_test_email(
			$validation['data']['event_key'],
			$validation['data']['recipient'],
			$this->settings_service->get_settings()
		);

		if ( NXTAF_Response::is_success( $result ) ) {
			wp_safe_redirect(
				add_query_arg(
					array(
						'notification-test-sent' => 1,
					),
					$redirect
				)
			);
			exit;
		}

		wp_safe_redirect(
			add_query_arg(
				array(
					'notification-test-error' => rawurlencode( isset( $result['message'] ) ? $result['message'] : __( 'The test email could not be sent.', 'nxt-affiliate' ) ),
				),
				$redirect
			)
		);
		exit;
	}

	/**
	 * Determine whether the current screen belongs to the Settings module.
	 *
	 * @return bool
	 */
	protected function is_settings_screen() {
		if ( ! function_exists( 'get_current_screen' ) ) {
			return false;
		}

		$screen = get_current_screen();

		if ( ! $screen ) {
			return false;
		}

		$settings_slug = NXTAF_Config::get_settings_page_slug();

		return in_array(
			$screen->id,
			array(
				'toplevel_page_' . $settings_slug,
				'nxt-affiliate_page_' . $settings_slug,
			),
			true
		);
	}

	/**
	 * Build a dismissible admin notice from redirect args.
	 *
	 * @return array<string, string>
	 */
	protected function get_admin_notice() {
		$notice = array(
			'type'    => '',
			'message' => '',
		);

		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only admin notices from redirect args.
		if ( ! empty( $_GET['notification-test-sent'] ) ) {
			$notice['type']    = 'success';
			$notice['message'] = __( 'Test email sent successfully.', 'nxt-affiliate' );
		}

		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only admin notices from redirect args.
		if ( ! empty( $_GET['notification-test-error'] ) ) {
			$notice['type']    = 'error';
			$notice['message'] = sanitize_text_field( wp_unslash( (string) $_GET['notification-test-error'] ) );
		}

		return $notice;
	}
}
