<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit; // Exit if accessed directly.
}
/*************************************************************************************************************************************************************************
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
 																	Button Style Options
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
**************************************************************************************************************************************************************************/  
if( ! function_exists( 'vb_menu_text_style_options' ) ) {
add_filter('vb_control_options', 'vb_menu_text_style_options');
function vb_menu_text_style_options($control ) {
 
	foreach (vb_repsonsive_array() as $id =>$responsive) {
		$option["{{ID}}description_space{$id}"]=
		[
			"name"					=> __('Description Space','visual-builder'),
			"type"					=> "size",
			"unit"					=> [''=>'px','em'=>'em','%'=>'%' ],
			"range"					=>  true,
			"max"					=>  '100',
			"range_em"				=>  true,
			"max_em"				=>  '10',
			"step_em"				=>  '0.1',
			"range_%"				=>  true,
			"max_%"					=>  '200',
			"step_%"				=>  '1',
			"preview"				=> true,
			"responsive"			=> $responsive,

			"size_picker"			=> "space_size",		];	
	}
	
   	$option['{{ID}}text_hover']=
	[
 		"type"					=> "hover",
		"preview"				=> true,
  		"options"				=> array( 
										'normal'					=> __('Normal','visual-builder'),		
										'hover'					=> __('Hover','visual-builder'),		
  									),	
	];	
	foreach (vb_hover_array() as $id =>$hover) {
	
		$option["{{ID}}primary_{$id}background"]=
		[
			"name"					=> __('Primary Background Color','visual-builder'),
			"type"					=> "gradient_color",
			"preview"				=> true,
			"color_picker"			=>true,
			"or_fold"				=> array(
											$hover => '{{ID}}text_hover'
									) ,
		]; 
		$option["{{ID}}primary_{$id}color"]=
		[
			"name"					=> __('Primary Color','visual-builder'),
			"type"					=> "color",
			"preview"				=> true,
			"color_picker"			=>true,
	
			"or_fold"				=> array(
												$hover => '{{ID}}text_hover'
										) ,
	  
		]; 
		
		$option["{{ID}}label_{$id}color"]=
		[
			"name"					=> __('Label Color','visual-builder'),
			"type"					=> "color",
			"preview"				=> true,
			

			"color_picker"			=>true,
			"or_fold"				=> array(
											$hover => '{{ID}}text_hover'
									) ,
		]; 
		  
		$option["{{ID}}description_{$id}color"]=
		[
			"name"					=> __('Description Color','visual-builder'),
			"type"					=> "color",

			"color_picker"			=>true,
			"preview"				=> true,
			"or_fold"				=> array(
											$hover => '{{ID}}text_hover'
									) ,
		]; 
		
		$option["{{ID}}pointer_{$id}color"]=
		[
			"name"					=> __('Pointer Color','visual-builder'),
			"type"					=> "color",

			"color_picker"			=>true,
			"preview"				=> true,
			"or_fold"				=> array(
											$hover => '{{ID}}text_hover'
										) ,
		]; 
	
 	}
	
	$option['{{ID}}label_typography']=
	 [
		"name"					=> __('Label Typography','visual-builder'),
   		"type"					=> "popover",
  		"preview"				=> true,
  		"side_full_width"		=> true,
		"options"				=> 'typography',
 
  	];	
	
	

	$option['{{ID}}description_typography']=
	 [
		"name"					=> __('Description Typography','visual-builder'),
   		"type"					=> "popover",
  		"preview"				=> true,
  		"side_full_width"		=> true,
		"options"				=>  'typography',
  
  	];	
	foreach (vb_repsonsive_array() as $id =>$responsive) {
		$option['{{ID}}pointer_size']=
		[
			"name"					=> __('Pointer Size','visual-builder'),
			"type"					=> "size",
			"unit"					=> [''=>'px','em'=>'em','%'=>'%' ],
			"range"					=>  true,
			"max"					=>  '100',
			"range_em"				=>  true,
			"max_em"				=>  '10',
			"step_em"				=>  '0.1',
			"range_%"				=>  true,
			"max_%"					=>  '200',
			"step_%"				=>  '1',
			"preview"				=> true,
			"responsive"			=> $responsive,
			
		];	
	} 
	 
	$control['menu_text_style']=$option;
  	 return $control; 
}
}