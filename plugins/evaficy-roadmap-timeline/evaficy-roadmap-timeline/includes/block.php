<?php
/**
 * Block registration.
 *
 * @package EvaficyRoadmapTimeline
 */

defined( 'ABSPATH' ) || exit;

add_action( 'init', 'evrt_register_block' );

/**
 * Registers the block from the compiled build folder.
 *
 * @return void
 */
function evrt_register_block() {
	$settings = evrt_get_settings();

	register_block_type(
		EVRT_PATH . 'build',
		array(
			'render_callback' => 'evrt_render_block',
			'attributes'      => array(
				'timelineSlug'     => array(
					'type'    => 'string',
					'default' => '',
				),
				'layout'           => array(
					'type'    => 'string',
					'default' => $settings['layout'],
					'enum'    => array( 'horizontal', 'vertical', 'roadmap' ),
				),
				'designStyle'      => array(
					'type'    => 'string',
					'default' => $settings['designStyle'],
					'enum'    => array( 'default', 'minimal', 'dark' ),
				),
				'showArrows'       => array(
					'type'    => 'boolean',
					'default' => $settings['showArrows'],
				),
				'viewportHeight'   => array(
					'type'    => 'number',
					'default' => $settings['viewportHeight'],
				),
				'verticalMaxWidth' => array(
					'type'    => 'number',
					'default' => $settings['verticalMaxWidth'],
				),
				'align'            => array(
					'type'    => 'string',
					'default' => 'wide',
				),
			),
		)
	);
}
