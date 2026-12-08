<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit; // Exit if accessed directly.
}
/*************************************************************************************************************************************************************************
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
 																	Item Options
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
**************************************************************************************************************************************************************************/  
if( ! function_exists( 'vb_items_options' ) ) {
add_filter('vb_control_options', 'vb_items_options');
function vb_items_options($control ) {

	$option['items_heading']=
	[
		"name"					=>  __('Items','visual-builder'),
		"type"					=> "heading",
		"default"				=> "",
 		"group"					=>  __('Layout','visual-builder'),
    
	];	
	
 
	$option['sticky']=
	[
		"name"					=>  __('Sticky Items','visual-builder'),
		"type"					=> "multicheck",
		"default"				=> "",
 		"group"					=>  __('Layout','visual-builder'),
		"preview"				=> true,
 		"options"				=>  array(
										'desktop'			=> __('Desktop','visual-builder'),
										'tablet'			=> __('Tablet','visual-builder'),
										'mobile'			=> __('Mobile','visual-builder'),
 								)
    
	];	
	
 
	foreach (vb_repsonsive_array() as $id =>$responsive) {
 		
		$option["flex_direction{$id}"] = [
			"name"					=>  __('Direction','visual-builder'),
			"type"					=> "choose",
			"default"				=> "",
			"responsive"			=> $responsive,
			"group"					=>  __('Layout','visual-builder'),
			"preview"				=> true,
			"options"				=>  array( 
											''					=> 'none',		
											'row'				=> 'arrow-right',		
											'column'			=> 'arrow-bottom',
											'row-reverse'				=> 'arrow-left',
											'column-reverse'		=> 'arrow-top',
									),	 		 
		];
		  
		$value_tablet=($responsive=='tablet' || $responsive=='mobile')?'flex_direction_tablet':'';
		$value_mobile=($responsive=='mobile')?'flex_direction_mobile':'';
		
		$option["justify_content{$id}"] = 
		[
			"name"					=>  __('Justify Content','visual-builder'),
			"type"					=> "choose",
			"default"				=> "",
			"responsive"			=> $responsive,
			"group"					=>  __('Layout','visual-builder'),
			"preview"				=> true,
			"value"					=> array(
											'flex_direction',
											$value_tablet,
											$value_mobile,
										),
			"options"				=>  array( 
											''					=> 'none',		
											'start'				=> 'align-start',		
											'center'			=> 'align-center',
											'end'				=> 'align-end',
											),	 	 		 
		]; 
			
		$option["align_content{$id}"]= 
		[
			"name"					=>  __('Align Content','visual-builder'),
			"type"					=> "choose",
			"default"				=> "",
			"responsive"			=> $responsive,
			"group"					=>  __('Layout','visual-builder'),
			"preview"				=> true,
			"value"					=> array(
											'flex_direction',
											$value_tablet,
											$value_mobile,
										),
			"options"				=> array( 
											''					=> 'none',		
											'start'				=> 'align-top',		
											'center'			=> 'align-middle',
											'end'				=> 'align-bottom',
										),	
		];	
	 
		$option["gap{$id}"]= 
		[
			"name"					=>  __('Gap Items','visual-builder'),
			"type"					=> "multi_options",
			"default"				=> "",
			"responsive"			=> $responsive,
			"group"					=>  __('Layout','visual-builder'),
  			"preview"				=> true,
 			"number_set"		 	=> true,
			"options"				=> 'gap',
		];	
		$option["flex_wrap{$id}"]= 
		[
			"name"					=>  __('Flex Wrap','visual-builder'),
			"type"					=> "radio",
 			 
			 
			"default"				=> "",
			"responsive"			=> $responsive,
			"group"					=>  __('Layout','visual-builder'),
  			"preview"				=> true,
 			"number_set"		 	=> true,
			"options"				=> array(
										''=>__('Default','visual-builder'),
										'nowrap'=>__('No Wrap','visual-builder'),
										'wrap'=>__('Wrap','visual-builder'),
										),
			
 		];	
		
	} 
	$control['items']=$option;
  	 return  $control; 

} 
}
	