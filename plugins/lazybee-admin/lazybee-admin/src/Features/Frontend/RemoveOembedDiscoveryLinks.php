<?php
/**
 * Feature: remove the oEmbed discovery links.
 *
 * @package Lazybee\Admin
 */

namespace Lazybee\Admin\Features\Frontend;

use Lazybee\Admin\Features\FeatureInterface;

if ( ! defined( 'ABSPATH' ) ) {
	die();
}

/**
 * Removes the oEmbed discovery links from the document head.
 *
 * Does not disable oEmbed responses or rendering.
 *
 * @since 0.5.0
 */
final class RemoveOembedDiscoveryLinks implements FeatureInterface {

	/**
	 * Removes the discovery callback at both priorities.
	 *
	 * Core hooks wp_oembed_add_discovery_links() at priority 4 and again at
	 * the default priority, and remove_action() only matches an exact
	 * priority.
	 *
	 * @since 0.5.0
	 */
	public function register() {
		remove_action( 'wp_head', 'wp_oembed_add_discovery_links', 4 );
		remove_action( 'wp_head', 'wp_oembed_add_discovery_links' );
	}
}
