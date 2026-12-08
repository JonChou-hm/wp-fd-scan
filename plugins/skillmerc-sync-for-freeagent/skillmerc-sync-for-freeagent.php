<?php
/**
 * Plugin Name:       Skillmerc Sync for FreeAgent
 * Description:       Sends paid WooCommerce orders to FreeAgent: finds or creates the contact, creates an invoice with VAT per line and a shipping line, marks it as sent and records the payment so it shows as paid.
 * Version:           0.1.0
 * Requires at least: 6.2
 * Requires PHP:      7.4
 * Requires Plugins:  woocommerce
 * Author:            SKILLMERC
 * Author URI:        https://profiles.wordpress.org/skillmerc/
 * License:           GPLv2 or later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       skillmerc-sync-for-freeagent
 * Domain Path:       /languages
 * WC requires at least: 7.0
 * WC tested up to:   11.1
 *
 * @package SKM_SFA
 */

defined( 'ABSPATH' ) || exit;

define( 'SKM_SFA_VERSION', '0.1.0' );
define( 'SKM_SFA_FILE', __FILE__ );
define( 'SKM_SFA_DIR', plugin_dir_path( __FILE__ ) );

require_once SKM_SFA_DIR . 'includes/class-skm-sfa-logger.php';
require_once SKM_SFA_DIR . 'includes/class-skm-sfa-oauth.php';
require_once SKM_SFA_DIR . 'includes/class-skm-sfa-api.php';
require_once SKM_SFA_DIR . 'includes/class-skm-sfa-sync.php';
require_once SKM_SFA_DIR . 'includes/class-skm-sfa-settings.php';

/**
 * Declare compatibility with WooCommerce High-Performance Order Storage.
 */
function skm_sfa_declare_hpos() {
	if ( class_exists( '\Automattic\WooCommerce\Utilities\FeaturesUtil' ) ) {
		\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'custom_order_tables', SKM_SFA_FILE, true );
	}
}
add_action( 'before_woocommerce_init', 'skm_sfa_declare_hpos' );

/**
 * Boot the plugin once WooCommerce is loaded.
 */
function skm_sfa_boot() {
	if ( ! class_exists( 'WooCommerce' ) ) {
		return;
	}
	SKM_SFA_OAuth::init();
	SKM_SFA_Sync::init();
	SKM_SFA_Settings::init();
}
add_action( 'plugins_loaded', 'skm_sfa_boot', 20 );

/**
 * Add a Settings link on the Plugins screen.
 *
 * @param array $links Action links.
 * @return array
 */
function skm_sfa_action_links( $links ) {
	$url = admin_url( 'admin.php?page=wc-settings&tab=' . SKM_SFA_Settings::TAB );
	array_unshift( $links, '<a href="' . esc_url( $url ) . '">' . esc_html__( 'Settings', 'skillmerc-sync-for-freeagent' ) . '</a>' );
	return $links;
}
add_filter( 'plugin_action_links_' . plugin_basename( __FILE__ ), 'skm_sfa_action_links' );
