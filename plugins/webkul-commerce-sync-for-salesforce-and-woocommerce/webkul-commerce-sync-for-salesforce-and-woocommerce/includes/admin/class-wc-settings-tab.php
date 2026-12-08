<?php
/**
 * WooCommerce → Settings → Salesforce Integration tab.
 *
 * @package Webkul\SalesforceConnector
 */

namespace Webkul\SalesforceConnector\Admin;

use Webkul\SalesforceConnector\Core\Capabilities;

defined( 'ABSPATH' ) || exit;

if ( ! class_exists( '\WC_Settings_Page', false ) ) {
	return;
}

/**
 * Account management tab (React). The WooCommerce save button is hidden; the app saves via REST.
 */
class WC_Settings_Tab extends \WC_Settings_Page {

	/**
	 * Constructor.
	 */
	public function __construct() {
		$this->id    = 'wksfc';
		$this->label = __( 'Salesforce Integration', 'webkul-commerce-sync-for-salesforce-and-woocommerce' );
		parent::__construct();
	}

	/**
	 * Render.
	 */
	public function output() {
		$GLOBALS['hide_save_button'] = true; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited, WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- WooCommerce API.
		if ( ! Capabilities::current_user_can() ) {
			echo '<p>' . esc_html__( 'You are not allowed to manage Salesforce accounts.', 'webkul-commerce-sync-for-salesforce-and-woocommerce' ) . '</p>';
			return;
		}
		echo '<div id="wksfc-settings-root" class="wksfc-settings-root"><p class="wksfc-loading">' . esc_html__( 'Loading…', 'webkul-commerce-sync-for-salesforce-and-woocommerce' ) . '</p></div>';
	}

	/**
	 * No WooCommerce-managed settings to save.
	 */
	public function save() {}
}
