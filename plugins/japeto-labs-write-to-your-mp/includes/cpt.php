<?php

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

function wtym_cpt_init() {
	add_action( 'init', 'wtym_register_campaign_cpt' );
}

function wtym_register_campaign_cpt() {
	register_post_type( 'wtym_campaign', array(
		'labels'          => array(
			'name'               => __( 'Campaigns', 'japeto-labs-write-to-your-mp' ),
			'singular_name'      => __( 'Campaign', 'japeto-labs-write-to-your-mp' ),
			'menu_name'          => __( 'Write to Your MP', 'japeto-labs-write-to-your-mp' ),
			'add_new_item'       => __( 'Add New Campaign', 'japeto-labs-write-to-your-mp' ),
			'edit_item'          => __( 'Edit Campaign', 'japeto-labs-write-to-your-mp' ),
			'new_item'           => __( 'New Campaign', 'japeto-labs-write-to-your-mp' ),
			'view_item'          => __( 'View Campaign', 'japeto-labs-write-to-your-mp' ),
			'search_items'       => __( 'Search Campaigns', 'japeto-labs-write-to-your-mp' ),
			'not_found'          => __( 'No campaigns yet', 'japeto-labs-write-to-your-mp' ),
		),
		'public'          => false,
		'show_ui'         => true,
		'show_in_menu'    => true,
		'menu_icon'       => 'dashicons-email-alt',
		'menu_position'   => 26,
		'supports'        => array( 'title' ),
		'capability_type' => 'post',
		'map_meta_cap'    => true,
	) );
}
