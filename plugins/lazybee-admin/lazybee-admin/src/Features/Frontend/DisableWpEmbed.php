<?php
/**
 * Feature: disable the wp-embed script.
 *
 * @package Lazybee\Admin
 */

namespace Lazybee\Admin\Features\Frontend;

use Lazybee\Admin\Features\FeatureInterface;

if ( ! defined( 'ABSPATH' ) ) {
	die();
}

/**
 * Prevents the wp-embed script from loading on the front end.
 *
 * Core only enqueues the script on pages that embed another post of the same
 * site.
 *
 * @since 0.5.0
 */
final class DisableWpEmbed implements FeatureInterface {

	/**
	 * Removes the wp_oembed_add_host_js action.
	 *
	 * Core checks for this action before it enqueues wp-embed, so removing it
	 * stops the enqueue and leaves a script enqueued by another plugin alone.
	 *
	 * @since 0.5.0
	 */
	public function register() {
		remove_action( 'wp_head', 'wp_oembed_add_host_js' );
	}
}
