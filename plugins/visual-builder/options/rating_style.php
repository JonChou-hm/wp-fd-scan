<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit; // Exit if accessed directly.
}
/*************************************************************************************************************************************************************************
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
 																	rating Style
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
**************************************************************************************************************************************************************************/  
if( ! function_exists( 'vb_rating_style_options' ) ) {
add_filter('vb_control_options', 'vb_rating_style_options');
function vb_rating_style_options($control) {

	
	$option["{{ID}}rating_style_heading"]=
	[
		"name"					=>  "{{NAME}}",
 		"type"					=> "heading",
		
   		  	
	];	 
	 	
	
	/*************************************************************************************************************************************************************************
  																	Main Color
	 **************************************************************************************************************************************************************************/ 
  
 	$option["{{ID}}rating_position"]=
	[
		"name"					=> __('Rating Position','visual-builder'),
		"type"					=> "radio",
 		"options"				=> array(
										''			=>__('Default','visual-builder'),
										'details'	=>__('Details','visual-builder'),
										'title'	=>__('Title','visual-builder'),
										'before-price'	=>__('Before Price','visual-builder'),
										'after-price'	=>__('After Price','visual-builder'),
										'before-meta'	=>__('Before Meta','visual-builder'),
										'after-meta'	=>__('After Meta','visual-builder'),
 									), 
	];
 	
	
 	$option["{{ID}}rating_layout"]=
	[
		"name"					=> __('Layout','visual-builder'),
		"type"					=> "select",
		"options"				=> [
										''			=>__('Default','visual-builder'),
										'layout_1'		=>__('5 Star and Text','visual-builder'),
										'layout_2'		=>__('1 Star and Number and Text','visual-builder'),
										'layout_3'		=>__('Only 5 Star','visual-builder'),
										'layout_4'		=>__('Only 1 Star and Number ','visual-builder'),
  									]
 
   	];	
	
	foreach (vb_repsonsive_array() as $id =>$responsive) {
 	$option["{{ID}}rating_space{$id}"]=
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
  		"or_fold"			=> ['details'=>"{{ID}}rating_position"],
   	];	
	
	}
  	$option["{{ID}}rating_align"]=
	[
		"name"					=> __('Alignment','visual-builder'),
   		"type"					=> "choose",
  		"preview"				=> true,
   		"options"				=>  'align_between',

  	];
	foreach (vb_repsonsive_array() as $id =>$responsive) {
   
   
	$option["{{ID}}rating_between{$id}"]=
	[
			"name"					=> __('Space Between','visual-builder'),
			"type"					=> "number",
			"preview"				=> true,
			"unit"					=> 'px',
			"responsive"			=> $responsive,
 			"group"					=>  __('Rating Style','visual-builder'),
			"range"					=> true,
 			"size_picker"			=> "space_size",
			"max"					=> '100',
 	];	
	}
 
	foreach (vb_repsonsive_array() as $id =>$responsive) {
 	$rating_rating_style["{{ID}}rating_star_size{$id}"]=
	[
		"name"					=> __('Size','visual-builder'),
		"type"					=> "size",
 		"unit"					=> [''=>'px','em'=>'em'  ],
 		"range"					=>  true,
 		"max"					=>  '100',
 		"separator"				 =>  'before',
		  
 		"range_em"				=>  true,
 		"max_em"				=> '10',
 		"step_em"				=> '0.1',
 		"range_%"				=>  true,
 		"max_%"					=>  '200',
 		"step_%"				=>  '1',
    		"responsive"			=> $responsive,
		"preview"				=> true,
 		"size_picker"			=> "font_size",
   	];	
	$rating_rating_style["{{ID}}rating_star_size_second{$id}"]=
	[
		"name"					=> __('Size','visual-builder').' '.__('in Second Layout','visual-builder'),
		"type"					=> "size",
 		"unit"					=> [''=>'px','em'=>'em'  ],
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
 		"size_picker"			=> "font_size",
		'or_unfold'				=> [
										'start'		=>"layout",
										'top'		=>"layout",
										'end'		=>"layout",
										'center'	=>"layout",
									],
   	];		
  	}	
	
	$rating_rating_style["{{ID}}rating_star_color"]= 
	[
		"name"					=> __('Star Color','visual-builder'),
		"type"					=> "color",
		"preview"				=> true,
 		"color_picker"			=>true,
 	]; 
	$rating_rating_style["{{ID}}rating_star_empty_color"]=
	[
		"name"					=> __('Empty Star Color','visual-builder'),
   		"type"					=> "color",
  		"preview"				=> true,
		"color_picker"			=>true,
		"or_fold"			=>['layout_3'=>'{{ID}}rating_layout','layout_1'=>'{{ID}}rating_layout'],
		
	];
	$rating_rating_style['{{ID}}rating_star_text_stroke']=
	[
		"name"					=> __('Text Stroke','visual-builder'),
		"type"					=> "popover",
		"preview"				=> true,
		"number_set"			=> true,
		"side_full_width"		=> true,
 		"options"				=>  'text_stroke',
	]; 
  
	$option["{{ID}}rating_star_style"]= 
	[
		"name"					=> __('Rating Star Style','visual-builder'),
  		"type"					=> "toggle",
  		"icon"					=>'vb_icn_style',
  		"preview"				=>true,
  		"prefix"				=>'{{ID}}',
  		"options"				=>$rating_rating_style,
 		
   	];	 

	$rating_text_style["{{ID}}rating_number_color"]= 
	[
		"name"					=> __('Rating Nubmer Color','visual-builder'),
		"type"					=> "color",
 		"color_picker"			=>true,
 		"preview"				=> true,
	]; 
	$rating_text_style["{{ID}}rating_number_font_weight"]=
	 [
		"name"					=> __('Rating Number Font Weight','visual-builder'),
   		"type"					=> "select",
  		"preview"				=> true,
  		"options"				=> 'font_weight',
	];	 
	 
 	$rating_text_style["{{ID}}rating_text_hover"]=
	[	
 		"type"					=> "hover",
		"preview"				=> 	true,
  		"options"				=>  array( 
										'normal'	=> __('Normal','visual-builder'),		
										'hover'		=> __('Hover','visual-builder'),		
  									),	
	];	
 	foreach (vb_hover_array() as $id =>$hover) {
		 $rating_text_style["{{ID}}rating_text_{$id}color"]= 
		[
			"name"					=> __('Rating Text Color','visual-builder'),
			"type"					=> "color",
 			"or_fold"				=> array($hover	=> '{{ID}}rating_text_hover'),
			"color_picker"			=>true,
  			"preview"				=> true,
		]; 
	 
	}
	 
	 
	$rating_text_style["{{ID}}rating_text_typography"]=
	 [
		"name"					=> __('Rating Text Typography','visual-builder'),
   		"type"					=> "popover",
  		"preview"				=> true,
  		"side_full_width"		=> true,
 		"options"				=> 'typography',
	];	 
	 
	$rating_text_style["{{ID}}rating_text_typography_second"]=
	 [
		"name"					=> __('Rating Text Typography','visual-builder').' '.__('in Second Layout','visual-builder'),
   		"type"					=> "popover",
  		"preview"				=> true,
  		"side_full_width"		=> true,
 		"options"				=>  'typography',
		'or_unfold'				=> [
										'start'		=>"layout",
										'top'		=>"layout",
										'end'		=>"layout",
										'center'	=>"layout",
									], 		
 
  	];	 
	$option["{{ID}}rating_text_style"]= 
	[
		"name"					=> __('Rating Text Style','visual-builder'),
  		"type"					=> "toggle",
  		"icon"					=>'vb_icn_style',
  		"preview"				=>true,
  		"prefix"				=>'{{ID}}',
		"or_fold"				=>['layout_2'=>'{{ID}}rating_layout','layout_1'=>'{{ID}}rating_layout','layout_4'=>'{{ID}}rating_layout'],

  		"options"				=>$rating_text_style,
 		
   	];	 
 
	$control['rating_style']=$option;
  	 return  $control; 

}
}
 