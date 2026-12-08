<?php
/**
 * WooCommerce presence guard.
 *
 * @package Sanestly\ConditionManager
 */

namespace Sanestly\ConditionManager\Infrastructure;

defined( 'ABSPATH' ) || exit;

/**
 * Detects whether WooCommerce is active enough to boot services.
 */
final class WooCommerceGuard {

	/**
	 * @return bool
	 */
	public function is_woocommerce_active() {
		return class_exists( 'WooCommerce' ) && function_exists( 'WC' );
	}
}
