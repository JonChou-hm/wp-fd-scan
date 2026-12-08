<?php
/**
 * Feature: remove the RSD link.
 *
 * @package Lazybee\Admin
 */

namespace Lazybee\Admin\Features\Frontend;

use Lazybee\Admin\Features\FeatureInterface;

if ( ! defined( 'ABSPATH' ) ) {
	die();
}

/**
 * Removes the Really Simple Discovery link from the document head.
 *
 * @since 0.5.0
 */
final class RemoveRsdLink implements FeatureInterface {

	/**
	 * Registers the feature's hooks.
	 *
	 * @since 0.5.0
	 */
	public function register() {
		remove_action( 'wp_head', 'rsd_link' );
	}
}
