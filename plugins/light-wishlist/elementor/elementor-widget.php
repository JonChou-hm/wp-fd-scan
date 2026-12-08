<?php

if ( ! defined( 'ABSPATH' ) ) exit; // Exit if accessed directly

function elementor_widget_init( $widgets_manager ) {

	require_once( __DIR__ . '/widgets/light-wishlist-button-widget.php' );

	$widgets_manager->register( new \Light_Wishlist_Elementor_Widget() );

}