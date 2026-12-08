<?php
/**
 * Organizer custom post type.
 *
 * @package RaulRochaCalendar_Calendar
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Registers the Organizer data structure.
 */
class RaulRochaCalendar_Organizers_CPT {
	public const POST_TYPE = 'rrcal_organizer';

	/**
	 * Registers the organizer post type.
	 */
	public function register_post_type(): void {
		$labels = array(
			'name'                  => _x( 'Organizers', 'Post type general name', 'raul-rocha-calendar' ),
			'singular_name'         => _x( 'Organizer', 'Post type singular name', 'raul-rocha-calendar' ),
			'menu_name'             => __( 'Organizers', 'raul-rocha-calendar' ),
			'name_admin_bar'        => __( 'Organizer', 'raul-rocha-calendar' ),
			'add_new'               => __( 'Add New', 'raul-rocha-calendar' ),
			'add_new_item'          => __( 'Add New Organizer', 'raul-rocha-calendar' ),
			'new_item'              => __( 'New Organizer', 'raul-rocha-calendar' ),
			'edit_item'             => __( 'Edit Organizer', 'raul-rocha-calendar' ),
			'view_item'             => __( 'View Organizer', 'raul-rocha-calendar' ),
			'all_items'             => __( 'Organizers', 'raul-rocha-calendar' ),
			'search_items'          => __( 'Search Organizers', 'raul-rocha-calendar' ),
			'parent_item_colon'     => __( 'Parent Organizers:', 'raul-rocha-calendar' ),
			'not_found'             => __( 'No organizers found.', 'raul-rocha-calendar' ),
			'not_found_in_trash'    => __( 'No organizers found in Trash.', 'raul-rocha-calendar' ),
			'featured_image'        => __( 'Organizer image', 'raul-rocha-calendar' ),
			'set_featured_image'    => __( 'Set organizer image', 'raul-rocha-calendar' ),
			'remove_featured_image' => __( 'Remove organizer image', 'raul-rocha-calendar' ),
			'use_featured_image'    => __( 'Use as organizer image', 'raul-rocha-calendar' ),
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
				'rewrite'            => array( 'slug' => 'organizadores' ),
				'capability_type'    => 'post',
				'has_archive'        => true,
				'hierarchical'       => false,
				'supports'           => array( 'title', 'editor', 'excerpt', 'thumbnail' ),
			)
		);
	}
}
