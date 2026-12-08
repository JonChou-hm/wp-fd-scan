<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit; // Exit if accessed directly.
}
/*************************************************************************************************************************************************************************
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
 																	Typography
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
**************************************************************************************************************************************************************************/  
if( ! function_exists( 'vb_typography_options' ) ) {
add_filter('vb_control_options', 'vb_typography_options');
function vb_typography_options($control ) {
	
	$option['font_family']=
	[
 		"type"					=> "fontfamily",
 		"name"					=> __('Font Family','visual-builder'),
  		 
	];	
	
	
 	foreach (vb_repsonsive_array() as $id =>$responsive) {
		$option["font_size{$id}"]=
		[
			"name"					=> __('Font Size','visual-builder'),
			"type"					=> "size",
 			"unit"					=> array(''=>'px','em'=>'em'),
			"range"					=> true,
			"max"					=> '200',
			"range_em"				=> true,
			"max_em"				=> '20',		
			"size_picker"				=> 'font_size',		
			"step_em"				=> '0.1',		
 			"responsive"			=> $responsive,
			 
		];	
		
		$option["line_height{$id}"]=
		[
			"name"					=> __('Line Height','visual-builder'),
			"type"					=> "size",
 			"unit"					=> array(''=>'em','px'=>'px'),
			"range"					=> true,
			"max"					=> '10',
			"step"					=> '0.1',
			"range_px"				=> true,
			"max_px"				=> '100',		
			"step_px"				=> '1',	
			"size_picker"				=> 'line_height',		
 			"responsive"			=> $responsive,
			 
		];	
 	}
	
	$option['font_weight']=
	[
		"name"					=> __('Font Weight','visual-builder'),
 		"type"					=> "select",
    		"options"				=> 'font_weight',
	];	
	
	$option['text_transform']=
	[
		"name"					=> __('Text Transform','visual-builder'),
 		"type"					=> "select",
   		"options"				=> 'text_transform',
	];	
	
	$option['font_style']=
	[	
		"name"					=> __('Font Style','visual-builder'),
 		"type"					=> "select",
  		"options"				=>  'font_style',
	];
		
	$option['text_decoration']=
	[
		"name"					=> __('Text Decoration','visual-builder'),
 		"type"					=> "select",
 		"options"				=>  'text_decoration',
		
 	];	
	
 	foreach (vb_repsonsive_array() as $id =>$responsive) {
		$option["letter_spacing{$id}"]=
		[
			"name"					=> __('Letter Spacing','visual-builder'),
			"type"					=> "size",
 			"unit"					=> array(''=>'px','em'=>'em'),
			"range"					=> true,
			"max"					=> '10',
			"step"					=> '0.1',		
			"range_em"				=> true,
			"max_em"				=> '1',		
			"step_em"				=> '0.01',		
			"responsive"			=> $responsive,
			 	
		];	
		$option["word_spacing{$id}"]=
		[
			"name"					=> __('Word Spacing','visual-builder'),
			"type"					=> "size",
 			"unit"					=> array(''=>'px','em'=>'em'),
			"range"					=> true,
			"max"					=> '50',
			"range_em"				=> true,
			"max_em"				=> '5',		
			"step_em"				=> '0.1',		
			"responsive"			=> $responsive,
			 
		];		
	}
	$control['typography']=$option;
  	 return $control; 
 } 
}
/*************************************************************************************************************************************************************************
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
 																	Typography
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
**************************************************************************************************************************************************************************/  
if( ! function_exists( 'vb_typography_mini_options' ) ) {
add_filter('vb_control_options', 'vb_typography_mini_options');
function vb_typography_mini_options($control) {
	
	$option['font_family']=
	[
 		"type"					=> "fontfamily",
 		"name"					=> __('Font Family','visual-builder'),
  		 
	];	
	
	
	$option['font_size']=
	[
			"name"					=> __('Font Size','visual-builder'),
			"type"					=> "size",
 			"unit"					=> array(''=>'px','em'=>'em'),
			"range"					=> true,
			"max"					=> '200',
			"range_em"				=> true,
			"max_em"				=> '20',		
			"step_em"				=> '0.1',		
			"size_picker"				=> 'font_size',		

	];	
		
	$option['line_height']=
	[
		"name"					=> __('Line Height','visual-builder'),
		"type"					=> "size",
		"unit"					=> array(''=>'em','px'=>'px'),
		"range"					=> true,
		"max"					=> '10',
		"step"					=> '0.1',
		"range_px"				=> true,
		"max_px"				=> '100',		
		"step_px"				=> '1',	
			"size_picker"				=> 'line_height',		

 	];	
	
	$option['font_weight']=
	[
		"name"					=> __('Font Weight','visual-builder'),
 		"type"					=> "select",
		"options"				=>  'font_weight',
	];	
	
	$option['text_transform']=
	[
		"name"					=> __('Text Transform','visual-builder'),
 		"type"					=> "select",
		"options"				=> 'text_transform',
	];	
	
	$option['font_style']=
	[	
		"name"					=> __('Font Style','visual-builder'),
 		"type"					=> "select",
		"options"				=> 'font_style',
	];
		
	$option['text_decoration']=
	[
		"name"					=> __('Text Decoration','visual-builder'),
 		"type"					=> "select",
		"options"				=> 'text_decoration',
		
 	];	
	
	
	
	$option['letter_spacing']=
		[
			"name"					=> __('Letter Spacing','visual-builder'),
			"type"					=> "size",
 			"unit"					=> array(''=>'px','em'=>'em'),
			"range"					=> true,
			"max"					=> '10',
			"step"					=> '0.1',		
			"range_em"				=> true,
			"max_em"				=> '1',		
			"step_em"				=> '0.01',		
  	];	
	$option['word_spacing']=
	[
			"name"					=> __('Word Spacing','visual-builder'),
			"type"					=> "size",
 			"unit"					=> array(''=>'px','em'=>'em'),
			"range"					=> true,
			"max"					=> '50',
			"range_em"				=> true,
			"max_em"				=> '5',		
			"step_em"				=> '0.1',		
 			 
	];		
	$control['typography_mini']=$option;
  	 return $control; 
 } 
}


/*************************************************************************************************************************************************************************
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
 																	Typography
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
**************************************************************************************************************************************************************************/  
if( ! function_exists( 'vb_typo_options' ) ) {
add_filter('vb_control_options', 'vb_typo_options');
function vb_typo_options($control) {
	
 
 	foreach (vb_repsonsive_array() as $id =>$responsive) {
		$option["font_size{$id}"]=
		[
			"name"					=> __('Font Size','visual-builder'),
			"type"					=> "size",
 			"unit"					=> array(''=>'px','em'=>'em'),
			"range"					=> true,
			"max"					=> '200',
			"range_em"				=> true,
			"max_em"				=> '20',		
			"size_picker"				=> 'font_size',		
			"step_em"				=> '0.1',		
 			"responsive"			=> $responsive,
			 
		];	
		
		$option["line_height{$id}"]=
		[
			"name"					=> __('Line Height','visual-builder'),
			"type"					=> "size",
 			"unit"					=> array(''=>'em','px'=>'px'),
			"range"					=> true,
			"max"					=> '10',
			"step"					=> '0.1',
			"range_px"				=> true,
			"max_px"				=> '100',		
			"step_px"				=> '1',	
			"size_picker"				=> 'line_height',		
 			"responsive"			=> $responsive,
			 
		];	
	}
	$option['font_weight']=
	[
		"name"					=> __('Font Weight','visual-builder'),
 		"type"					=> "select",
		"options"				=>  'font_weight',
	];	
	
	$option['text_transform']=
	[
		"name"					=> __('Text Transform','visual-builder'),
 		"type"					=> "select",
		"options"				=>  'text_transform',
	];	
	
	$option['font_style']=
	[	
		"name"					=> __('Font Style','visual-builder'),
 		"type"					=> "select",
		"options"				=> 'font_style',
	];
		
	$option['text_decoration']=
	[
		"name"					=> __('Text Decoration','visual-builder'),
 		"type"					=> "select",
		"options"				=>  'text_decoration',
		
 	];	
	 	$control['typo']=$option;
  	 return $control;  	 
 } 
}


