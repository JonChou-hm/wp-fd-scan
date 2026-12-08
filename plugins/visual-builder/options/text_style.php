<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit; // Exit if accessed directly.
}
/*************************************************************************************************************************************************************************
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
 																	Text Style
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
**************************************************************************************************************************************************************************/  
if( ! function_exists( 'vb_text_style_options' ) ) {
add_filter('vb_control_options', 'vb_text_style_options');
function vb_text_style_options($control ) {

 	$option['{{ID}}style_heading']= 
	[
		"name"					=>  '{{NAME}}',
		"type"					=> "heading",
 	];	
  
 	foreach (vb_repsonsive_array() as $id =>$responsive) {
		$option["{{ID}}space{$id}"]=
		[
			"name"					=> __('Outer Spacing','visual-builder'),
			"type"					=> "size",
			"unit"					=> [''=>'px','em'=>'em','%'=>'%' ],
			"range"					=>  true,
			"max"					=>  '100',
			"range_em"				=>  true,
			"max_em"				=>  '10',
			"step_em"				=>  '0.1',
			"range_%"				=>  true,
			"max_%"					=>  '200',
			"step_%"				=>  1,
 			"responsive"			=> $responsive,
			"preview"				=>true,
  			"size_picker"			=> "space_size",
		];			
		$option["{{ID}}align{$id}"]=
		[ 
			"name"					=> __('Alignment','visual-builder'),
			"type"					=> "choose",
			"preview"				=> true,
			"responsive"			=> $responsive,
  			"options"				=> 'text_align',

		];
			

	}
 	$option['{{ID}}hover']=
	[	
 		"type"					=> "hover",
		"preview"				=> 	true,
  		"options"				=>  array( 
										'normal'	=> __('Normal','visual-builder'),		
										'hover'		=> __('Hover','visual-builder'),		
  									),	
	];	

 	foreach (vb_hover_array() as $id =>$hover) {
 		$option["{{ID}}{$id}color"]=
		[
			"name"					=> __('Text Color','visual-builder'),
			"type"					=> "color",
			"color_picker"			=>true,
			"preview"				=> true,
			"or_fold"				=> array($hover	=> '{{ID}}hover'),
		]; 
		$option["{{ID}}{$id}text_stroke"]=
		[
			"name"					=> __('Text Stroke','visual-builder'),
			"type"					=> "popover",
			"preview"				=> true,
			"number_set"			=> true,
			"side_full_width"		=> true,
			
   			"options"				=> 'text_stroke',
 			"or_fold"				=> array($hover	=> '{{ID}}hover'),
 		]; 
		$option["{{ID}}{$id}text_shadow"]=
		[
			"name"					=> __('Text Shadow','visual-builder'),
			"type"					=> "popover",
			"preview"				=> true,
			"number_set"				=>true,
 			"side_full_width"			=> true,
   			"options"				=>  'text_shadow',
 			"or_fold"				=> array($hover	=> '{{ID}}hover'),
			
		];  
		 
	}
	$option['{{ID}}transition']= 
	[
		"name"					=> __('Transition Duration','visual-builder'),
		"type"					=> "number" ,
		"range"					=> true,
		"min"					=> '0',
		"max"					=> '3000',
		"unit"					=> 'ms',
		"step"					=> '100',
		"preview"					=> true,
  	     "or_fold"				=>	array('hover' => '{{ID}}hover') ,
 	]; 	
	$option[ '{{ID}}typography']=
	[
		"name"					=> __('Typography','visual-builder'),
   		"type"					=> "popover",
  		"preview"				=> true,
  		"side_full_width"			=> true,
   		"options"				=>  'typography',

 
  	];
		 
	$option[ '{{ID}}typography_second']=
	[
		"name"					=> __('Typography','visual-builder').' '.__('in Second Layout','visual-builder'),
   		"type"					=> "popover",
  		"preview"				=> true,
  		"side_full_width"			=> true,
		'or_unfold'				=> [
										'start'		=>"layout",
										'top'		=>"layout",
										'end'		=>"layout",
										'center'	=>"layout",
									],
   		"options"				=>  'typography',

 
  	];

	$control['text_style']=$option;
  	 return $control; 
 
}
}
/*************************************************************************************************************************************************************************
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
 																	Text Box Style
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
**************************************************************************************************************************************************************************/  
if( ! function_exists( 'vb_text_box_style_options' ) ) {
add_filter('vb_control_options', 'vb_text_box_style_options');
function vb_text_box_style_options($control) {
	
 	$option['{{ID}}style_heading']= 
	[
		"name"					=>  '{{NAME}}',
		"type"					=> "heading",
 	];	
  
 	foreach (vb_repsonsive_array() as $id =>$responsive) {
		$option["{{ID}}space{$id}"]=
		[
			"name"					=> __('Outer Spacing','visual-builder'),
			"type"					=> "size",
			"unit"					=> [''=>'px','em'=>'em','%'=>'%' ],
			"range"					=>  true,
			"max"					=>  '100',
			"range_em"				=>  true,
			"max_em"				=>  '10',
			"step_em"				=>  '0.1',
			"range_%"				=>  true,
			"max_%"					=>  '200',
			"step_%"				=>  1,
 			"responsive"			=> $responsive,
			"preview"				=>true,

 			"size_picker"			=> "space_size",

		];	
		$option["{{ID}}align{$id}"]=
		[ 
			"name"					=> __('Alignment','visual-builder'),
			"type"					=> "choose",
			"preview"				=> true,
			"responsive"			=> $responsive,
    			"options"				=> 'text_align',
	 
		];
			
	
	}
 	$option['{{ID}}text_hover']=
	[	
 		"type"					=> "hover",
		"preview"				=> 	true,
  		"options"				=>  array( 
										'normal'	=> __('Normal','visual-builder'),		
										'hover'		=> __('Hover','visual-builder'),		
  									),	
	];	

 	foreach (vb_hover_array() as $id =>$hover) {
 		$option["{{ID}}{$id}color"]=
		[
			"name"					=> __('Text Color','visual-builder'),
			"type"					=> "color",
			"color_picker"			=>true,
			"preview"				=> true,
			"or_fold"				=> array($hover	=> '{{ID}}text_hover'),
		]; 
		$option["{{ID}}{$id}text_stroke"]=
		[
			"name"					=> __('Text Stroke','visual-builder'),
			"type"					=> "popover",
			"preview"				=> true,
			"number_set"			=> true,
			"side_full_width"		=> true,
   			"options"				=>  'text_stroke',
			"or_fold"				=> array($hover	=> '{{ID}}text_hover'),
 		]; 
		$option["{{ID}}{$id}text_shadow"]=
		[
			"name"					=> __('Text Shadow','visual-builder'),
			"type"					=> "popover",
			"preview"				=> true,
			"number_set"				=>true,
 			"side_full_width"			=> true,
  		"options"				=>  'text_shadow',
			"or_fold"				=> array($hover	=> '{{ID}}text_hover'),
			
		];  
		 
	}
	$option['{{ID}}transition']= 
	[
		"name"					=> __('Transition Duration','visual-builder'),
		"type"					=> "number" ,
		"range"					=> true,
		"min"					=> '0',
		"max"					=> '3000',
		"unit"					=> 'ms',
		"step"					=> '100',
		"preview"					=> true,
  	     "or_fold"				=>	array('hover' => '{{ID}}hover') ,
 	];
	$option[ '{{ID}}typography']=
	[
		"name"					=> __('Typography','visual-builder'),
   		"type"					=> "popover",
  		"preview"				=> true,
  		"side_full_width"			=> true,
 		"options"				=>  'typography',

  	];	 
	
	  	
	$option['{{ID}}box']=
	[
		"name"					=> __('Box Style','visual-builder'),
 		"type"					=> "radio",
  		"default"				=> 'none',
  		"none"					=> 'none',
		"preview"				=> 	true,
  		"options"				=> array(
  										"none"			=> __('None','visual-builder'),
										"boxed" 		=> __('Boxed','visual-builder'),
 		  							)	
	];	
	
	$option['{{ID}}box_style']=
	[
		"name"					=>  __('Box Style','visual-builder'),
   		"type"					=> "toggle",
		"prefix"				=> 	'{{ID}}',
		"icon"					=> 	'vb_icn_style',
		"or_fold"				=> array('boxed'=>'{{ID}}box'),
		"options"				=> 	'box_mini_style',
		"remove_options"				=> 	['title_btransition'],
		 
 	];   		
 	 
	
	  	
	$control['text_box_style']=$option;
  	 return $control; 
 
}
} 
/*************************************************************************************************************************************************************************
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
 																	Text Style
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
**************************************************************************************************************************************************************************/  
if( ! function_exists( 'vb_text_normal_style_options' ) ) {
add_filter('vb_control_options', 'vb_text_normal_style_options');
function vb_text_normal_style_options($control ) {
	
	
	
 	$option['{{ID}}style_heading']= 
	[
		"name"					=>  '{{NAME}}',
		"type"					=> "heading",
 	];	
 	foreach (vb_repsonsive_array() as $id =>$responsive) {
		$option["{{ID}}space{$id}"]=
		[
			"name"					=> __('Outer Spacing','visual-builder'),
			"type"					=> "size",
			"unit"					=> [''=>'px','em'=>'em','%'=>'%' ],
			"range"					=>  true,
			"max"					=>  '100',
			"range_em"				=>  true,
			"max_em"				=>  '10',
			"step_em"				=>  '0.1',
			"range_%"				=>  true,
			"max_%"					=>  '200',
			"step_%"				=>  1,
 			"responsive"			=> $responsive,
			"preview"				=>true,
   			"size_picker"			=> "space_size",
		];	
		$option["{{ID}}align{$id}"]=
		[ 
			"name"					=> __('Alignment','visual-builder'),
			"type"					=> "choose",
			"preview"				=> true,
			"responsive"			=> $responsive,
 			"options"				=>  'text_align',
		];
			

	}
 
 		$option['{{ID}}color']= 
		[
			"name"					=> __('Text Color','visual-builder'),
			"type"					=> "color",
			"preview"				=> true,
			"color_picker"			=>true,

 		]; 
		 
	 
		  
		$option['{{ID}}text_stroke']=
		[
			"name"					=> __('Text Stroke','visual-builder'),
			"type"					=> "popover",
			"preview"				=> true,
			"number_set"			=> true,
			"side_full_width"		=> true,
 			"options"				=> 'text_stroke',			

 		]; 
		$option['{{ID}}text_shadow']=
		[
			"name"					=> __('Text Shadow','visual-builder'),
			"type"					=> "popover",
			"preview"				=> true,
			"number_set"				=>true,
 			"side_full_width"			=> true,
 
			"options"				=> 'text_shadow',			
		]; 
	 
	
  
	
	$option[ '{{ID}}typography']=
	[
		"name"					=> __('Typography','visual-builder'),
   		"type"					=> "popover",
  		"preview"				=> true,
  		"side_full_width"			=> true,
 		"options"				=> 'typography',			
 
  	];	 
	$option[ '{{ID}}typography_second']=
	[
		"name"					=> __('Typography','visual-builder').' '.__('in Second Layout','visual-builder'),
   		"type"					=> "popover",
  		"preview"				=> true,
		'or_unfold'				=> [
										'start'		=>"layout",
										'top'		=>"layout",
										'end'		=>"layout",
										'center'	=>"layout",
									],
  		"side_full_width"		=> true,
   		"options"				=> 'typography',

 
  	];
	$control['text_normal_style']=$option;
  	 return $control; 
 
 
}
}
 
  