<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit; // Exit if accessed directly.
}
/*************************************************************************************************************************************************************************
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
 																	Item Style Style
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
**************************************************************************************************************************************************************************/  
  if( ! function_exists( 'vb_item_style_options' ) ) {
add_filter('vb_control_options', 'vb_item_style_options');
function vb_item_style_options($control) {
	

 	$option['{{ID}}item_style_heading']= 
	[
		"name"					=>  '{{NAME}}',
		"type"					=> "heading",
 	];	
	$option['{{ID}}between']=
	[
		"name"					=> __('Space Between','visual-builder'),
 		"type"					=> "number",
		"unit"					=> 'px',
		"range"					=> true,
		"max"					=> 100,
		"range_em"				=> true,
		"max_em"				=>  10,
		"step_em"				=>  0.1,
 		"preview"				=> true,
		"size_picker"	=> "space_size",
 	]; 
 
	$option['{{ID}}between_border']=
	[
 		"name"					=>  __('Between Border','visual-builder'),
  		"type"					=> "popover",
		"preview"				=> 	true,
		"side_full_width"		=> 	true,
 		"options"				=>  'border_mini',
  	];	
	  
	$option['{{ID}}item_box']=
	[
		"name"					=> __('Item Box Style','visual-builder'),
 		"type"					=> "radio",
  		"default"				=> '',
		"preview"				=> 	true,
  		"options"				=> array(
  										""			=> __('Default','visual-builder'),
  										"none"			=> __('None','visual-builder'),
										"boxed" 		=> __('Boxed','visual-builder'),
										'boxed-2'=>__('Boxed 2','visual-builder'),
										'boxed-3'=>__('Boxed 3','visual-builder'),
										'details-boxed'=>__('Details Boxed','visual-builder'),
										'details-boxed-2'=>__('Details Boxed 2','visual-builder'),										
 		  							)	
	];	
  
  	$option['{{ID}}item_style']=
	[
		"name"					=>  __('Item Box Style','visual-builder'),
   		"type"					=> "toggle",
		"prefix"				=> 	'{{ID}}item_',
		"icon"					=> 	'vb_icn_style',
		"or_fold"				=> array(
									'boxed'			=>'{{ID}}item_box',
									'boxed-2'		=>'{{ID}}item_box',
									'boxed-3'		=>'{{ID}}item_box',
 									'details-boxed'	=>'{{ID}}item_box',
									'details-boxed-2'	=>'{{ID}}item_box',
 									'center'		=>'layout',
									'glider_center'	=>'layout'),
		"options"				=> 	'item_mini_style',
 	];   		
 
	$option['{{ID}}item_box_second']=
	[
		"name"					=> __('Item Box Style','visual-builder').' '.__('in Second Layout','visual-builder'),
 		"type"					=> "radio",
  		"default"				=> '',
		"preview"				=> 	true,
		'separator'				=> 'before',
		"or_unfold"				=> 	[
										'start'				=>"layout",
										'top'				=>"layout",
										'end'				=>"layout",
										'center'			=>"layout",
										'glider_center'			=>"layout",
 									],
   		"options"				=> array(
  										""			=> __('Default','visual-builder'),
  										"none"			=> __('None','visual-builder'),
										"boxed" 		=> __('Boxed','visual-builder'),
										"boxed-2" 		=> __('Boxed 2','visual-builder'),
										"boxed-3" 		=> __('Boxed 3','visual-builder'),
										"details-boxed"	=> __('Details Boxed','visual-builder'),
										"details-boxed-2"	=> __('Details Boxed 2','visual-builder'),
 		  							)	
	];	
 
 
 	foreach (vb_repsonsive_array() as $id =>$responsive) {
 		$item_second["{{ID}}padding_second{$id}"]=
		[
			"name"					=> __('Padding','visual-builder'),
			"type"					=> "multi_options" ,
			"name_bottom"			=> true,
			"side_full_width"		=> true,
			"flex"		 			=> true,
			"number_set"		 	=> true,
		 	"or_unfold"				 => ['none'=>'item_box_second','glider_center'=> 'layout'],
 			"responsive"			=>	$responsive,
 			"options"				=>  'padding',

		];  
	 	
 	}
	$option['{{ID}}item_style_second']=
	[
		"name"					=>  __('Item Box Style','visual-builder').' '.__('in Second Layout','visual-builder'),
   		"type"					=> "toggle",
		"prefix"				=> 	'{{ID}}item_',
		"icon"					=> 	'vb_icn_style',
		"or_unfold"				 => ['none'=>'item_box_second','glider_center'=> 'layout'],
		"options"				=> 	$item_second,
 	]; 
 
 
	
	$control['item_style']=$option;
  	 return $control; 

}
 }
/*************************************************************************************************************************************************************************
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
 																	Box Normal Style
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
**************************************************************************************************************************************************************************/  
if( ! function_exists( 'vb_box_normal_style_options' ) ) {
add_filter('vb_control_options', 'vb_box_normal_style_options');
function vb_box_normal_style_options($control ) {
 	$option['{{ID}}box_style_heading']= 
	[
		"name"					=>  '{{NAME}}',
		"type"					=> "heading",
 	];	

	$option['{{ID}}box']=
	[
		"name"					=> '{{NAME}}',
 		"type"					=> "radio",
  		"default"				=> '',
		"preview"				=> 	true,
  		"options"				=> array(
  										""			=> __('Default','visual-builder'),
  										"none"			=> __('None','visual-builder'),
										"boxed" 		=> __('Boxed','visual-builder'),
 		  							)	
	];	
 
 
 	$option['{{ID}}box_style']=
	[
		"name"					=>  __('Box Style','visual-builder'),
   		"type"					=> "toggle",
		"prefix"				=> 	'{{ID}}box_',
		"icon"					=> 	'vb_icn_style',
		"options"				=> 	'box_normal_shape_style',
		"or_fold"				=> array('boxed'=>'{{ID}}box','boxed-content'=>'{{ID}}box')
 	];   		
 	
	 
	
	$control['box_normal_style']=$option;
  	 return  $control; 

}
} 
/*************************************************************************************************************************************************************************
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
 																	Box Mini Style
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
**************************************************************************************************************************************************************************/  
if( ! function_exists( 'vb_box_mini_style_options' ) ) {
add_filter('vb_control_options', 'vb_box_mini_style_options');
function vb_box_mini_style_options($control ) {
	
 
	 	
	foreach (vb_repsonsive_array() as $id =>$responsive) {
	 
		$option["{{ID}}padding{$id}"]=
		[
			"name"					=> __('Padding','visual-builder'),
			"type"					=> "multi_options" ,
			"name_bottom"			=> true,
			"side_full_width"		=> true,
			"flex"		 			=> true,
			"number_set"		 	=> true,
			"responsive"			=>	$responsive,
			"options"				=>  'padding',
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
		 
 		$option["{{ID}}{$id}background"]= 
		[
			"name"					=> __('Background Color','visual-builder'),
			"type"					=> "gradient_color",
			"preview"				=> true,
			"color_picker"			=> true,
			"or_fold"				=> array($hover	=> '{{ID}}hover') ,
		]; 	
	 
	
		$option["{{ID}}{$id}border"]= 
		[
			"name"					=> __('Border','visual-builder'),
			"type"					=> "popover",
			"preview"				=> true,
			"side_full_width"		=> true,
			"number_set"			=>true,
 			"or_fold"				=>	array($hover => '{{ID}}hover') ,

			"options"				=>  'border',
					
		]; 	
	  
 		
		$option["{{ID}}{$id}shadow"]= 
		[
			"name"					=> __('Box Shadow','visual-builder'),
			"type"					=> "popover",
			"preview"				=> true,
			"side_full_width" 	 		=> true,
			"number_set"				=>true,
			
			 "or_fold"				=>	array($hover => '{{ID}}hover') ,

			"options"				=>  'shadow',					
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
 
  	$option['{{ID}}radius']=
	[
		"name"					=> __('Border Radius','visual-builder'),
  		"type"					=> "multi_options",
		"preview"		 		=> true,
		"number_set"				=>true,
 		"side_full_width"		=> true,
		"name_bottom"			=> true,
		"flex"			 		=> true,
 		"options"				=>  'radius',
 	]; 	
 	
	$control['box_mini_style']=$option;
  	 return $control; 

}
}
/*************************************************************************************************************************************************************************
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
 																	Box Mini Style
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
**************************************************************************************************************************************************************************/  
if( ! function_exists( 'vb_item_mini_style_options' ) ) {
add_filter('vb_control_options', 'vb_item_mini_style_options');
function vb_item_mini_style_options($control ) {
	
 
	 	
	foreach (vb_repsonsive_array() as $id =>$responsive) {
	 
		$option["{{ID}}padding{$id}"]=
		[
			"name"					=> __('Padding','visual-builder'),
			"type"					=> "multi_options" ,
			"name_bottom"			=> true,
			"side_full_width"		=> true,
			"flex"		 			=> true,
			"number_set"		 	=> true,
			"responsive"			=>	$responsive,
			"options"				=>  'padding',
		];  
	 	
 	}
	 
	$option["{{ID}}offset"] = array(
		"name"					=> __('Item Box Offset','visual-builder'),
		"type"					=> "select",
		"default"				=> '',
		"or_fold"				=> ['boxed'=>'{{ID}}box'],
		"preview"				=> true,
		"options"				=> array(
										""					=> __('Default','visual-builder'),
										"normal"	=> __('Normal','visual-builder'),
										"start"		=> __('Start of Image','visual-builder'),
										"center"	=> __('Center of Image','visual-builder'),
										"end"		=> __('End of Image','visual-builder'),
			)
	);
	$option["{{ID}}details_offset"] = array(
		"name"					=> __('Details Box Offset','visual-builder'),
		"type"					=> "select",
		"default"				=> '',
		"or_fold"				=> ['details-boxed-2'=>'{{ID}}box'],
		"preview"				=> true,
		"options"				=> array(
										""				=> __('Default','visual-builder'),
										"normal"	  => __('Normal','visual-builder'),
										"small"		=> __('Small Offset','visual-builder'),
										"large"		=> __('Large Offset','visual-builder'),
  			)
	);
	
 
 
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
		 
 		$option["{{ID}}{$id}background"]= 
		[
			"name"					=> __('Background Color','visual-builder'),
			"type"					=> "gradient_color",
			"preview"				=> true,
			"color_picker"			=> true,
			"or_fold"				=> array($hover	=> '{{ID}}hover') ,
		]; 	
	 
	
		$option["{{ID}}{$id}border"]= 
		[
			"name"					=> __('Border','visual-builder'),
			"type"					=> "popover",
			"preview"				=> true,
			"side_full_width"		=> true,
			"number_set"			=>true,
 			"or_fold"				=>	array($hover => '{{ID}}hover') ,

			"options"				=> 'border_gradient',
					
		]; 	
	  
 		
		$option["{{ID}}{$id}shadow"]= 
		[
			"name"					=> __('Box Shadow','visual-builder'),
			"type"					=> "popover",
			"preview"				=> true,
			"side_full_width" 	 		=> true,
			"number_set"				=>true,
			
			 "or_fold"				=>	array($hover => '{{ID}}hover') ,

			"options"				=>  'shadow',					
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
 
  	$option['{{ID}}radius']=
	[
		"name"					=> __('Border Radius','visual-builder'),
  		"type"					=> "multi_options",
		"preview"		 		=> true,
		"number_set"				=>true,
 		"side_full_width"		=> true,
		"name_bottom"			=> true,
		"flex"			 		=> true,
 		"options"				=>  'radius',
 	]; 	
 	
	$control['item_mini_style']=$option;
  	 return $control; 

}
 }
/*************************************************************************************************************************************************************************
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
 																	Box Normal Mini Style
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
**************************************************************************************************************************************************************************/ 
if( ! function_exists( 'vb_box_normal_mini_style_options' ) ) {
add_filter('vb_control_options', 'vb_box_normal_mini_style_options');
function vb_box_normal_mini_style_options($control ) {
	 
		
	foreach (vb_repsonsive_array() as $id =>$responsive) {
	 
		$option["{{ID}}padding{$id}"]=
		[
			"name"					=> __('Padding','visual-builder'),
			"type"					=> "multi_options" ,
			"name_bottom"			=> true,
			"side_full_width"		=> true,
			"flex"		 			=> true,
			"number_set"		 	=> true,
			"responsive"			=>	$responsive,
			"options"				=> 'padding',
 					  
		];  	
 
		
 	}

	$option['{{ID}}background']= 
	[
		"name"					=> __('Background Color','visual-builder'),
		"type"					=> "gradient_color",
		"preview"				=> true,
		"color_picker"			=> true,
	]; 	
	
	$option['{{ID}}border']=
	[
		"name"					=> __('Border','visual-builder'),
		"type"					=> "popover",
		"preview"				=> true,
		"side_full_width" 	 	=> true,
		"number_set"			=>true,
		"options"				=> 'border',
	]; 	
  
	$option['{{ID}}shadow']= 
	[
		"name"					=> __('Box Shadow','visual-builder'),
		"type"					=> "popover",
		"preview"				=> true,
		"side_full_width" 	 	=> true,
		"number_set"			=>true,
		"options"				=> 'shadow',
	]; 	
 
	$option['{{ID}}radius']=
	[
		"name"					=> __('Border Radius','visual-builder'),
		"type"					=> "multi_options",
		"preview"		 		=> true,
		"number_set"				=>true,
		"side_full_width"		=> true,
		"name_bottom"			=> true,
		"flex"			 		=> true,
		"options"				=> 'radius',
 	]; 	
	 
	 
	$control['box_normal_mini_style']=$option;
  	 return $control; 

}
} 



/*************************************************************************************************************************************************************************
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
 																	Box Normal Mini Style
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
**************************************************************************************************************************************************************************/ 
if( ! function_exists( 'vb_box_normal_shape_style_options' ) ) {
add_filter('vb_control_options', 'vb_box_normal_shape_style_options');
function vb_box_normal_shape_style_options($control ) {
	 
		
	foreach (vb_repsonsive_array() as $id =>$responsive) {
	 
		$option["{{ID}}padding{$id}"]=
		[
			"name"					=> __('Padding','visual-builder'),
			"type"					=> "multi_options" ,
			"name_bottom"			=> true,
			"side_full_width"		=> true,
			"flex"		 			=> true,
			"number_set"		 	=> true,
			"responsive"			=>	$responsive,
			"options"				=> 'padding',
 					  
		];  	
 
		
 	}

	$option['{{ID}}background']= 
	[
		"name"					=> __('Background Color','visual-builder'),
		"type"					=> "gradient_color",
		"preview"				=> true,
		"color_picker"			=> true,
	]; 	
 
	$option["{{ID}}background_shape"] =
	[
		'name'					=> __('Background Shape', 'visual-builder'),
		"type"					=> "popover",
		'options'     			=> 'background_shape',
		"preview"				=> true,
		"side_full_width"		=> true,

	];	
	$option['{{ID}}border']=
	[
		"name"					=> __('Border','visual-builder'),
		"type"					=> "popover",
		"preview"				=> true,
		"side_full_width" 	 	=> true,
		"number_set"			=>true,
		"options"				=> 'border_gradient',
		"or_unfold"				=> '{{ID}}background_shape',
	]; 	
  
	$option['{{ID}}shadow']= 
	[
		"name"					=> __('Box Shadow','visual-builder'),
		"type"					=> "popover",
		"preview"				=> true,
		"side_full_width" 	 	=> true,
		"number_set"			=>true,
		"options"				=> 'shadow',
		"or_unfold"				=> '{{ID}}background_shape',
	]; 	
 
	$option['{{ID}}radius']=
	[
		"name"					=> __('Border Radius','visual-builder'),
		"type"					=> "multi_options",
		"preview"		 		=> true,
		"number_set"				=>true,
		"side_full_width"		=> true,
		"name_bottom"			=> true,
		"flex"			 		=> true,
		"options"				=> 'radius',
		"or_unfold"				=> '{{ID}}background_shape',
 	]; 	
	 
	 
	$control['box_normal_shape_style']=$option;
  	 return $control; 

}
} 



