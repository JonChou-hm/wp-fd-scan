<?php
/**
 * Feature: disable wptexturize.
 *
 * @package Lazybee\Admin
 */

namespace Lazybee\Admin\Features\Performance;

use Lazybee\Admin\Features\FeatureInterface;

if ( ! defined( 'ABSPATH' ) ) {
	die();
}

/**
 * Disables wptexturize(), Core's automatic typographic conversion.
 *
 * This covers smart quotes, dashes and ellipses in content, titles, excerpts,
 * comments and widget text.
 *
 * @since 0.5.0
 */
final class DisableWptexturize implements FeatureInterface {

	/**
	 * Filters run_wptexturize to false.
	 *
	 * Core reads the filter once, the first time wptexturize() runs in a
	 * request, so the filter must be added before that call.
	 *
	 * @since 0.5.0
	 */
	public function register() {
		add_filter( 'run_wptexturize', '__return_false' );
	}
}
