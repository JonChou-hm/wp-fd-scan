<?php
/**
 * Feature: disable jQuery Migrate.
 *
 * @package Lazybee\Admin
 */

namespace Lazybee\Admin\Features\Performance;

use Lazybee\Admin\Features\FeatureInterface;

if ( ! defined( 'ABSPATH' ) ) {
	die();
}

/**
 * Removes jQuery Migrate from the dependencies of the `jquery` handle.
 *
 * Themes and plugins that rely on jQuery APIs removed in jQuery 3.0 may
 * break.
 *
 * @since 0.5.0
 */
final class DisableJqueryMigrate implements FeatureInterface {

	/**
	 * Registers the feature's hooks.
	 *
	 * @since 0.5.0
	 */
	public function register() {
		add_action( 'wp_default_scripts', array( $this, 'remove_migrate_dependency' ) );
	}

	/**
	 * Removes `jquery-migrate` from the `jquery` dependencies.
	 *
	 * @since 0.5.0
	 *
	 * @param \WP_Scripts $scripts Script registry.
	 */
	public function remove_migrate_dependency( $scripts ) {

		// The switch is about the front end; admin screens keep jQuery Migrate.
		if ( is_admin() || empty( $scripts->registered['jquery'] ) ) {
			return;
		}

		$jquery = $scripts->registered['jquery'];

		$jquery->deps = array_diff( $jquery->deps, array( 'jquery-migrate' ) );
	}
}
