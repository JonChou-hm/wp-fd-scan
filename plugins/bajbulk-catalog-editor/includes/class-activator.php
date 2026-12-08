<?php
/**
 * Plugin activator and deactivator.
 *
 * @package BajBulk\CatalogEditor
 */

namespace BajBulk;

defined( 'ABSPATH' ) || exit;

if ( ! class_exists( 'BajBulk\Activator', false ) ) {

/**
 * Class Activator
 */
class Activator {

	/**
	 * Plugin activation.
	 */
	public static function activate() {
		self::set_default_options();
		update_option( 'bajbulk_version', BAJBULK_VERSION );
		flush_rewrite_rules();
	}

	/**
	 * Plugin deactivation.
	 */
	public static function deactivate() {
		flush_rewrite_rules();
	}

	/**
	 * Set default plugin options.
	 */
	private static function set_default_options() {
		$defaults = array(
			'bajbulk_products_per_page'     => 25,
			'bajbulk_low_stock_threshold'   => 5,
			'bajbulk_csv_delimiter'         => ',',
			'bajbulk_default_export_fields' => array(
				'name', 'sku', 'regular_price', 'sale_price', 'stock_quantity',
				'stock_status', 'categories', 'tags', 'status', 'weight',
				'length', 'width', 'height', 'description', 'short_description',
			),
		);

		foreach ( $defaults as $key => $value ) {
			if ( false === get_option( $key ) ) {
				update_option( $key, $value );
			}
		}
	}

	/**
	 * Check for version upgrades.
	 */
	public static function maybe_upgrade() {
		$installed_version = get_option( 'bajbulk_version', '0' );
		if ( version_compare( $installed_version, BAJBULK_VERSION, '<' ) ) {
			self::set_default_options();
			update_option( 'bajbulk_version', BAJBULK_VERSION );
		}
	}
}
}
