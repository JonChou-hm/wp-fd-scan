<?php
/**
 * Feature: disable the Command Palette.
 *
 * @package Lazybee\Admin
 */

namespace Lazybee\Admin\Features\Administration;

use Lazybee\Admin\Features\FeatureInterface;

if ( ! defined( 'ABSPATH' ) ) {
	die();
}

/**
 * Stops WordPress loading the Command Palette on admin screens.
 *
 * The palette pulls the block editor's script dependencies onto every admin
 * screen. Removing it also disables the Cmd/Ctrl+K shortcut. The post and
 * site editors load those scripts regardless. On WordPress versions before
 * 6.9 the action does not exist and the removal does nothing.
 *
 * @since 0.10.0
 */
final class DisableCommandPalette implements FeatureInterface {

	/**
	 * Removes the callback that enqueues the palette.
	 *
	 * Core adds the callback in wp-includes/default-filters.php, before
	 * plugins load, so it can be removed at registration.
	 *
	 * @since 0.10.0
	 */
	public function register() {
		remove_action( 'admin_enqueue_scripts', 'wp_enqueue_command_palette_assets' );
	}
}
