<?php
/**
 * Singleton Trait
 *
 * @package WPBitsBlockStudio\Traits
 */

namespace WPBitsBlockStudio\Traits;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Singleton trait for ensuring single instance
 */
trait Singleton {

	/**
	 * Instance of the class
	 *
	 * @var object
	 */
	private static $instance = null;

	/**
	 * Get instance of the class
	 *
	 * @return object
	 */
	public static function instance() {
		if ( is_null( self::$instance ) ) {
			self::$instance = new self();

			// Call init method if it exists.
			if ( method_exists( self::$instance, 'init' ) ) {
				self::$instance->init();
			}
		}

		return self::$instance;
	}

	/**
	 * Prevent cloning
	 */
	private function __clone() {
		_doing_it_wrong(
			__FUNCTION__,
			esc_html__( 'Cloning is forbidden.', 'wpbits-block-studio' ),
			'1.0.0'
		);
	}

	/**
	 * Prevent unserializing
	 */
	public function __wakeup() {
		_doing_it_wrong(
			__FUNCTION__,
			esc_html__( 'Unserializing instances is forbidden.', 'wpbits-block-studio' ),
			'1.0.0'
		);
	}
}
