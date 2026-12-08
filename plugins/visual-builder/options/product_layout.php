<?php
/*****************************************************************************************************************************************************
******************************************************************************************************************************************************
 
																	Product Top Element Position 
 
*/////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////

if( ! function_exists( 'vb_product_details_top_element_position_options' ) ) {
add_filter('vb_control_options', 'vb_product_details_top_element_position_options');
function vb_product_details_top_element_position_options($control,$return='') {
	
	
	$position=[
		""				=> __('Default','visual-builder'),
		"position_1"	=> __('Main','visual-builder'),
		"position_2"	=> __('Rating Above Title','visual-builder'),
		"position_3"	=> __('Price Above Rating','visual-builder'),
		"position_4"	=> __('Excerpt Above Price','visual-builder'),
		"position_5"	=> __('Price Above Title','visual-builder'),
		"position_6"	=> __('Stock Above Price','visual-builder'),
		"position_7"	=> __('Stock & Rating Row','visual-builder'),
		"position_8"	=> __('Bottom Section of Details','visual-builder'),
		"position_9"	=> __('Price at Bottom of Details','visual-builder'),
		"position_10"	=> __('Bottom Section of Details with Stock & Rating Row','visual-builder'),
		"position_11"	=> __('Above Image','visual-builder'),
		"position_12"	=> __('Price Above Image','visual-builder'),
		"position_13"	=> __('Excerpt Above Image  ','visual-builder'),
		"position_14"	=> __('Stock & Rating Row Above Image','visual-builder'),
		"position_15"	=> __('All Details Above Image','visual-builder'),
	 
	];
	 
	
	
	$control['product_details_top_element_position'] = $position;

  	 return !empty($return)?$control['product_details_top_element_position']:$control; 
} 
}

/*****************************************************************************************************************************************************
******************************************************************************************************************************************************
 
																	Product Start Element Position 
 
*/////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////

if( ! function_exists( 'vb_product_details_start_element_position_options' ) ) {
add_filter('vb_control_options', 'vb_product_details_start_element_position_options');
function vb_product_details_start_element_position_options($control,$return='') {
	
	
	$position=[
		""				=> __('Default','visual-builder'),
		"position_1"	=> __('Main','visual-builder'),
		"position_2"	=> __('Rating Above Title','visual-builder'),
		"position_3"	=> __('Price Above Rating','visual-builder'),
		"position_4"	=> __('Excerpt Above Price','visual-builder'),
		"position_5"	=> __('Price Above Title','visual-builder'),
		"position_6"	=> __('Stock Above Price','visual-builder'),
		"position_7"	=> __('Stock & Rating Row','visual-builder'),
		"position_8"	=> __('Bottom Section of Details','visual-builder'),
		"position_9"	=> __('Price at Bottom of Details','visual-builder'),
		"position_10"	=> __('Bottom Section of Details with Stock & Rating Row','visual-builder'),
	 
	 
	 
	];
	
	$control['product_details_start_element_position'] = $position;

  	 return !empty($return)?$control['product_details_start_element_position']:$control; 
} 
}

