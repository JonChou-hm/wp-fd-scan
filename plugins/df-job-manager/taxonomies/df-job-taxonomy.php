<?php

function df_job_taxonomy_init() {
	register_taxonomy( 'df-job-taxonomy', array( 'df-job' ), array(
		'hierarchical'      => false,
		'public'            => true,
		'show_in_nav_menus' => true,
		'show_ui'           => true,
		'show_admin_column' => false,
		'query_var'         => true,
		'rewrite'           => true,
		'capabilities'      => array(
			'manage_terms'  => 'edit_posts',
			'edit_terms'    => 'edit_posts',
			'delete_terms'  => 'edit_posts',
			'assign_terms'  => 'edit_posts'
		),
		'labels'            => array(
			'name'                       => __( 'Job Categories', 'df-job-manager' ),
			'singular_name'              => _x( 'Job Category', 'taxonomy general name', 'df-job-manager' ),
			'search_items'               => __( 'Search Job Categories', 'df-job-manager' ),
			'popular_items'              => __( 'Popular Job Categories', 'df-job-manager' ),
			'all_items'                  => __( 'All Job Categories', 'df-job-manager' ),
			'parent_item'                => __( 'Parent Job Category', 'df-job-manager' ),
			'parent_item_colon'          => __( 'Parent Job Category:', 'df-job-manager' ),
			'edit_item'                  => __( 'Edit Job Category', 'df-job-manager' ),
			'update_item'                => __( 'Update Job Category', 'df-job-manager' ),
			'add_new_item'               => __( 'New Job Category', 'df-job-manager' ),
			'new_item_name'              => __( 'New Job Category', 'df-job-manager' ),
			'separate_items_with_commas' => __( 'Separate Job Categories with commas', 'df-job-manager' ),
			'add_or_remove_items'        => __( 'Add or remove Job Categories', 'df-job-manager' ),
			'choose_from_most_used'      => __( 'Choose from the most used Job Categories', 'df-job-manager' ),
			'not_found'                  => __( 'No Job Categories found.', 'df-job-manager' ),
			'menu_name'                  => __( 'Job Categories', 'df-job-manager' ),
		),
		'show_in_rest'      => true,
		'rest_base'         => 'df-job-taxonomy',
		'rest_controller_class' => 'WP_REST_Terms_Controller',
	) );

}
add_action( 'init', 'df_job_taxonomy_init' );
