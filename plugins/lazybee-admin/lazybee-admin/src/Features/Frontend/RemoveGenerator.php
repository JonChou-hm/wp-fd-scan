<?php
/**
 * Feature: remove the generator tag.
 *
 * @package Lazybee\Admin
 */

namespace Lazybee\Admin\Features\Frontend;

use Lazybee\Admin\Features\FeatureInterface;

if ( ! defined( 'ABSPATH' ) ) {
	die();
}

/**
 * Removes the generator meta tag and the generator output in feeds.
 *
 * @since 0.5.0
 */
final class RemoveGenerator implements FeatureInterface {

	/**
	 * Registers the feature's hooks.
	 *
	 * @since 0.5.0
	 */
	public function register() {
		remove_action( 'wp_head', 'wp_generator' );
		add_filter( 'the_generator', '__return_empty_string' );
	}
}
