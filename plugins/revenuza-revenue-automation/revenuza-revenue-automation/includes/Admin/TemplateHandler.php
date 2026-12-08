<?php
/**
 * Admin action handler for WhatsApp Templates & Order Event Notifications.
 *
 * @package Revenuza\RevenueAutomation
 */

namespace Revenuza\RevenueAutomation\Admin;

use Revenuza\RevenueAutomation\Orders\OrderNotificationSettings;
use Revenuza\RevenueAutomation\Support\Helpers;
use Revenuza\RevenueAutomation\Templates\TemplateSyncService;

defined( 'ABSPATH' ) || exit;

/**
 * Class TemplateHandler
 */
final class TemplateHandler {

	/**
	 * Register admin post hooks.
	 *
	 * @return void
	 */
	public function init(): void {
		add_action( 'admin_post_revenuza_refresh_templates', array( $this, 'handle_refresh_templates' ) );
		add_action( 'admin_post_revenuza_save_order_notifications', array( $this, 'handle_save_order_notifications' ) );
	}

	/**
	 * Handle template refresh request.
	 *
	 * @return void
	 */
	public function handle_refresh_templates(): void {
		if ( ! current_user_can( Menu::CAPABILITY ) ) {
			wp_die( esc_html__( 'You do not have permission to perform this action.', 'revenuza-revenue-automation' ) );
		}

		check_admin_referer( 'revenuza_refresh_templates', '_revenuza_templates_nonce' );

		$service  = new TemplateSyncService();
		$response = $service->refresh_templates();

		$redirect_url = add_query_arg(
			array(
				'page'       => 'revenuza-templates',
				'revenuza_notice' => $response->success ? 'templates_refreshed' : 'refresh_failed',
				'revenuza_msg'    => rawurlencode( $response->get_admin_message() ),
			),
			admin_url( 'admin.php' )
		);

		Helpers::redirect_and_exit( $redirect_url );
	}

	/**
	 * Handle saving order notification settings.
	 *
	 * @return void
	 */
	public function handle_save_order_notifications(): void {
		if ( ! current_user_can( Menu::CAPABILITY ) ) {
			wp_die( esc_html__( 'You do not have permission to perform this action.', 'revenuza-revenue-automation' ) );
		}

		check_admin_referer( 'revenuza_save_order_notifications', '_revenuza_templates_nonce' );

		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- nonce checked above.
		$enabled = isset( $_POST['revenuza_order_notifications_enabled'] ) && 'yes' === $_POST['revenuza_order_notifications_enabled'] ? 'yes' : 'no';
		update_option( OrderNotificationSettings::OPTION_ENABLED, $enabled, false );

		// phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- sanitized via OrderNotificationSettings::sanitize_settings().
		$events = isset( $_POST['revenuza_events'] ) && is_array( $_POST['revenuza_events'] )
			// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
			? OrderNotificationSettings::sanitize_settings( wp_unslash( $_POST['revenuza_events'] ) )
			: array();

		$redirect_url = add_query_arg(
			array(
				'page'       => 'revenuza-templates',
				'revenuza_notice' => 'notifications_saved',
			),
			admin_url( 'admin.php' )
		);

		Helpers::redirect_and_exit( $redirect_url );
	}
}
