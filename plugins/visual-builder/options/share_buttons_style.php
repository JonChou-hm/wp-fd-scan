<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit; // Exit if accessed directly.
}
 /*************************************************************************************************************************************************************************
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
 																	Social Icons
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
**************************************************************************************************************************************************************************/  
if( ! function_exists( 'vb_share_buttons_style_options' ) ) {
add_filter('vb_control_options', 'vb_share_buttons_style_options');
function vb_share_buttons_style_options($control ) {
	$option=array();

	$option["{{ID}}share_style_heading"]= 
	[
		"name"					=> __('Share Buttons Style','visual-builder'),
		"type"					=> "heading",
 
  	];	

	foreach (vb_repsonsive_array() as $id =>$responsive) {
  
 		$option["{{ID}}share_padding{$id}"]= 
		[
			"name"					=> __('Padding','visual-builder'),
			"type"					=> "multi_options",
			"side_full_width"		 =>true,
			"name_bottom"			 =>true,
			"flex"		 			=>true,
			"number_set"				=>true,	
 			"responsive"			=>	$responsive,
			"options"				=> 'padding' ,
			"or_fold"				=> array('icon-text'=> 'share_view','text'=> 'share_view') ,
  		]; 
		if(vb_element_default('share_view')=='text' || vb_element_default('share_view')=='icon-text'){
			$option["{{ID}}share_padding{$id}"]['or_fold']['']= 'share_view';
		}
 		$option["{{ID}}share_icon_padding{$id}"]=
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
			"group"					=>  __('Content Style','visual-builder'),
			"default"				=> '',
			"or_fold"				=> array('icon'=> 'share_view') ,
			"size_picker"			=> "space_size",
		]; 	 	
		if(vb_element_default('share_view')=='icon'){
			$option["{{ID}}share_icon_padding{$id}"]['or_fold']['']= 'share_view';
		}
 	}	
 
	
 	$option['{{ID}}share_style']=
	[
  		"name"					=>  __('Share Icons Style','visual-builder'),
		"type"					=> 	'radio',
 		"preview"				=> 	true,
		"options"				=> 	array(
										''			=>__('Default','visual-builder'),
										'main'		=>__('Main Color','visual-builder'),
										'custom'	=>__('Custom Color','visual-builder'),
 									),
  	];	
	
 	 
  	$share_button_style['{{ID}}share_hover']=
	[
 		"type"				=> "hover",
		"preview"			=> 	true,
  		"options"			=>  array( 
									'normal'	=> __('Normal','visual-builder'),		
									'hover'		=> __('Hover','visual-builder'),		
  								),	
	];	 
	 
 	foreach (vb_hover_array() as $id =>$hover) { 
  	$share_button_style["{{ID}}share_{$id}color"]=
	[
		"name"					=> __('Text Color','visual-builder'),
   		"type"					=> "color",
   		"preview"				=> true,
   		"and_folds"				=> [
										['or_fold'=>array($hover=> '{{ID}}share_hover')],
										['or_fold'=>array('icon-text'=> 'share_view','text'=> 'share_view')]
									],
 		"color_picker"			=> true,
  	];		
	if(vb_element_default('share_view')=='text' || vb_element_default('share_view')=='icon-text'){
		$share_button_style["{{ID}}share_{$id}color"]['and_folds'][1]['or_fold']['']= 'share_view';
	}	 
	
	
	$share_button_style["{{ID}}share_icon_{$id}color"]=
	[
		"name"					=> __('Icon Color','visual-builder'),
   		"type"					=> "color",
   		"preview"				=> true,
   		"and_folds"				=> [
										['or_fold'=>array($hover=> '{{ID}}share_hover')],
										['or_fold'=>['icon'=> 'share_view']]
									],
		"color_picker"			=> true,
		];
	if( vb_element_default('share_view')=='icon'){
		$share_button_style["{{ID}}share_icon_{$id}color"]['and_folds'][1]['or_fold']['']= 'share_view';
	}	  
  
	
 	$share_button_style["{{ID}}share_{$id}background"]=
	[
		"name"					=> __('Background Color','visual-builder'),
   		"type"					=> "gradient_color",
   		"preview"				=> true,
 		"color_picker"			=> true,
  		"and_fold"				=> array(
										$hover	=> '{{ID}}share_hover',
 									) ,
  	];	

 	$share_button_style["{{ID}}share_{$id}border"]=
	[
		"name"					=> __('Border','visual-builder'),
  		"type"					=> "popover",
		"preview"				=>true,
		"number_set"			=>true,
 		"side_full_width"		=>true,
  		"options"				=>  'border',
  		"or_fold"				=> array($hover => '{{ID}}share_hover') ,								
	]; 	
  

  	
	$share_button_style["{{ID}}share_{$id}shadow"]=
	[
		"name"					=> __('Box Shadow','visual-builder'),
  		"type"					=>"popover",
		"preview"		 		=>true,
		"side_full_width" 	 		=>true,
		"number_set"				=>true,
 		"options"				=>  'shadow',	
  		"or_fold"				=> array($hover => '{{ID}}share_hover') ,								
					
	]; 	
	}
	$share_button_style['{{ID}}share_transition']= 
	[
		"name"					=> __('Transition Duration','visual-builder'),
		"type"					=> "number" ,
		"range"					=> true,
		"min"					=> '0',
		"max"					=> '3000',
		"unit"					=> 'ms',
		"step"					=> '100',
		"preview"					=> true,
  	     "or_fold"				=>	array('hover' => '{{ID}}share_hover') ,
 	]; 	
 
	$option['{{ID}}share_button_style']=
	[
		"name"					=> __('Share Buttons Style','visual-builder'),
  		"type"					=> "toggle",
   		"preview"				=> true,
   		"prefix"				=> '{{ID}}',
   		"icon"					=> 'vb_icn_style',
  		"or_fold"				=> array('custom'=>'{{ID}}share_style'),
  		"options"				=>  $share_button_style,
  		
  	]; 
	if( vb_element_default('share_style')=='custom'){
		$option['{{ID}}share_button_style']['or_fold']['']= '{{ID}}share_style';
	}
	 	
	$option['{{ID}}share_radius']=
	[
		"name"					=> __('Border Radius','visual-builder'),
  		"type"					=> "multi_options",
		"preview"		 		=>true,
		"side_full_width"		=>true,
		"name_bottom"		 	=>true,
		"flex"			 		=>true,
		"number_set"				=>true,
 		"options"				=>  'radius',						
	]; 			
			
	
	$option['{{ID}}share_typography']= [
		"name"					=> __('Typography','visual-builder'),
   		"type"					=> "popover",
  		"preview"				=> true,
  		"side_full_width"			=> true,
   		"options"				=> 'typography',
     	];	
 
 		
	$option['{{ID}}share_icon_space']= [
		"name"					=> __('Icon Space','visual-builder'),
		"type"					=> "size",
		"preview"				=>true,
		"unit"					=> [''=>'px','em'=>'em','%'=>'%' ],
		"range"					=>  true,
		"max"					=>  '50',
		"range_em"				=>  true,
		"max_em"				=>  '3',
		"step_em"				=>  '0.1',
		"range_%"				=>  true,
		"max_%"					=>  '200',
		"step_%"				=>  '1',
		"preview"				=>true,
		"or_fold"				=> array('icon-text'=> 'share_view') ,
   		 
	]; 	
 
	if( vb_element_default('share_view')=='icon-text'){
		$option['{{ID}}share_icon_space']['or_fold']['']= 'share_view';
	}		
	$option['{{ID}}share_icon_size']=
	[
		"name"					=>  __('Icon Size','visual-builder'),
		"type"					=> "number",
		"unit"					=> 'em',
		"range"					=> true,
		"max"					=> '10',
		"step"					=> '0.1',
  		"preview"				=> true,
		"or_fold"				=> array('icon'=> 'share_view','icon-text'=> 'share_view') ,
 		"size_picker"			=> "font_size",
	];	
	if( vb_element_default('share_view')=='icon-text'|| vb_element_default('share_view')=='icon'){
		$option['{{ID}}share_icon_size']['or_fold']['']= 'share_view';
	}
 
	
	$control['share_buttons_style']=$option;
  	 return $control; 
}
}
 