<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit; // Exit if accessed directly.
}
/*****************************************************************************************************************************************************
******************************************************************************************************************************************************

																    Pagination Options
																		
*//////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////   
if( ! function_exists( 'vb_pagination_options' ) ) {
add_filter('vb_control_options', 'vb_pagination_options');
function vb_pagination_options($control ) {
	  
	$option['pagination_start']= 
	[
		"name"					=>  __('Pagination','visual-builder'),
		"type"					=> "according_start",
   	];	
    $option['pagination_type']=   
 
	[
 		'name'			=> __('Pagination type','visual-builder'),
		'type' 			=>	'radio',
 		"options"		=>   array(
 				""				=> 	__('None','visual-builder'),
				"load_more"		=> 	__('Load On Click','visual-builder'),
				"page_numbers"		=>  esc_html__('Page Numbers','visual-builder'),
 
		)	
	];
	
   	$option['load_more_text']=
	[
		"name"					=> __('Custom "Load More" Text','visual-builder'),
   		"type"					=> "text",
   		"or_fold"				=> array("load_more"=>"pagination_type"),
 		'input_width'			=> '100%',

 		"placeholder"			=> vb_translate_default('load_more'),
  	];
 
 	$option['load_more_icon_type']=
	[
		"name"					=> __('Load More Icon Type','visual-builder'),
  		"default"				=> '',
  		"none"					=> 'none',
   		"or_fold"					=> array("load_more"=>"pagination_type"),
  		"type"					=> "radio",
      	"options"				=> array(
 										"" 			=> __('Default','visual-builder'),
 										"none" 			=> __('None','visual-builder'),
 										"icon"			=> __('Icon / Custom Icon','visual-builder'),
  									),
   	];
	
	
	$option['load_more_icon']=
	[
		"name"					=> __('Load More Icon','visual-builder'),
   		"type"					=> "icon",
   		"or_fold"				=> array("icon"=>"load_more_icon_type"),
 		 
   	];
	 
	
    $option['pagination_ajax']=   
 
	[
 		'name'			=> __('Pagination Ajax','visual-builder'),
		'type' 			=>	'radio',
		'default'		=>	'enable',
		'or_fold' 		=>	array('page_numbers'=>'pagination_type'),
		'none'			=> 'disable',
 		'options'		=> array(
									'enable'=> __('Enable','visual-builder'),
									'disable'=> __('Disable','visual-builder'),
								),		
 		 
	];
 	$option['pagination_end']= 
	[

		"type"					=> "according_end",
   	];	

	$control['pagination']=$option;
  	 return  $control; 
}
}