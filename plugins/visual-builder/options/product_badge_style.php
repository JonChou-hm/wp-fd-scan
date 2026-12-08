<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit; // Exit if accessed directly.
}
/*************************************************************************************************************************************************************************
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
 																	product_badge Style Options
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
**************************************************************************************************************************************************************************/  
if( ! function_exists( 'vb_product_badge_style_options' ) ) {
add_filter('vb_control_options', 'vb_product_badge_style_options');
function vb_product_badge_style_options($control ) {
	  
 
	$option["{{ID}}badge_style_heading"]= 
	[
		"name"					=> "{{NAME}}",
		"type"					=> "heading",
   	];	
	
	foreach (vb_repsonsive_array() as $id =>$responsive) {
		$option["{{ID}}badge_space{$id}"]=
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
	}
	
	$option["{{ID}}badge_align"]=
	[
		"name"					=> __('Alignment','visual-builder'),
		"type"					=> "choose",
		"preview"				=> true,
		"options"				=> 'align_between',	  
  	];
 
	foreach (vb_repsonsive_array() as $id =>$responsive) {
		
		$option["{{ID}}badge_between{$id}"]=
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
	
		$option["{{ID}}badge_padding{$id}"]= 
		[
			"name"					=> __('Padding','visual-builder'),
			"type"					=> "multi_options",
			"side_full_width"		=>true,
			"name_bottom"			=>true,
			"flex"		 			=>true,
			"number_set"			=>true,	
			"responsive"			=> $responsive,
			"options"				=>'padding',
 			
		]; 			
		}
			
		
	$option["{{ID}}badge_radius"]= 
	[
		"name"					=> __('Border Radius','visual-builder'),
		"type"					=> "multi_options",
		"preview"				 =>true,
		"side_full_width"		 =>true,
		"name_bottom"		 	=>true,
		"flex"		 			=>true,
		"number_set"			=>true,
		"options"				=> 'radius',
			
	]; 		
		
	$option["{{ID}}badge_typography"]=
	[
		"name"					=> __( 'Typography','visual-builder'),
		"type"					=> "popover",
		"preview"				=> true,
		"side_full_width"		=> true,
		"options"				=> 'typography',
  	];		
	/*****************************************************************************************************************************************************
 								Sale Style
	*//////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////
	$badge_array=array(
		'sale'				=>__('Sale Style','visual-builder'),
		'featured'			=>__('Featured Style','visual-builder'),
		'comingsoon'		=>__('Coming Soon Style','visual-builder'),
		'custom_badge'		=>__('Custom Badge Style','visual-builder'),
	);
	foreach($badge_array as $badge_id => $badge_name){
	$badge=[];
  	$badge["{{ID}}{$badge_id}_position"]=
	[
		"name"					=> __('Position','visual-builder'),
		"type"					=> "radio",
		'separator'				=> 'before',
		"options"				=> array(
										''				=>__('Default','visual-builder'),
										'image'			=>__('Image','visual-builder'),
										'wrap'			=>__('Wrap','visual-builder'),
										'details'		=>__('Details','visual-builder'),
  									), 
	];
	if($badge_id ==='sale'){
	$badge["{{ID}}{$badge_id}_position"]['options']['price']=__('Sale Price','visual-builder');
	$badge["{{ID}}{$badge_id}_position"]['options']['before-price']=__('Before Price','visual-builder');
	}
	
 	$badge["{{ID}}{$badge_id}_image_layout"]=
	[
		"name"					=> __('Layout','visual-builder'),
		"type"					=> "select",
		"or_fold"				=> ["image" =>"{{ID}}{$badge_id}_position",
									"wrap" =>"{{ID}}{$badge_id}_position"],
		"options"				 => 'product_badge_layout',
   	];	
 	$badge["{{ID}}{$badge_id}_details_layout"]=
	[
		"name"					=> __('Layout','visual-builder'),
		"type"					=> "select",
		"options"				 => 'product_badge_layout',
		"remove_options"		=> ['vb-path-corner','vb-path-corner-ribbon' ,'vb-quarter-circle'],
		"or_fold"				=> [
										"buy_box" =>"{{ID}}{$badge_id}_position",
										"details" =>"{{ID}}{$badge_id}_position",
										"before-price" =>"{{ID}}{$badge_id}_position",
										"price" =>"{{ID}}{$badge_id}_position"
									],		
		
   	];	
 
	 
	
 	$badge["{{ID}}{$badge_id}_image_position"]=
	[
		"name"					=> __('Position','visual-builder'),
		"type"					=> "select",
		"or_fold"				=> ["image" =>"{{ID}}{$badge_id}_position",
									"wrap" =>"{{ID}}{$badge_id}_position"],
		"options" 				=> 'product_badge_image_position',
		
   	];
	
 	$badge["{{ID}}{$badge_id}_ratio"]=
	[
		"name"					=> __('Ratio','visual-builder'),
		"type"					=> "radio",
		"options"				 =>	[
										''				=>__('Default','visual-builder'),
										'auto'			=>__('Auto','visual-builder'),
										'square'			=>__('Square','visual-builder'),
 									],
		
   	];	
	
	$badge["{{ID}}{$badge_id}_background"]= 
	[
		"name"					=> __('Background Color','visual-builder'),
		"type"					=> "gradient_color",
		"preview"				=> true,
		"color_picker"			=>true,
 	]; 	
	$badge["{{ID}}{$badge_id}_color"]=
	[
		"name"					=> __('Color','visual-builder'),
		"type"					=> "color",
		"preview"				=> true,
		"color_picker"			=>true,
		
	]; 
  	
 
	$option["{{ID}}{$badge_id}_style"]=
	[
		"name"					=> $badge_name,
   		"type"					=> 'toggle',
   		"icon"					=> 'vb_icn_style',
   		"prefix"					=> "{{ID}}",
 		"options"					=> $badge,
	];  	
	} 
		
	$control['product_badge_style']=$option;
  	 return $control; 
}
}



if( ! function_exists( 'vb_product_badge_layout_options' ) ) {
add_filter('vb_control_options', 'vb_product_badge_layout_options');
function vb_product_badge_layout_options($control,$return='' ) {
	$control['product_badge_layout'] = [
		''                          => __('Default', 'visual-builder'),
 		'vb-sample'                => __('Sample', 'visual-builder'),
		'vb-square'               => __('Square', 'visual-builder'),
		'vb-circle'               => __('Circle', 'visual-builder'),
		'vb-oval'                 => __('Oval', 'visual-builder'),
		
		'vb-svg-starburst-20-l'   => __('Starburst (20-Point, Large)', 'visual-builder'),
		'vb-svg-starburst-20-s'   => __('Starburst (20-Point, Small)', 'visual-builder'),
		'vb-svg-starburst-10-l'   => __('Starburst (10-Point, Large)', 'visual-builder'),
		'vb-svg-starburst-10-s'   => __('Starburst (10-Point, Small)', 'visual-builder'),
		'vb-svg-star'             => __('Star', 'visual-builder'),
		'vb-svg-scalloped-20'     => __('Scalloped (20)', 'visual-builder'),
		'vb-svg-scalloped-10'     => __('Scalloped (8)', 'visual-builder'),
		'vb-svg-blob-1'           => __('Blob 1', 'visual-builder'),
		'vb-svg-blob-2'           => __('Blob 2', 'visual-builder'),
		'vb-svg-blob-3'           => __('Blob 3', 'visual-builder'),
		'vb-svg-blob-4'           => __('Blob 4', 'visual-builder'),
		'vb-svg-diamond'          => __('Diamond', 'visual-builder'),
 
		'vb-path-cut-corner-side'    => __('Cut Corner (Side)', 'visual-builder'),
		'vb-path-cut-corner-bottom'  => __('Cut Corner (Bottom)', 'visual-builder'),
									
		'vb-path-ribbon-side'     => __('Ribbon (Side)', 'visual-builder'),
		'vb-path-ribbon-bottom'   => __('Ribbon (Bottom)', 'visual-builder'),
		'vb-path-arrow-side'      => __('Arrow (Side)', 'visual-builder'),
		'vb-path-arrow-bottom'    => __('Arrow (Bottom)', 'visual-builder'),
		'vb-path-corner'          => __('Corner', 'visual-builder'),
		'vb-path-corner-ribbon'   => __('Corner Ribbon', 'visual-builder'),
		'vb-quarter-circle'       => __('Quarter Circle', 'visual-builder'), 
	];

  	 return !empty($return)?$control['product_badge_layout']:$control; 
} 
}
/*****************************************************************************************************************************************************
******************************************************************************************************************************************************
 
																	Background Postions
 
*/////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////
if( ! function_exists( 'vb_product_badge_image_position_options' ) ) {
add_filter('vb_control_options', 'vb_product_badge_image_position_options');
function vb_product_badge_image_position_options($control,$return='' ) {
	$control['product_badge_image_position'] = [
		''                          => __('Default', 'visual-builder'),
									''                => __('Default', 'visual-builder'),
									'inside'          => __('Inside', 'visual-builder'),
									'top'             => __('Top Edge', 'visual-builder'),
									'side'            => __('Side Edge', 'visual-builder'),
									'corner'          => __('Top Corner', 'visual-builder'),
									'top-outside'     => __('Outside (Top Edge)', 'visual-builder'),
									'side-outside'    => __('Outside (Side Edge)', 'visual-builder'),
									'corner-outside'  => __('Outside (Top Corner)', 'visual-builder'),
	];

  	 return !empty($return)?$control['product_badge_image_position']:$control; 
} 
}