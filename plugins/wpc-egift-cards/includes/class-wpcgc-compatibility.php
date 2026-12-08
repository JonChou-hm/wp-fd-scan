<?php
/**
 * Compatibility handler for third-party plugins and themes.
 *
 * @package WPC_Gift_Cards
 */

defined('ABSPATH') || exit;

class Wpcgc_Compatibility
{
	/**
	 * Initialize compatibility hooks.
	 */
	public static function init()
	{
		add_filter('wpcgc_force_enqueue_scripts', [__CLASS__, 'force_enqueue_for_quickview']);
	}

	/**
	 * Force enqueue scripts for popular Quick View plugins.
	 *
	 * @param bool $force Current force enqueue status.
	 * @return bool
	 */
	public static function force_enqueue_for_quickview($force)
	{
		if ($force) {
			return $force;
		}

		// Check if popular Quick View plugins or themes are active
		$is_quickview_active = false;

		// WPC Smart Quick View
		if (class_exists('WPCleverWoosq')) {
			$is_quickview_active = true;
		}
		// YITH WooCommerce Quick View
		elseif (class_exists('YITH_WCQV') || function_exists('YITH_WCQV_Init')) {
			$is_quickview_active = true;
		}
		// Flatsome Theme
		elseif (function_exists('flatsome_ajax_quickview')) {
			$is_quickview_active = true;
		}
		// WoodMart Theme
		elseif (class_exists('WOODMART_Theme')) {
			$is_quickview_active = true;
		}
		// XStore Theme (etheme)
		elseif (defined('ETHEME_THEME_NAME') || class_exists('Etheme_Admin')) {
			$is_quickview_active = true;
		}

		// If a known Quick View system is active, force enqueue globally
		if ($is_quickview_active) {
			return true;
		}

		return $force;
	}
}
