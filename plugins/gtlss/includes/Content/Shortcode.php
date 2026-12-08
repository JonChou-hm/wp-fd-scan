<?php
/**
 * Shortcode class.
 *
 * @package GTLSS
 */

namespace GTLSS\Content;

use GTLSS\Utils\Security;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class Shortcode {

	/**
	 * Init hooks.
	 *
	 * @return void
	 */
	public function init(): void {
		add_shortcode( 'gtlss', [ $this, 'render_shortcode' ] );
	}

	/**
	 * Render shortcode.
	 *
	 * @param array  $atts Shortcode atts.
	 * @param string $content Enclosed content (unused).
	 * @param string $tag Tag (unused).
	 * @return string
	 */
	public function render_shortcode( $atts = [], $content = '', $tag = '' ): string {
		if ( ! Security::is_allowed_frontend_context() ) {
			return '';
		}

		$post_id = get_the_ID();
		if ( ! $post_id ) {
			return '';
		}

		$bullets = get_post_meta( $post_id, '_gtlss_ai_bullets', true );

		if ( empty( $bullets ) || ! is_array( $bullets ) ) {
			return '';
		}

		$renderer = new Renderer();
		return $renderer->render_box( $bullets );
	}
}