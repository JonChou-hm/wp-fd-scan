<?php
/*
 * Plugin Name: LibraX Invoice
 * Plugin URI: https://wordpress.org/plugins/librax-invoice/
 * Requires Plugins: woocommerce
 * Description: Professional, fast PDF invoices, proforma invoices, packing slips, and credit notes for WooCommerce.
 * Version: 1.0.5
 * Author: LibraX
 * Author URI: https://librax.net
 * Contributors: libraxnet
 * Text Domain: librax-invoice
 * License: GPLv2 or later
 * License URI: https://gnu.org
 * Domain Path: /languages
*/

if ( ! defined( 'ABSPATH' ) ) exit;

define( 'LIBRAX_INVOICE_PATH', plugin_dir_path( __FILE__ ) );
define( 'LIBRAX_INVOICE_URL', plugin_dir_url( __FILE__ ) );

require_once LIBRAX_INVOICE_PATH . 'includes/class-librax-invoice-plugin.php';

// Version
$librax_invoice_data = get_file_data( __FILE__, array( 'Version' => 'Version' ) );
define( 'LIBRAX_INVOICE_VERSION', $librax_invoice_data['Version'] );

// Startup plugin
add_action( 'plugins_loaded', function() {
    Librax_Invoice_Plugin::instance();
});

//Setting
add_filter('plugin_action_links_' . plugin_basename(__FILE__), function($links) {
    $url = admin_url('admin.php?page=librax-invoice');
    array_unshift(
        $links,
        '<a href="' . esc_url($url) . '">' . __('Settings', 'librax-invoice') . '</a>'
    );
    return $links;
});

//Plugin Activation
register_activation_hook( __FILE__, function() {

    $endpoints = new Librax_Invoice_Endpoints( null ); 
    $endpoints->add_rewrite();

    flush_rewrite_rules();
});

//Plugin Deactivation
register_deactivation_hook( __FILE__, function() {

    flush_rewrite_rules();
});


