<?php
/**
 * Frontend assets for Flowipy-generated articles.
 *
 * @package flowipy-seo
 *
 * This program is free software; you can redistribute it and/or modify
 * it under the terms of the GNU General Public License as published by
 * the Free Software Foundation; either version 2 of the License, or
 * (at your option) any later version.
 *
 * This program is distributed in the hope that it will be useful,
 * but WITHOUT ANY WARRANTY; without even the implied warranty of
 * MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE. See the
 * GNU General Public License for more details.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Loads the article stylesheet on the frontend only, and only where a
 * Flowipy-generated article is actually being displayed.
 */
class Flowipy_Assets {

	const HANDLE = 'flowipy-seo-content';

	/**
	 * Hook up.
	 *
	 * @return void
	 */
	public static function init() {
		add_action( 'wp_enqueue_scripts', array( __CLASS__, 'enqueue' ) );
	}

	/**
	 * Enqueue the scoped article stylesheet.
	 *
	 * @return void
	 */
	public static function enqueue() {
		if ( ! is_singular() ) {
			return;
		}

		$post = get_post();
		if ( ! $post instanceof WP_Post ) {
			return;
		}

		$is_flowipy = '1' === get_post_meta( $post->ID, '_flowipy_generated', true );
		if ( ! $is_flowipy && false === strpos( (string) $post->post_content, 'flowipy-article' ) ) {
			return;
		}

		wp_enqueue_style(
			self::HANDLE,
			plugins_url( 'assets/css/flowipy-content.css', FLOWIPY_SEO_PATH . 'flowipy-seo.php' ),
			array(),
			FLOWIPY_SEO_VERSION
		);
	}
}
