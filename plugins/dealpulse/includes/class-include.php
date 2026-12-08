<?php // phpcs:ignore Class file names should be based on the class name with "class-" prepended.
/**
 * Class-include.
 *
 * @package WPEXT_Dealpulse
 */
// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The common bothend functionality of the plugin.
 *
 * A class definition that includes attributes and functions used across both the
 * Public-facing side of the site and the admin area.
 *
 * @link       https://wpextender.dev/
 * @since      1.0.0
 *
 * @package    WPEXT_Dealpulse
 * @subpackage WPEXT_Dealpulse/includes
 */

/**
 * The common bothend functionality of the plugin.
 *
 * A class definition that includes attributes and functions used across both the
 * Public-facing side of the site and the admin area.
 *
 * @since      1.0.0
 * @package    WPEXT_Dealpulse
 * @subpackage WPEXT_Dealpulse/includes
 * @author     wpextender
 */
class WPEXT_DEALPULSE_Include {

	/**
	 * Gets an instance of this object.
	 * Prevents duplicate instances which avoid artefacts and improves performance.
	 *
	 * @static
	 * @access public
	 * @return object
	 * @since 1.0.0
	 */
	public static function get_instance() {
		// Store the instance locally to avoid private static replication.
		/**
		 * @var mixed Summary.
		 */
		static $instance = null;

		// Only run these methods if they haven't been ran previously.
		if ( null === $instance ) {
			$instance = new self();
		}

		// Always return the instance.
		return $instance;
	}
	/**
	 * Get the settings with caching.
	 *
	 * @access public
	 * @param string $key optional meta key.
	 * @return array|null
	 */
	public function get_settings( $key = '' ) {
		/**
		 * @var mixed Summary.
		 */
		static $cache = null;
		if ( ! $cache ) {
			$cache = wpext_dealpulse_get_options();
		}
		if ( ! empty( $key ) ) {
			return isset( $cache[ $key ] ) ? $cache[ $key ] : false;
		}

		return $cache;
	}

	/**
	 * Get options related to white label.
	 *
	 * @access public
	 * @return array|null
	 */
	public function get_white_label() {
		/**
		 * @var mixed Summary.
		 */
		static $cache = null;
		if ( ! $cache ) {
			$cache = wpext_dealpulse_get_white_label();
		}

		return $cache;
	}
}

if ( ! function_exists( 'wpext_dealpulse_include' ) ) {
	/**
	 * Return instance of  WPEXT_DEALPULSE_Include class
	 *
	 * @since 1.0.0
	 *
	 * @return WPEXT_DEALPULSE_Include
	 */
	function wpext_dealpulse_include() {//phpcs:ignore
		return WPEXT_DEALPULSE_Include::get_instance();
	}
}
