<?php
/**
 * Feature: disable the theme file editor.
 *
 * @package Lazybee\Admin
 */

namespace Lazybee\Admin\Features\Updates;

use Lazybee\Admin\Features\FeatureInterface;

if ( ! defined( 'ABSPATH' ) ) {
	die();
}

/**
 * Disables the theme file editor without affecting the plugin file editor.
 *
 * Denies the `edit_themes` meta capability, which also blocks direct access
 * to the editor URL.
 *
 * @since 0.5.0
 */
final class DisableThemeEditor implements FeatureInterface {

	/**
	 * Registers the capability filter.
	 *
	 * @since 0.5.0
	 */
	public function register() {
		add_filter( 'map_meta_cap', array( $this, 'deny_edit_themes' ), 10, 2 );
	}

	/**
	 * Denies the `edit_themes` capability.
	 *
	 * @since 0.5.0
	 *
	 * @param string[] $caps Primitive capabilities required for the requested capability.
	 * @param string   $cap  Capability being checked.
	 * @return string[] Required primitive capabilities.
	 */
	public function deny_edit_themes( $caps, $cap ) {

		if ( 'edit_themes' === $cap ) {
			$caps[] = 'do_not_allow';
		}

		return $caps;
	}
}
