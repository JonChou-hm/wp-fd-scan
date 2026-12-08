<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit; // Exit if accessed directly.
}
/*************************************************************************************************************************************************************************
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
																		Form Style
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
**************************************************************************************************************************************************************************/	
if( ! function_exists( 'vb_form_style_options' ) ) {
add_filter('vb_control_options', 'vb_form_style_options');
function vb_form_style_options($control ) {
	
	
 	$option['form_style_heading']= 
	[
		"name"					=> __('Form Style','visual-builder'),
		"type"					=> "heading",
	];	
 

	foreach (vb_repsonsive_array() as $id =>$responsive) {
		$option["form_space{$id}"]= 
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
	
			"size_picker"			=> "space_size",		
			"preview"				=>true,
 		];			
		$option["form_between{$id}"]=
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
	
	$text['form_hover']=
	[
 		"type"					=> "hover",
		"preview"				=> true,
		"group"					=> __('Form Style','visual-builder') ,
		
  		"options"				=> array( 
										'normal'					=> __('Normal','visual-builder'),		
										'hover'					=> __('Hover','visual-builder'),		
  									),	
	];	
	foreach (vb_hover_array() as $id =>$hover) {
		$text["form_link_{$id}color"]= 
		[
			"name"					=> __('Link Color','visual-builder'),
			"type"					=> "color",
			"preview"				=> true,
			"group"					=> __('Form Style','visual-builder') ,

			"color_picker"			=>true,
			"or_fold"				=> array($hover => 'form_hover') ,
		]; 
	 
	
	}	
	$text['form_color']= 
	[
		"name"					=> __('Text Color','visual-builder'),
		"type"					=> "color",
		"color_picker"			=>true,
		"group"					=> __('Form Style','visual-builder') ,
		
		"preview"				=> true,
  	];  
	$text['form_label_color']=
	[
		"name"					=> __('Label Color','visual-builder'),
		"type"					=> "color",
		"preview"				=> true,
		"group"					=> __('Form Style','visual-builder') ,
		"color_picker"			=>true,
 	];  
	
	$text['form_highlight_color']=
	[
		"name"					=> __('Highlight Color','visual-builder'),
		"type"					=> "color",
		"preview"				=> true,
		"group"					=> __('Form Style','visual-builder') ,
		"color_picker"			=>true,
			
 	];
	$text['form_typography']=
	[
		"name"					=> __('Typography','visual-builder'),
   		"type"					=> "popover",
  		"preview"				=> true,
  		"side_full_width"			=> true,
		"group"					=> __('Form Style','visual-builder') ,
 		"options"				=> 'typography',
 
  	];	 
	$text['form_label_typography']=
	[
		"name"					=> __('Label Typography','visual-builder'),
   		"type"					=> "popover",
  		"preview"				=> true,
  		"side_full_width"			=> true,
		"group"					=> __('Form Style','visual-builder') ,
  		"options"				=>  'typography',
  	];	 
 	$option['form_text_style']= 
	[
		"name"					=> __('Form Text Style','visual-builder'),
  		"type"					=> "toggle",
  		"preview"				=> 	true,
 		"icon"					=> 'vb_icn_style',	
		"options"				=>$text,	
	];	
	
 /*************************************************************************************************************************************************************************
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
																		Form Field Style
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
**************************************************************************************************************************************************************************/	
 
 
 
	foreach (vb_repsonsive_array() as $id =>$responsive) {
	$field["form_field_height{$id}"]=
		[
			"name"					=> __('Input Height','visual-builder'),
			"type"					=> "size",
			"unit"					=> [''=>'px','em'=>'em','%'=>'%' ],
			"range"					=>  true,
			"max"					=>  '200',
			"range_em"				=>  true,
			"max_em"				=> '10',
			"step_em"				=> '0.1',
			"range_%"				=>  true,
			"max_%"					=>  '200',
			"step_%"				=>  '1',
			"responsive"			=> $responsive,
			"preview"				=> true,
 			
	]; 	 
	$field["form_field_textarea_height{$id}"]=
		[
			"name"					=> __('Textarea Height','visual-builder'),
			"type"					=> "size",
			"unit"					=> [''=>'px','em'=>'em','%'=>'%' ],
			"range"					=>  true,
			"max"					=>  '500',
			"range_em"				=>  true,
			"max_em"				=> '10',
			"step_em"				=> '0.1',
			"range_%"				=>  true,
			"max_%"					=>  '200',
			"step_%"				=>  '1',
			"responsive"			=> $responsive,
			"preview"				=> true,
  	]; 	 
		
		 
	
	$field["form_field_padding{$id}"]=
		[
			"name"					=> __('Padding','visual-builder'),
			"type"					=> "multi_options" ,
			"preview"				=>true,
			"side_full_width"		=>true,
			"name_bottom"		 	=>true,
			"flex"		 			=>true,
			"number_set"			=>true,
			"responsive"			=> $responsive,
			"options"				=>  'padding',
 			
		]; 	 
	}	
 
	
	$field['form_field_color']=
	[
			"name"					=> __('Text Color','visual-builder'),
			"type"					=> "color",
			"preview"				=> true,
			"color_picker"			=>true, 
	];  	
	
	$field['form_field_background']=
	[
			"name"					=> __('Background Color','visual-builder'),
			"type"					=> "color",
			"preview"				=> true,

			"color_picker"			=>true,
	];  
	
 	$field['form_field_border']= 
	[
		"name"					=> __('Border','visual-builder'),
  		"type"					=> "popover",
		"preview"				=>true,
		"side_full_width" 	 	=>true,
		"number_set"			=>true,
 		"options"				=>  'border',
 								
	]; 	
 
	
	$field['form_field_shadow']=
	[
		"name"					=> __('Box Shadow','visual-builder'),
  		"type"					=> "popover",
		"preview"		 		=>true,
		"side_full_width" 	 	=>true,
		"number_set"			=>true,
 		"options"				=>  'shadow',
	]; 	
 
  	$field['form_field_radius']= 
	[
		"name"					=> __('Input Border Radius','visual-builder'),
  		"type"					=> "multi_options",
		"preview"				 =>true,
		"side_full_width"		 =>true,
		"name_bottom"		 	=>true,
		"flex"		 			=>true,
		"number_set"				=>true,
  		"options"				=>  'radius',

	]; 	
 
   	$field['form_field_textarea_radius']= 
	[
		"name"					=> __('Textarea Border Radius','visual-builder'),
  		"type"					=> "multi_options",
		"preview"				 =>true,
		"side_full_width"		 =>true,
		"name_bottom"		 	=>true,
		"flex"		 			=>true,
		"number_set"				=>true,
  		"options"				=> 'radius',

	]; 	
 
	$field['form_field_typography']=
	[
		"name"					=> __('Text Typography','visual-builder'),
   		"type"					=> "popover",
  		"preview"				=> true,
  		"side_full_width"			=> true,
   		"options"				=> 'typography',
  	];	  
 
 	$option['form_field_style']= 
	[
		"name"					=> __('Form Field Style','visual-builder'),
  		"type"					=> "toggle",
  		"preview"				=> 	true,
 		"icon"					=> 'vb_icn_style',	
		"options"				=>$field,	
	];	
	
	
	
 /*************************************************************************************************************************************************************************
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
																		Form Field Style
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
**************************************************************************************************************************************************************************/	
 
 
  
	foreach (vb_repsonsive_array() as $id =>$responsive) {
	$button["form_button_height{$id}"]=
		[
			"name"					=> __('Height','visual-builder'),
			"type"					=> "size",
			"unit"					=> [''=>'px','em'=>'em','%'=>'%' ],
			"range"					=>  true,
			"max"					=>  '200',
			"range_em"				=>  true,
			"max_em"				=> '10',
			"step_em"				=> '0.1',
			"range_%"				=>  true,
			"max_%"					=>  '200',
			"step_%"				=>  '1',
			"responsive"			=> $responsive,
			"preview"				=> true,
 			
	]; 	  
	
	$button["form_button_padding{$id}"]=
		[
			"name"					=> __('Padding','visual-builder'),
			"type"					=> "multi_options" ,
			"preview"				=>true,
			"side_full_width"		=>true,
			"name_bottom"		 	=>true,
			"flex"		 			=>true,
			"number_set"			=>true,
			"responsive"			=> $responsive,
			"options"				=> 'padding',
 			
		]; 	 
	}	
 
 	$button['form_button_style']=
	[
		"name"					=>  __('Text Style','visual-builder'),
		"type"					=> "total_control",
		"preview"				=> 	true,
		"prefix"				=> 	'form_button_',
		"options"				=>  'prefix_style',
		"remove_options"		=> array(
									'form_button_icon_color',
									'form_button_icon_hover_color',
									'form_button_text_shadow',
 									'form_button_hover_text_shadow',
									'form_button_text_stroke',
 									'form_button_hover_text_stroke',
 									), 
		 
	];	 
	$button['form_button_typography']=
	[
		"name"					=> __('Typography','visual-builder'),
   		"type"					=> "popover",
  		"preview"				=> true,
  		"side_full_width"		=> true,
		"options"				=> 'typography',
  
  	];	
	  
 	$option['form_button_style']= 
	[
		"name"					=>  __('Form Button Style','visual-builder'),
 		"type"					=> "toggle",
  		"preview"				=> 	true,
 		"icon"					=> 'vb_icn_style',	
		"options"				=>$button,	
	];		
	$control['form_style']=$option;
	 return $control; 

}
} 

