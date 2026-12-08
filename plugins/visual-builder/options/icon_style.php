<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit; // Exit if accessed directly.
}
/*************************************************************************************************************************************************************************
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
 																	Icon Style Options
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
**************************************************************************************************************************************************************************/  
if( ! function_exists( 'vb_icon_style_options' ) ) {
add_filter('vb_control_options', 'vb_icon_style_options');
function vb_icon_style_options($control ) {
 

	$option['{{ID}}style_heading']=
	[
		"name"					=> '{{NAME}}',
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
			"step_%"				=>  '1',
			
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
			"options"				=>   'align',
			"preview"				=>true,	
		]; 
	 
 		$option["{{ID}}size{$id}"]=
		[
			"name"					=>  __('Size','visual-builder'),
			"type"					=> "size",
			"unit"					=> [''=>'px','em'=>'em' ],
			"range"					=> true,
			"max"					=> '200',
			"range_em"				=> true,
			"max_em"				=>  '10',
			"step_em"				=>  '0.1',
			"responsive"			=> $responsive,
			"preview"				=> true,
			"size_picker"				=> 'font_size',		
 		];	
  	}
	$option['{{ID}}icon_hover']=
	[
 		"type"					=> "hover",
		"preview"				=> true,
  		"options"				=> array( 
										'normal'	=> __('Normal','visual-builder'),		
										'hover'	=> __('Hover','visual-builder'),		
  									),	
	];			
	
	foreach (vb_hover_array() as $id =>$hover) {
		
		$option["{{ID}}{$id}color"]=
		[
			"name"					=> __('Icon Color','visual-builder'),
			"type"					=> "color",
			"preview"				=> true,
			"or_fold"				=> array($hover	=> '{{ID}}icon_hover') ,
			"color_picker"			=>true,
		]; 
		  
	 
		$option["{{ID}}{$id}text_shadow"]=
		[
			"name"					=> __('Text Shadow','visual-builder'),
			"type"					=> "popover",
			"preview"				=> true,
			"side_full_width"		=> true,
			"number_set"			=>true,
 			"or_fold"				=> array($hover	=> '{{ID}}icon_hover' ) ,
  			"options"				=> 'text_shadow',
		]; 
	
	}
	$option['{{ID}}transition']= array( 
		"name"					=> __('Transition Duration','visual-builder'),
		"type"					=> "number" ,
		"range"					=> true,
		"min"					=> '0',
		"max"					=> '3000',
		"unit"					=> 'ms',
		"step"					=> '100',	
		"preview"				=> true,
 	     "or_fold"				=> array('hover' => '{{ID}}icon_hover') ,
						
	); 	
	
	
 
 
	$option['{{ID}}box']=
	[
		"name"					=> __('Box Style','visual-builder'),
 		"type"					=> "radio",
  		"default"				=> 'none',
		"preview"				=> 	true,
 		"options"				=> array(
 										"none"			=> __('None','visual-builder'),
										"boxed" 		=> __('Boxed','visual-builder'),
 		  							)	
	];	


	foreach (vb_repsonsive_array() as $id =>$responsive) {
	 
	$padding["{{ID}}padding{$id}"]=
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
 	]; 	 	
 	}
	
	$option['{{ID}}box_style']=
	[
		"name"					=>  __('Box Style','visual-builder'),
   		"type"					=> "toggle",
		"prefix"				=> 	'{{ID}}',
		"icon"					=> 	'vb_icn_style',
		"or_fold"				=> array('boxed'=>'{{ID}}box'),
		"options"				=> 	'box_mini_style',
		"remove_options"		=> 	['{{ID}}padding'],
		"add_options"			=> 	[1=>$padding],
		 
 	];   		
    
	  
	$control['icon_style']=$option;
	 return  $control; 

}
}