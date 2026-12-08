<?php
/**
 * Event custom post type and taxonomies.
 *
 * @package RaulRochaCalendar_Calendar
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Registers the Event data structures.
 */
class RaulRochaCalendar_Events_CPT {
	public const POST_TYPE    = 'rrcal_event';
	public const TAX_CATEGORY = 'rrcal_event_category';
	public const TAX_TAG      = 'rrcal_event_tag';

	/**
	 * Registers the event post type.
	 */
	public function register_post_type(): void {
		$labels = array(
			'name'                  => _x( 'Events', 'Post type general name', 'raul-rocha-calendar' ),
			'singular_name'         => _x( 'Event', 'Post type singular name', 'raul-rocha-calendar' ),
			'menu_name'             => __( 'Raul Rocha Calendar', 'raul-rocha-calendar' ),
			'name_admin_bar'        => __( 'Event', 'raul-rocha-calendar' ),
			'add_new'               => __( 'Add New', 'raul-rocha-calendar' ),
			'add_new_item'          => __( 'Add New Event', 'raul-rocha-calendar' ),
			'new_item'              => __( 'New Event', 'raul-rocha-calendar' ),
			'edit_item'             => __( 'Edit Event', 'raul-rocha-calendar' ),
			'view_item'             => __( 'View Event', 'raul-rocha-calendar' ),
			'all_items'             => __( 'Events', 'raul-rocha-calendar' ),
			'search_items'          => __( 'Search Events', 'raul-rocha-calendar' ),
			'parent_item_colon'     => __( 'Parent Events:', 'raul-rocha-calendar' ),
			'not_found'             => __( 'No events found.', 'raul-rocha-calendar' ),
			'not_found_in_trash'    => __( 'No events found in Trash.', 'raul-rocha-calendar' ),
			'featured_image'        => __( 'Event image', 'raul-rocha-calendar' ),
			'set_featured_image'    => __( 'Set event image', 'raul-rocha-calendar' ),
			'remove_featured_image' => __( 'Remove event image', 'raul-rocha-calendar' ),
			'use_featured_image'    => __( 'Use as event image', 'raul-rocha-calendar' ),
		);

		register_post_type(
			self::POST_TYPE,
			array(
				'labels'             => $labels,
				'public'             => true,
				'publicly_queryable' => true,
				'show_ui'            => true,
				'show_in_menu'       => true,
				'show_in_rest'       => true,
				'menu_icon'          => 'dashicons-calendar-alt',
				'query_var'          => true,
				'rewrite'            => array( 'slug' => 'eventos' ),
				'capability_type'    => 'post',
				'has_archive'        => true,
				'hierarchical'       => false,
				'menu_position'      => 26,
				'supports'           => array( 'title', 'editor', 'excerpt', 'thumbnail' ),
				'taxonomies'         => array( self::TAX_CATEGORY, self::TAX_TAG ),
			)
		);
	}

	/**
	 * Registers event taxonomies.
	 */
	public function register_taxonomies(): void {
		register_taxonomy(
			self::TAX_CATEGORY,
			array( self::POST_TYPE ),
			array(
				'labels'            => array(
					'name'              => _x( 'Event Categories', 'taxonomy general name', 'raul-rocha-calendar' ),
					'singular_name'     => _x( 'Event Category', 'taxonomy singular name', 'raul-rocha-calendar' ),
					'search_items'      => __( 'Search Event Categories', 'raul-rocha-calendar' ),
					'all_items'         => __( 'All Event Categories', 'raul-rocha-calendar' ),
					'parent_item'       => __( 'Parent Event Category', 'raul-rocha-calendar' ),
					'parent_item_colon' => __( 'Parent Event Category:', 'raul-rocha-calendar' ),
					'edit_item'         => __( 'Edit Event Category', 'raul-rocha-calendar' ),
					'update_item'       => __( 'Update Event Category', 'raul-rocha-calendar' ),
					'add_new_item'      => __( 'Add New Event Category', 'raul-rocha-calendar' ),
					'new_item_name'     => __( 'New Event Category Name', 'raul-rocha-calendar' ),
					'menu_name'         => __( 'Categories', 'raul-rocha-calendar' ),
				),
				'hierarchical'      => true,
				'public'            => true,
				'show_ui'           => true,
				'show_admin_column' => true,
				'show_in_rest'      => true,
				'query_var'         => true,
				'rewrite'           => array( 'slug' => 'eventos/categoria' ),
			)
		);

		register_taxonomy(
			self::TAX_TAG,
			array( self::POST_TYPE ),
			array(
				'labels'            => array(
					'name'                       => _x( 'Event Tags', 'taxonomy general name', 'raul-rocha-calendar' ),
					'singular_name'              => _x( 'Event Tag', 'taxonomy singular name', 'raul-rocha-calendar' ),
					'search_items'               => __( 'Search Event Tags', 'raul-rocha-calendar' ),
					'popular_items'              => __( 'Popular Event Tags', 'raul-rocha-calendar' ),
					'all_items'                  => __( 'All Event Tags', 'raul-rocha-calendar' ),
					'edit_item'                  => __( 'Edit Event Tag', 'raul-rocha-calendar' ),
					'update_item'                => __( 'Update Event Tag', 'raul-rocha-calendar' ),
					'add_new_item'               => __( 'Add New Event Tag', 'raul-rocha-calendar' ),
					'new_item_name'              => __( 'New Event Tag Name', 'raul-rocha-calendar' ),
					'separate_items_with_commas' => __( 'Separate event tags with commas', 'raul-rocha-calendar' ),
					'add_or_remove_items'        => __( 'Add or remove event tags', 'raul-rocha-calendar' ),
					'choose_from_most_used'      => __( 'Choose from the most used event tags', 'raul-rocha-calendar' ),
					'menu_name'                  => __( 'Tags', 'raul-rocha-calendar' ),
				),
				'hierarchical'      => false,
				'public'            => true,
				'show_ui'           => true,
				'show_admin_column' => true,
				'show_in_rest'      => true,
				'query_var'         => true,
				'rewrite'           => array( 'slug' => 'eventos/tag' ),
			)
		);
	}
}
