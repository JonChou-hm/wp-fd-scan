<?php
/**
 * Server-side render for dadan/video (block.json render).
 *
 * @package Dadan_Video
 *
 * @var array $attributes Block attributes.
 */

defined( 'ABSPATH' ) || exit;

( static function ( $attributes ) {
	$dadan_url = isset( $attributes['url'] ) ? trim( (string) $attributes['url'] ) : '';
	if ( '' === $dadan_url ) {
		return;
	}

	$dadan_width  = isset( $attributes['width'] ) ? absint( $attributes['width'] ) : 640;
	$dadan_height = isset( $attributes['height'] ) ? absint( $attributes['height'] ) : 0;

	$dadan_parsed = Dadan_Url::parse( $dadan_url );
	if ( $dadan_parsed && 'video' === $dadan_parsed['kind'] ) {
		if ( is_admin() || ( defined( 'REST_REQUEST' ) && REST_REQUEST ) ) {
			echo '<p class="dadan-embed-error">' . esc_html__( 'Use a Dadan share URL (…/video/share/…) to embed.', 'dadan' ) . '</p>';
		}
		return;
	}

	$dadan_html = Dadan_Fallback::render_from_url( $dadan_url, $dadan_width, $dadan_height );
	if ( '' === $dadan_html ) {
		if ( is_admin() || ( defined( 'REST_REQUEST' ) && REST_REQUEST ) ) {
			echo '<p class="dadan-embed-error">' . esc_html__( 'Invalid Dadan video URL.', 'dadan' ) . '</p>';
		}
		return;
	}

	$dadan_wrapper = get_block_wrapper_attributes( array( 'class' => 'wp-block-dadan-video' ) );
	printf(
		'<div %1$s>%2$s</div>',
		$dadan_wrapper, // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- WP core helper; attributes already escaped.
		wp_kses( $dadan_html, Dadan_Fallback::kses_player() )
	);
} )( isset( $attributes ) && is_array( $attributes ) ? $attributes : array() );
