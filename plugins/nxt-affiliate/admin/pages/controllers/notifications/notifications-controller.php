<?php
// phpcs:ignoreFile WordPress.Files.FileName.InvalidClassFileName -- Project architecture uses controller/view filenames without class- prefixes.
/**
 * Notifications admin controller.
 *
 * @package NXT_Affiliate
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class NXTAF_Notifications_Controller
 */
class NXTAF_Notifications_Controller {

	/**
	 * Notification service.
	 *
	 * @var NXTAF_Notification_Service
	 */
	protected $notification_service;

	/**
	 * Assets manager.
	 *
	 * @var NXTAF_Assets
	 */
	protected $assets;

	/**
	 * Constructor.
	 *
	 * @param NXTAF_Notification_Service $notification_service Notification service.
	 * @param NXTAF_Assets               $assets Assets manager.
	 */
	public function __construct( $notification_service, $assets ) {
		$this->notification_service = $notification_service;
		$this->assets               = $assets;
	}

	/**
	 * Register controller hooks.
	 *
	 * @param NXTAF_Loader $loader Loader instance.
	 * @return void
	 */
	public function register( $loader ) {
		$loader->add_action( 'admin_enqueue_scripts', $this, 'enqueue_assets', 20 );
		$loader->add_action( 'admin_post_nxtaf_resend_notification', $this, 'handle_resend_notification' );
		$loader->add_action( 'admin_post_nxtaf_delete_notification', $this, 'handle_delete_notification' );
	}

	/**
	 * Enqueue notifications assets only on Notifications screens.
	 *
	 * @param string $hook_suffix Hook suffix.
	 * @return void
	 */
	public function enqueue_assets( $hook_suffix = '' ) {
		unset( $hook_suffix );

		if ( ! $this->is_notifications_screen() ) {
			return;
		}

		$this->assets->enqueue_admin_notifications_assets();
	}

	/**
	 * Render the Notifications page.
	 *
	 * @return void
	 */
	public function render_page() {
		if ( ! current_user_can( NXTAF_Config::get_capability() ) ) {
			wp_die( esc_html__( 'You are not allowed to manage notifications.', 'nxt-affiliate' ) );
		}

		$action          = isset( $_GET['action'] ) ? sanitize_key( wp_unslash( (string) $_GET['action'] ) ) : '';
		$notification_id = isset( $_GET['notification_id'] ) ? absint( wp_unslash( $_GET['notification_id'] ) ) : 0;

		if ( 'view' === $action && $notification_id > 0 ) {
			$this->render_view_page( $notification_id );
			return;
		}

		$this->render_list_page();
	}

	/**
	 * Handle a resend request.
	 *
	 * @return void
	 */
	public function handle_resend_notification() {
		if ( ! current_user_can( NXTAF_Config::get_capability() ) ) {
			wp_die( esc_html__( 'You are not allowed to manage notifications.', 'nxt-affiliate' ) );
		}

		$notification_id = isset( $_REQUEST['notification_id'] ) ? absint( wp_unslash( $_REQUEST['notification_id'] ) ) : 0;
		check_admin_referer( 'nxtaf_resend_notification_' . $notification_id );

		$result = $this->notification_service->resend_notification( $notification_id, get_current_user_id() );

		$redirect_url = add_query_arg(
			array(
				'page' => NXTAF_Config::get_notifications_page_slug(),
			),
			admin_url( 'admin.php' )
		);

		if ( NXTAF_Response::is_success( $result ) ) {
			$redirect_url = add_query_arg(
				array(
					'page'                 => NXTAF_Config::get_notifications_page_slug(),
					'notification-resent'  => 1,
				),
				admin_url( 'admin.php' )
			);
		} else {
			$redirect_url = add_query_arg(
				array(
					'page'               => NXTAF_Config::get_notifications_page_slug(),
					'notification-error' => rawurlencode( isset( $result['message'] ) ? $result['message'] : __( 'The notification could not be resent.', 'nxt-affiliate' ) ),
				),
				admin_url( 'admin.php' )
			);
		}

		wp_safe_redirect( $redirect_url );
		exit;
	}

	/**
	 * Handle a delete request.
	 *
	 * @return void
	 */
	public function handle_delete_notification() {
		if ( ! current_user_can( NXTAF_Config::get_capability() ) ) {
			wp_die( esc_html__( 'You are not allowed to manage notifications.', 'nxt-affiliate' ) );
		}

		$notification_id = isset( $_REQUEST['notification_id'] ) ? absint( wp_unslash( $_REQUEST['notification_id'] ) ) : 0;
		check_admin_referer( 'nxtaf_delete_notification_' . $notification_id );

		$result = $this->notification_service->delete_notification( $notification_id );

		$redirect_url = add_query_arg(
			array(
				'page' => NXTAF_Config::get_notifications_page_slug(),
			),
			admin_url( 'admin.php' )
		);

		if ( NXTAF_Response::is_success( $result ) ) {
			$redirect_url = add_query_arg(
				array(
					'page'                  => NXTAF_Config::get_notifications_page_slug(),
					'notification-deleted'  => 1,
				),
				admin_url( 'admin.php' )
			);
		} else {
			$redirect_url = add_query_arg(
				array(
					'page'               => NXTAF_Config::get_notifications_page_slug(),
					'notification-error' => rawurlencode( isset( $result['message'] ) ? $result['message'] : __( 'The notification log could not be deleted.', 'nxt-affiliate' ) ),
				),
				admin_url( 'admin.php' )
			);
		}

		wp_safe_redirect( $redirect_url );
		exit;
	}

	/**
	 * Render the notifications list page.
	 *
	 * @return void
	 */
	protected function render_list_page() {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only admin filters.
		$query_args = $this->notification_service->prepare_list_query_args( $_GET );
		$list_data  = $this->notification_service->get_notifications( $query_args );

		NXTAF_Notifications_Page::render(
			array(
				'page_slug'      => NXTAF_Config::get_notifications_page_slug(),
				'page_title'     => __( 'Notifications', 'nxt-affiliate' ),
				'filters'        => $query_args,
				'list'           => $list_data,
				'channels'       => NXTAF_Config::get_notification_channels(),
				'statuses'       => NXTAF_Config::get_notification_statuses(),
				'events'         => $this->notification_service->get_event_options(),
				'admin_notice'   => $this->get_admin_notice(),
			)
		);
	}

	/**
	 * Render the notification detail page.
	 *
	 * @param int $notification_id Notification ID.
	 * @return void
	 */
	protected function render_view_page( $notification_id ) {
		$context = $this->notification_service->get_notification_context( $notification_id );

		if ( empty( $context ) ) {
			wp_die( esc_html__( 'Notification not found.', 'nxt-affiliate' ) );
		}

		NXTAF_Notification_View_Page::render(
			array(
				'page_slug'    => NXTAF_Config::get_notifications_page_slug(),
				'page_title'   => __( 'View Notification', 'nxt-affiliate' ),
				'context'      => $context,
				'admin_notice' => $this->get_admin_notice(),
			)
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
		if ( ! empty( $_GET['notification-resent'] ) ) {
			$notice['type']    = 'success';
			$notice['message'] = __( 'Notification resent successfully.', 'nxt-affiliate' );
		}

		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only admin notices from redirect args.
		if ( ! empty( $_GET['notification-deleted'] ) ) {
			$notice['type']    = 'success';
			$notice['message'] = __( 'Notification log deleted.', 'nxt-affiliate' );
		}

		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only admin notices from redirect args.
		if ( ! empty( $_GET['notification-error'] ) ) {
			$notice['type']    = 'error';
			$notice['message'] = sanitize_text_field( wp_unslash( (string) $_GET['notification-error'] ) );
		}

		return $notice;
	}

	/**
	 * Determine whether the current admin screen is the Notifications module.
	 *
	 * @return bool
	 */
	protected function is_notifications_screen() {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only screen detection from query args.
		$page = isset( $_GET['page'] ) ? sanitize_key( wp_unslash( (string) $_GET['page'] ) ) : '';

		return NXTAF_Config::get_notifications_page_slug() === $page;
	}
}
