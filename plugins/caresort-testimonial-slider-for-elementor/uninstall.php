<?php
/**
 * Fired when the plugin is uninstalled.
 *
 * This plugin does not create any custom database tables or options that
 * need cleanup (all testimonial data lives inside Elementor's own page/post
 * meta), so this file intentionally has nothing to remove. It exists to
 * satisfy the WordPress.org guideline that plugins provide an uninstall.php.
 *
 * @package CRTS_Testimonial_Slider
 */

if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}
