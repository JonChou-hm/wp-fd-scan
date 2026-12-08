<?php
/**
 * Feature: remove the dashboard welcome panel.
 *
 * @package Lazybee\Admin
 */

namespace Lazybee\Admin\Features\Administration;

use Lazybee\Admin\Features\FeatureInterface;

if ( ! defined( 'ABSPATH' ) ) {
	die();
}

/**
 * Removes the dashboard welcome panel and its Screen Options checkbox.
 *
 * @since 0.5.0
 */
final class RemoveWelcomePanel implements FeatureInterface {

	/**
	 * Defers the removal to admin_init.
	 *
	 * Core adds wp_welcome_panel() in wp-admin/includes/admin-filters.php,
	 * which loads after plugins_loaded, so the callback does not exist yet at
	 * registration.
	 *
	 * @since 0.5.0
	 */
	public function register() {
		add_action( 'admin_init', array( $this, 'remove_panel' ) );
	}

	/**
	 * Removes the welcome panel callback.
	 *
	 * Both the panel markup and its Screen Options checkbox depend on
	 * has_action( 'welcome_panel' ).
	 *
	 * @since 0.5.1
	 */
	public function remove_panel() {
		remove_action( 'welcome_panel', 'wp_welcome_panel' );
	}
}
