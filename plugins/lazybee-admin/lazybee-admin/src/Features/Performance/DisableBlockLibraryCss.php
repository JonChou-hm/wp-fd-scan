<?php
/**
 * Feature: disable the block library stylesheet.
 *
 * @package Lazybee\Admin
 */

namespace Lazybee\Admin\Features\Performance;

use Lazybee\Admin\Features\FeatureInterface;

if ( ! defined( 'ABSPATH' ) ) {
	die();
}

/**
 * Prevents the block library stylesheet from loading.
 *
 * Breaks block styling on themes that rely on it.
 *
 * @since 0.5.0
 */
final class DisableBlockLibraryCss implements FeatureInterface {

	/**
	 * Registers the dequeue callback late on wp_enqueue_scripts.
	 *
	 * @since 0.5.0
	 */
	public function register() {
		add_action( 'wp_enqueue_scripts', array( $this, 'dequeue' ), 100 );
	}

	/**
	 * Dequeues the block library stylesheet.
	 *
	 * @since 0.5.0
	 */
	public function dequeue() {
		wp_dequeue_style( 'wp-block-library' );
	}
}
