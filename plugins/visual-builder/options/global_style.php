<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit; // Exit if accessed directly.
}
/*************************************************************************************************************************************************************************
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
 																	Global Style
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
**************************************************************************************************************************************************************************/  
if( ! function_exists( 'vb_global_style_options' ) ) {
add_filter('vb_control_options', 'vb_global_style_options');
function vb_global_style_options($control ) {
	
	
	
	$option['{{ID}}style_heading']=
	[
		"name"					=> '{{NAME}}',
   		"type"					=> "heading",
   	 
  	];
  
	$option['{{ID}}hover']=
	[
 		"type"					=> "hover",
		"preview"				=> true,
  		"options"				=> array( 
										'normal'					=> __('Normal','visual-builder'),		
										'hover'					=> __('Hover','visual-builder'),		
  									),	
	];	
 	foreach (vb_hover_array() as $id =>$hover) {
		$option['{{ID}}primary_'.$id.'background']= 
		[
			"name"					=> __('Primary Background Color','visual-builder'),
			"type"					=> "gradient_color" ,
			"preview"		 		=>true,
			"color_picker"			=>true,
 			"or_fold"				=> array($hover => '{{ID}}hover') ,
		];			
			
		$option['{{ID}}primary_'.$id.'color']=
		[
			"name"					=> __('Primary Text Color','visual-builder'),
			"type"					=> "color",
			"preview"				=> true,
			"color_picker"			=>true,
 			"or_fold"				=> array($hover => '{{ID}}hover') , 
		]; 	
		 
		
			
		$option['{{ID}}link_'.$id.'color']= 
		[
			"name"					=> __('Link Color','visual-builder'),
			"type"					=> "color",
			"preview"				=> true,
			"color_picker"			=>true,
 			"or_fold"				=> array($hover => '{{ID}}hover') ,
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
 		"or_fold"				=> array('hover' => '{{ID}}hover') ,
		"preview"					=> true,
  	]; 		
			
	$option['{{ID}}title_color']= 
	[
		"name"					=> __('Title Color','visual-builder'),
		"type"					=> "color",
		"preview"				=> true,
		"color_picker"			=>true,
 	]; 
	
	
	$option['{{ID}}color']= 
	[
		"name"					=> __('Text Color','visual-builder'),
		"type"					=> "color",
		"preview"				=> true,
		"color_picker"			=>true,
  	];  
	$option['{{ID}}excerpt_color']= 
	[
		"name"					=> __('Excerpt Color','visual-builder'),
		"type"					=> "color",
		"preview"				=> true,
		"color_picker"			=>true,
  	];  
	
	 
	$option['{{ID}}highlight_color']= 
	[
		"name"					=> __('Highlight Text Color','visual-builder'),
		"type"					=> "color",
		"preview"				=> true,
		"color_picker"			=>true,
  	];  	
	$option['{{ID}}grey_color']= 
	[
		"name"					=> __('Grey Text Color','visual-builder'),
		"type"					=> "color",
		"preview"				=> true,
		"color_picker"			=>true,
  	]; 
		
	$option['{{ID}}grey_background']= 
	[
		"name"					=> __('Grey Background Color','visual-builder'),
		"type"					=> "color",
		"preview"				=> true,
		"color_picker"			=>true,
  	]; 
		
		
	$option['{{ID}}border_color']= 
	[
		"name"					=> __('Border Color','visual-builder'),
		"type"					=> "color",
		"preview"				=> true,
		"color_picker"			=>true,
  	]; 
				

 
    
  	$option['{{ID}}radius']=
	[
		"name"					=> __('Border Radius','visual-builder'),
  		"type"					=> "multi_options",
		"preview"		 		=> true,
		"side_full_width"		=> true,
		"name_bottom"			=> true,
		"flex"		 			=> true,
		"number_set"			=>true,
		"options"				=>  'radius',
	]; 
		
  	$option['{{ID}}button_radius']=
	[
		"name"					=> __('Button Border Radius','visual-builder'),
  		"type"					=> "multi_options",
		"preview"		 		=> true,
		"side_full_width"		=> true,
		"name_bottom"			=> true,
		"flex"		 			=> true,
		"number_set"			=>true,
		"options"				=>   'radius',
	];
/*************************************************************************************************************************************************************************
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
 																	Box Style
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
**************************************************************************************************************************************************************************/  
	$option['{{ID}}box_style']= 
	[
		"name"					=> __('Box Style','visual-builder'),
		"type"					=> "heading-mini" ,
		"name_bold"					=> true ,
 		"separator"				=>  'before',
  		 
	];	
	$option['{{ID}}box_hover']=
	[
 		"type"					=> "hover",
		"preview"				=> true,
  		"options"				=> array( 
										'normal'					=> __('Normal','visual-builder'),		
										'hover'					=> __('Hover','visual-builder'),		
  									),	
	];	
 	foreach (vb_hover_array() as $id =>$hover) {
		$option["{{ID}}box_{$id}background"]= 
		[
			"name"					=> __('Box Background Color','visual-builder'),
			"type"					=> "gradient_color" ,
			"preview"		 		=>true,
			"or_fold"				=> array($hover => '{{ID}}box_hover') ,
			"color_picker"			=>true,
			 
		];	
		
		$option["{{ID}}box_{$id}border"]= 
		[
			"name"					=> __('Box Border','visual-builder'),
			"type"					=> "popover",
			"preview"				=>  true,
			"number_set"			=> true,
 			"side_full_width"		=>  true,
			"options"				=> 'border',
 			"or_fold"				=> array($hover => '{{ID}}box_hover') ,
		];	
		
		$option["{{ID}}box_{$id}shadow"]= 
		[
			"name"					=> __('Box Shadow','visual-builder'),
			"type"					=> "popover",
			"preview"				=> true,
			"number_set"			=> true,
 			"side_full_width"		=> true,
			"options"				=> 'shadow',
			"or_fold"				=> array($hover => '{{ID}}box_hover') ,
		];	
	
	} 
	 	  
	
	
	$control['global_style']=$option;
 
	 return $control; 
}
}
/*************************************************************************************************************************************************************************
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
 																	Global Color
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
**************************************************************************************************************************************************************************/  
if( ! function_exists( 'vb_global_color_options' ) ) {
add_filter('vb_control_options', 'vb_global_color_options');
function vb_global_color_options($control) {

	$control['global_color'] = 
	[
		''									=>__('Default','visual-builder'),
 		'transparent'						=>__('Transparent','visual-builder'),
		'var(--vb-global-bg-cr)'			=>__('Global Background Color','visual-builder'),
		'var(--vb-global-primary-bg)'		=>__('Global Primary Background Color','visual-builder'),
		'var(--vb-global-primary-cr)'		=>__('Global Primary Text Color','visual-builder'),
		'var(--vb-global-primary-hv-bg)'	=>__('Global Primary Hover Background Color','visual-builder'),
		'var(--vb-global-primary-hv-cr)'	=>__('Global Primary Hover Text Color','visual-builder'),
		'var(--vb-global-lk-cr)'			=>__('Global Link Color','visual-builder'),
		'var(--vb-global-lk-hv-cr)'			=>__('Global Link Hover Color','visual-builder'),
		'var(--vb-global-tl-cr)'			=>__('Global Title Color','visual-builder'),
		'var(--vb-global-ex-cr)'			=>__('Global Excerpt Color','visual-builder'),
		'var(--vb-global-cr)'				=>__('Global Text Color','visual-builder'),
		'var(--vb-global-hl-cr)'			=>__('Global Highlight Color','visual-builder'),
		'var(--vb-global-gry-cr)'			=>__('Global Grey Color','visual-builder'),
		'var(--vb-global-gry-bg)'			=>__('Global Grey Background Color','visual-builder'),
		'var(--vb-global-gry-bg-2)'			=>__('Global Grey Background Color 2','visual-builder'),
		'var(--vb-global-gry-bg-3)'			=>__('Global Grey Background Color 3','visual-builder'),
		'var(--vb-global-br-cr)'			=>__('Global Border Color','visual-builder'),
		'var(--vb-global-br-cr-2)'			=>__('Global Border Color 2','visual-builder'),
		'var(--vb-global-br-cr-3)'			=>__('Global Border Color 3','visual-builder'),
		'var(--vb-global-br-cr-4)'			=>__('Global Border Color 4','visual-builder'),
		'var(--vb-global-br-cr-5)'			=>__('Global Border Color 5','visual-builder'),
 		'var(--vb-global-box-bg)'			=>	__('Global Box Background Color','visual-builder'),
   	]; 
  
	 return $control; 
 
	
}
}
 