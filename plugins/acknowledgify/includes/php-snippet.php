<?php
/**
 * Global template function for the PHP snippet placement mode.
 *
 * @package Acknowledgify
 */

use Acknowledgify\Includes\Footer_Link;

// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! function_exists( 'acknowledgify_display_madeby_footer' ) ) {
	/**
	 * Output or return the acknowledgment markup for the PHP Snippet placement.
	 *
	 * Renders nothing unless the Footer Link feature is on and its placement
	 * is set to PHP Snippet.
	 *
	 * @param bool $echo Whether to print the markup. Pass false to have it
	 *                   returned instead. Defaults to true, so existing calls
	 *                   keep echoing.
	 * @return string The markup when $echo is false, otherwise an empty string.
	 */
	function acknowledgify_display_madeby_footer( $echo = true ) {
		$markup = Footer_Link::get_markup( 'php_snippet' );

		if ( ! $echo ) {
			return $markup;
		}

		// Already passed through wp_kses_post() in get_markup().
		// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
		echo $markup;

		return '';
	}
}
