<?php
/**
 * Plugin activation handler.
 *
 * @package Revenuza\RevenueAutomation
 */

namespace Revenuza\RevenueAutomation;

use Revenuza\RevenueAutomation\Database\Migration;
use Revenuza\RevenueAutomation\Support\Helpers;

defined( 'ABSPATH' ) || exit;

/**
 * Class Activator
 */
final class Activator {

	/**
	 * Run activation tasks.
	 *
	 * @return void
	 */
	public static function activate(): void {
		if ( version_compare( PHP_VERSION, '8.1', '<' ) ) {
			deactivate_plugins( REVENUZA_RA_PLUGIN_BASENAME );
			wp_die(
				esc_html__(
					'Revenuza Revenue Automation requires PHP 8.1 or higher.',
					'revenuza-revenue-automation'
				),
				esc_html__( 'Plugin Activation Error', 'revenuza-revenue-automation' ),
				array( 'back_link' => true )
			);
		}

		if ( ! self::is_woocommerce_active() ) {
			deactivate_plugins( REVENUZA_RA_PLUGIN_BASENAME );
			wp_die(
				esc_html__(
					'Revenuza Revenue Automation requires WooCommerce to be installed and active.',
					'revenuza-revenue-automation'
				),
				esc_html__( 'Plugin Activation Error', 'revenuza-revenue-automation' ),
				array( 'back_link' => true )
			);
		}

		if ( ! Migration::install() ) {
			deactivate_plugins( REVENUZA_RA_PLUGIN_BASENAME );
			wp_die(
				esc_html__(
					'Revenuza Revenue Automation database installation failed. Required database tables or indexes could not be created.',
					'revenuza-revenue-automation'
				),
				esc_html__( 'Plugin Activation Error', 'revenuza-revenue-automation' ),
				array( 'back_link' => true )
			);
		}

		self::set_default_options();

		update_option( 'revenuza_plugin_version', REVENUZA_RA_VERSION );

		flush_rewrite_rules();
	}

	/**
	 * Check whether WooCommerce is active.
	 *
	 * @return bool
	 */
	private static function is_woocommerce_active(): bool {
		if ( class_exists( 'WooCommerce' ) ) {
			return true;
		}

		if ( ! function_exists( 'is_plugin_active' ) ) {
			require_once ABSPATH . 'wp-admin/includes/plugin.php';
		}

		return is_plugin_active( 'woocommerce/woocommerce.php' );
	}

	/**
	 * Set default plugin options on first activation.
	 *
	 * @return void
	 */
	private static function set_default_options(): void {
		$defaults = Helpers::default_options();

		foreach ( $defaults as $option_name => $value ) {
			if ( false === get_option( $option_name, false ) ) {
				add_option( $option_name, $value, '', false );
			}
		}
	}
}
