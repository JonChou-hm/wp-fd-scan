<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit; // Exit if accessed directly.
}
 
/*************************************************************************************************************************************************************************
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
 																	Social Icons
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
**************************************************************************************************************************************************************************/  
if( ! function_exists( 'vb_social_icons_style_options' ) ) {
add_filter('vb_control_options', 'vb_social_icons_style_options');
function vb_social_icons_style_options($control ) {
	$option=array();
 	$option['social_icons_heading']=
	[
  		"name"					=>  __('Social Icons','visual-builder'),
 		"group"					=> __('Social Icons','visual-builder'),
		
  		"type"					=> "heading",
		"preview"				=> 	true,
	];	 
	foreach (vb_repsonsive_array() as $id =>$responsive) {
 	$option["social_align{$id}"]=
	[
		"name"					=> __('Alignment','visual-builder'),
   		"type"					=> "choose",
  		"preview"				=> true,
  		"responsive"			=> $responsive,
  		"options"				=>   'align',
		"preview"				=>true,
 		"group"					=> __('Social Icons','visual-builder'),
 
  	];
	
  	$option["social_between{$id}"]=
	[
		"name"					=> __('Space Between','visual-builder'),
 		"type"					=> "number",
 		"unit"					=> "px",
 		"range"					=> true,
 		"max"					=> '100',
  		"preview"				=> true,
  		"responsive"			=> $responsive,
		"group"					=> __('Social Icons','visual-builder'),

 
 		"size_picker"			=> "space_size",

	]; 
  
	$option["social_size{$id}"]=
	[
		"name"					=> __('Size','visual-builder'),
		"type"					=> "size",
 		"unit"					=> [''=>'px','em'=>'em' ],
 		"range"					=>  true,
 		"max"					=>  '200',
 		"range_em"				=>  true,
 		"max_em"				=>  '10',
 		"step_em"				=>  '0.1',
  		"responsive"			=> $responsive,
		"preview"				=>true,
		"group"					=> __('Social Icons','visual-builder'),
 		"size_picker"			=> "font_size",
  	];		
  
 
	 
	$option["social_padding{$id}"]=
	[
		"name"					=> __('Padding','visual-builder'),
		"type"					=> "size",
 		"unit"					=> [''=>'px','em'=>'em' ],
 		"range"					=>  true,
 		"max"					=>  '100',
 		"range_em"				=>  true,
 		"max_em"				=>  '10',
 		"step_em"				=>  '0.1',
		"preview"				=> 	true,
  		"responsive"			=> $responsive,
		"group"					=> __('Social Icons','visual-builder'),
   		"default"		=> '',

 		"size_picker"			=> "space_size",
  
	]; 	 	
 	}	
	
 	$option['social_style']=
	[
  		"name"					=>  __('Social Icons Style','visual-builder'),
 		"group"					=> __('Social Icons','visual-builder'),
		
  		"type"					=> 	'radio',
 		"preview"				=> 	true,
		"options"				=> 	array(
										''	=>__('Default','visual-builder'),
										'main'	=>__('Main Color','visual-builder'),
										'custom'	=>__('Custom Color','visual-builder'),
 									),
  	];	
 
	
	$option['social_icons_style']=
	[
		"name"					=> __('Social Icons Style','visual-builder'),
  		"type"					=> "toggle",
   		"preview"				=> true,
   		"prefix"				=> 'social_',
   		"icon"					=> 'vb_icn_style',
  		"or_fold"				=> array('custom'=>'social_style'),
 		"options"				=>  'prefix_style',
		"remove_options"			=> array(
										'social_icon_color',
										'social_icon_hover_color',
										'social_text_stroke',
										'social_hover_text_stroke',
										'social_text_shadow',
										'social_hover_text_shadow',
										'social_radius'
										),
	
		
  	]; 
	$option['social_icons_style']['change_style']['social_color']['name']=__('Icon Color','visual-builder');
	$option['social_icons_style']['change_style']['social_hover_color']['name']=__('Icon Color','visual-builder');
 	if( vb_element_default('social_style')=='custom'){
		$option['social_icons_style']['or_fold']['']= 'social_style';
	}
	$option['social_radius']=
	[
		"name"					=> __('Border Radius','visual-builder'),
  		"type"					=> "multi_options",
		"preview"		 		=>true,
		"side_full_width"		=>true,
		"name_bottom"		 	=>true,
		"flex"			 		=>true,
		"number_set"				=>true,
		
		"group"					=> __('Social Icons','visual-builder'),
 		"options"				=>  'radius',					
	]; 	
  
 
	$control['social_icons_style']=$option;
  	 return $control; 
}
}
 