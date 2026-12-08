<?php
/**
 * Feature flags shared with Smart Swatches Pro.
 *
 * The free plugin always runs the 2.0 interface and storefront engine.
 *
 * @package smart-swatches
 * @since   2.0.0
 */

namespace ShapedPlugin\SmartSwatches\Core;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Feature flags.
 */
final class FeatureFlags {

	/**
	 * Whether the 2.0 admin interface is switched on (always, in the free plugin).
	 *
	 * @return bool
	 */
	public static function next_ui() {
		return true;
	}

	/**
	 * Whether the 2.0 storefront engine renders swatches (always, in the free plugin).
	 *
	 * @return bool
	 */
	public static function next_frontend() {
		return true;
	}
}
