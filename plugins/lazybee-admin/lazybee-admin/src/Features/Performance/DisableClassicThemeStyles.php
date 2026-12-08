<?php
/**
 * Feature: disable the classic theme styles.
 *
 * @package Lazybee\Admin
 */

namespace Lazybee\Admin\Features\Performance;

use Lazybee\Admin\Features\FeatureInterface;

if ( ! defined( 'ABSPATH' ) ) {
	die();
}

/**
 * Prevents the `classic-theme-styles` stylesheet from loading.
 *
 * The stylesheet holds Core's block compatibility styles for classic themes,
 * such as the default button padding.
 *
 * @since 0.5.0
 */
final class DisableClassicThemeStyles implements FeatureInterface {

	/**
	 * Registers the dequeue callback late on wp_enqueue_scripts.
	 *
	 * @since 0.5.0
	 */
	public function register() {
		add_action( 'wp_enqueue_scripts', array( $this, 'dequeue' ), 100 );
	}

	/**
	 * Dequeues the classic theme stylesheet.
	 *
	 * @since 0.5.0
	 */
	public function dequeue() {
		wp_dequeue_style( 'classic-theme-styles' );
	}
}
