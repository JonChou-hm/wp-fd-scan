<?php
/**
 * Feature: remove the contextual help tabs.
 *
 * @package Lazybee\Admin
 */

namespace Lazybee\Admin\Features\Administration;

use Lazybee\Admin\Features\FeatureInterface;

if ( ! defined( 'ABSPATH' ) ) {
	die();
}

/**
 * Removes the contextual help tabs from every admin screen.
 *
 * @since 0.5.0
 */
final class RemoveHelpTabs implements FeatureInterface {

	/**
	 * Registers the feature's hooks.
	 *
	 * @since 0.5.0
	 */
	public function register() {

		// The admin_head action only fires in wp-admin.
		if ( ! is_admin() ) {
			return;
		}
		add_action( 'admin_head', array( $this, 'remove_tabs' ) );
	}

	/**
	 * Removes all help tabs from the current screen.
	 *
	 * @since 0.5.0
	 */
	public function remove_tabs() {

		$screen = get_current_screen();

		if ( $screen ) {
			$screen->remove_help_tabs();
		}
	}
}
