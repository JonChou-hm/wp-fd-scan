<?php
/**
 * This file defines functions for custom post type.
 *
 * @link       http://jointmedia.de/
 * @since      1.0.0
 *
 * @package    C2spdf
 * @subpackage C2spdf/includes
 */

/**
 * A class definition for custom post type.
 *
 * @since      1.0.0
 * @package    C2spdf
 * @subpackage C2spdf/includes
 * @author     Joint Media <contact@jointmedia.de>
 */
class C2spdf_Cpt_Controller {

	/**
	 * Create custom post type.
	 *
	 * @since    1.0.0
	 *
	 * @param   string $cpt_name       Custom post type name.
	 * @param   string $singular_name  Custom post type name.
	 * @param   string $show_in_menu   Post type show in which menu.
	 * @param   string $menu_name      Menu name.
	 * @param   string $menu_icon      Menu icon.
	 * @param   string $order_by       Order by.
	 */
	public function create_cpt( $cpt_name, $singular_name, $show_in_menu = '', $menu_name = '', $menu_icon = '', $order_by = '' ) {

		// Create plural name from name.
		$plural_name = $singular_name . 's';

		// Supports parameters.
		$supports = array(
			'title',
			'editor',
			'thumbnail',
		);

		// Labels parameters.
		$labels = array(
			'name'                  => 'All ' . $plural_name,
			'singular_name'         => $singular_name,
			'menu_name'             => "$menu_name",
			'name_admin_bar'        => $singular_name,
			'add_new'               => 'Add New ' . $singular_name,
			'add_new_item'          => 'Add New ' . $singular_name,
			'new_item'              => 'New ' . $singular_name,
			'edit_item'             => 'Edit ' . $singular_name,
			'view_item'             => 'View ' . $singular_name,
			'all_items'             => $plural_name,
			'search_items'          => 'Search ' . $singular_name,
			'not_found'             => 'No ' . $singular_name . ' Found',
			// Overrides the “Featured Image” label
			'featured_image'        => __( 'Add Image', 'click2selectpdf' ),

			// Overrides the “Set featured image” label
			'set_featured_image'    => __( 'Select image', 'click2selectpdf' ),

			// Overrides the “Remove featured image” label
			'remove_featured_image' => __( 'Remove image', 'click2selectpdf' ),

			// Overrides the “Use as featured image” label
			'use_featured_image'    => __( 'Use as featured image', 'click2selectpdf' ),
		);

		// Post type arguments.
		$args = array(
			'supports'            => $supports,
			'labels'              => $labels,
			'public'              => false,
			'publicly_queryable'  => false,
			'show_ui'             => true,
			'exclude_from_search' => true,
			'show_in_nav_menus'   => false,
			'rewrite'             => false,
			'menu_position'       => 100,
		);

		// Set post type menu order.
		if ( 'menu_order' === $order_by ) {
			$args['has_archive']  = true;
			$args['hierarchical'] = true;
		}

		// Set menu icon.
		if ( $menu_icon ) {
			$args['menu_icon'] = $menu_icon;
		}

		// Check to show in menu.
		if ( $show_in_menu ) {
			$args['show_in_menu'] = $show_in_menu;
		}

		// Register post type.
		register_post_type(
			$cpt_name,
			$args
		);
	}

	/**
	 * Update messages on custom post type.
	 *
	 * @since    1.0.0
	 *
	 * @param   array  $messages       Default post messages.
	 * @param   string $post_type      Post type.
	 * @param   string $post_name      Post name.
	 * @return  array  $messages       Updated messages.
	 */
	public function messages( $messages, $post_type, $post_name ) {
		global $post, $post_ID;

		// Translators: %s is the name of the post.
		$post_name = esc_html( sprintf( __( 'Post name: %s', 'click2selectpdf' ), $post_name ) );

		// Change custom post type messages.
		$messages[ $post_type ] = array(
			0  => '',
			1  => $post_name . ' ' . __( 'updated.', 'click2selectpdf' ),
			2  => $post_name . ' ' . __( 'updated.', 'click2selectpdf' ),
			3  => $post_name . ' ' . __( 'deleted.', 'click2selectpdf' ),
			4  => $post_name . ' ' . __( 'updated.', 'click2selectpdf' ),
			5  => $post_name . ' ' . __( 'restored.', 'click2selectpdf' ),
			6  => $post_name . ' ' . __( 'added.', 'click2selectpdf' ),
			7  => $post_name . ' ' . __( 'saved.', 'click2selectpdf' ),
			8  => sprintf( $post_name . ' ' . __( 'submitted.', 'click2selectpdf' ), esc_url( add_query_arg( 'preview', 'true', get_permalink( $post_ID ) ) ) ),
			9  => $post_name . ' ' . __( 'scheduled.', 'click2selectpdf' ),
			10 => sprintf( $post_name . ' ' . __( 'draft updated.', 'click2selectpdf' ), esc_url( add_query_arg( 'preview', 'true', get_permalink( $post_ID ) ) ) ),
		);

		return $messages;
	}

}
