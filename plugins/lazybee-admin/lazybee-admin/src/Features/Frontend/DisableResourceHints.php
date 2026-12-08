<?php
/**
 * Feature: disable resource hints.
 *
 * @package Lazybee\Admin
 */

namespace Lazybee\Admin\Features\Frontend;

use Lazybee\Admin\Features\FeatureInterface;

if ( ! defined( 'ABSPATH' ) ) {
	die();
}

/**
 * Removes the resource hints and preload links WordPress prints in the document head.
 *
 * @since 0.5.0
 */
final class DisableResourceHints implements FeatureInterface {

	/**
	 * Removes wp_resource_hints() and wp_preload_resources() from wp_head.
	 *
	 * The priorities match the registrations in
	 * wp-includes/default-filters.php.
	 *
	 * @since 0.5.0
	 */
	public function register() {
		remove_action( 'wp_head', 'wp_resource_hints', 2 );
		remove_action( 'wp_head', 'wp_preload_resources', 1 );
	}
}
