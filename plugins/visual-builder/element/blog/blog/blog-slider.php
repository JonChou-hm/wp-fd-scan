<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit; // Exit if accessed directly.
}
/*****************************************************************************************************************************************************
******************************************************************************************************************************************************

																Blog Slider
																		
*//////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////
  	
 	$option['tab_group'][__('Slider','visual-builder')]=
	[
		"or_unfold"			=> [
									['{{px}}'=>'grid'], 
								],
	]; 

	$option['slider']=
	[
   		"type"					=> "total_control",
		"preview"				=> 	true,
  		"options"				=> "slider", 
 		"group"					=>  __('Slider','visual-builder'),
   		"remove_options"		=> array('effect'),
	 
		
  	];	 
	
 
 	$option['arrows']=
	[
   		"type"					=> "total_control",
		"preview"				=> 	true,
  		"options"				=> "arrows", 
		"default" 				=> array(
									"arrows"			 => "1",
   								),
  		"group"				=>  __('Slider','visual-builder'),
  		
  	];	
	
 	$option['pager']=
	[
   		"type"					=> "total_control",
		"preview"				=> 	true,
  		"options"				=> "pager",
  		"group"					=>  __('Slider','visual-builder'),
   		"remove_options"		=> array('pager_position','pager_visibility'),
				
  	];
 	