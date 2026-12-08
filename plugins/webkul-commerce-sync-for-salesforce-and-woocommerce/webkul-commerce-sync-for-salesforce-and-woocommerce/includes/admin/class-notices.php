<?php
/**
 * Admin notices.
 *
 * @package Webkul\SalesforceConnector
 */

namespace Webkul\SalesforceConnector\Admin;

use Webkul\SalesforceConnector\Core\Capabilities;

defined( 'ABSPATH' ) || exit;

/**
 * Setup, legacy-plugin and extension compatibility notices.
 */
class Notices {

	/**
	 * Hook.
	 */
	public function register() {
		add_action( 'admin_notices', array( $this, 'render' ) );
	}

	/**
	 * Render.
	 */
	public function render() {
		if ( ! Capabilities::current_user_can() || Admin_Menu::is_page( Admin_Menu::WIZARD_SLUG ) ) {
			return;
		}
		$screen = get_current_screen();
		$ours   = Admin_Menu::is_page( Admin_Menu::SLUG ) || ( $screen && in_array( $screen->id, array( 'plugins', 'woocommerce_page_wc-settings' ), true ) );

		foreach ( wksfc()->extensions()->rejected() as $error ) {
			echo '<div class="notice notice-error"><p><strong>' . esc_html__( 'Webkul Commerce Data Sync for Salesforce and WooCommerce', 'webkul-commerce-sync-for-salesforce-and-woocommerce' ) . ':</strong> ' . esc_html( $error->get_error_message() ) . '</p></div>';
		}

		if ( class_exists( 'WooSfRest' ) && $ours ) {
			echo '<div class="notice notice-warning"><p><strong>' . esc_html__( 'Webkul Commerce Data Sync for Salesforce and WooCommerce', 'webkul-commerce-sync-for-salesforce-and-woocommerce' ) . ':</strong> ' .
				esc_html__( 'The previous "WooCommerce Salesforce Connector" (v4) plugin is still active. Automatic sync of the new connector is paused so records are not sent twice. Import your previous settings, then deactivate the old plugin.', 'webkul-commerce-sync-for-salesforce-and-woocommerce' ) .
				' <a href="' . esc_url( admin_url( 'admin.php?page=wksfc#/settings/migration' ) ) . '">' . esc_html__( 'Import previous settings', 'webkul-commerce-sync-for-salesforce-and-woocommerce' ) . '</a></p></div>';
		}

		if ( ! get_option( 'wksfc_wizard_state' ) && $ours && ! wksfc()->accounts()->all() ) {
			echo '<div class="notice notice-info"><p><strong>' . esc_html__( 'Webkul Commerce Data Sync for Salesforce and WooCommerce is almost ready.', 'webkul-commerce-sync-for-salesforce-and-woocommerce' ) . '</strong> ' .
				esc_html__( 'Connect your Salesforce org in a few steps.', 'webkul-commerce-sync-for-salesforce-and-woocommerce' ) .
				' <a class="button button-primary" style="margin-left:8px" href="' . esc_url( admin_url( 'admin.php?page=' . Admin_Menu::WIZARD_SLUG ) ) . '">' . esc_html__( 'Run the setup wizard', 'webkul-commerce-sync-for-salesforce-and-woocommerce' ) . '</a></p></div>';
		}
	}
}
