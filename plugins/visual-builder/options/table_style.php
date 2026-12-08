<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit; // Exit if accessed directly.
}
/*************************************************************************************************************************************************************************
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
 																	table Style
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
**************************************************************************************************************************************************************************/  
if( ! function_exists( 'vb_table_style_options' ) ) {
add_filter('vb_control_options', 'vb_table_style_options');
function vb_table_style_options($control) {

	$option['{{ID}}table_style_heading']=
	[
		"name"					=> '{{NAME}}',
 		"type"					=> "heading",
   		  	
	];	 
	 	
	
 
 	$option['{{ID}}table_background']=
	[
		"name"					=> __('Background Color','visual-builder'),
		"type"					=> 'color',
		"color_picker"			=>true,
		"preview"				=> true,
  	];

	$option['{{ID}}table_second_background']=
	[
		"name"					=> __('Second Background Color','visual-builder'),
		"type"					=> 'color',
		"preview"				=> true,
		"color_picker"			=>true,

  	];

	 
	$option['{{ID}}table_border']=
	[
 		"name"					=> __('Wrap Border','visual-builder'),
		"type"					=> 'popover',
		"options"				=>  'border',

		"preview"				=> true,
  		"side_full_width"			=> true,
  	];
	
	$option['{{ID}}table_border_collapse']=
	[
 		"name"					=> __('Border Collapse','visual-builder'),
		"type"					=> 'radio',
		"none"					=> '',
		"options"				=> array(
											''			=>__('Default','visual-builder'),
											'separate'	=>__('Separate','visual-builder'),
											'collapse' 	=>__('collapse','visual-builder'),
										),

		"preview"				=> true,

  	];
	/*************************************************************************************************************************************************************************
  																	Table Cell
	**************************************************************************************************************************************************************************/  
	foreach (vb_repsonsive_array() as $id =>$responsive) { 
 		 
		$cell["{{ID}}table_cell_padding{$id}"]= 
		[
			"name"					=> __('Cell Padding','visual-builder'),
			"type"					=> "multi_options",
			"side_full_width"		 =>true,
			"name_bottom"			 =>true,
			"flex"		 			=>true,
			"number_set"				=>true,	
			"responsive"			=>	$responsive,
 			"options"				=>  'padding',
			"preview"				=> true,
  			"size_picker"			=> "space_size",
		];
	 
	}
	$cell['{{ID}}table_cell_border']=
	[
 		"name"					=> __('Cell Border','visual-builder'),
		"type"					=> 'popover',
 		"options"				=> 'border',
		"preview"				=> true,
  		"side_full_width"			=> true,
  	];	 
	$option['{{ID}}table_cell_style']=
	[
 		"name"					=> __('Table Cell Style','visual-builder'),
		"type"					=> 'toggle',
		"icon"					=> 'vb_icn_style',
		"prefix"				=> '{{ID}}',
 		'options'				=> $cell,	
		 
   	];
	
 
	
	/*************************************************************************************************************************************************************************
  																	Table Label
	**************************************************************************************************************************************************************************/  
 
	
	 
	foreach (vb_repsonsive_array() as $id =>$responsive) { 
 		$label['{{ID}}table_label_width'.$id]= 
		[
			"name"					=> __('Label Width','visual-builder'),
			"type"					=> "size",
			"unit"					=> [''=>'px','%'=>'%' ],
			"range"					=>  true,
			"max"					=>  '500',
			"range_%"				=>  true,
			"max_%"					=>  '100',
			"step_%"				=>  '1',
  			"responsive"			=>	$responsive,
			"preview"				=> true,
		]; 
	}
 
	$label['{{ID}}table_label_color']= 
	[
		"name"					=> __('Label Color','visual-builder'),
		"type"					=> "color",
		"preview"				=> true,
		"color_picker"			=>true,
	]; 	
		  
	
	$label['{{ID}}table_label_typography']= array( 
		"name"					=> __('Label Typography','visual-builder'),
   		"type"					=> "popover",
  		"preview"				=> true,
  		"side_full_width"		=> true,
 		"options"				=> 'typography',
  
  	);	 
	$option['{{ID}}table_label_style']=
	[
 		"name"					=> __('Table Label Style','visual-builder'),
		"type"					=> 'toggle',
		"icon"					=> 'vb_icn_style',
		"prefix"				=> '{{ID}}',
 		'options'				=> $label,	
   	];
	 
	/*************************************************************************************************************************************************************************
  																	Table Value
	**************************************************************************************************************************************************************************/ 
 
	 	
	
	$value['{{ID}}table_value_color']= 
	[
		"name"					=> __('Value Color','visual-builder'),
		"type"					=> "color",
		"preview"				=> true,
 		"color_picker"			=>true,
	]; 	
		  
	
	$value['{{ID}}table_value_typography']= array( 
		"name"					=> __('Value Typography','visual-builder'),
   		"type"					=> "popover",
  		"preview"				=> true,
  		"side_full_width" 		=> true,
 		"options"				=>  'typography',
  
  	);	 
	
	$option['{{ID}}table_value_style']=
	[
 		"name"					=> __('Table Value Style','visual-builder'),
		"type"					=> 'toggle',
		"icon"					=> 'vb_icn_style',
		"prefix"				=> '{{ID}}',
 		'options'				=> $value,	
		
   	];
 
	$control['table_style']=$option;
  	 return $control; 
	 	
 
}
}
 