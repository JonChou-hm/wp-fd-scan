<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * WC Dependency Checker
 *
 * Checks if WooCommerce is enabled
 */
class WC_COS_Dependencies {

	private static $active_plugins;

	public static function init() {

		self::$active_plugins = (array) get_option( 'active_plugins', array() );

		if ( is_multisite() )
			self::$active_plugins = array_merge( self::$active_plugins, get_site_option( 'active_sitewide_plugins', array() ) );
	}

	public static function woocommerce_active_check() {

		if ( ! self::$active_plugins ) self::init();

		return in_array( 'woocommerce/woocommerce.php', self::$active_plugins ) || array_key_exists( 'woocommerce/woocommerce.php', self::$active_plugins );
	}

	public static function woocommerce_services_active_check() {

		if ( ! self::$active_plugins ) self::init();

		return in_array( 'woocommerce-services/woocommerce-services.php', self::$active_plugins ) || array_key_exists( 'woocommerce-services/woocommerce-services.php', self::$active_plugins );
	}

	/**
	 * Automattic's standalone "WooCommerce Shipping" plugin (slug
	 * woocommerce-shipping) is a different plugin from WooCommerce Services &
	 * Tax above - same publisher, unrelated slug - and it stores labels under
	 * its own meta key (see get_wcs_label_order_meta_data()). A store can have
	 * either one active, or have migrated from the old one to the new one, so
	 * this is a second, independent check rather than a replacement.
	 *
	 * @since 1.5.6
	 */
	public static function woocommerce_shipping_active_check() {

		if ( ! self::$active_plugins ) self::init();

		return in_array( 'woocommerce-shipping/woocommerce-shipping.php', self::$active_plugins ) || array_key_exists( 'woocommerce-shipping/woocommerce-shipping.php', self::$active_plugins );
	}
}