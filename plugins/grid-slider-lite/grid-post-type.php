<?php
// Register Custom Post Type
if( !defined( 'ABSPATH') ) exit();
function cyt_post_type_grid_slider() {
	$labels = array(
		'name'                => _x( 'Grid Slider', 'Post Type General Name', GRID_TEXT_DOMAIN ),
		'singular_name'       => _x( 'Grid Slider', 'Post Type Singular Name', GRID_TEXT_DOMAIN ),
		'menu_name'           => __( 'Grid Slider', GRID_TEXT_DOMAIN ),
		'name_admin_bar'      => __( 'Grid Slider', GRID_TEXT_DOMAIN ),
		'parent_item_colon'   => __( 'Parent Item:', GRID_TEXT_DOMAIN ),
		'all_items'           => __( 'All Items', GRID_TEXT_DOMAIN ),
		'add_new_item'        => __( 'Add New Item', GRID_TEXT_DOMAIN ),
		'add_new'             => __( 'Add New', GRID_TEXT_DOMAIN ),
		'new_item'            => __( 'New Item', GRID_TEXT_DOMAIN ),
		'edit_item'           => __( 'Edit Item', GRID_TEXT_DOMAIN ),
		'update_item'         => __( 'Update Item', GRID_TEXT_DOMAIN ),
		'view_item'           => __( 'View Item', GRID_TEXT_DOMAIN ),
		'search_items'        => __( 'Search Item', GRID_TEXT_DOMAIN ),
		'not_found'           => __( 'Not found', GRID_TEXT_DOMAIN ),
		'not_found_in_trash'  => __( 'Not found in Trash', GRID_TEXT_DOMAIN ),
	);
	$rewrite = array(
		'slug'                => 'cyt-gridslider',
		'with_front'          => true,
		'pages'               => true,
		'feeds'               => true,
	);
	$args = array(
		'label'               => __( 'Grid Slider', GRID_TEXT_DOMAIN ),
		'description'         => __( 'Post Type Description', GRID_TEXT_DOMAIN ),
		'labels'              => $labels,
		'supports'            => array( 'title', 'thumbnail' ),
		'menu_icon' 		  => 'dashicons-grid-view',
		'taxonomies'          => array( '' ),
		'hierarchical'        => false,
		'public'              => false,
		'show_ui'             => false,
		'show_in_menu'        => false,
		'menu_grid'       	  => 5,
		'show_in_admin_bar'   => false,
		'show_in_nav_menus'   => false,
		'can_export'          => true,
		'has_archive'         => false,
		'exclude_from_search' => true,
		'publicly_queryable'  => false,
		'rewrite'             => $rewrite,
		'capability_type'     => 'page',
	);
	register_post_type( 'cyt-gridslider', $args );
}
add_action( 'init', 'cyt_post_type_grid_slider', 10 );