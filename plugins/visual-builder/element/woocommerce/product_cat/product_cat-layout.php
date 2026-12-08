<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit; // Exit if accessed directly.
}
/*****************************************************************************************************************************************************
******************************************************************************************************************************************************

																  Blog Layout
																		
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
 																		'glider_top_start',
																		'glider_top_end',
																		'glider_center_top',
																		'glider_center_start',
																		'glider_center_end'
																	];	
	
	 
 	 /*
 	$option['module']['change_options']['grid']['change_options']=array(
		'100px' =>'100px '.__('Drag','visual-builder'),
		'150px' =>'150px '.__('Drag','visual-builder'),
		'200px' =>'200px '.__('Drag','visual-builder'),
		'250px' =>'250px '.__('Drag','visual-builder'),
		'300px' =>'300px '.__('Drag','visual-builder'), 
		'350px' =>'350px '.__('Drag','visual-builder'),
		'400px' =>'400px '.__('Drag','visual-builder'),
	);

	if(empty($row)){ 
	$option['module']['remove_options']=['row'];
	}*/