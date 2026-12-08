<?php

namespace GTLSS\Content;

use GTLSS\Utils\Security;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class Renderer {

	public function init(): void {
		add_filter( 'the_content', [ $this, 'maybe_inject' ], 12 );
	}

	public function maybe_inject( string $content ): string {
		if ( ! Security::is_allowed_frontend_context() ) {
			return $content;
		}

		// Guard: box already present (e.g. theme calls the_content twice, or shortcode + auto mode).
		if ( false !== strpos( $content, 'gtlss-box' ) ) {
			return $content;
		}

		$mode = (string) get_option( 'gtlss_display_mode', 'auto' );
		if ( 'auto' !== $mode ) {
			return $content;
		}

		$post_id = get_the_ID();
		if ( ! $post_id ) {
			return $content;
		}

		$bullets = get_post_meta( $post_id, '_gtlss_ai_bullets', true );
		if ( ! is_array( $bullets ) || empty( $bullets ) ) {
			return $content;
		}

		$box = $this->render_box( $bullets );
		if ( '' === $box ) {
			return $content;
		}

		$pos = stripos( $content, '<h2' );
		if ( false !== $pos ) {
			return substr( $content, 0, $pos ) . $box . substr( $content, $pos );
		}

		$fallback = (string) get_option( 'gtlss_insert_fallback', 'before_content' );
		if ( 'after_content' === $fallback ) {
			return $content . $box;
		}

		return $box . $content;
	}

	/**
	 * Build and return the summary box HTML.
	 * Public so Shortcode can call it directly.
	 *
	 * @param array $bullets Array of bullet strings.
	 * @return string
	 */
	public function render_box( array $bullets ): string {
		$items = '';

		foreach ( $bullets as $bullet ) {
			if ( ! is_string( $bullet ) ) {
				continue;
			}

			$bullet = trim( $bullet );
			if ( '' === $bullet ) {
				continue;
			}

			$items .= '<li class="gtlss-box__item">';
			$items .= '<span class="gtlss-box__dot" aria-hidden="true"></span>';
			$items .= '<div class="gtlss-box__text">' . esc_html( $bullet ) . '</div>';
			$items .= '</li>';
		}

		if ( '' === $items ) {
			return '';
		}

		$this->enqueue_styles();

		$html  = '<section class="gtlss-box" aria-label="' . esc_attr__( 'AI Summary', 'gtlss' ) . '">';
		$html .= '<div class="gtlss-box__accent" aria-hidden="true"></div>';
		$html .= '<div class="gtlss-box__inner">';
		$html .= '<div class="gtlss-box__topline" aria-hidden="true"></div>';
		$html .= '<header class="gtlss-box__header">';
		$html .= '<h2 class="gtlss-box__title">' . esc_html__( 'Quick Summary', 'gtlss' ) . '</h2>';
		$html .= '</header>';
		$html .= '<ul class="gtlss-box__list">';
		$html .= $items;
		$html .= '</ul>';
		$html .= '<footer class="gtlss-box__footer">';
		$html .= '<span class="gtlss-box__footer-icon" aria-hidden="true">✦</span>';
		$html .= '<span class="gtlss-box__footer-text">' . esc_html__( 'Summary generated with AI. It may not be accurate.', 'gtlss' ) . '</span>';
		$html .= '</footer>';
		$html .= '</div>';
		$html .= '</section>';

		return $html;
	}

	private function enqueue_styles(): void {
		if ( wp_style_is( 'gtlss-frontend', 'enqueued' ) ) {
			return;
		}

		wp_enqueue_style(
			'gtlss-frontend',
			GTLSS_URL . 'assets/gtlss-frontend.css',
			[],
			GTLSS_VERSION
		);
	}
}
