<?php
/**
 * Feature: remove the REST API discovery links.
 *
 * @package Lazybee\Admin
 */

namespace Lazybee\Admin\Features\Frontend;

use Lazybee\Admin\Features\FeatureInterface;

if ( ! defined( 'ABSPATH' ) ) {
	die();
}

/**
 * Removes the REST API discovery link from the document head and the HTTP Link header.
 *
 * Does not disable the REST API.
 *
 * @since 0.5.0
 */
final class RemoveRestDiscoveryLinks implements FeatureInterface {

	/**
	 * Registers the feature's hooks.
	 *
	 * @since 0.5.0
	 */
	public function register() {
		remove_action( 'wp_head', 'rest_output_link_wp_head' );
		remove_action( 'template_redirect', 'rest_output_link_header', 11 );
	}
}
