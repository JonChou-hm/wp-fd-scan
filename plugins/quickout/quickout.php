<?php
/**
 * Plugin Name:       Quickout
 * Plugin URI:        https://saifbrand.com/quickout
 * Description:       Lightweight funnel & checkout builder for WooCommerce. Design landing pages in Elementor or Gutenberg and drop in a fully customizable checkout — a fast, focused alternative to CartFlows.
 * Version:           1.4.1
 * Requires at least: 6.0
 * Requires PHP:      7.4
 * WC requires at least: 6.0
 * Author:            SaifBrand
 * Author URI:        https://saifbrand.com
 * License:           GPL-2.0+
 * License URI:       http://www.gnu.org/licenses/gpl-2.0.txt
 * Text Domain:       quickout
 * Domain Path:       /languages
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit; // No direct access.
}

define( 'QUICKOUT_VERSION', '1.4.1' );
define( 'QUICKOUT_FILE', __FILE__ );
define( 'QUICKOUT_PATH', plugin_dir_path( __FILE__ ) );
define( 'QUICKOUT_URL', plugin_dir_url( __FILE__ ) );
define( 'QUICKOUT_BASENAME', plugin_basename( __FILE__ ) );

/**
 * Freemius must be loaded before any other plugin code so its `plan_type`
 * checks (quickout_fs()->is__premium_only()) are available everywhere below.
 * See includes/class-quickout-freemius.php for setup instructions.
 */
require_once QUICKOUT_PATH . 'includes/class-quickout-freemius.php';

/**
 * Bail out early if WooCommerce isn't active — Quickout has nothing to do
 * without it, and loading the rest would just throw fatal errors on missing
 * WC classes.
 */
function quickout_woocommerce_missing_notice() {
	?>
	<div class="notice notice-error">
		<p><?php esc_html_e( 'Quickout requires WooCommerce to be installed and active.', 'quickout' ); ?></p>
	</div>
	<?php
}

function quickout_bootstrap() {
	if ( ! class_exists( 'WooCommerce' ) ) {
		add_action( 'admin_notices', 'quickout_woocommerce_missing_notice' );
		return;
	}

	require_once QUICKOUT_PATH . 'includes/class-quickout-core.php';
	Quickout_Core::instance();
}
add_action( 'plugins_loaded', 'quickout_bootstrap', 20 );

register_activation_hook( QUICKOUT_FILE, 'quickout_activate' );
function quickout_activate() {
	require_once QUICKOUT_PATH . 'includes/class-quickout-funnel-cpt.php';
	require_once QUICKOUT_PATH . 'includes/class-quickout-limits.php';
	require_once QUICKOUT_PATH . 'includes/class-quickout-step-cpt.php';
	Quickout_Funnel_CPT::register_post_type();
	Quickout_Step_CPT::register_post_type();
	flush_rewrite_rules();
}

register_deactivation_hook( QUICKOUT_FILE, 'quickout_deactivate' );
function quickout_deactivate() {
	flush_rewrite_rules();
}
