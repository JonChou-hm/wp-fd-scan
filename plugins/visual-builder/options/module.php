<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit; // Exit if accessed directly.
}

/*************************************************************************************************************************************************************************
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
 																	Module
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
**************************************************************************************************************************************************************************/  
if( ! function_exists( 'vb_module_options' ) ) {
add_filter('vb_control_options', 'vb_module_options');
function vb_module_options($control ) {
 
	
	foreach (vb_repsonsive_array() as $id =>$responsive) {
 		$value_tablet=($responsive=='tablet' || $responsive=='mobile')?"{{ID}}layout_tablet":'';
		$value_mobile=($responsive=='mobile')?"{{ID}}layout_mobile":'';
				 
		$option["{{ID}}layout{$id}"]= 
		[
			"name"					=> __('Layout Position','visual-builder'),
			"type"					=> "choose",
			"preview"		 		=> true,
 			"responsive"			=> $responsive,
			"options"				=>  array(
											 ''				=>  'none',
											'start'			=> 'position-start',		
											'top'			=> 'position-top',
											'end'			=> 'position-end',
										),
		];
		if(empty($id)){
			//$option["{{ID}}layout"]['default'] ='top';
			 unset($option["{{ID}}layout"]['options']['']);	 
		
		} 
		$option["{{ID}}grid{$id}"]=
		[
			"name"					=> __('Column','visual-builder'),
			"type"					=> "select",
			"responsive"			=> $responsive,
 			"options"				=> 'column_carousel',	
		];	
		 
		$option["{{ID}}grid"]['default']='3';
		
		$option["{{ID}}layout_align{$id}"]=
		[
			"name"					=> "{{NAME}}",
			"type"					=> "choose",
			"preview"				=> true,
			"responsive"			=> $responsive,
 			"value"					=> array(
												"{{ID}}layout",
												$value_tablet,
												$value_mobile,
										),
			"options"				=>   array(
											''				=> 'none',		
											'start'				=> 'align-item-start',		
											'center'			=> 'align-item-center',
											'end'				=> 'align-item-end',
										),
										
		];		
		
	 
				
		$option["{{ID}}align{$id}"]=
		[
			"name"					=> __('Details Alignment','visual-builder'),
			"type"					=> "choose",
			"preview"				=> true,
			"responsive"			=> $responsive,
 			"options"				=>  'text_align',
		];
	  
		
	}
	  
	  
	  
	foreach (vb_repsonsive_array() as $id =>$responsive) {
 		$option["{{ID}}between{$id}"]=
		[
				"name"					=> __('Space Between','visual-builder'),
				"type"					=> "number",
				"preview"				=> true,
				"unit"					=> 'px',
 				"responsive"			=> $responsive,
				"range"					=> true,
				"max"					=> '100',
		];	
 	}
	$option["{{ID}}hide_scrollbar"]=
	[
		"name"					=> __('Hide Scrollbar','visual-builder'),
		"type"					=> "switcher",
		"or_fold"				=> [['{{px}}'=>'grid'],['{{px}}'=>'grid_tablet'],['{{px}}'=>'grid_mobile']],
  	];	
 
 	 
	$control['module']=$option;
  	 return $control; 

		
}
}
/*************************************************************************************************************************************************************************
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
 																	Module
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
**************************************************************************************************************************************************************************/  
if( ! function_exists( 'vb_post_module_glider_options' ) ) {
add_filter('vb_control_options', 'vb_post_module_glider_options');
function vb_post_module_glider_options($control) {
	
	/*************************************************************************************************************************************************************************
	--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
																	 Layout
	--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
	**************************************************************************************************************************************************************************/ 
	$dir=VISUALBUILDER_DIR.'framework/assets/image/layout/';	
	
	$option["{{ID}}layout"]= 
	[
		"name"					=> __('Layout','visual-builder'),
		"type"					=> "radio_image",
 		"column_width"			=> '80px',
		"column_400"			=> 4,
		"column_500"			=> 5,
		"column_700"			=> 6,
		"column_900"			=> 7,
		"column_1200"			=> 8,			
 		"options"				=>  array(
 										'start'					=> $dir.'start.jpg',  
										'top'					=> $dir.'top.jpg',  
										'end'					=> $dir.'end.jpg',  
										'center'				=> $dir.'center.jpg',  
										"glider_start"			=> $dir.'glider_start.jpg',  
										"glider_top"			=> $dir.'glider_top.jpg',  
										"glider_end"			=> $dir.'glider_end.jpg',  
										"glider_center"			=> $dir.'glider_center.jpg',  
										"glider_top_start"		=> $dir.'glider_top_start.jpg',  
										"glider_top_end"		=> $dir.'glider_top_end.jpg',  
										"glider_center_start"	=> $dir.'glider_center_start.jpg',  
										"glider_center_end"		=> $dir.'glider_center_end.jpg',  
										"glider_center_top"		=> $dir.'glider_center_top.jpg',  
									),
	];
	
	
  
	/*************************************************************************************************************************************************************************
	--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
																		Grid
	--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
	**************************************************************************************************************************************************************************/ 
	foreach (vb_repsonsive_array() as $id =>$responsive) {
  	 	$option["{{ID}}grid{$id}"]=
		[
			"name"					=> __('Column','visual-builder'),
			"type"					=> "select",
			"responsive"			=> $responsive,
 			"or_fold"		 		=> array(
											'start'		=>'layout',
											'top'		=>'layout',
											'end'		=>'layout',
											'center'	=>'layout',
  										),			
 			"options"				=>  'column_carousel',	
 		];	
		 
		$option["{{ID}}grid"]['default']='3';	
	}
	$option["{{ID}}grid"]['default']='3';	
 
	 
	$glider=[
		'glider_start'			=> 3,
		'glider_top'			=> 9,
		'glider_end'			=> 3,
		'glider_center'			=> 30,
		'glider_top_start'		=> 8,
		'glider_top_end'		=> 8,
		'glider_center_start'	=> 8,
		'glider_center_end'		=> 8,
		'glider_center_top'		=> 18,
	
	];
	
	foreach($glider as $glider_layout => $glider_item){
		$glider_options = array();
		for($i = 1; $i <= $glider_item; $i++) {
			$glider_name =str_replace('glider_', '', $glider_layout);
			$glider_options["{$glider_name}_{$i}"] = $dir . "{$glider_layout}/{$glider_name}_{$i}.jpg";
		}
		$option["{{ID}}{$glider_layout}"]=
		[
			"name"					=> __('Glider','visual-builder'),
			'type'					=> 'radio_image',
			"or_fold"		 		=> array("{$glider_layout}"=>'layout'),		
			'side_full_width'		=> true,
			"column_width"			=> '80px',
			"column_400"			=> 4,
			"column_500"			=> 5,
			"column_700"			=> 6,
			"column_900"			=> 7,
			"column_1200"			=> 8,	
 			"options"				=> $glider_options,	
		];		
	}
 
	
	/*************************************************************************************************************************************************************************
	--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
																		Layout Align
	--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
	**************************************************************************************************************************************************************************/
	$option["{{ID}}layout_align"]=
	[
		"name"					=> "{{NAME}}",
		"type"					=> "choose",
 		"preview"				=> true,
		"or_unfold"		 		=> array(
  										'center'				=>"{{ID}}layout",
										'glider_center'				=>"{{ID}}layout", 
								   ),	
		"value"					=> array("{{ID}}layout"),
		"options"				=>   array(
											''				=> 'none',		
											'start'				=> 'align-item-start',		
											'center'			=> 'align-item-center',
											'end'				=> 'align-item-end',
										),
										
	];
	/*	----------------------------------------------------------------------------------------------------------------------------------------------------------------------
																		Responsive Layout Align
	--------------------------------------------------------------------------------------------------------------------------------------------------------------------------*/
   
	$option["{{ID}}layout_align_second"]=
	[
		"name"					=> "{{NAME}} ".__('in Second Layout','visual-builder'),
		"type"					=> "choose",
 		"preview"				=> true,
		"or_fold"		 		=>	array(
										'glider_start'				=>"{{ID}}layout",
										'glider_top'				=>"{{ID}}layout",
										'glider_end'				=>"{{ID}}layout",
										'glider_top_start'			=>"{{ID}}layout",
										'glider_top_end'			=>"{{ID}}layout",
 									),	
		"value"					=> array("{{ID}}glider_layout"),
		"options"				=> array(
										 ''				=> 'none',		
										'start'				=> 'align-item-start',		
										'center'			=> 'align-item-center',
										'end'				=> 'align-item-end',
									),
										
	];			
 
	/*************************************************************************************************************************************************************************
	--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
																		 Align
	--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
	**************************************************************************************************************************************************************************/

   		$option["{{ID}}align"]=
		[
			"name"					=> __('Details Alignment','visual-builder'),
			"type"					=> "choose",
			"preview"				=> true,
 			"options"				=>  'text_align',
		];
  		$option["{{ID}}align_second"]=
		[
			"name"					=> __('Details Alignment','visual-builder').' '.__('in Second Layout','visual-builder'),
			"type"					=> "choose",  
			"preview"				=> true,
 			"or_fold"		 		=>	array(
											'glider_top_start'				=>"{{ID}}layout",
											'glider_top_end'				=>"{{ID}}layout",
											'glider_center_start'			=>"{{ID}}layout",
											'glider_center_end'			=>"{{ID}}layout",
											'glider_center_top'			=>"{{ID}}layout",
										),	
			"options"				=>  'text_align',
		];
	  
 
	
	
	
	foreach (vb_repsonsive_array() as $id =>$responsive) {
 		$option["{{ID}}between{$id}"]=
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
	
	$option["{{ID}}hide_scrollbar"]=
	[
		"name"					=> __('Hide Scrollbar','visual-builder'),
		"type"					=> "switcher",
		"or_fold"				=> [['{{px}}'=>'grid'],['{{px}}'=>'grid_tablet'],['{{px}}'=>'grid_mobile']],
  	];	
	
	$control['post_module_glider']=$option;
  	 return  $control; 

		
}
}

/*************************************************************************************************************************************************************************
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
 																	Module
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
**************************************************************************************************************************************************************************/  
if( ! function_exists( 'vb_post_module_carousel_options' ) ) {
add_filter('vb_control_options', 'vb_post_module_carousel_options');
function vb_post_module_carousel_options($control ) {
	
	/*************************************************************************************************************************************************************************
	--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
																	 Layout
	--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
	**************************************************************************************************************************************************************************/ 
	$dir=VISUALBUILDER_DIR.'framework/assets/image/layout/';	
	
	$option["{{ID}}layout"]= 
	[
		"name"					=> __('Layout','visual-builder'),
		"type"					=> "radio_image",
 		"column_width"			=> '80px',
		"column_400"			=> 4,
		"column_500"			=> 5,
		"column_700"			=> 6,
		"column_900"			=> 7,
		"column_1200"			=> 8,			
 		"options"				=>  array(
 										'start'					=> $dir.'start.jpg',  
										'top'					=> $dir.'top.jpg',  
										'end'					=> $dir.'end.jpg',  
										'center'				=> $dir.'center.jpg',  

									),
	];
	
	
  
	/*************************************************************************************************************************************************************************
	--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
																		Grid
	--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
	**************************************************************************************************************************************************************************/ 
	foreach (vb_repsonsive_array() as $id =>$responsive) {
  	 	$option["{{ID}}grid{$id}"]=
		[
			"name"					=> __('Column','visual-builder'),
			"type"					=> "select",
			"responsive"			=> $responsive,
 			"options"				=>  'column_carousel',	
		];	
		 
		$option["{{ID}}grid"]['default']='3';	
	}
	$option["{{ID}}grid"]['default']='3';	
 
 
 
 
 
	$option["{{ID}}row"]=
	[
		"name"					=> __('Row','visual-builder'),
		"type"					=> "select",
   		"options"				=> array(
										'' 				 => __('Default','visual-builder'),
										'1' 				 => '1',
										'2' 				 => '2',
										'3' 				 => '3', 
									),	
	];	
	
	
	/*************************************************************************************************************************************************************************
	--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
																		Layout Align
	--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
	**************************************************************************************************************************************************************************/
	$option["{{ID}}layout_align"]=
	[
		"name"					=> "{{NAME}}",
		"type"					=> "choose",
 		"preview"				=> true,
		"or_unfold"		 		=> array(
  										'center'				=>"{{ID}}layout",
										'glider_center'				=>"{{ID}}layout", 
								   ),	
		"value"					=> array("{{ID}}layout"),
		"options"				=>   array(
											''				=> 'none',		
											'start'				=> 'align-item-start',		
											'center'			=> 'align-item-center',
											'end'				=> 'align-item-end',
										),
										
	];


 
	/*************************************************************************************************************************************************************************
	--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
																		 Align
	--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
	**************************************************************************************************************************************************************************/

  		$option["{{ID}}align"]=
		[
			"name"					=> __('Details Alignment','visual-builder'),
			"type"					=> "choose",
			"preview"				=> true,
			"options"				=>  'text_align',
		];
  	
	 
	  
 	
	 
	
	foreach (vb_repsonsive_array() as $id =>$responsive) {
 		$option["{{ID}}between{$id}"]=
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

	$option["{{ID}}hide_scrollbar"]=
	[
		"name"					=> __('Hide Scrollbar','visual-builder'),
		"type"					=> "switcher",
		"or_fold"				=> [['{{px}}'=>'grid'],['{{px}}'=>'grid_tablet'],['{{px}}'=>'grid_mobile']],

 	];	
 
 	 
	$control['post_module_carousel']=$option;
  	 return $control; 

		
}
}
