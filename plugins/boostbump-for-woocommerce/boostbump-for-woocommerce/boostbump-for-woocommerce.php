<?php
/**
 * Plugin Name: BoostBump – Checkout Upsells & Order Bumps for WooCommerce
 * Description: One-click checkout order bumps for WooCommerce. Works with the classic checkout and the Checkout block, with built-in revenue analytics.
 * Version: 1.0.0
 * Author: SuiteWaveLabs
 * Author URI: https://profiles.wordpress.org/suitewavelabs/
 * Text Domain: boostbump-for-woocommerce
 * Domain Path: /languages
 * Requires at least: 6.2
 * Requires PHP: 7.4
 * Requires Plugins: woocommerce
 * WC requires at least: 8.0
 * WC tested up to: 10.3
 * License: GPLv2 or later
 * License URI: https://www.gnu.org/licenses/gpl-2.0.html
 *
 * @package SuiteWaveLabs\BoostBump
 */

namespace SuiteWaveLabs\BoostBump;

// Prevent direct script access.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// Plugin constants.
define( 'BOOSTBUMP_VERSION', '1.0.0' );
define( 'BOOSTBUMP_FILE', __FILE__ );
define( 'BOOSTBUMP_PATH', plugin_dir_path( __FILE__ ) );
define( 'BOOSTBUMP_URL', plugin_dir_url( __FILE__ ) );
define( 'BOOSTBUMP_BASENAME', plugin_basename( __FILE__ ) );

// Register autoloader.
if ( file_exists( BOOSTBUMP_PATH . 'vendor/autoload.php' ) ) {
	require_once BOOSTBUMP_PATH . 'vendor/autoload.php';
} else {
	require_once BOOSTBUMP_PATH . 'includes/Autoloader.php';
	Autoloader::register( BOOSTBUMP_PATH . 'includes/' );
}

/**
 * Declare WooCommerce HPOS compatibility.
 */
add_action(
	'before_woocommerce_init',
	function () {
		if ( class_exists( \Automattic\WooCommerce\Utilities\FeaturesUtil::class ) ) {
			\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'custom_order_tables', __FILE__, true );
			\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'cart_checkout_blocks', __FILE__, true );
		}
	}
);

/**
 * Check requirements and initialize the plugin.
 */
function boostbump_init() {
	// Check if WooCommerce is active.
	if ( ! class_exists( 'WooCommerce' ) ) {
		add_action( 'admin_notices', __NAMESPACE__ . '\\boostbump_woocommerce_missing_notice' );
		return;
	}

	// Bootstrap the plugin core.
	Plugin::instance();
}
add_action( 'plugins_loaded', __NAMESPACE__ . '\\boostbump_init' );

/**
 * Admin notice when WooCommerce is inactive.
 */
function boostbump_woocommerce_missing_notice() {
	if ( ! current_user_can( 'activate_plugins' ) && ! current_user_can( 'install_plugins' ) ) {
		return;
	}

	$install_url  = wp_nonce_url(
		self_admin_url( 'update.php?action=install-plugin&plugin=woocommerce' ),
		'install-plugin_woocommerce'
	);
	$activate_url = wp_nonce_url(
		self_admin_url( 'plugins.php?action=activate&plugin=woocommerce/woocommerce.php&plugin_status=all&paged=1&s' ),
		'activate-plugin_woocommerce/woocommerce.php'
	);
	?>
	<div class="notice notice-error">
		<p>
			<strong><?php esc_html_e( 'BoostBump for WooCommerce', 'boostbump-for-woocommerce' ); ?></strong>
			<?php esc_html_e( 'requires WooCommerce to be installed and active.', 'boostbump-for-woocommerce' ); ?>
			<?php if ( file_exists( WP_PLUGIN_DIR . '/woocommerce/woocommerce.php' ) ) : ?>
				<?php if ( current_user_can( 'activate_plugins' ) ) : ?>
					<a href="<?php echo esc_url( $activate_url ); ?>" class="button button-primary">
						<?php esc_html_e( 'Activate WooCommerce', 'boostbump-for-woocommerce' ); ?>
					</a>
				<?php endif; ?>
			<?php elseif ( current_user_can( 'install_plugins' ) ) : ?>
				<a href="<?php echo esc_url( $install_url ); ?>" class="button button-primary">
					<?php esc_html_e( 'Install WooCommerce', 'boostbump-for-woocommerce' ); ?>
				</a>
			<?php endif; ?>
		</p>
	</div>
	<?php
}

/**
 * Plugin activation hook.
 */
register_activation_hook( __FILE__, array( Plugin::class, 'activate' ) );

/**
 * Plugin deactivation hook.
 */
register_deactivation_hook( __FILE__, array( Plugin::class, 'deactivate' ) );
