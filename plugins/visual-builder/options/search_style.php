<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit; // Exit if accessed directly.
}
/*************************************************************************************************************************************************************************
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
 																	Style Options
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
**************************************************************************************************************************************************************************/  
if( ! function_exists( 'vb_search_style_options' ) ) {
add_filter('vb_control_options', 'vb_search_style_options');
function vb_search_style_options($control ) {
 
 /*************************************************************************************************************************************************************************
	--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
																			Search Text
	--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
	**************************************************************************************************************************************************************************/	
 
	 
	
	foreach (vb_repsonsive_array() as $id =>$responsive) {
 	$option['search_padding'.$id]=
	[
		"name"					=> __('Padding','visual-builder'),
		"type"					=> "size",
 		"unit"					=> [''=>'px','em'=>'em' ],
 		"range"					=>  true,
 		"max"					=>  '100',
 		"range_em"				=>  true,
 		"max_em"				=>  '10',
 		"step_em"				=>  '0.1',
		"number_set"				=>true,

			"size_picker"			=> "space_size",
		"preview"				=> 	true,
  		"responsive"			=> $responsive,
  		"default"					=> '',

 		"size_picker"			=> "space_size",

 	]; 	 	
 	}	
	
 	 
	$option['search_style']=
	[
   		"name"					=>  __('Text Color','visual-builder'),
  		"type"					=> "total_control",
   		"prefix"				=> "search_", 
   		"options"				=> "prefix_normal_style", 
   		"remove_options"		=> array("search_icon_color","search_text_stroke","search_text_shadow"), 
   		"change_options"		=> array("search_background"=>array("type"=>"color")) ,
 		
  	]; 
  

	$option['search_typography']=
	 [
		"name"					=> __('Typography','visual-builder'),
   		"type"					=> "popover",
  		"preview"				=> true,
  		"side_full_width"			=> true,
   		"options"				=> 'typography',
  		"remove_options"		=> array('line_height'),
   	];	
 
 
	 /*************************************************************************************************************************************************************************
	--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
																		Search Style
	--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
	**************************************************************************************************************************************************************************/
 
 
	foreach (vb_repsonsive_array() as $id =>$responsive) {
 	$category['search_category_padding'.$id]=
	[
		"name"					=> __('Padding','visual-builder'),
		"type"					=> "size",
 		"unit"					=> [''=>'px','em'=>'em' ],
 		"range"					=>  true,
 		"max"					=>  '100',
 		"range_em"				=>  true,
 		"max_em"				=>  '10',
 		"step_em"				=>  '0.1',
		"number_set"				=>true,
 		"size_picker"			=> "space_size",
		"preview"				=> 	true,
  		"responsive"			=> $responsive,
  		"default"					=> '',

 		"size_picker"			=> "space_size",

 	]; 	 	
 	}	
	
	$category['search_category_style']=
	[
   		"name"					=>  __('Text Color','visual-builder'),
  		"type"					=> "total_control",
   		"prefix"				=> "search_category_", 
 		"options"				=>   'prefix_normal_style',   	 
   		"remove_options"		=> array("search_category_icon_color","search_category_text_stroke","search_category_text_shadow","search_category_shadow") 
 		
  	]; 
   

	$category['search_category_typography']=
	 [
		"name"					=> __('Typography','visual-builder'),
   		"type"					=> "popover",
  		"preview"				=> true,
  		"side_full_width"			=> true,
 		"options"				=>  'typography',
  		"remove_options"		=> array('line_height'),
   	];	
	$option['search_category_style']=
	[
   		"name"					=>  __('Select Category Style','visual-builder'),
 		"type"					=> "toggle",
 		"icon"					=> "vb_icn_style",
 		"options"					=> $category,
  	];
	
	
 /*************************************************************************************************************************************************************************
	--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
																		Search Style
	--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
	**************************************************************************************************************************************************************************/
 
 
	
	
	foreach (vb_repsonsive_array() as $id =>$responsive) {
 	 
 	$button['search_button_icon_size'.$id]=
	[
		"name"					=>  __('Icon Size','visual-builder'),
		"type"					=> "size",
		"unit"					=> [''=>'px','em'=>'em' ],
		"range"					=> true,
		"max"					=> 200,
		"range_em"				=> true,
		"max_em"				=>  10,
		"step_em"				=>  0.1,
 		"preview"				=> true,
  		"responsive"			=> $responsive,
		"or_fold"				=>array('icon'=>'search_button'),
		
	];		
 	$button['search_button_padding'.$id]=
	[
		"name"					=> __('Padding','visual-builder'),
		"type"					=> "size",
 		"unit"					=> [''=>'px','em'=>'em' ],
 		"range"					=>  true,
 		"max"					=>  '100',
 		"range_em"				=>  true,
 		"max_em"				=>  '10',
 		"step_em"				=>  '0.1',
		"number_set"				=>true,

		"size_picker"			=> "space_size",
		"preview"				=> 	true,
  		"responsive"			=> $responsive,
  		"default"					=> '',

 		"size_picker"			=> "space_size",

 	]; 	 	
 	}
	$button['search_button_hover']=
	[
 		"type"					=> "hover",
		"preview"				=> 	true,
 
  		"options"				=>  array( 
										'normal'	=> __('Normal','visual-builder'),		
										'hover'		=> __('Hover','visual-builder'),		
  								),	
	];		
 	foreach (vb_hover_array() as $id =>$hover) {
	 	
 		$button['search_button_'.$id.'color']= 
		[
			"name"					=>  __('Text Color','visual-builder'),
			"type"					=> "color" ,
 			"preview"				=>true,
	
			"color_picker"			=>true,

			"or_fold"				=> array($hover	=> 'search_button_hover'),
		];	
				 
		$button['search_button_'.$id.'background']= 
		[
			"name"					=>  __('Background Color','visual-builder'),
			"type"					=> "gradient_color" ,
 			"preview"				=>true,
	
			"color_picker"			=>true,

			"or_fold"				=> array($hover	=> 'search_button_hover'),
	   
		];		
	}
  	$button['search_button_radius']= 
	[
		"name"					=> __('Border Radius','visual-builder'),
  		"type"					=> "multi_options",
		"preview"				 =>true,
		"side_full_width"		 =>true,
		"name_bottom"		 	=>true,
		"number_set"			=>true,
		"flex"		 			=>true,
 		"options"				=>   'radius',						
	]; 	

	$button['search_button_typography']=
	 [
		"name"					=> __('Typography','visual-builder'),
   		"type"					=> "popover",
  		"preview"				=> true,
  		"side_full_width"			=> true,
 		"or_fold"				=>array('text'=>'search_button'),
		"options"				=>   'typography',
  		"remove_options"		=> array('line_height'),
   	];	
	$option['search_button_style']=
	[
   		"name"					=>  __('Search Button Style','visual-builder'),
 		"type"					=> "toggle",
 		"icon"					=> "vb_icn_style",
 		"options"					=> $category,

  	];
 
	$control['search_style']=$option;
  	 return $control; 
}
}