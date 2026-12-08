<?php
/**
 * Feature: disable the duotone output.
 *
 * @package Lazybee\Admin
 */

namespace Lazybee\Admin\Features\Performance;

use Lazybee\Admin\Features\FeatureInterface;

if ( ! defined( 'ABSPATH' ) ) {
	die();
}

/**
 * Removes the duotone filter output from rendered blocks.
 *
 * @since 0.5.0
 */
final class DisableDuotoneOutput implements FeatureInterface {

	/**
	 * Removes WP_Duotone::render_duotone_support() from the render_block filter.
	 *
	 * @since 0.5.0
	 */
	public function register() {
		if ( class_exists( 'WP_Duotone' ) ) {
			remove_filter( 'render_block', array( 'WP_Duotone', 'render_duotone_support' ), 10 );
		}
	}
}
