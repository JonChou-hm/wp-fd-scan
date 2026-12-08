<?php
/**
 * Feature: disable Dashicons for logged-out visitors.
 *
 * @package Lazybee\Admin
 */

namespace Lazybee\Admin\Features\Performance;

use Lazybee\Admin\Features\FeatureInterface;

if ( ! defined( 'ABSPATH' ) ) {
	die();
}

/**
 * Prevents the Dashicons stylesheet from loading for logged-out visitors.
 *
 * Logged-in users keep it, because the admin bar needs it.
 *
 * @since 0.5.0
 */
final class DisableDashiconsForGuests implements FeatureInterface {

	/**
	 * Registers the dequeue callback late on wp_enqueue_scripts.
	 *
	 * @since 0.5.0
	 */
	public function register() {
		add_action( 'wp_enqueue_scripts', array( $this, 'maybe_dequeue' ), 100 );
	}

	/**
	 * Removes the Dashicons stylesheet for logged-out visitors.
	 *
	 * @since 0.5.0
	 */
	public function maybe_dequeue() {
		if ( is_user_logged_in() ) {
			return;
		}

		wp_dequeue_style( 'dashicons' );
		wp_deregister_style( 'dashicons' );

		// WordPress drops a stylesheet whose dependency is not registered, so
		// the handle is also taken out of the dependency lists that name it.
		foreach ( wp_styles()->registered as $style ) {
			if ( ! empty( $style->deps ) && in_array( 'dashicons', (array) $style->deps, true ) ) {
				$style->deps = array_values( array_diff( (array) $style->deps, array( 'dashicons' ) ) );
			}
		}
	}
}
