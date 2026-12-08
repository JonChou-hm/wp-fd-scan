<?php
/**
 * Capabilities used by the 2.0 admin (docs/redevelopment/PLAN.md §4.1).
 *
 * @package smart-swatches
 * @since   2.0.0
 */

namespace ShapedPlugin\SmartSwatches\Core;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Capability lookups.
 */
final class Capabilities {

	/**
	 * Capability needed to open the Smart Swatches screens and change settings. 1.x used
	 * `manage_woocommerce` for its settings menu, so shop managers keep their access.
	 *
	 * @return string
	 */
	public static function ui() {
		return self::filtered( 'manage_woocommerce' );
	}

	/**
	 * The `smart_swatches_ui_capability` filter's capability, kept to a minimum strength (as 1.0.13):
	 * a value outside the allow-list (e.g. `read` or `exist`) falls back to the default.
	 *
	 * @param string $default_capability Capability when the filter is not used or not allowed.
	 * @return string
	 */
	public static function filtered( $default_capability ) {
		/**
		 * Filter the capability required for the Smart Swatches admin screens and REST API.
		 *
		 * @since 1.0.0
		 *
		 * @param string $capability Capability: manage_options, manage_woocommerce, edit_products or edit_posts.
		 */
		$capability = apply_filters( 'smart_swatches_ui_capability', $default_capability );
		$allowed    = array( 'manage_options', 'manage_woocommerce', 'edit_products', 'edit_posts' );
		return is_string( $capability ) && in_array( $capability, $allowed, true ) ? $capability : $default_capability;
	}

	/**
	 * Capability needed to change settings. 1.0.13 opened its settings screen to `manage_woocommerce`
	 * but saved only for `manage_options` (smart_swatches_get_ui_capability()); the same filter
	 * widens both.
	 *
	 * @return string
	 */
	public static function save() {
		return self::filtered( 'manage_options' );
	}

	/**
	 * Whether the current user may change the Smart Swatches settings.
	 *
	 * @return bool
	 */
	public static function can_save() {
		return current_user_can( self::save() );
	}

	/**
	 * Whether the current user may use the Smart Swatches admin.
	 *
	 * @return bool
	 */
	public static function can_manage() {
		return current_user_can( self::ui() );
	}
}
