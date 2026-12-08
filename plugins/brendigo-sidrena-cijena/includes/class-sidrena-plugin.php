<?php
/**
 * Sidrena source file.
 *
 * @package Sidrena
 * @author Brendigo
 * @link https://brendigo.com/sidrene-cijene/
 * @see https://brendigo.com/
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class Sidrena_Plugin {
	private static $instance;

	public static function instance() {
		if ( ! self::$instance ) {
			self::$instance = new self();
		}
		return self::$instance;
	}

	public function run() {
		add_filter( 'map_meta_cap', array( 'Sidrena_Utils', 'map_admin_capability' ), 10, 4 );

		Sidrena_Price_Rules::instance()->hooks();
		Sidrena_Audit::instance()->hooks();
		Sidrena_Validation::instance()->hooks();
		Sidrena_Service_History::instance()->hooks();
		Sidrena_Services::instance()->hooks();
		Sidrena_Pricelist::instance()->hooks();
		Sidrena_REST::instance()->hooks();
		Sidrena_Public::instance()->hooks();

		// This WordPress.org package is the WooCommerce edition only. Do not
		// reference runtime classes that are not shipped in this distribution.
		if ( Sidrena_Utils::is_woocommerce_active() ) {
			Sidrena_History::instance()->hooks();
			Sidrena_Location_History::instance()->hooks();
			Sidrena_Products::instance()->hooks();
			Sidrena_Woo_Import_Export::instance()->hooks();
			Sidrena_Compatibility::instance()->hooks();
		}

		Sidrena_CLI::register();

		if ( is_admin() ) {
			if ( Sidrena_Utils::is_woocommerce_edition() ) {
				Sidrena_Bulk::instance()->hooks();
			}
			Sidrena_Site_Health::instance()->hooks();
			Sidrena_Admin::instance()->hooks();
			Sidrena_Admin_Menu::instance()->hooks();
			Sidrena_Admin_UX::instance()->hooks();
		}
	}
}
