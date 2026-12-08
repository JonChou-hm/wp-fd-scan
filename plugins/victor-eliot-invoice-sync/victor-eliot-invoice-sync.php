<?php
/**
 * Plugin Name: Victor Eliot Invoice Sync for Doklad.ai
 * Plugin URI: https://doklad.ai/
 * Description: Production-ready Doklad.ai invoicing for WooCommerce with invoices, proformas, credit notes, payment sync, secure PDFs, bulk actions, and retries.
 * Version: 1.0.2
 * Requires at least: 6.5
 * Requires PHP: 7.4
 * Requires Plugins: woocommerce
 * Author: Victor Eliot
 * Author URI: https://victoreliot.com/
 * License: GPLv2 or later
 * License URI: https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain: victor-eliot-invoice-sync
 * Domain Path: /languages
 *
 * @package VictorEliotInvoiceSync
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'VEDAIS_VERSION', '1.0.2' );
define( 'VEDAIS_FILE', __FILE__ );
define( 'VEDAIS_PATH', plugin_dir_path( __FILE__ ) );
define( 'VEDAIS_OPTION_NAME', 'vedais_options' );
define( 'VEDAIS_LOG_SOURCE', 'vedais' );
define( 'VEDAIS_DOCUMENT_ORDER_OPTION_PREFIX', 'vedais_document_order_' );
define( 'VEDAIS_META_DOCUMENTS', '_vedais_documents' );
define( 'VEDAIS_META_CUSTOMER_ID', '_vedais_customer_id' );
define( 'VEDAIS_META_LAST_ERROR', '_vedais_last_error' );
define( 'VEDAIS_META_LAST_PAYLOAD_HASH', '_vedais_last_payload_hash' );

/**
 * Register bundled fallback translations in /languages for WP 6.5+ JIT loading.
 */
function vedais_register_textdomain() {
	global $wp_textdomain_registry, $l10n;

	if ( isset( $wp_textdomain_registry ) && is_object( $wp_textdomain_registry ) && method_exists( $wp_textdomain_registry, 'set_custom_path' ) ) {
		$wp_textdomain_registry->set_custom_path( 'victor-eliot-invoice-sync', VEDAIS_PATH . 'languages' );
		if ( isset( $l10n['victor-eliot-invoice-sync'] ) && $l10n['victor-eliot-invoice-sync'] instanceof NOOP_Translations ) {
			unset( $l10n['victor-eliot-invoice-sync'] );
		}
	}
}
add_action( 'init', 'vedais_register_textdomain', 1 );

/**
 * Human-readable localized label for a Doklad.ai document status.
 *
 * @param string $status Raw status code.
 * @return string
 */
function vedais_document_status_label( $status ) {
	$status = sanitize_key( (string) $status );
	$labels = array(
		'draft'     => __( 'Draft', 'victor-eliot-invoice-sync' ),
		'issued'    => __( 'Issued', 'victor-eliot-invoice-sync' ),
		'sent'      => __( 'Sent', 'victor-eliot-invoice-sync' ),
		'paid'      => __( 'Paid', 'victor-eliot-invoice-sync' ),
		'overdue'   => __( 'Overdue', 'victor-eliot-invoice-sync' ),
		'cancelled' => __( 'Cancelled', 'victor-eliot-invoice-sync' ),
	);

	return isset( $labels[ $status ] ) ? $labels[ $status ] : $status;
}

/**
 * Declare WooCommerce compatibility before WooCommerce initializes.
 */
function vedais_declare_woocommerce_features() {
	if ( class_exists( '\\Automattic\\WooCommerce\\Utilities\\FeaturesUtil' ) ) {
		\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'custom_order_tables', VEDAIS_FILE, true );
	}
}
add_action( 'before_woocommerce_init', 'vedais_declare_woocommerce_features' );

require_once VEDAIS_PATH . 'includes/class-vedais-api-client.php';
require_once VEDAIS_PATH . 'includes/class-vedais-sync-mapper.php';
require_once VEDAIS_PATH . 'includes/class-vedais-plugin.php';

/**
 * Get the plugin singleton.
 *
 * @return VEDAIS_Plugin
 */
function vedais_plugin() {
	return VEDAIS_Plugin::instance();
}

vedais_plugin();
