<?php
/**
 * Plugin Name:          Invoice for WooCommerce
 * Plugin URI:           https://seosthemes.com/invoice-for-woocommerce
 * Description:          Create easy PDF invoices for WooCommerce. Translatable invoice, VAT number field with VIES validation. Go to WordPress Dashboard -> Invoice, set the values and save. Then open a completed order, add an invoice number and download the invoice.
 * Version:              3.0.3
 * Author:               seosbg
 * Author URI:           https://seosthemes.com/
 * Text Domain:          invoice-for-woocommerce
 * Domain Path:          /languages
 * Requires at least:    5.8
 * Tested up to:         7.1
 * Requires PHP:         7.4
 * Requires Plugins:     woocommerce
 * WC requires at least: 6.0
 * WC tested up to:      11.2
 * License:              GPL-2.0+
 * License URI:          https://www.gnu.org/licenses/gpl-2.0.txt
 */

defined( 'ABSPATH' ) || exit;

$ifw_main_file      = __FILE__;
$ifw_plugin_version = '3.0.2';
require __DIR__ . '/includes/bootstrap.php';
