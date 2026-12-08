<?php
/**
 * Admin wiring.
 *
 * @package Webkul\SalesforceConnector
 */

namespace Webkul\SalesforceConnector\Admin;

defined( 'ABSPATH' ) || exit;

/**
 * Registers admin-only services.
 */
class Admin_Bootstrap {

	/**
	 * Hook.
	 */
	public function register() {
		( new Admin_Menu() )->register();
		( new Assets() )->register();
		( new Order_Metabox() )->register();
		( new Notices() )->register();
		( new Admin_Actions() )->register();

		add_filter( 'woocommerce_get_settings_pages', array( $this, 'settings_page' ) );
		add_filter( 'plugin_action_links_' . WKSFC_BASENAME, array( $this, 'action_links' ) );
	}

	/**
	 * Add the WooCommerce settings tab.
	 *
	 * @param array $pages Pages.
	 * @return array
	 */
	public function settings_page( $pages ) {
		$pages[] = new WC_Settings_Tab();
		return $pages;
	}

	/**
	 * Plugin row links.
	 *
	 * @param array $links Links.
	 * @return array
	 */
	public function action_links( $links ) {
		$extra    = array(
			'<a href="' . esc_url( admin_url( 'admin.php?page=wksfc' ) ) . '">' . esc_html__( 'Dashboard', 'webkul-commerce-sync-for-salesforce-and-woocommerce' ) . '</a>',
			'<a href="' . esc_url( admin_url( 'admin.php?page=wc-settings&tab=wksfc' ) ) . '">' . esc_html__( 'Accounts', 'webkul-commerce-sync-for-salesforce-and-woocommerce' ) . '</a>',
		);
		$activate = Assets::pro_activate_url();
		if ( $activate ) {
			$extra[] = '<a href="' . esc_url( $activate ) . '">' . esc_html__( 'Activate Pro', 'webkul-commerce-sync-for-salesforce-and-woocommerce' ) . '</a>';
		} elseif ( ! wksfc_is_pro_active() ) {
			$extra[] = '<a href="' . esc_url( Assets::upgrade_url() ) . '" target="_blank" rel="noopener">' . esc_html__( 'Get Pro', 'webkul-commerce-sync-for-salesforce-and-woocommerce' ) . '</a>';
		}
		return array_merge( $extra, $links );
	}
}
