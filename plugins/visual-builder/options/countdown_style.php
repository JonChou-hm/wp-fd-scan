<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit; // Exit if accessed directly.
}
/*************************************************************************************************************************************************************************
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
 																	Price Style
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
**************************************************************************************************************************************************************************/  
if( ! function_exists( 'vb_countdown_style_options' ) ) {
add_filter('vb_control_options', 'vb_countdown_style_options');
function vb_countdown_style_options($control) {
 
		
	$option["{{ID}}countdown_style_heading"]= 
	[
		"name"					=> "{{NAME}}",
		"type"					=> "heading",
   	];	
  
 	$option["{{ID}}countdown_position"]=
	[
		"name"					=> __('Countdown Position','visual-builder'),
		"type"					=> "radio",
		"or_fold"				=>  ['top'			=>'layout',
									 'glider_top'	=>'layout',
									 'glider_top_start'=>'layout',
									 'glider_top_end'=>'layout'],
		"options"				=> array(
										''			=>__('Default','visual-builder'),
										'details'	=>__('Details','visual-builder'),
										'image'		=>__('Image','visual-builder'),
 									), 
	];
 	
	
 	$option["{{ID}}countdown_layout"]=
	[
		"name"					=> __('Layout','visual-builder'),
		"type"					=> "select",
		"options"				=> [
									 '' => __('Default', 'visual-builder'),
 									'layout_1'  => __('Boxed (Numbers)', 'visual-builder'),
									'layout_2'  => __('Boxed (Numbers + Text)', 'visual-builder'),
									'layout_3'  => __('Boxed (Numbers + Text) + H Divider', 'visual-builder'),
									'layout_4'  => __('Boxed (Numbers) + No Text', 'visual-builder'),
									'layout_5'  => __('Boxed (Numbers) + No Text + Colon', 'visual-builder'),
								
									'layout_6'  => __('Fully Boxed', 'visual-builder'),
									'layout_7'  => __('Fully Boxed + V Divider', 'visual-builder'),
									'layout_8'  => __('Fully Boxed + H Divider', 'visual-builder'),
									'layout_9'  => __('Fully Boxed + No Text', 'visual-builder'),
									'layout_10' => __('Fully Boxed + No Text + Colon', 'visual-builder'),
									'layout_11' => __('Fully Boxed + No Text + Colon + Icon', 'visual-builder'),
								
									'layout_12' => __('Unboxed', 'visual-builder'),
									'layout_13' => __('Unboxed + V Divider', 'visual-builder'),
									'layout_14' => __('Unboxed + H Divider', 'visual-builder'),
									'layout_15' => __('Unboxed + No Text', 'visual-builder'),
									'layout_16' => __('Unboxed + No Text + Colon', 'visual-builder'),
									'layout_17' => __('Unboxed + No Text + Colon + Icon', 'visual-builder'),
  									]
 
   	];	
	
	
	foreach (vb_repsonsive_array() as $id =>$responsive) {
		$option["{{ID}}countdown_space{$id}"]=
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
			"size_picker"	=> "space_size",			
 		];
	}
		
	$option["{{ID}}countdown_align"]=
	[ 
		"name"					=> __('Alignment','visual-builder'),
		"type"					=> "choose",
		"preview"				=> true,
		"options"				=>  'align_between',
	];	
	
	foreach (vb_repsonsive_array() as $id =>$responsive) {	
		$option["{{ID}}countdown_between{$id}"]=
		[
			"name"					=> __('Space Between','visual-builder'),
			"type"					=> "number",
			"preview"				=> true,
			"unit"					=> 'px',
			"responsive"			=> $responsive,
			"range"					=> true,
			"max"					=> '100',
			"size_picker"	=> "space_size",
		];	
	}
	
 
	/*************************************************************************************************************************************************************************
  																	Main Color
	 **************************************************************************************************************************************************************************/ 
 
	$option["{{ID}}countdown_box_style"]= 
	[
		"name"					=> __('Box Style','visual-builder'),
  		"type"					=> "toggle",
  		"icon"					=>'vb_icn_style',
  		"preview"				=>true,
  		"prefix"				=>'{{ID}}countdown_',
  		"or_unfold"				=> [ 'layout_12'=>'{{ID}}countdown_layout',
									 'layout_13'=>'{{ID}}countdown_layout',
									 'layout_14'=>'{{ID}}countdown_layout',
									 'layout_15'=>'{{ID}}countdown_layout',
									 'layout_16'=>'{{ID}}countdown_layout',
									 'layout_17'=>'{{ID}}countdown_layout',
 									 ],
  		"options"				=>'box_normal_mini_style',
 		
   	];	 

	 		
	$countdown_text_style["{{ID}}countdown_number_color"]= 
	[
		"name"					=> __('Number Color','visual-builder'),
		"type"					=> "color",
		"preview"				=> true,
		"color_picker"	=> true,		
 	]; 	
	$countdown_text_style["{{ID}}countdown_number_typography"]=
	 [
		"name"					=> __('Number Typography','visual-builder'),
   		"type"					=> "popover",
  		"preview"				=> true,
  		"side_full_width"		=> true,
 		"options"				=> 'typography',
   		"remove_options"		=> array('line_height'),
 
  	];	

	$countdown_text_style["{{ID}}countdown_number_typography_second"]=
	 [
		"name"					=> __('Number Typography','visual-builder').' '.__('in Second Layout','visual-builder'),
   		"type"					=> "popover",
  		"preview"				=> true,
  		"side_full_width"		=> true,

		"options"				=>  'typography',
		"or_unfold"				=> 	[
										'start'				=>"layout",
										'top'				=>"layout",
										'end'				=>"layout",
										'center'			=>"layout",
  									],		
   		"remove_options"		=> array('line_height'),
 
  	];	
	$countdown_text_style["{{ID}}countdown_text_start"]=
	 [
		"type"					=> "start",
  		"or_unfold"				=> [ 'layout_4'=>'{{ID}}countdown_layout',
									 'layout_5'=>'{{ID}}countdown_layout',
									 'layout_9'=>'{{ID}}countdown_layout',
									 'layout_10'=>'{{ID}}countdown_layout',
									 'layout_11'=>'{{ID}}countdown_layout',
									 'layout_15'=>'{{ID}}countdown_layout',
									 'layout_16'=>'{{ID}}countdown_layout',
									 'layout_17'=>'{{ID}}countdown_layout',
 									 ],			
			'separator'				=> 'before',		
								 
 
  	];	
	
	
 
	$countdown_text_style["{{ID}}countdown_text_space"]=
	[
		"name"					=> __('Text Space','visual-builder'),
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
 		"preview"				=> true,
		"size_picker"			=> "space_size",
 	
		
	];	
 
	$countdown_text_style["{{ID}}countdown_text_color"]= 
	[
		"name"					=> __('Text Color','visual-builder'),
		"type"					=> "color",
		"preview"				=> true,
		"color_picker"			=> true,
 	
 	]; 
	 
	
	 
	$countdown_text_style["{{ID}}countdown_text_typography"]=
	 [
		"name"					=> __('Text Typography','visual-builder'),
   		"type"					=> "popover",
  		"preview"				=> true,
  		"side_full_width"		=> true,
		"options"				=> 'typography',
   		"remove_options"		=> array('line_height' ),
 
 
  	];	 
	 
	$countdown_text_style["{{ID}}countdown_text_typography_second"]=
	[
		"name"					=> __('Text Typography','visual-builder').' '.__('in Second Layout','visual-builder'),
   		"type"					=> "popover",
  		"preview"				=> true,
  		"side_full_width"		=> true,
		"or_unfold"				=> 	[
										'start'				=>"layout",
										'top'				=>"layout",
										'end'				=>"layout",
										'center'			=>"layout",
  									],
		"options"				=>  'typography',
   		"remove_options"		=> array('line_height' ),
		
 
  	];	 
	$countdown_text_style["{{ID}}countdown_text_end"]=
	 [
		"type"					=> "end",
   	];	
	
	
 	$countdown_text_style["{{ID}}countdown_divider_color"]= 
	[
		"name"					=> __('Divider Color','visual-builder'),
		"type"					=> "color",
		"preview"				=> true,
		'separator'				=> 'before',		
		"color_picker"			=> true,
  		"or_fold"				=> [ 'layout_3'=>'{{ID}}countdown_layout',
									 'layout_7'=>'{{ID}}countdown_layout', 
									 'layout_8'=>'{{ID}}countdown_layout', 
									 'layout_13'=>'{{ID}}countdown_layout', 
									 'layout_14'=>'{{ID}}countdown_layout', 
 									 ],		
 	
 	]; 
	
	$countdown_text_style["{{ID}}countdown_icon_start"]= 
	[
		"type"					=> "start",
		'separator'				=> 'before',		
  		"or_fold"				=> [ 'layout_11'=>'{{ID}}countdown_layout',
									 'layout_17'=>'{{ID}}countdown_layout', 
 									 ],		
 	]; 
	  
	$countdown_text_style["{{ID}}countdown_icon_color"]= 
	[
		"name"					=> __('Icon Color','visual-builder'),
		"type"					=> "color",
		"preview"				=> true,
		"color_picker"			=> true,
 	
 	]; 
	$countdown_text_style['{{ID}}countdown_icon_size']=
	[
		"name"					=>  __('Icon Size','visual-builder'),
		"type"					=> "number",
		"unit"					=>  'em',
		"step"					=>  '0.1',
		"range"					=> true,
		"max"					=> '10',
		"preview"				=> true,
		"size_picker"			=> "font_size",
	];	
	$countdown_text_style['{{ID}}countdown_icon_size_second']=
	[
		"name"					=>  __('Icon Size','visual-builder').' '.__('in Second Layout','visual-builder'),
		"type"					=> "number",
		"unit"					=> 'em',
		"step"					=> '0.1',
		"range"					=> true,
		"max"					=> '10',
		"preview"				=> true,
		"size_picker"			=> "font_size",
	];	
		
 
	$countdown_text_style["{{ID}}countdown_icon_end"]= 
	[
		"type"					=> "end",
  	];  
  
	
	
	
 	$option["{{ID}}countdown_text_style"]= 
	[
		"name"					=> __('Text Style','visual-builder'),
  		"type"					=> "toggle",
  		"icon"					=>'vb_icn_style',
  		"preview"				=>true,
  		"prefix"				=>'{{ID}}',
  		"options"				=>$countdown_text_style,
 		
   	];
  
	
	$control['countdown_style']=$option;
  	 return $control; 

}
}
 