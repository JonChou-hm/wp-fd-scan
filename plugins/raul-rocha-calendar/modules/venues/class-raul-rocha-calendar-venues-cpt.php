<?php
/**
 * Venue custom post type.
 *
 * @package RaulRochaCalendar_Calendar
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Registers the Venue data structure.
 */
class RaulRochaCalendar_Venues_CPT {
	public const POST_TYPE = 'rrcal_venue';

	/**
	 * Registers the venue post type.
	 */
	public function register_post_type(): void {
		$labels = array(
			'name'                  => _x( 'Venues', 'Post type general name', 'raul-rocha-calendar' ),
			'singular_name'         => _x( 'Venue', 'Post type singular name', 'raul-rocha-calendar' ),
			'menu_name'             => __( 'Venues', 'raul-rocha-calendar' ),
			'name_admin_bar'        => __( 'Venue', 'raul-rocha-calendar' ),
			'add_new'               => __( 'Add New', 'raul-rocha-calendar' ),
			'add_new_item'          => __( 'Add New Venue', 'raul-rocha-calendar' ),
			'new_item'              => __( 'New Venue', 'raul-rocha-calendar' ),
			'edit_item'             => __( 'Edit Venue', 'raul-rocha-calendar' ),
			'view_item'             => __( 'View Venue', 'raul-rocha-calendar' ),
			'all_items'             => __( 'Venues', 'raul-rocha-calendar' ),
			'search_items'          => __( 'Search Venues', 'raul-rocha-calendar' ),
			'parent_item_colon'     => __( 'Parent Venues:', 'raul-rocha-calendar' ),
			'not_found'             => __( 'No venues found.', 'raul-rocha-calendar' ),
			'not_found_in_trash'    => __( 'No venues found in Trash.', 'raul-rocha-calendar' ),
			'featured_image'        => __( 'Venue image', 'raul-rocha-calendar' ),
			'set_featured_image'    => __( 'Set venue image', 'raul-rocha-calendar' ),
			'remove_featured_image' => __( 'Remove venue image', 'raul-rocha-calendar' ),
			'use_featured_image'    => __( 'Use as venue image', 'raul-rocha-calendar' ),
		);

		register_post_type(
			self::POST_TYPE,
			array(
				'labels'             => $labels,
				'public'             => true,
				'publicly_queryable' => true,
				'show_ui'            => true,
				'show_in_menu'       => 'edit.php?post_type=' . RaulRochaCalendar_Events_CPT::POST_TYPE,
				'show_in_rest'       => true,
				'query_var'          => true,
				'rewrite'            => array( 'slug' => 'locais' ),
				'capability_type'    => 'post',
				'has_archive'        => true,
				'hierarchical'       => false,
				'supports'           => array( 'title', 'editor', 'excerpt', 'thumbnail' ),
			)
		);
	}
}
