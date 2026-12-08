<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit; // Exit if accessed directly.
}
/*****************************************************************************************************************************************************
******************************************************************************************************************************************************

																  Product Layout
																		
*//////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////
 	$option['tab_group'][__('Layout','visual-builder')]=
	[
		"or_unfold"		=> 'template',
 	];
		 
  
	$option['module']=
	[
		"name"					=>  __('Image Alignment','visual-builder'),
		"type"					=> "total_control",
		"preview"				=> 	true,
		"group"					=>  __('Layout','visual-builder'),
		"default"				=>  array(
											'layout'	=>'top',
											'grid'		=>'3'
										),
		"options"				=> !empty($second)?"post_module_glider":'post_module_carousel', 
	];
			
	$option['module']["change_options"]['layout']["remove_options"]=[
																		'center',
																		'glider_center',
																		'glider_center_top',
																		'glider_center_start',
																		'glider_center_end'
																	];	
	 
		
	$option['details_start_element_position']=
	[
		"name"					=> __('Element Positions','visual-builder'),
 		"type"					=> "select",
 		"options"					=>  'product_details_start_element_position',
		"group"					=>  __('Layout','visual-builder'),
 		"or_fold"					=>  [ 	
											'start'			=>'layout',
										 	'end'			=>'layout',
											'glider_start'	=>'layout',
											'glider_end'	=>'layout'
										],
	];	
 
	$option['details_top_element_position']=
	[
		"name"					=> __('Element Positions','visual-builder'),
 		"type"					=> "select",
		"group"					=>  __('Layout','visual-builder'),
   		"options"				=>  'product_details_top_element_position',
		"or_fold"				=>  [ 
										'top'				=>'layout',
									 	'glider_top'	=>'layout',
									 	'glider_top_start'	=>'layout',
										'glider_top_end'	=>'layout'
									],
	];	
 
	
/*****************************************************************************************************************************************************
******************************************************************************************************************************************************

																  Product Second Layout
																		
*//////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////
 
 
	$option['details_start_element_position_second']=
	[
		"name"					=> __('Element Positions','visual-builder').' '.__('in Second Layout','visual-builder'),
 		"type"					=> "select",
		"group"					=>  __('Layout','visual-builder'),
 		"options"				=>  'product_details_start_element_position',
		"or_fold"				=>  [ 
											'glider_start'		=>'layout',
											'glider_end'		=>'layout',
											'glider_top_start'	=>'layout',
											'glider_top_end'	=>'layout'
										],
		
	];	
	 
 	$option['details_top_element_position_second']=
	[
		"name"					=> __('Element Positions','visual-builder').' '.__('in Second Layout','visual-builder'),
 		"type"					=> "select",
		"group"					=>  __('Layout','visual-builder'),
   		"options"				=>  'product_details_top_element_position',
		"or_fold"				=>  	[ 'glider_top'=>'layout' ],
	];	
	
 