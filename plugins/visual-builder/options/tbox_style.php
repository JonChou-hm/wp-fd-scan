<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit; // Exit if accessed directly.
}
/*************************************************************************************************************************************************************************
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
 																	Title Start Style
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
**************************************************************************************************************************************************************************/  
if( ! function_exists( 'vb_tbox_wrap_style_options' ) ) {
add_filter('vb_control_options', 'vb_tbox_wrap_style_options');
function vb_tbox_wrap_style_options($control,$return='') {
	
	$option['tbox_wrap_style_heading']= 
	[
		"name"					=>  __('Title Box Wrapper Style','visual-builder'),
		"type"					=> "heading",
  		
  	];	
	$option["tbox_wrap_layout"]=
	[
		"name"					=> __('Layout','visual-builder'),
		"type"					=> "select",
		"not_preview"					=> true,
  		"options"				=>  [
									''			=> __('Default', 'visual-builder'),
									'layout_1'	=> __('Above Content', 'visual-builder'),
									'layout_2'	=> __('Side Tabs', 'visual-builder'),
									'layout_3'	=> __('Side Tabs + View All', 'visual-builder'),
									'layout_4'	=> __('All in Side', 'visual-builder'),
								],
 		
   	];		
	foreach (vb_repsonsive_array() as $id =>$responsive) {
 
	$option["tbox_wrap_space{$id}"]=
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
	}
 	$option["tbox_wrap_align"]=
	[ 
		"name"					=> __('Alignment','visual-builder'),
   		"type"					=> "choose",
  		"preview"				=> true,
   		"options"				=>  array(
				''					=> 'none',		
				'start'				=> 'horizontal-start',		
				'center'			=> 'horizontal-center',
 				'space-between'		=> 'horizontal-space-between',
		),
  	];	
	foreach (vb_repsonsive_array() as $id =>$responsive) {
	$option["tbox_wrap_between{$id}"]=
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
	}
	
	$border_middle['tbox_wrap_border_middle']= 
	[
		"name"					=> __('Border Middle','visual-builder'),
  		"type"					=> "popover",
		"preview"				=>true,
		"side_full_width" 	 	=>true,
		"number_set"			=>true, 
		"options"				=> 'border_mini',
		"group"					=> __('Style','visual-builder'),
	]; 		
	$option['tbox_wrap_style']=
	[
		"name"					=>  __('Box Style','visual-builder'),
   		"type"					=> "toggle",
		"preview"				=> 	true,
		"prefix"				=> 	'tbox_wrap_',
		"icon"					=> 	'vb_icn_style',
  		"options"				=> "box_normal_mini_style", 
  		"add_options"			=> [6=>$border_middle], 
  	];	    
/*************************************************************************************************************************************************************************
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
 																	Title Side Start Style
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
**************************************************************************************************************************************************************************/ 
	$option["tbox_side_stye_start"]=[
		"type"					=> "start",
  		"or_fold"				 => ['layout_2'=>'tbox_wrap_layout','layout_3'=>'tbox_wrap_layout','layout_4'=>'tbox_wrap_layout'],		
   	];	
 	
  	$option["tbox_side_heading"]=
	[
		"name"					=> __('Side Style','visual-builder'),
	
		"type"					=> "heading-mini",
		"preview"				=> true,
		'name_bold'				=> true,
		'separator'				=> 'before',
		
		
   	];	
	$option["tbox_side_width"]=
	[
		"name"					=> __('Side Width','visual-builder'),
		"type"					=> "size",
 		"unit"					=> [''=>'px','%'=>'%' ],
 		"range"					=>  true,
 		"max"					=>  '500',
 		"range_%"				=>  true,
 		"max_%"					=>  '100',
 		"step_%"				=>  1,

		"preview"				=>true,
 		"size_picker"			=> "space_size",
		
   	];	
  	$option["tbox_side_height"]=
	[
		"name"					=> __('Side Height','visual-builder'),
		"type"				=>'radio',
		"preview"				=>true,
  		"options"				=> [
																	
										""				=>__('Default','visual-builder'),
										"auto"				=>__('Fit Content','visual-builder'),
										"full"			=> __('Full Height','visual-builder'),
									], 
		
   	];	
    
	$option['tbox_wrap_side_style']=
	[
		"name"					=>  __('Side Box Style','visual-builder'),
   		"type"					=> "toggle",
		"preview"				=> 	true,
		"prefix"				=> 	'tbox_side_',
		"icon"					=> 	'vb_icn_style',
  		"options"				=> "box_normal_mini_style", 

  	];	     	
	$option["tbox_side_stye_end"]=[
		"name"					=> __('Side Style','visual-builder'),
		"type"					=> "end",
   	];	
 
	$control['tbox_wrap_style']=$option;
  	 return $control; 
 }
}
 
/*************************************************************************************************************************************************************************
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
 																	Title Style
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
**************************************************************************************************************************************************************************/  
if( ! function_exists( 'vb_tbox_style_options' ) ) {
add_filter('vb_control_options', 'vb_tbox_style_options');
function vb_tbox_style_options($control) {
	
	$option['tbox_wrap_style']=
	[
		"name"					=>  __('Title Box Wrapper Style','visual-builder'),
  		"type"					=> "according",
		"preview"				=> 	true,
 		"options"				=>  'tbox_wrap_style',
 	 	"remove_options"		=>  array('tbox_wrap_style_heading')
  	];	 
 
 	$or_fold_icon_image=array('or_fold'=>['icon'=>'tbox_icon_type','image'=>'tbox_icon_type']);
 	$or_fold_icon=array('or_fold'=>['icon'=>'tbox_icon_type']);
	$option['tbox_style']=
	[
 		"name"					=> __('Title Box Style','visual-builder'),		
  		"type"					=> "according",
		"preview"				=> 	true,
 		"prefix"				=> 	'tbox_',
		'or_fold'				=>'tbox_text',
 		"group"					=> __('Title Box Style','visual-builder'),		
   		"options"				=>   'button_normal_style',
		
	 	"remove_options"		=>  array(
		
										'tbox_align',
										'tbox_style_heading',
										'tbox_space',
										'tbox_between',
										'tbox_icon_position',
										'tbox_typography_second',
										
										
 									),
	 	"change_options"		=>  array(

										'tbox_icon_color' =>$or_fold_icon ,
										'tbox_icon_size' => $or_fold_icon_image,
  										'tbox_icon_space' => $or_fold_icon_image,
   									)
						 
						 
	];
	/*
	$option['tbox_style']['change_options']['tbox_style']['add_options'][5]['tbox_background_shape']= 
 	[
			'name'					=> __('Background Shape', 'visual-builder'),
			"type"					=> "popover",
 			'options'     			=> 'background_shape',
 			"preview"				=> true,
 			"side_full_width"		=> true,
 			
	];	*/
 	$fold_tab_icon_image=array('or_fold'=>['icon'=>'tab_icon_type','image'=>'tab_icon_type']);
 	
	$option['tab_style']=
	[
 		"name"					=> __('Tabs Style','visual-builder'),		
  		"type"					=> "according",
		"preview"				=> 	true,
 		"prefix"				=> 	'tab_',
 		"group"					=> __('Title Box Style','visual-builder'),		
   		"options"				=>  'button_style',
		'or_fold'				=>'tab',
		"remove_options"		=>  array(

										'tab_align',
										'tab_style_heading',
										'tab_space',
 										'tab_icon_position',
										'tab_hover'=>array('options'),
										'tab_typography_second',

 									),
		 "change_options"		=>  array(
 										'tab_icon_color'			=>	array('and_fold'=> ['icon'=>'tab_icon_type','normal'=>'tab_hover']),
 										'tab_icon_hover_color'		=>	array('and_fold'=> ['icon'=>'tab_icon_type','hover'=>'tab_hover']),
 										'tab_icon_size'				=>	$fold_tab_icon_image,
 										'tab_icon_space'			=>	$fold_tab_icon_image,
  									)							
  	];	 
	/*
	$option['tab_style']['change_options']['tab_style']['add_options'][7]['tab_background_shape']= 
 	[
			'name'					=> __('Background Shape', 'visual-builder'),
			"type"					=> "popover",
 			'options'     			=> 'background_shape',
 			"preview"				=> true,
 			"side_full_width"		=> true,
 			
	];		*/
	$option['tab_style'][ "change_options"]['tab_text_hover']["change_options"]['hover']=__('Hover & Active','visual-builder');
	$option['tab_style'][ "change_options"]['tab_style'][ "change_options"]['tab_hover']["change_options"]['hover']=__('Hover & Active','visual-builder');
 	$or_fold_view_icon_image=array('or_fold'=>['icon'=>'view_all_icon_type','image'=>'tab_icon_type']);
	$option['view_all_style']=
	[
 		"name"					=> __('View All Style','visual-builder'),		
  		"type"					=> "according",
		"preview"				=> 	true,
 		"prefix"				=> 	'view_all_',
 		"group"					=> __('Title Box Style','visual-builder'),		
  		"options"				=>  'button_style',
		'or_fold'				=>'view_all',
	 	"remove_options"		=>  array(	
										'view_all_align',
										'view_all_style_heading',
										'view_all_space',
										'view_all_between',
										'view_all_icon_position',
										'view_all_typography_second',

							 
 									),
		 "change_options"		=>  array(
						
  										'view_all_icon_color'			=>	array('and_fold'=> array('icon'=>'view_all_icon_type','normal'=>'view_all_hover')),
 										'view_all_icon_hover_color'		=>	array('and_fold'=> array('icon'=>'view_all_icon_type','hover'=>'view_all_hover')),
 										'view_all_icon_size'			=>	$or_fold_view_icon_image, 
										'view_all_icon_space'			=>	$or_fold_view_icon_image, 
 									)				
 									
  	];	
 
	  	
	$control['tbox_style']=$option;
  	 return $control; 
 
}
}
 
 