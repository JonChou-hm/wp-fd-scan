<?php
/*****************************************************************************************************************************************************
******************************************************************************************************************************************************
 
																	Details Style
 
*/////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////

if( ! function_exists( 'vb_details_style_options' ) ) {
add_filter('vb_control_options', 'vb_details_style_options');
function vb_details_style_options($control) {

	$option["{{ID}}details_bottom_style_start"]= 
	[
		"type"				=>'start', 
	];	 

/*****************************************************************************************************************************************************
******************************************************************************************************************************************************
																	Bottom Details Style 
*/////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////
	$option["{{ID}}details_bottom_style_heading"]= 
	[
		"name"					=> __('Bottom Details Style','visual-builder'),
  		"type"					=> "heading-mini",
  		"name_bold"				=>true, 
  		
   	];	 

	foreach (vb_repsonsive_array() as $id =>$responsive) {
		$option["{{ID}}details_bottom_space{$id}"]=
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
	$option["{{ID}}details_bottom_style"]= 
	[
		"name"					=> __('Box Style','visual-builder'),
  		"type"					=> "toggle",
  		"icon"					=>'vb_icn_style',
  		"preview"				=>true,
  		"prefix"				=>'{{ID}}details_bottom_',
  		"options"				=>'box_normal_mini_style',
 		
   	];	 
	$option["{{ID}}details_bottom_style_end"]= 
	[
		"type"				=>'end', 
		'separator'				=> 'after',
		
	];	 
/*****************************************************************************************************************************************************
******************************************************************************************************************************************************
																	Hovr Details Style 
*/////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////
	$option["{{ID}}details_hover_style_heading"]= 
	[
		"name"					=> __('Hover Details Style','visual-builder'),
  		"type"					=> "heading-mini",
  		"name_bold"				=>true, 
  		
   	];	 
	$option['{{ID}}details_hover_layout']=
	[
		"name"					=> __('Hover Details Layout','visual-builder'),
		"type"					=> "radio",
		'separator'				=> 'after',		
   		"options"				=> array(
										"" 							=> __('Default','visual-builder'),
										"layout_1" => __('Below Details','visual-builder'),
										"layout_2" => __('Over Details','visual-builder'),
										"layout_3" => __('Below Image','visual-builder'),
 									),
	];
/*****************************************************************************************************************************************************
******************************************************************************************************************************************************
																	Hover Wrap Style 
*/////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////
	$option["{{ID}}wrap_hover_style"]= 
	[
		"name"					=> __('Hover Wrap Style','visual-builder'),
  		"type"					=> "toggle",
  		"icon"					=>'vb_icn_style',
  		"preview"				=>true,
  		"prefix"				=>'{{ID}}wrap_hover_',
  		"options"				=>'box_normal_mini_style',
  		"remove_options"				=>['{{ID}}wrap_hover_radius'],
 		
   	];	 
	$control['details_style']=$option;
  	 return $control; 
} 
} 