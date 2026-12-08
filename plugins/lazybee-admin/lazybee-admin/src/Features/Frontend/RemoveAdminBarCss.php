<?php
/**
 * Feature: remove the admin bar offset CSS.
 *
 * @package Lazybee\Admin
 */

namespace Lazybee\Admin\Features\Frontend;

use Lazybee\Admin\Features\FeatureInterface;

if ( ! defined( 'ABSPATH' ) ) {
	die();
}

/**
 * Removes the inline CSS WordPress adds to offset the page for the admin bar.
 *
 * Intended for themes that account for the admin bar's height themselves.
 *
 * @since 0.5.0
 */
final class RemoveAdminBarCss implements FeatureInterface {

	/**
	 * Registers the removal early on wp_head.
	 *
	 * WP_Admin_Bar::initialize() adds the bump callback on init, after
	 * features are registered. It is therefore removed on wp_head at priority
	 * 0, before the callback runs at priority 10.
	 *
	 * @since 0.5.0
	 */
	public function register() {
		add_action( 'wp_head', array( $this, 'remove_bump_css' ), 0 );
	}

	/**
	 * Removes the admin bar bump callback.
	 *
	 * wp_enqueue_admin_bar_bump_styles() checks for this action and prints
	 * nothing once it is removed.
	 *
	 * @since 0.5.0
	 */
	public function remove_bump_css() {
		remove_action( 'wp_head', '_admin_bar_bump_cb' );
	}
}
