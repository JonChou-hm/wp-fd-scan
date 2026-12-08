<?php

// Register Sidebars

// Sidebar for all users

function dashboard_sidebar_info() {

	$args = array(
		'id'            => 'dahsboard',
		'name'          => 'Dashboard',
		'description'   => __( 'Widget dashboard', 'dashboard-wiget' ),
		'before_title'  => '<h3 class="htitle">',
		'after_title'   => '</h3>',
		'before_widget' => '<div class="cont">',
		'after_widget'  => '</div>',
	);
	register_sidebar( $args );

}
add_action( 'widgets_init', 'dashboard_sidebar_info' );

// Sidebar for editor

function dashboard_sidebar_info_editor() {

	$args = array(
		'id'            => 'dahsboard_editor',
		'name'          => __( 'Dashboard for Editor' ),
		'description'   => __( 'Widget dashboard for editor', 'dashboard-wiget' ),
		'before_title'  => '<h3 class="htitle">',
		'after_title'   => '</h3>',
		'before_widget' => '<div class="cont">',
		'after_widget'  => '</div>',
	);
	register_sidebar( $args );

}
add_action( 'widgets_init', 'dashboard_sidebar_info_editor' );

// Sidebar for author

function dashboard_sidebar_info_author() {

	$args = array(
		'id'            => 'dahsboard_author',
		'name'          => __( 'Dashboard for Author' ),
		'description'   => __( 'Widget dashboard for author', 'dashboard-wiget' ),
		'before_title'  => '<h3 class="htitle">',
		'after_title'   => '</h3>',
		'before_widget' => '<div class="cont">',
		'after_widget'  => '</div>',
	);
	register_sidebar( $args );

}
add_action( 'widgets_init', 'dashboard_sidebar_info_author' );
?>