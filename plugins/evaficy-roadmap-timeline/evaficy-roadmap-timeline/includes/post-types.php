<?php
/**
 * Custom post type, taxonomy and post meta for timeline items.
 *
 * @package EvaficyRoadmapTimeline
 */

defined( 'ABSPATH' ) || exit;

add_action( 'init', 'evrt_register_post_types' );

/**
 * Registers the timeline item post type, its taxonomy and meta fields.
 *
 * @return void
 */
function evrt_register_post_types() {
	register_post_type(
		'evrt_item',
		array(
			'labels'              => array(
				'name'          => __( 'Timeline Items', 'evaficy-roadmap-timeline' ),
				'singular_name' => __( 'Timeline Item', 'evaficy-roadmap-timeline' ),
				'all_items'     => __( 'Timeline Items', 'evaficy-roadmap-timeline' ),
				'menu_name'     => __( 'Timelines', 'evaficy-roadmap-timeline' ),
				'add_new_item'  => __( 'Add New Timeline Item', 'evaficy-roadmap-timeline' ),
				'edit_item'     => __( 'Edit Timeline Item', 'evaficy-roadmap-timeline' ),
			),
			'public'              => false,
			'show_ui'             => true,
			'show_in_menu'        => 'evrt-general',
			'show_in_rest'        => true,
			'menu_icon'           => 'dashicons-calendar-alt',
			'supports'            => array( 'title', 'editor', 'thumbnail' ),
			'has_archive'         => false,
			'rewrite'             => false,
			'exclude_from_search' => true,
			'capability_type'     => 'post',
		)
	);

	register_taxonomy(
		'evrt_timeline',
		'evrt_item',
		array(
			'labels'            => array(
				'name'          => __( 'Timelines', 'evaficy-roadmap-timeline' ),
				'singular_name' => __( 'Timeline', 'evaficy-roadmap-timeline' ),
			),
			'hierarchical'      => false,
			'show_ui'           => true,
			'show_admin_column' => true,
			'show_in_menu'      => false,
			'show_in_rest'      => true,
			'rewrite'           => false,
		)
	);

	$meta_fields = array(
		'_evrt_start_date' => 'string',
		'_evrt_end_date'   => 'string',
		'_evrt_status'     => 'string',
		'_evrt_color'      => 'string',
		'_evrt_icon'       => 'string',
	);

	foreach ( $meta_fields as $key => $type ) {
		register_post_meta(
			'evrt_item',
			$key,
			array(
				'type'              => $type,
				'single'            => true,
				'show_in_rest'      => true,
				'sanitize_callback' => 'sanitize_text_field',
				'auth_callback'     => static function () {
					return current_user_can( 'edit_posts' );
				},
			)
		);
	}
}

/**
 * Returns the allowed status values and their labels.
 *
 * @return array<string,string>
 */
function evrt_get_statuses() {
	return array(
		'planned'     => __( 'Planned', 'evaficy-roadmap-timeline' ),
		'in-progress' => __( 'In progress', 'evaficy-roadmap-timeline' ),
		'done'        => __( 'Done', 'evaficy-roadmap-timeline' ),
		'delayed'     => __( 'Delayed', 'evaficy-roadmap-timeline' ),
	);
}
