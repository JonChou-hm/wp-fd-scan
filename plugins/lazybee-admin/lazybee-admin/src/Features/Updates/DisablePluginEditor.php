<?php
/**
 * Feature: disable the plugin file editor.
 *
 * @package Lazybee\Admin
 */

namespace Lazybee\Admin\Features\Updates;

use Lazybee\Admin\Features\FeatureInterface;

if ( ! defined( 'ABSPATH' ) ) {
	die();
}

/**
 * Disables the plugin file editor without affecting the theme file editor.
 *
 * The DISALLOW_FILE_EDIT constant disables both editors together. Denying the
 * `edit_plugins` meta capability disables only this one, including direct
 * access to its URL.
 *
 * @since 0.5.0
 */
final class DisablePluginEditor implements FeatureInterface {

	/**
	 * Registers the capability filter.
	 *
	 * @since 0.5.0
	 */
	public function register() {
		add_filter( 'map_meta_cap', array( $this, 'deny_edit_plugins' ), 10, 2 );
	}

	/**
	 * Denies the `edit_plugins` capability.
	 *
	 * @since 0.5.0
	 *
	 * @param string[] $caps Primitive capabilities required for the requested capability.
	 * @param string   $cap  Capability being checked.
	 * @return string[] Required primitive capabilities.
	 */
	public function deny_edit_plugins( $caps, $cap ) {

		if ( 'edit_plugins' === $cap ) {
			$caps[] = 'do_not_allow';
		}

		return $caps;
	}
}
