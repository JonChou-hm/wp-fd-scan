<?php
/**
 * Plugin Name:          Sim0 GPSR Product Safety Info for WooCommerce
 * Description:          Add manufacturer, EU responsible person, product identifier and safety information to WooCommerce products and show it in a product page tab.
 * Version:              1.0.5
 * Author:               Joe Simo
 * Text Domain:          sim0-product-safety-info-for-woocommerce
 * Requires at least:    6.5
 * Requires PHP:         7.4
 * Requires Plugins:     woocommerce
 * WC requires at least: 8.5
 * WC tested up to:      11.3
 * License:              GPL-2.0-or-later
 * License URI:          https://www.gnu.org/licenses/gpl-2.0.html
 *
 * @package Product_Safety_Info_GPSR
 */

defined( 'ABSPATH' ) || exit;

define( 'PSIGPSR_VERSION', '1.0.5' );
define( 'PSIGPSR_FILE', __FILE__ );
define( 'PSIGPSR_PATH', plugin_dir_path( __FILE__ ) );
define( 'PSIGPSR_URL', plugin_dir_url( __FILE__ ) );

require_once PSIGPSR_PATH . 'includes/class-psigpsr-fields.php';
require_once PSIGPSR_PATH . 'includes/class-psigpsr-data.php';
require_once PSIGPSR_PATH . 'includes/class-psigpsr-admin.php';
require_once PSIGPSR_PATH . 'includes/class-psigpsr-settings.php';
require_once PSIGPSR_PATH . 'includes/class-psigpsr-onboarding.php';
require_once PSIGPSR_PATH . 'includes/class-psigpsr-frontend.php';
require_once PSIGPSR_PATH . 'includes/class-psigpsr-plugin.php';

add_action(
	'before_woocommerce_init',
	static function () {
		if ( class_exists( \Automattic\WooCommerce\Utilities\FeaturesUtil::class ) ) {
			\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'custom_order_tables', __FILE__, true );
			\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'cart_checkout_blocks', __FILE__, true );
		}
	}
);

// Start on init, not plugins_loaded, so translated field labels are not loaded too early (WordPress 6.7+).
add_action( 'init', array( 'PSIGPSR_Plugin', 'init' ), 5 );
