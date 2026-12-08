<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit; // Exit if accessed directly.
}
/*****************************************************************************************************************************************************
******************************************************************************************************************************************************

																 Story Layout
																		
*//////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////
 	$option['module']=
	[
		"name"					=>  __('Image Alignment','visual-builder'),
   		"type"					=> "total_control",
		"preview"				=> 	true,
  		"group"					=>  __('Layout','visual-builder'),
  		"default"				=>  array(
										'layout'	=>'top',
										'grid'		=>'10'
									),
  		"options"				=> "post_module_carousel", 
 	];
  
 			
	$option['module']["change_options"]['layout']["remove_options"]=[
																		'center',
																		'glider_center',
																		'glider_center_top',
																		'glider_center_start',
																		'glider_center_end'
																	];	

	$option['module']['remove_options']=['row'];

