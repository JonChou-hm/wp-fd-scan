<?php
if ( ! defined( 'ABSPATH' ) ) exit;

/**
 * Insight Video Player — server render.
 *
 * WordPress includes this file from the block render callback. The work runs
 * inside dvply_render_player_block() so the render variables are not globals.
 *
 * @var array    $attributes Block attributes.
 * @var string   $content    Block content (empty for dynamic blocks).
 * @var WP_Block $block      Block instance.
 */

if ( ! function_exists( 'dvply_render_player_block' ) ) {
	/**
	 * Render the player block.
	 *
	 * @param array         $attributes Block attributes.
	 * @param string        $content    Block content.
	 * @param WP_Block|null $block      Block instance.
	 * @return void
	 */
	function dvply_render_player_block( $attributes, $content, $block ) {
		unset( $content );

		$config = dvply_get_config_from_attributes( $attributes );

		$parsed_block = ( isset( $block ) && $block instanceof WP_Block ) ? $block->parsed_block : array( 'attrs' => $attributes );

		$output = dvply_build_dynamic_output(
			$config,
			$parsed_block,
			isset( $block ) ? $block : null,
			'wp-block-dynamic-video-block-player'
		);

		if ( null === $output || '' === $output ) {
			if ( ! dvply_is_video_source_configured( $config ) && current_user_can( 'edit_posts' ) ) {
				echo '<div class="dvb-placeholder">' .
					esc_html__( 'Insight Video Player: choose a direct URL in the block settings.', 'insight-video-player' ) .
					'</div>';
			}
			return;
		}

		echo $output; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
	}
}

dvply_render_player_block(
	isset( $attributes ) ? $attributes : array(),
	isset( $content ) ? $content : '',
	isset( $block ) ? $block : null
);
