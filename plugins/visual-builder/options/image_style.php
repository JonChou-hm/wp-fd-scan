<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit; // Exit if accessed directly.
}
/*************************************************************************************************************************************************************************
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
 																	Image Style Options
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
**************************************************************************************************************************************************************************/  
if( ! function_exists( 'vb_image_style_options' ) ) {
add_filter('vb_control_options', 'vb_image_style_options');
function vb_image_style_options($control) {
 
	$option['{{ID}}image_style_heading']=
	[
  		"name"					=> '{{NAME}}',
  		"type"					=> "heading",
     ];	 
   
 	
	foreach (vb_repsonsive_array() as $id =>$responsive) {
 
  	$option["{{ID}}image_space{$id}"]=
	[
		"name"					=> __('Image Space','visual-builder'),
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

		"size_picker"			=> "space_size",
		"responsive"			=> $responsive,
		"preview"				=>true,
		
   	];	
  		
 	$option["{{ID}}image_align{$id}"]=
	[ 
		"name"					=> __('Alignment','visual-builder'),
   		"type"					=> "choose",
  		"preview"				=> true,
  		"responsive"			=> $responsive,
   		"group"					=> __('Image','visual-builder'),
 		"options"				=>  'align',
  	];			
  	$option["{{ID}}image_width{$id}"]=
	[
		"name"					=> __('Width','visual-builder'),
   		"type"					=> "size",
		"unit"					=> array(''=>'%','px'=>'px'),
		"range"					=> true,
		"max"					=> '100',
		"range_px"				=> true,
		"max_px"				=> '1500',
  		"responsive"			=> $responsive,
  		"preview"				=> true,
    	];
	
 	$option["{{ID}}image_width_second{$id}"]=
	[
		"name"					=> __('Width','visual-builder').' '.__('in Second Layout','visual-builder'),
   		"type"					=> "size",
		"unit"					=> array(''=>'%','px'=>'px'),
		"range"					=> true,
		"max"					=> '100',
		"range_px"				=> true,
		"max_px"				=> '1500',
  		"responsive"			=> $responsive,
  		"preview"				=> true,
 		'or_unfold' 			=> ['start' =>"layout",'center' =>"layout",'top' =>"layout",'end' =>"layout"],		
	
   	];	
	$option["{{ID}}image_max_width{$id}"]=
	[
		"name"					=> __('Max Width','visual-builder'),
   		"type"					=> "size",
		"unit"					=> array(''=>'%','px'=>'px'),
		"range"					=> true,
		"max"					=> '100',
		"range_px"				=> true,
		"max_px"				=> '1500',
   		"preview"				=> true,
  		"responsive"			=> $responsive,
  		"group"					=>  __('Image Style','visual-builder'),
  	];
	
 

	$option["{{ID}}image_max_width_second{$id}"]=
	[
		"name"					=> __('Max Width','visual-builder').' '.__('in Second Layout','visual-builder'),
   		"type"					=> "size",
		"unit"					=> array(''=>'%','px'=>'px'),
		"range"					=> true,
		"max"					=> '100',
		"range_px"				=> true,
		"max_px"				=> '1500',
   		"preview"				=> true,
  		"responsive"			=> $responsive,
  		"group"					=>  __('Image Style','visual-builder'),
 		'or_unfold' 			=> ['start' =>"layout",'center' =>"layout",'top' =>"layout",'end' =>"layout"],		
 		
  	];
  
 	}	
	
	$option['{{ID}}image_stretch']=
	[
		"name"					=> __('Image Stretch','visual-builder'),
   		"type"					=> "radio",
		"default"				=> 	'',
  		"preview"		 		=> true,
		
   		"options"				=> 	array(
										''=>__('Default','visual-builder'),
										'auto'=>__('Auto','visual-builder'),
										'height'=>__('Height','visual-builder'),
										'ratio'=>__('Ratio','visual-builder'),
									),
   		"group"					=> __('Image','visual-builder'),
    	 
 	];
	
	
	
	foreach (vb_repsonsive_array() as $id =>$responsive) { 
 
  	$option["{{ID}}image_height{$id}"]=
	[
		"name"					=> __('Height','visual-builder'),
   		"type"					=> "number",
		"unit"					=> 'px',
		"range"					=> true,
		"max"					=> '1000',
   		"preview"				=> true,
   		"or_fold"				=> array('height'=>'{{ID}}image_stretch'),
  		"responsive"			=> $responsive,
   		"group"					=> __('Image','visual-builder'),
  	];	

	$option["{{ID}}image_height_second{$id}"]=
	[
		"name"					=> __('Height','visual-builder').' '.__('in Second Layout','visual-builder'),
   		"type"					=> "number",
		"unit"					=> 'px',
		"range"					=> true,
		"max"					=> '1000',
   		"preview"				=> true,
   		"responsive"			=> $responsive,
   		"group"					=> __('Image','visual-builder'),
 		"and_folds"				=>[
									['or_fold' => ['height'=>'{{ID}}image_stretch']],
									['or_unfold' => ['start' =>"layout",'center' =>"layout",'top' =>"layout",'end' =>"layout"]]
								   ],
 
  	];					 
	
	$option["{{ID}}image_ratio{$id}"]=
	[
		"name"					=> __('Image Ratio','visual-builder'),
   		"type"					=> "number",
   		"preview"				=> 	true,
 		"or_fold"				=>  array('ratio'=>'{{ID}}image_stretch'),
  		"range"					=> true, 
  		"max"					=> '2', 
		"step"					=> '0.01',
  		"responsive"			=> $responsive,
		
		"group"					=> __('Image','visual-builder'),
  	];		

	$option["{{ID}}image_ratio_second{$id}"]=
	[
		"name"					=> __('Image Ratio','visual-builder').' '.__('in Second Layout','visual-builder'),
   		"type"					=> "number",
   		"preview"				=> 	true,
 		"and_folds"				=>[
									['or_fold' => ['ratio'=>'{{ID}}image_stretch']],
									['or_unfold' => ['start' =>"layout",'center' =>"layout",'top' =>"layout",'end' =>"layout"]]
								   ],
  		"range"					=> true, 
  		"max"					=> '2', 
		"step"					=> '0.01',
  		"responsive"			=> $responsive,
		"group"					=> __('Image','visual-builder'),
  	];						  
	}
 	$option['{{ID}}object_fit']=[
		"name"					=> __('Object Fit','visual-builder'),
		"type"					=> "select" ,
		"preview"				=> 	true,
 		"or_fold"				=>  array(
										'height'=>'{{ID}}image_stretch',
										'ratio'=>'{{ID}}image_stretch'
									),
 		"options"				=>  array(
										''			=>	__('Default','visual-builder'),
										'fill'			=>	__('Fill','visual-builder'),
										'cover'			=>	__('Cover','visual-builder'),
										'contain'			=>	__('Contain','visual-builder'),
 									),
						
											 
  
	]; 	
	
  
 	$option['{{ID}}object_position']=[ 
		"name"					=> __('Object Fit Position','visual-builder'),
		"type"					=> "select" ,
		"preview"				=> 	true,
 		"or_fold"				=> array('cover'=>'{{ID}}object_fit'),
 		"options"				=> 'object_position',
 	]; 	
 
	$option['{{ID}}image_style']=
	[
		"name"					=>  __('Box Style','visual-builder'),
   		"type"					=> "toggle",
		"prefix"				=> 	'{{ID}}image_',
		"icon"					=> 	'vb_icn_style',
		"options"				=> 	'image_mini_style',
 	];   	
	  
	 		
	$control['image_style']=$option;
	 return $control; 

}
}

/*************************************************************************************************************************************************************************
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
 																	Image Style Options
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
**************************************************************************************************************************************************************************/  
if( ! function_exists( 'vb_image_mini_style_options' ) ) {
add_filter('vb_control_options', 'vb_image_mini_style_options');
function vb_image_mini_style_options($control) {
	
 	foreach (vb_repsonsive_array() as $id =>$responsive) { 
 
  	$option["{{ID}}padding{$id}"]=
	[
		"name"					=> __('Padding','visual-builder'),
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
		"size_picker"			=> "space_size",
  		"responsive"			=> $responsive,
		"preview"				=>true,
		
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
		$option["{{ID}}{$id}opacity"]=[
			"name"					=> __(' Opacity','visual-builder'),
			"type"					=> "number" ,
			"or_fold"				=> array($hover => '{{ID}}hover') ,
			"preview"				=> true,
			"range"					=> true,
			"min"					=>'0',
			"max"					=> '1',
			"step"					=> '0.01',
	  
		]; 	 
		$option["{{ID}}{$id}background"]=
		[
			"name"					=> __('Background','visual-builder'),
			"type"					=> "gradient_color",
			"preview"				=> true, 
			"or_fold"				=> array($hover => '{{ID}}hover') ,
			"color_picker"			=>true,
 		]; 
		
		$option["{{ID}}{$id}overlay"]=
		[
			"name"					=> __('Background Overlay','visual-builder'),
			"type"					=> "gradient_color",
			"preview"				=> true, 
			"or_fold"				=> array($hover => '{{ID}}hover') ,
			"color_picker"			=>true,
 		]; 	
		
		
		$option["{{ID}}{$id}border"]=
		[
			"name"					=> __('Border','visual-builder'),
			"type"					=> "popover",
			"preview"				=> true,
			"number_set"		 		=> true,
			
			"side_full_width" 	 		=> true,
			"or_fold"				=> array($hover => '{{ID}}hover') ,
  			"options"				=> 'border',
		]; 	 
		
		$option["{{ID}}{$id}shadow"]=
		[
			"name"					=> __('Box Shadow','visual-builder'),
			"type"					=> "popover",
			"preview"		 		=> true,
			"number_set"		 		=> true,
			"side_full_width" 	 		=> true,
			 "or_fold"				=> array($hover => '{{ID}}hover') ,
 			"options"				=>  'shadow',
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
		"or_fold"				=>	array( 'hover' => '{{ID}}hover') ,
 	); 	
	 
  	$option['{{ID}}radius']= array( 
		"name"					=> __('Border Radius','visual-builder'),
  		"type"					=> "multi_options",
		"preview"				=> true,
		"side_full_width"		=> true,
		"name_bottom"			=> true,
		"flex"		 		=> true,
		"number_set"		 		=> true,
		"options"				=>  'radius',
 	); 	
  
	$control['image_mini_style']=$option;
	 return $control; 

	
	
	
}
}

if( ! function_exists( 'vb_image_second_style_options' ) ) {
add_filter('vb_control_options', 'vb_image_second_style_options');
function vb_image_second_style_options($control) {
	
 
	$option['{{ID}}image_second_style_start']=
	[
	'or_unfold'					=> [
											'start'		=>"layout",
											'top'		=>"layout",
											'end'		=>"layout",
											'center'	=>"layout",
									],
  		"type"					=> "start",
     ];	 
   
 	
	$option['{{ID}}image_second_style_heading']=
	[
  		"name"					=> '{{NAME}}',
  		"type"					=> "heading",
     ];	 
   
 	
	foreach (vb_repsonsive_array() as $id =>$responsive) {
   	$option["{{ID}}image_width_second{$id}"]=
	[
		"name"					=> __('Width','visual-builder'),
   		"type"					=> "size",
		"unit"					=> array(''=>'%','px'=>'px'),
		"range"					=> true,
		"max"					=> '100',
		"range_px"				=> true,
		"max_px"				=> '1500',
  		"responsive"			=> $responsive,
  		"preview"				=> true,
   	];
	$option["{{ID}}image_max_width_second{$id}"]=
	[
		"name"					=> __('Max Width','visual-builder'),
   		"type"					=> "size",
		"unit"					=> array(''=>'%','px'=>'px'),
		"range"					=> true,
		"max"					=> '100',
		"range_px"				=> true,
		"max_px"				=> '1500',
   		"preview"				=> true,
  		"responsive"			=> $responsive,
  		"group"					=>  __('Image Style','visual-builder'),
 		
  	];
  	}	
	
	$option['{{ID}}image_stretch_second']=
	[
		"name"					=> __('Image Stretch','visual-builder'),
   		"type"					=> "radio",
		"default"				=> 	'',
  		"preview"		 		=> true,
		
   		"options"				=> 	array(
										''=>__('Default','visual-builder'),
										'auto'=>__('Auto','visual-builder'),
										'height'=>__('Height','visual-builder'),
										'ratio'=>__('Ratio','visual-builder'),
									),
   		"group"					=> __('Image','visual-builder'),
    	 
 	];
	
	
	
	foreach (vb_repsonsive_array() as $id =>$responsive) { 
 
  	$option["{{ID}}image_height_second{$id}"]=
	[
		"name"					=> __('Height','visual-builder'),
   		"type"					=> "number",
		"unit"					=> 'px',
		"range"					=> true,
		"max"					=> '1000',
   		"preview"				=> true,
   		"or_fold"				=> array('height'=>'{{ID}}image_stretch_second'),
  		"responsive"			=> $responsive,
   		"group"					=> __('Image','visual-builder'),
  	];	

			 
	
	$option["{{ID}}image_ratio_second{$id}"]=
	[
		"name"					=> __('Image Ratio','visual-builder'),
   		"type"					=> "number",
   		"preview"				=> 	true,
 		"or_fold"				=>  array('ratio'=>'{{ID}}image_stretch_second'),
  		"range"					=> true, 
  		"max"					=> '2', 
		"step"					=> '0.01',
  		"responsive"			=> $responsive,
		
		"group"					=> __('Image','visual-builder'),
  	];				  
	}
 	$option['{{ID}}object_fit_second']=[
		"name"					=> __('Object Fit','visual-builder'),
		"type"					=> "select" ,
		"preview"				=> 	true,
 		"or_fold"				=>  array(
										'height'=>'{{ID}}image_stretch_second',
										'ratio'=>'{{ID}}image_stretch_second'
									),
 		"options"				=>  array(
										''			=>	__('Default','visual-builder'),
										'fill'			=>	__('Fill','visual-builder'),
										'cover'			=>	__('Cover','visual-builder'),
										'contain'			=>	__('Contain','visual-builder'),
 									),
						
											 
  
	]; 	
	
 
 	$option['{{ID}}object_position_second']=[ 
		"name"					=> __('Object Fit Position','visual-builder'),
		"type"					=> "select" ,
		"preview"				=> 	true,

 		"or_fold"				=> array('cover'=>'{{ID}}object_fit_second'),
 		"options"				=>'object_position',
 	]; 	
	
	

 
	$option['{{ID}}image_second_style_end']=
	[
  		"or_fold"				=> ['glider'=>'layout_type'],
  		"type"					=> "end",
     ];	 
   
  
	$control['image_second_style']=$option;
	 return $control; 

}
}
/*****************************************************************************************************************************************************
******************************************************************************************************************************************************
 
																	Background Repeat
 
*/////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////
if( ! function_exists( 'vb_image_swap_options' ) ) {
add_filter('vb_control_options', 'vb_image_swap_options');
function vb_image_swap_options($control,$return='') {
 	$control['image_swap'] = 
	[ 
		''              	 => __('Default', 'visual-builder'),
		'none'               => __('None', 'visual-builder'),
		'hover'              => __('Hover', 'visual-builder'),
		'slider-2'     		 => __('Slider 2 Images', 'visual-builder'),
		'slider-3'    	  	 => __('Slider 3 Images', 'visual-builder'),
		'slider-4'   	     => __('Slider 4 Images', 'visual-builder'),
		'slider-5'   	     => __('Slider 5 Images', 'visual-builder'),
		'slider-max' 		 => __('Slider Maximum Images', 'visual-builder'),
		


 		'scrubbing-horizontal-2'    => __('Scrubbing 2 Images (Horizontal)', 'visual-builder'),
		'scrubbing-horizontal-3'    => __('Scrubbing 3 Images (Horizontal)', 'visual-builder'),
		'scrubbing-horizontal-4'    => __('Scrubbing 4 Images (Horizontal)', 'visual-builder'),
		'scrubbing-horizontal-5'    => __('Scrubbing 5 Images (Horizontal)', 'visual-builder'),
		'scrubbing-horizontal-max'  => __('Scrubbing Maximum Images (Horizontal)', 'visual-builder'),	
		
		'scrubbing-2-vertical'    => __('Scrubbing 2 Images (Vertical)', 'visual-builder'),
		'scrubbing-3-vertical'    => __('Scrubbing 3 Images (Vertical)', 'visual-builder'),
		'scrubbing-4-vertical'    => __('Scrubbing 4 Images (Vertical)', 'visual-builder'),
		'scrubbing-5-vertical'    => __('Scrubbing 5 Images (Vertical)', 'visual-builder'),
		'scrubbing-max-vertical'  => __('Scrubbing Maximum Images (Vertical)', 'visual-builder'),
		
		
 		'thumbnail-horizontal-3'    => __('Thumbnail 3 Images (Horizontal)', 'visual-builder'),
		'thumbnail-horizontal-4'    => __('Thumbnail 4 Images (Horizontal)', 'visual-builder'),
		'thumbnail-horizontal-5'    => __('Thumbnail 5 Images (Horizontal)', 'visual-builder'),
		'thumbnail-horizontal-6'    => __('Thumbnail 6 Images (Horizontal)', 'visual-builder'),
 
 		
 		'thumbnail-vertical-3'    => __('Thumbnail 3 Images (Vertical)', 'visual-builder'),
		'thumbnail-vertical-4'    => __('Thumbnail 4 Images (Vertical)', 'visual-builder'),
		'thumbnail-vertical-5'    => __('Thumbnail 5 Images (Vertical)', 'visual-builder'),
		'thumbnail-vertical-6'    => __('Thumbnail 6 Images (Vertical)', 'visual-builder'),
 		
		
  	];
	
  	 return !empty($return)?$control['image_swap']:$control; 
} 
} 

/*************************************************************************************************************************************************************************
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
 																	Image Style Options
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
**************************************************************************************************************************************************************************/  
if( ! function_exists( 'vb_image_swap_style_options' ) ) {
add_filter('vb_control_options', 'vb_image_swap_style_options');
function vb_image_swap_style_options($control) {
 
	foreach (vb_repsonsive_array() as $id =>$responsive) {
	$option["{{ID}}image_thumbnail_between{$id}"]=
	[
		"name"					=> __('Space Between','visual-builder'),
		"type"					=> "number",
		"preview"				=> true,
		"unit"					=> 'px',
		"responsive"			=> $responsive,
		"range"					=> true,
		"max"					=> '100',
		"size_picker"			 => "space_size",
		"or_fold"				=> [ '{{thumbnail}}' =>  "{{ID}}image_swap",['{{thumbnail}}' =>  "{{ID}}image_swap_second"]],

	];	
	}
  	$option[ "{{ID}}image_swap_hover"]=
	[
 		"type"					=> "hover",
		"preview"				=> true,
  		"options"				=> array( 
										'normal'					=> __('Normal','visual-builder'),		
										'hover'					=> __('Hover & Active','visual-builder'),		
  									),	
	];	
	foreach (vb_hover_array() as $id =>$hover) {
 
 	$option["{{ID}}image_arrow_{$id}color"]= 
	[
		"name"					=> __('Arrows Color','visual-builder'),
		"type"					=> "color",
		"preview"				=> true,
		"color_picker"			=>true,
		
		"and_folds"				=> [
										['or_fold'=>[$hover =>  "{{ID}}image_swap_hover"]],
										['or_fold'=>['{{slider}}' =>  "{{ID}}image_swap",['{{slider}}' =>  "{{ID}}image_swap_second"]]],
									],
	]; 
  
 	$option["{{ID}}image_pager_{$id}color"]= 
	[
		"name"					=> __('Pager Color','visual-builder'),
		"type"					=> "color",
		"preview"				=> true,
		"color_picker"			=>true,
		"and_folds"				=> [
										['or_fold'=>[$hover =>  "{{ID}}image_swap_hover"]],
										['or_fold'=>['{{scrubbing}}' =>  "{{ID}}image_swap",['{{scrubbing}}' =>  "{{ID}}image_swap_second"]]],
									],
  	];  
	$option["{{ID}}image_thumbnail_{$id}border"]=
	[
		"name"					=> __('Thumbnail Border','visual-builder'),
		"type"					=> "popover",
		"preview"				=>  true,
		"number_set"		 	=> true,
		"side_full_width" 	 	=>  true,
 		"options"				=>  'border',
 		"and_folds"				=> [
										['or_fold'=>[$hover =>  "{{ID}}image_swap_hover"]],
										['or_fold'=>['{{thumbnail}}' =>  "{{ID}}image_swap",['{{thumbnail}}' =>  "{{ID}}image_swap_second"]]],
									],
	]; 	
	   
	$option["{{ID}}image_thumbnail_{$id}shadow"]=
	[
		"name"					=> __('Thumbnail Box Shadow','visual-builder'),
		"type"					=> "popover",
		"preview"				=> true,
		"number_set"			=> true,
		"side_full_width"		=> true,
 		"options"				=>  'shadow',
 		"and_folds"				=> [
										['or_fold'=>[$hover =>  "{{ID}}image_swap_hover"]],
										['or_fold'=>['{{thumbnail}}' =>  "{{ID}}image_swap",['{{thumbnail}}' =>  "{{ID}}image_swap_second"]]],
									],
	]; 	
	
	}
 
	$option["{{ID}}image_thumbnail_radius"]= 
	[
		"name"					=> __('Thumbnail Border Radius','visual-builder'),
		"type"					=> "multi_options",
		"preview"		 		=> true,
		"side_full_width"		=> true,
		"name_bottom"			=> true,
		"flex"			 		=> true,
		"number_set"		  	=> true,
		"options"				=>  'radius',
		"or_fold"				=> [ '{{thumbnail}}' =>  "{{ID}}image_swap",['{{thumbnail}}' =>  "{{ID}}image_swap_second"]],
	]; 	
		
	 
	$control['image_swap_style']=$option;
	 return $control; 

	
	
	
}
}