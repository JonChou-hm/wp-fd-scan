<?php
/**
 * Sidrena source file.
 *
 * @package Sidrena
 * @author brendigo
 * @link https://brendigo.com/sidrene-cijene/
 * @see https://brendigo.com/
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! defined( 'SIDRENA_VERSION' ) || ! defined( 'SIDRENA_EDITION' ) || ! defined( 'SIDRENA_FILE' ) || ! defined( 'SIDRENA_DIR' ) || ! defined( 'SIDRENA_URL' ) ) {
	return;
}

require_once SIDRENA_DIR . 'includes/class-sidrena-utils.php';
require_once SIDRENA_DIR . 'includes/class-sidrena-price-rules.php';
require_once SIDRENA_DIR . 'includes/class-sidrena-activator.php';
require_once SIDRENA_DIR . 'includes/class-sidrena-audit.php';
require_once SIDRENA_DIR . 'includes/class-sidrena-validation.php';
require_once SIDRENA_DIR . 'includes/class-sidrena-site-health.php';
require_once SIDRENA_DIR . 'includes/class-sidrena-cli.php';
require_once SIDRENA_DIR . 'includes/class-sidrena-service-history.php';
require_once SIDRENA_DIR . 'includes/class-sidrena-services.php';
require_once SIDRENA_DIR . 'includes/class-sidrena-pricelist.php';
require_once SIDRENA_DIR . 'includes/class-sidrena-rest.php';
require_once SIDRENA_DIR . 'includes/class-sidrena-public.php';

// This WordPress.org package is the WooCommerce edition only. Keep the
// runtime dependency graph explicit and limited to files shipped in this ZIP.
require_once SIDRENA_DIR . 'includes/class-sidrena-bulk.php';
require_once SIDRENA_DIR . 'includes/class-sidrena-history.php';
require_once SIDRENA_DIR . 'includes/class-sidrena-location-data.php';
require_once SIDRENA_DIR . 'includes/class-sidrena-location-history.php';
require_once SIDRENA_DIR . 'includes/class-sidrena-products.php';
require_once SIDRENA_DIR . 'includes/class-sidrena-woo-import-export.php';
require_once SIDRENA_DIR . 'includes/class-sidrena-compatibility.php';

require_once SIDRENA_DIR . 'includes/class-sidrena-admin.php';
require_once SIDRENA_DIR . 'includes/class-sidrena-admin-ux.php';
require_once SIDRENA_DIR . 'includes/class-sidrena-admin-menu.php';
require_once SIDRENA_DIR . 'includes/class-sidrena-plugin.php';

if ( ! function_exists( 'sidrena_cijena' ) ) {
	/**
	 * Theme/template helper for the active Sidrena edition.
	 *
	 * @param mixed $product Product reference or current WooCommerce product.
	 */
	function sidrena_cijena( $product = null ) {
		if ( ! Sidrena_Utils::is_woocommerce_active() ) {
			return;
		}
		if ( is_numeric( $product ) ) {
			$product = wc_get_product( absint( $product ) );
		}
		Sidrena_Products::instance()->action_output( $product );
	}
}

register_activation_hook( SIDRENA_FILE, array( 'Sidrena_Activator', 'activate' ) );
register_deactivation_hook( SIDRENA_FILE, array( 'Sidrena_Activator', 'deactivate' ) );

if ( Sidrena_Utils::is_woocommerce_edition() ) {
	add_action(
		'before_woocommerce_init',
		static function () {
			if ( class_exists( '\\Automattic\\WooCommerce\\Utilities\\FeaturesUtil' ) ) {
				\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'custom_order_tables', SIDRENA_FILE, true );
			}
		}
	);
}

add_action(
	'plugins_loaded',
	static function () {
		if ( Sidrena_Utils::is_woocommerce_edition() && ! Sidrena_Utils::woocommerce_runtime_available() ) {
			// WordPress 6.6+ enforces the declared Requires Plugins dependency.
			// Keep an explicit runtime/version guard too, because Requires Plugins
			// does not enforce this extension's minimum WooCommerce version.
			add_action(
				'admin_notices',
				static function () {
					if ( ! current_user_can( 'activate_plugins' ) ) {
						return;
					}

					$minimum = defined( 'SIDRENA_WC_MIN_VERSION' ) ? (string) SIDRENA_WC_MIN_VERSION : '8.0';
					if ( defined( 'WC_VERSION' ) && version_compare( (string) WC_VERSION, $minimum, '<' ) ) {
						$message = sprintf(
							/* translators: 1: minimum supported WooCommerce version, 2: detected WooCommerce version. */
							esc_html__( 'Brendigo Sidrena Cijena zahtijeva WooCommerce %1$s ili noviji. Trenutačno je aktivan WooCommerce %2$s.', 'brendigo-sidrena-cijena' ),
							esc_html( $minimum ),
							esc_html( (string) WC_VERSION )
						);
					} else {
						$message = esc_html__( 'Brendigo Sidrena Cijena zahtijeva aktivan i ispravno učitan WooCommerce.', 'brendigo-sidrena-cijena' );
					}

					echo '<div class="notice notice-error"><p>' . wp_kses_post( $message ) . '</p></div>';
				}
			);
			return;
		}

		Sidrena_Plugin::instance()->run();
	},
	20
);

add_action(
	'init',
	static function () {
		Sidrena_Activator::maybe_upgrade();
	},
	1
);
