<?php
/**
 * Feature: disable the global styles.
 *
 * @package Lazybee\Admin
 */

namespace Lazybee\Admin\Features\Performance;

use Lazybee\Admin\Features\FeatureInterface;

if ( ! defined( 'ABSPATH' ) ) {
	die();
}

/**
 * Removes the inline global styles generated from theme.json.
 *
 * Block themes rely on these styles for their presets and settings.
 *
 * @since 0.5.0
 */
final class DisableGlobalStyles implements FeatureInterface {

	/**
	 * Removes wp_enqueue_global_styles() from both hooks Core adds it to.
	 *
	 * The priorities match the registrations in
	 * wp-includes/default-filters.php.
	 *
	 * @since 0.5.0
	 */
	public function register() {
		remove_action( 'wp_enqueue_scripts', 'wp_enqueue_global_styles' );
		remove_action( 'wp_footer', 'wp_enqueue_global_styles', 1 );
	}
}
