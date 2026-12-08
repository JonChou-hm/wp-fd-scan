<?php
/**
 * Calendar custom post type.
 *
 * @package RaulRochaCalendar_Calendar
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Registers the Calendar configuration data structure.
 */
class RaulRochaCalendar_Calendars_CPT {
	public const POST_TYPE = 'rrcal_calendar';

	/**
	 * Registers the calendar post type.
	 */
	public function register_post_type(): void {
		$labels = array(
			'name'               => _x( 'Calendars', 'Post type general name', 'raul-rocha-calendar' ),
			'singular_name'      => _x( 'Calendar', 'Post type singular name', 'raul-rocha-calendar' ),
			'menu_name'          => __( 'Raul Rocha Calendar', 'raul-rocha-calendar' ),
			'name_admin_bar'     => __( 'Calendar', 'raul-rocha-calendar' ),
			'add_new'            => __( 'Add New', 'raul-rocha-calendar' ),
			'add_new_item'       => __( 'Add New Calendar', 'raul-rocha-calendar' ),
			'new_item'           => __( 'New Calendar', 'raul-rocha-calendar' ),
			'edit_item'          => __( 'Edit Calendar', 'raul-rocha-calendar' ),
			'view_item'          => __( 'View Calendar', 'raul-rocha-calendar' ),
			'all_items'          => __( 'Calendars', 'raul-rocha-calendar' ),
			'search_items'       => __( 'Search Calendars', 'raul-rocha-calendar' ),
			'not_found'          => __( 'No calendars found.', 'raul-rocha-calendar' ),
			'not_found_in_trash' => __( 'No calendars found in Trash.', 'raul-rocha-calendar' ),
		);

		register_post_type(
			self::POST_TYPE,
			array(
				'labels'             => $labels,
				'public'             => false,
				'publicly_queryable' => false,
				'show_ui'            => true,
				'show_in_menu'       => 'edit.php?post_type=' . RaulRochaCalendar_Events_CPT::POST_TYPE,
				'show_in_rest'       => true,
				'query_var'          => false,
				'rewrite'            => false,
				'capability_type'    => 'post',
				'hierarchical'       => false,
				'supports'           => array( 'title' ),
			)
		);
	}
}
