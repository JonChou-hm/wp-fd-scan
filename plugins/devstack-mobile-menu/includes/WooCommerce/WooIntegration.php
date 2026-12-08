<?php
/**
 * DS Mobile Menu — WooCommerce Integration
 *
 * All WooCommerce-specific code is isolated in this class so it only loads
 * when WooCommerce is detected. Declares HPOS compatibility.
 *
 * @package DSMobileMenu\WooCommerce
 * @since   1.0.0
 */

declare( strict_types=1 );

namespace DSMobileMenu\WooCommerce;

defined( 'ABSPATH' ) || exit;

/**
 * WooCommerce integration controller.
 *
 * @package DSMobileMenu\WooCommerce
 * @since   1.0.0
 */
class WooIntegration {

	/**
	 * Check whether WooCommerce and its cart are available.
	 *
	 * @since  1.0.0
	 * @return bool
	 */
	public static function is_wc_available(): bool {
		return class_exists( 'WooCommerce' )
			&& function_exists( 'WC' )
			&& WC()->cart !== null;
	}
}
