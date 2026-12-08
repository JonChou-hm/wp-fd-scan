<?php
/**
 * Feature: disable the block theme stylesheet.
 *
 * @package Lazybee\Admin
 */

namespace Lazybee\Admin\Features\Performance;

use Lazybee\Admin\Features\FeatureInterface;

if ( ! defined( 'ABSPATH' ) ) {
	die();
}

/**
 * Prevents the `wp-block-library-theme` stylesheet from loading.
 *
 * The stylesheet holds Core's presentational block defaults, such as button
 * and quote styles.
 *
 * @since 0.5.0
 */
final class DisableBlockThemeCss implements FeatureInterface {

	/**
	 * Registers the dequeue callback late on wp_enqueue_scripts.
	 *
	 * @since 0.5.0
	 */
	public function register() {
		add_action( 'wp_enqueue_scripts', array( $this, 'dequeue' ), 100 );
	}

	/**
	 * Dequeues the block theme stylesheet.
	 *
	 * @since 0.5.0
	 */
	public function dequeue() {
		wp_dequeue_style( 'wp-block-library-theme' );
	}
}
