<?php
/**
 * WooCommerce compatibility declarations.
 *
 * @package Sanestly\ConditionManager
 */

namespace Sanestly\ConditionManager\Infrastructure;

defined( 'ABSPATH' ) || exit;

/**
 * Declares feature compatibility via public WooCommerce APIs only.
 */
final class Compatibility {

	/**
	 * Register before WooCommerce initializes features.
	 *
	 * @return void
	 */
	public static function register() {
		add_action( 'before_woocommerce_init', array( __CLASS__, 'declare_features' ) );
		Multilingual::register();
	}

	/**
	 * Declare HPOS compatibility (plugin does not touch orders).
	 *
	 * @return void
	 */
	public static function declare_features() {
		if ( ! class_exists( '\Automattic\WooCommerce\Utilities\FeaturesUtil' ) ) {
			return;
		}
		\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'custom_order_tables', SNCM_FILE, true );
	}
}
