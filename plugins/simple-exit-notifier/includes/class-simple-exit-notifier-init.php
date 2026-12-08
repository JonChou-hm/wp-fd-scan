<?php
/**
 * Plugin initialization class.
 *
 * @package SimpleExitNotifier
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class CHRSSEN_Init
 *
 * Handles plugin initialization and bootstrapping.
 *
 * @since 1.0.0
 */
class CHRSSEN_Init {

	/**
	 * Initialize the plugin.
	 *
	 * @since 1.0.0
	 *
	 * @return void
	 */
	public static function init(): void {
		self::load_dependencies();
		self::initialize_classes();
	}

	/**
	 * Load required dependencies.
	 *
	 * @since 1.0.0
	 *
	 * @return void
	 */
	private static function load_dependencies(): void {
		// Files already included in the main plugin file, no additional includes needed here.
	}

	/**
	 * Initialize core classes.
	 *
	 * @since 1.0.0
	 *
	 * @return void
	 */
	private static function initialize_classes(): void {
		if ( class_exists( 'CHRSSEN_Admin' ) ) {
			new CHRSSEN_Admin();
		}

		if ( class_exists( 'CHRSSEN_Frontend' ) ) {
			new CHRSSEN_Frontend();
		}
	}
}
