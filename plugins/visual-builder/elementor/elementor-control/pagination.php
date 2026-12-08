<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit; // Exit if accessed directly.
}
/*****************************************************************************************************************************************************
******************************************************************************************************************************************************

																Elementor Pagination Options
																		
*////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////// 
if( ! function_exists( 'vb_pagination_elementor' ) ) {
function vb_pagination_elementor() {
	  
	$elementor['pagination_start']= 
	[
		"label"					=>  __('Pagination','visual-builder'),
		"type"					=> "section_start",
   	]; 
    $elementor['pagination_type']=   
 
	[
 		'label'			=> __('Pagination type','visual-builder'),
		'type' 			=>	'select',
 		"options"		=>   array(
 								""				=> 	__('None','visual-builder'),
								"load_more"		=> 	__('Load On Click','visual-builder'),
								"page_numbers"	=>  __('Page Numbers','visual-builder'),
 
		)	
	];
	
   	$elementor['load_more_text']=
	[
		"label"					=> __('Custom "Load More" Text','visual-builder'),
   		"type"					=> "text",
   		"condition"				=> ["pagination_type"=>"load_more"],
 		"placeholder"			=> vb_translate_default('load_more'),
  	];
  
	 
   	$elementor['pagination_ajax']=
	[
		"label"					=> __('Pagination Ajax','visual-builder'),
   		"type"					=> "switcher",
   		"condition"				=> ["pagination_type"=>"page_numbers"],
 		'return_value'			=> 'enable',
  	];
  
	 
	$elementor['pagination_end']= 
	[
 		"type"					=> "section_end",
   	];	 
	return $elementor;
}
}