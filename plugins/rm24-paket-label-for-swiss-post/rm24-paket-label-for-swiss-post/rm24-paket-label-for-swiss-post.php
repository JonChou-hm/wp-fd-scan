<?php
/**
 * Plugin Name:          RM24 Paket-Label for Swiss Post
 * Plugin URI:           https://rm24.ch/produkt/rm24-paket-label-for-swiss-post/
 * Description:          Print address labels for your WooCommerce orders on A4 label sheets – single or for many orders at once, with free start position for partly used sheets.
 * Version:              1.1.2
 * Requires at least:    6.2
 * Requires PHP:         7.4
 * Requires Plugins:     woocommerce
 * WC requires at least: 7.0
 * WC tested up to:      11.3
 * Author:               RM24 | Roger Roth (rm24.ch)
 * Author URI:           https://rm24.ch
 * License:              GPL-2.0+
 * License URI:          https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:          rm24-paket-label-for-swiss-post
 * Domain Path:          /languages
 *
 * @package RM24_Paket_Label_For_Swiss_Post
 */

defined( 'ABSPATH' ) || exit;

define( 'RM24_SPL_VERSION', '1.1.2' );
define( 'RM24_SPL_FILE', __FILE__ );
define( 'RM24_SPL_URL', plugin_dir_url( __FILE__ ) );
define( 'RM24_SPL_PRO_URL', 'https://rm24.ch/produkt/rm24-paket-label-for-swiss-post/' );

require_once __DIR__ . '/lib/rm24-hub/loader.php';
require_once __DIR__ . '/includes/class-rm24-spl-pdf.php';
require_once __DIR__ . '/includes/class-rm24-spl-settings.php';
require_once __DIR__ . '/includes/class-rm24-spl-labels.php';
require_once __DIR__ . '/includes/class-rm24-spl-orders.php';

/**
 * Translations.
 */
function rm24_spl_load_textdomain() {
	load_plugin_textdomain( 'rm24-paket-label-for-swiss-post', false, dirname( plugin_basename( __FILE__ ) ) . '/languages' ); // phpcs:ignore PluginCheck.CodeAnalysis.DiscouragedFunctions.load_plugin_textdomainFound -- Bundled translations.
}
add_action( 'init', 'rm24_spl_load_textdomain' );

/**
 * Compatible with WooCommerce order storage (HPOS).
 */
function rm24_spl_declare_compatibility() {
	if ( class_exists( '\Automattic\WooCommerce\Utilities\FeaturesUtil' ) ) {
		\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'custom_order_tables', __FILE__, true );
	}
}
add_action( 'before_woocommerce_init', 'rm24_spl_declare_compatibility' );

if ( is_admin() ) {
	RM24_SPL_Settings::init();
	RM24_SPL_Orders::init();
}
