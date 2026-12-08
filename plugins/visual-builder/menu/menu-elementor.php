<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit; // Exit if accessed directly.
}
/*************************************************************************************************************************************************************************
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
 																		Menu Elementor Options
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
**************************************************************************************************************************************************************************/
if( ! function_exists( 'vb_menu_elementor_options' ) ) {
add_filter('vb_menu_options', 'vb_menu_elementor_options');
function vb_menu_elementor_options($global) {
 	 
	$global['elementor'] = 
	[
		'name'					=> 	esc_html__('Elementor','visual-builder'),
		'classes'					=> 	'vb-menu-depth-1 vb-menu-remove-options',
		'type'					=>  'element',
	];  
 	
	$option["elementor"]=
	[
		"name"					=> __('Select Page','visual-builder'),
		"type"					=> "select", 
		"options"				=> vb_page_builder_options(), 
	];	
 	$global['elementor']['options']=$option;
     return $global;
} 
} 
/*************************************************************************************************************************************************************************
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
 																		Menu Elementor Start
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
**************************************************************************************************************************************************************************/
if( ! function_exists( 'vb_menu_elementor_start_config' ) ) {
add_filter('vb_menu_start_elementor', 'vb_menu_elementor_start_config', 10, 4);
function vb_menu_elementor_start_config($item,$depth,$args,$id) {
	$data= vb_decode(vb_menu_data($item,'vb_data'),'dt');
 	wp_reset_postdata();
 	$page_builder=vb_empty($data,'elementor');
	echo '<li class="vb-menu-builder" >';
	if(!empty($page_builder)){
		$post_name = get_page_by_path($page_builder);
		$argss = array(
			'p' => $post_name->ID,  
			'post_type' => 'page',
			'post_status' => 'publish',
			'posts_per_page' => 1,
			'number' => 1,
		);
		$query = new WP_Query($argss);
		if( $query->have_posts() ) : 
		while ( $query->have_posts() ) : $query->the_post(); 		
				echo '<div class="vb-page-builder">';
					the_content();
				echo '</div>';
		endwhile; 
		endif; 
 				
	} 
 
	echo '</li>';
	wp_reset_postdata();
}
}
/*************************************************************************************************************************************************************************
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
 																		Menu Elementor End
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
**************************************************************************************************************************************************************************/
if( ! function_exists( 'vb_menu_elementor_end_config' ) ) {
add_filter('vb_menu_end_elementor', 'vb_menu_elementor_end_config',10, 3);
function vb_menu_elementor_end_config($item,$depth,$args) {
 
}  
}