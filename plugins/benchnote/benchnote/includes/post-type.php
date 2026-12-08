<?php
/**
 * The Projects post type and its two taxonomies.
 *
 * @package Benchnote
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The URL base for projects, "work" by default (example.com/work/my-project/).
 *
 * @return string
 */
function benchnote_slug() {
	/**
	 * Filters the URL base of projects and their archive.
	 *
	 * @param string $slug URL base, without slashes.
	 */
	return trim( (string) apply_filters( 'benchnote_slug', 'work' ), '/' );
}

/**
 * Register the Projects post type, Project categories and Project tags.
 */
function benchnote_register_post_type() {
	$slug = benchnote_slug();

	// Taxonomies first, so their addresses (/work/category/…) win over project addresses.
	register_taxonomy(
		'benchnote_category',
		BENCHNOTE_POST_TYPE,
		array(
			'labels'            => array(
				'name'          => __( 'Project categories', 'benchnote' ),
				'singular_name' => __( 'Project category', 'benchnote' ),
				'menu_name'     => __( 'Categories', 'benchnote' ),
				'add_new_item'  => __( 'Add new project category', 'benchnote' ),
			),
			'hierarchical'      => true,
			'public'            => true,
			'show_in_rest'      => true,
			'show_admin_column' => true,
			'rewrite'           => array(
				'slug'       => $slug . '/category',
				'with_front' => false,
			),
		)
	);

	register_taxonomy(
		'benchnote_tag',
		BENCHNOTE_POST_TYPE,
		array(
			'labels'            => array(
				'name'          => __( 'Project tags', 'benchnote' ),
				'singular_name' => __( 'Project tag', 'benchnote' ),
				'menu_name'     => __( 'Tags', 'benchnote' ),
				'add_new_item'  => __( 'Add new project tag', 'benchnote' ),
			),
			'hierarchical'      => false,
			'public'            => true,
			'show_in_rest'      => true,
			'show_admin_column' => true,
			'rewrite'           => array(
				'slug'       => $slug . '/tag',
				'with_front' => false,
			),
		)
	);

	register_post_type(
		BENCHNOTE_POST_TYPE,
		array(
			'labels'        => array(
				'name'                  => __( 'Projects', 'benchnote' ),
				'singular_name'         => __( 'Project', 'benchnote' ),
				'menu_name'             => __( 'Projects', 'benchnote' ),
				'all_items'             => __( 'All projects', 'benchnote' ),
				'add_new_item'          => __( 'Add new project', 'benchnote' ),
				'add_new'               => __( 'Add project', 'benchnote' ),
				'edit_item'             => __( 'Edit project', 'benchnote' ),
				'new_item'              => __( 'New project', 'benchnote' ),
				'view_item'             => __( 'View project', 'benchnote' ),
				'view_items'            => __( 'View projects', 'benchnote' ),
				'search_items'          => __( 'Search projects', 'benchnote' ),
				'not_found'             => __( 'No projects found.', 'benchnote' ),
				'not_found_in_trash'    => __( 'No projects found in the trash.', 'benchnote' ),
				'archives'              => __( 'Work', 'benchnote' ),
				'featured_image'        => __( 'Project image', 'benchnote' ),
				'set_featured_image'    => __( 'Set project image', 'benchnote' ),
				'remove_featured_image' => __( 'Remove project image', 'benchnote' ),
				'use_featured_image'    => __( 'Use as project image', 'benchnote' ),
				'item_published'        => __( 'Project published.', 'benchnote' ),
				'item_updated'          => __( 'Project updated.', 'benchnote' ),
			),
			'public'        => true,
			'show_in_rest'  => true,
			'has_archive'   => $slug,
			'rewrite'       => array(
				'slug'       => $slug,
				'with_front' => false,
			),
			'menu_icon'     => 'dashicons-hammer',
			'menu_position' => 21,
			'supports'      => array( 'title', 'editor', 'excerpt', 'thumbnail', 'revisions', 'custom-fields', 'page-attributes', 'comments' ),
		)
	);
}
add_action( 'init', 'benchnote_register_post_type' );

/**
 * Archive title: "Work" instead of the post type name "Projects".
 *
 * @param string $title     Title.
 * @param string $post_type Post type.
 * @return string
 */
function benchnote_archive_title( $title, $post_type ) {
	if ( BENCHNOTE_POST_TYPE !== $post_type ) {
		return $title;
	}
	$object = get_post_type_object( BENCHNOTE_POST_TYPE );
	return $object ? $object->labels->archives : $title;
}
add_filter( 'post_type_archive_title', 'benchnote_archive_title', 10, 2 );
