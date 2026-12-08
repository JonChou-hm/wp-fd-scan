<?php
/**
 * Plugin Name:       Alalvera for WooCommerce
 * Plugin URI:        https://alalvera.net/integrations/woocommerce
 * Description:       Continuous, independent oversight of your store's AI chatbot: shows Alalvera the public facts of your catalog (prices, availability, page links) to check its answers against. Sends nothing until you click Connect.
 * Version:           1.0.0
 * Requires at least: 7.0
 * Requires PHP:      7.4
 * Requires Plugins:  woocommerce
 * WC requires at least: 10.5
 * WC tested up to:   11.3
 * Author:            Alalvera
 * Author URI:        https://alalvera.net
 * License:           GPLv2 or later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       alalvera-for-woocommerce
 *
 * @package Alalvera_For_WooCommerce
 */

defined( 'ABSPATH' ) || exit;

define( 'ALALVERA_WC_VERSION', '1.0.0' );
define( 'ALALVERA_WC_FILE', __FILE__ );
define( 'ALALVERA_WC_DIR', plugin_dir_path( __FILE__ ) );
// The one place our server's address is written. Nothing filters it.
define( 'ALALVERA_WC_API', 'https://api.alalvera.net' );
// Where the approval page lives (the Connect button sends the admin there).
define( 'ALALVERA_WC_SITE', 'https://alalvera.net' );

require_once ALALVERA_WC_DIR . 'includes/class-options.php';
require_once ALALVERA_WC_DIR . 'includes/class-keys.php';
require_once ALALVERA_WC_DIR . 'includes/class-serializer.php';
require_once ALALVERA_WC_DIR . 'includes/class-client.php';
require_once ALALVERA_WC_DIR . 'includes/class-sync.php';
require_once ALALVERA_WC_DIR . 'includes/class-hooks.php';
require_once ALALVERA_WC_DIR . 'includes/class-proof.php';
require_once ALALVERA_WC_DIR . 'includes/class-settings.php';

/**
 * Tell WooCommerce this plugin does not touch the order tables (HPOS).
 */
function alalvera_wc_declare_hpos() {
	if ( class_exists( '\Automattic\WooCommerce\Utilities\FeaturesUtil' ) ) {
		\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'custom_order_tables', ALALVERA_WC_FILE, true );
	}
}
add_action( 'before_woocommerce_init', 'alalvera_wc_declare_hpos' );

/**
 * Start the parts once every plugin is loaded. Nothing here calls out.
 */
function alalvera_wc_boot() {
	if ( ! class_exists( 'WooCommerce' ) ) {
		return;
	}
	Alalvera_WC_Hooks::init();
	Alalvera_WC_Sync::init();
	Alalvera_WC_Proof::init();
	Alalvera_WC_Settings::init();
}
add_action( 'plugins_loaded', 'alalvera_wc_boot', 20 );

/**
 * Activation sends nothing. It only notes that a full run is due if a link exists.
 */
function alalvera_wc_activate() {
	Alalvera_WC_Sync::on_activate();
}
register_activation_hook( __FILE__, 'alalvera_wc_activate' );

/**
 * Deactivation pauses: actions off, one best-effort signed pause. The key stays.
 */
function alalvera_wc_deactivate() {
	Alalvera_WC_Sync::on_deactivate();
}
register_deactivation_hook( __FILE__, 'alalvera_wc_deactivate' );
