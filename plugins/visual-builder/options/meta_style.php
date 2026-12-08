<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit; // Exit if accessed directly.
}
/*************************************************************************************************************************************************************************
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
 																	Meta Style Options
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
**************************************************************************************************************************************************************************/
 
 if( ! function_exists( 'vb_meta_style_options' ) ) {
add_filter('vb_control_options', 'vb_meta_style_options');
function vb_meta_style_options($control  ) {
  
	$option['{{ID}}meta_style_heading']= 
	[
		"name"					=>  __('Meta Style','visual-builder'),
		"type"					=> "heading",
   		
  	];	
	
 
	 
	foreach (vb_repsonsive_array() as $id =>$responsive) {
 	$option["{{ID}}meta_space{$id}"]=
	[
		"name"					=> __('Outer Spacing','visual-builder'),
		"type"					=> "size",
 		"unit"					=> [''=>'px','em'=>'em','%'=>'%' ],
 		"range"					=>  true,
 		"max"					=>  '100',
 		"range_em"				=>  true,
 		"max_em"				=> '10',
 		"step_em"				=> '0.1',
 		"range_%"				=>  true,
 		"max_%"					=>  '200',
 		"step_%"				=>  '1',
   		"responsive"			=> $responsive,
		"preview"				=> true,

		"size_picker"			=> "space_size",
   	];
	$option["{{ID}}meta_between{$id}"]=
	[
			"name"					=> __('Space Between','visual-builder'),
			"type"					=> "number",
			"preview"				=> true,
			"unit"					=> 'px',
			"responsive"			=> $responsive,
 			"range"					=> true,
			"max"					=> '100',
		"size_picker"			=> "space_size",
 	];	
  	}	
 
	$option['{{ID}}meta_color']= [
		"name"					=> __('Text Color','visual-builder'),
   		"type"					=> "color",
  		"preview"				=> true,
		"color_picker"			=>true,
 
  	]; 	
	$option['{{ID}}meta_author_color']= [
		"name"					=> __('Author Color','visual-builder'),
   		"type"					=> "color",
  		"preview"				=> true,
 		"color_picker"			=>true,
  	]; 
	$option['{{ID}}meta_icon_color']= [
		"name"					=> __('Icon Color','visual-builder'),
   		"type"					=> "color",
  		"preview"				=> true,
		"color_picker"			=>true,
  	]; 	
 
	$option['{{ID}}meta_typography']=
	[
		"name"					=> __('Typography','visual-builder'),
   		"type"					=> "popover",
  		"preview"				=> true,
  		"side_full_width"			=> true,
  		"options"				=> 'typography',
   	];	
	
	$option['{{ID}}meta_typography_second']=
	[
		"name"					=> __('Typography','visual-builder').' '.__('in Second Layout','visual-builder'),
   		"type"					=> "popover",
  		"preview"				=> true,
  		"side_full_width"		=> true,
		'or_unfold'				=> [
										'start'		=>"layout",
										'top'		=>"layout",
										'end'		=>"layout",
										'center'	=>"layout",
									],	
  		"options"				=>  'typography',
   	];	
	
	


	$option['{{ID}}meta_author_font_weight']=
	[
		"name"					=> __('Author Font Weight','visual-builder'),
 		"type"					=> "select",
 		"options"				=>  'font_weight',
  		"preview"				=> true,
		
	];	
 	
	$option["{{ID}}meta_icon_space"]= array( 
		"name"					=> __('Icon Space','visual-builder'),
		"type"					=> "size",
		"preview"				=>true,
		"unit"					=> [''=>'px','em'=>'em','%'=>'%' ],
		"range"					=>  true,
		"max"					=>  '50',
		"range_em"				=>  true,
		"max_em"				=>  '3',
		"step_em"				=>  '0.1',
		"range_%"				=>  true,
		"max_%"					=>  '200',
		"step_%"				=>  '1',
		"preview"				=>true,
 		"size_picker"			=> "space_size",
	); 		
	$option["{{ID}}meta_icon_size"]=
	[
		"name"					=>  __('Icon Size','visual-builder'),
		"type"					=> "number",
		"unit"					=> 'em',
		"range"					=> true,
		"max"					=> '10',
		"step"					=>  '0.1',
		"preview"				=> true,
 		"size_picker"			=> 'font_size',		
	];	
 		
	 $option['{{ID}}meta_avatar_size']=
		[
			"name"					=> __('Author Image Size','visual-builder'),
			"type"					=> "number",
			"unit"					=> 'em',
			"range"					=>  true,
			"max"					=>  '10',
 			"step"				=>  '0.1', 
  			"preview"				=>true,
		];
 	
	 
	$control['meta_style']=$option;
  	 return $control; 

} 
}