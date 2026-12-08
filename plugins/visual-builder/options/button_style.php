<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit; // Exit if accessed directly.
}
/*************************************************************************************************************************************************************************
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
 																	Button Style Options
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
**************************************************************************************************************************************************************************/  
if( ! function_exists( 'vb_button_style_options' ) ) {
add_filter('vb_control_options', 'vb_button_style_options');
function vb_button_style_options($control ) {
 
	$option["{{ID}}style_heading"]=
	[
		"name"					=> "{{NAME}}",
   		"type"					=> "heading",

  	];
  
	foreach (vb_repsonsive_array() as $id =>$responsive) {
 		$option["{{ID}}space{$id}"]= 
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
			"size_picker"			=> "space_size",
			"responsive"			=> $responsive,
			"preview"				=>true,
  		];	
		
		$option["{{ID}}align{$id}"]=
		[
			"name"					=> __('Alignment','visual-builder'),
			"type"					=> "choose",
			"preview"				=> true,
			"responsive"			=> $responsive,
 			"options"				=> 'align', 
  		];
 	 
 
		$option["{{ID}}between{$id}"]=
		[
			"name"					=> __('Space Between','visual-builder'),
			"type"					=> "number",
			"preview"				=> true,
			"unit"					=> 'px',
			"responsive"			=> $responsive,
			"range"					=> true,
			"max"					=> '100',
  			"size_picker"			 => "space_size",
		];		
		
	}
	
 
   	$option["{{ID}}text_hover"]=
	[	
 		"type"					=> "hover",
		"preview"				=> 	true,
  		"options"				=>  array( 
										'normal'	=> __('Normal','visual-builder'),		
										'hover'		=> __('Hover','visual-builder'),		
  									),	
 	];	
	
	
 	foreach (vb_hover_array() as $id =>$hover) {
 		$option["{{ID}}{$id}color"]=
		[
			"name"					=> __('Text Color','visual-builder'),
			"type"					=> "color",
			"preview"				=> true,
			"color_picker"			=>true,
			"or_fold"				=> array($hover	=> "{{ID}}text_hover"),
 		]; 
	 
		$option["{{ID}}icon_{$id}color"]= 
		[
			"name"					=> __('Icon Color','visual-builder'),
			"type"					=> "color",
			"preview"				=> true,
			"color_picker"			=>true,
			"and_fold"				=> array(
											$hover	=> "{{ID}}text_hover",
 										) ,
 		]; 	
		
	
	}
	
	$option["{{ID}}transition"]= 
	[
		"name"					=> __('Transition Duration','visual-builder'),
		"type"					=> "number" ,
		"range"					=> true,
		"min"					=> '0',
		"max"					=> '3000',
		"unit"					=> 'ms',
		"step"					=> '100',
		"preview"					=> true,
  	     "or_fold"				=>	array('hover' => "{{ID}}hover") ,
  	]; 	
 
 
	
	$option["{{ID}}typography"]= array( 
		"name"					=> __('Typography','visual-builder'),
   		"type"					=> "popover",
  		"preview"				=> true,
  		"side_full_width"			=> true,
 		"options"				=>  'typography',
   
  	);	
	
	$option[ "{{ID}}typography_second"]=
	[
		"name"					=> __('Typography','visual-builder').' '.__('in Second Layout','visual-builder'),
   		"type"					=> "popover",
  		"preview"				=> true,
		'or_unfold'				=> [
										'start'		=>"layout",
										'top'		=>"layout",
										'end'		=>"layout",
										'center'	=>"layout",
									],
  		"side_full_width"		=> true,
		"options"				=>  'typography',

 
  	];	
	
  	$option["{{ID}}icon_position"]=
	[
		"name"						=> __('Icon Position','visual-builder'),
   		"type"						=> "radio",
   		"deafult"					 => "",
		"preview"					=> true,
 		"options"					=> array(
											"" => __('Before','visual-builder'),
											"after" => __('After','visual-builder'),
										),
  	];
	
		
	$option["{{ID}}icon_space"]= array( 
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
 		"size_picker"			=> "space_size",
	); 		
	$option["{{ID}}icon_size"]=
	[
		"name"					=>  __('Icon Size','visual-builder'),
		"type"					=> "number",
		"unit"					=> 'em',
		"range"					=> true,
		"max"					=> '10',
		"step"					=>  '0.1',
		"preview"				=> true,
 		"size_picker"			=> 'font_size',		
	];	
	 

 	$option["{{ID}}style"]=
	[
		"name"					=>  __('Box Style','visual-builder'),
   		"type"					=> "toggle",
		"prefix"				=> 	"{{ID}}",
		"icon"					=> 	'vb_icn_style',
		"options"				=> 	'box_mini_style',
  	];   		
 	
  
	$control['button_style']=$option;
  	 return $control; 
}
}

/*************************************************************************************************************************************************************************
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
 																	Button Normal Style Options
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
**************************************************************************************************************************************************************************/  
if( ! function_exists( 'vb_button_normal_style_options' ) ) {
add_filter('vb_control_options', 'vb_button_normal_style_options');
function vb_button_normal_style_options($control ) {

	 
	$option["{{ID}}style_heading"]=
	[
		"name"					=> "{{NAME}}",
   		"type"					=> "heading",
  	];
   
	foreach (vb_repsonsive_array() as $id =>$responsive) {
 		$option["{{ID}}space{$id}"]= 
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
			"size_picker"			=> "space_size",
			"responsive"			=> $responsive,
			"preview"				=>true,
 		];	
		
		$option["{{ID}}align{$id}"]=
		[
			"name"					=> __('Alignment','visual-builder'),
			"type"					=> "choose",
			"preview"				=> true,
			"responsive"			=> $responsive,
 			"options"				=>  'align', 
  		];
 	 
 
		$option["{{ID}}between{$id}"]=
		[
			"name"					=> __('Space Between','visual-builder'),
			"type"					=> "number",
			"preview"				=> true,
			"unit"					=> 'px',
			"responsive"			=> $responsive,
			"range"					=> true,
			"max"					=> '100',
  			"size_picker"			 => "space_size",
		];		
		
	}
	
 
	
	$option["{{ID}}color"]=
	[
		"name"					=> __('Text Color','visual-builder'),
		"type"					=> "color",
		"preview"				=> true,
		"color_picker"			=>true,
 	]; 
	 
	$option["{{ID}}icon_color"]= 
	[
		"name"					=> __('Icon Color','visual-builder'),
		"type"					=> "color",
		"preview"				=> true,
		"color_picker"			=>true,
 	]; 	
  	
	$option["{{ID}}typography"]= array( 
		"name"					=> __('Typography','visual-builder'),
   		"type"					=> "popover",
  		"preview"				=> true,
  		"side_full_width"			=> true,
 		"options"				=> 'typography',
   
  	);	
	
	$option[ "{{ID}}typography_second"]=
	[
		"name"					=> __('Typography','visual-builder').' '.__('in Second Layout','visual-builder'),
   		"type"					=> "popover",
  		"preview"				=> true,
		'or_unfold'				=> [
										'start'		=>"layout",
										'top'		=>"layout",
										'end'		=>"layout",
										'center'	=>"layout",
									],
  		"side_full_width"		=> true,
		"options"				=> 'typography',

 
  	];	
	
  	$option["{{ID}}icon_position"]=
	[
		"name"						=> __('Icon Position','visual-builder'),
   		"type"						=> "radio",
   		"deafult"					 => "",
		"preview"					=> true,
 		"options"					=> array(
											"" => __('Before','visual-builder'),
											"after" => __('After','visual-builder'),
										),
  	];
	
		
	$option["{{ID}}icon_space"]= array( 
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
 		"size_picker"			=> "space_size",
	); 		
	$option["{{ID}}icon_size"]=
	[
		"name"					=>  __('Icon Size','visual-builder'),
		"type"					=> "number",
		"unit"					=> 'em',
		"range"					=> true,
		"max"					=> '10',
		"step"					=>  '0.1',
		"preview"				=> true,
 		"size_picker"			=> 'font_size',		
	];	
	 

 	$option["{{ID}}style"]=
	[
		"name"					=>  __('Box Style','visual-builder'),
   		"type"					=> "toggle",
		"prefix"				=> 	"{{ID}}",
		"icon"					=> 	'vb_icn_style',
		"options"				=> 	'box_normal_mini_style',
  	];   		
 	 
	
	$control['button_normal_style']=$option;
  	 return $control; 
}
}

/*************************************************************************************************************************************************************************
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
 																	Button Height Style Options
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
**************************************************************************************************************************************************************************/ 
if( ! function_exists( 'vb_button_height_style_options' ) ) {
add_filter('vb_control_options', 'vb_button_height_style_options');
function vb_button_height_style_options($control ) {
 
	$option["{{ID}}style_heading"]=
	[
		"name"					=> "{{NAME}}",
   		"type"					=> "heading",
  	];
  
	foreach (vb_repsonsive_array() as $id =>$responsive) {

 		$option["{{ID}}space{$id}"]= 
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
			"preview"				=>true,
			"size_picker"			=> "space_size",
 		];	
		
		$option["{{ID}}align{$id}"]=
		[
			"name"					=> __('Alignment','visual-builder'),
			"type"					=> "choose",
			"preview"				=> true,
			"responsive"			=> $responsive,
			"options"				=>  'align', 
		];
 	 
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
		$option["{{ID}}height{$id}"]=
		[
			"name"					=> __('Height','visual-builder'),
			"type"					=> "size",
			"unit"					=> array(''=>'px','em'=>'em'),
			"range"					=> true,
			"max"					=> '100',
			"range_em"				=> true,
			"max_em"				=> '10',		
			"step_em"				=> '0.1',		
			"preview"				=> 	true,
			"responsive"			=> $responsive,
 				 
		];	
		$option["{{ID}}padding{$id}"]=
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
			"default"		=> '',
			"size_picker"			=> "space_size",
		]; 	 
	}
   	$option["{{ID}}hover"]=
	[	
 		"type"					=> "hover",
		"preview"				=> 	true,
  		"options"				=>  array( 
										'normal'	=> __('Normal','visual-builder'),		
										'hover'		=> __('Hover','visual-builder'),		
  									),	
 
	];	
	
	
 	foreach (vb_hover_array() as $id =>$hover) {
 		$option["{{ID}}{$id}color"]=
		[
			"name"					=> __('Text Color','visual-builder'),
			"type"					=> "color",
			"preview"				=> true,
			"or_fold"				=> array($hover	=> "{{ID}}hover"),
			"color_picker"			=>true,
		]; 
	 
		$option["{{ID}}icon_{$id}color"]= 
		[
			"name"					=> __('Icon Color','visual-builder'),
			"type"					=> "color",
			"preview"				=> true,
			"and_fold"				=> array(
											$hover	=> "{{ID}}hover",
 										) ,
			"color_picker"			=>true,
		]; 	
		  
		 
	 
		$option["{{ID}}{$id}background"]= 
		[
			"name"					=> __('Background Color','visual-builder'),
			"type"					=> "gradient_color",
			"preview"				=> true,
			"or_fold"				=> array($hover	=> "{{ID}}hover") ,
			"color_picker"			=>true,
		]; 	
	
		$option["{{ID}}{$id}border"]=
		[
			"name"					=> __('Border','visual-builder'),
			"type"					=> "popover",
			"preview"				=> true,
			"side_full_width" 	 		=> true,
			"number_set"				=>true,
 			"or_fold"				=>	array($hover => "{{ID}}hover") ,
 			"options"				=>  'border', 
		]; 	
	  
 		
		$option["{{ID}}{$id}shadow"]= 
		[
			"name"					=> __('Box Shadow','visual-builder'),
			"type"					=> "popover",
			"preview"				=> true,
			"side_full_width" 	 		=> true,
			"number_set"				=>true,
 			 "or_fold"				=>	array($hover => "{{ID}}hover") ,
			"options"				=> 'shadow', 
		]; 	
	}
	
	$option["{{ID}}transition"]= 
	[
		"name"					=> __('Transition Duration','visual-builder'),
		"type"					=> "number" ,
		"range"					=> true,
		"min"					=> '0',
		"max"					=> '3000',
		"unit"					=> 'ms',
		"step"					=> '100',
		"preview"					=> true,
  	     "or_fold"				=>	array('hover' => "{{ID}}hover") ,
 	]; 	
 
    
  	$option["{{ID}}radius"]=
	[
		"name"					=> __('Border Radius','visual-builder'),
  		"type"					=> "multi_options",
		"preview"		 		=> true,
		"number_set"				=>true,
		
		"side_full_width"		=> true,
		"name_bottom"			=> true,
		"flex"			 		=> true,
 		"options"				=>  'radius', 	
	]; 	
	 
 
	
	$option["{{ID}}typography"]= array( 
		"name"					=> __('Typography','visual-builder'),
   		"type"					=> "popover",
  		"preview"				=> true,
  		"side_full_width"			=> true,
   		"options"				=> 'typography', 
   		"remove_options"		=> array('line_height'),
 
  	);	
	
	$option[ "{{ID}}typography_second"]=
	[
		"name"					=> __('Typography','visual-builder').' '.__('in Second Layout','visual-builder'),
   		"type"					=> "popover",
  		"preview"				=> true,
		'or_unfold'				=> [
										'start'		=>"layout",
										'top'		=>"layout",
										'end'		=>"layout",
										'center'	=>"layout",
									],
  		"side_full_width"		=> true,
  		"remove_options"		=> array('line_height'),
   		"options"				=>  'typography',

 
  	];	
	
  	$option["{{ID}}icon_position"]=
	[
		"name"						=> __('Icon Position','visual-builder'),
   		"type"						=> "radio",
   		"deafult"					 => "",
    		"preview"					=> true,
		"options"					=> array(
											"" => __('Before','visual-builder'),
											"after" => __('After','visual-builder'),
										),
   	];
	
	$option["{{ID}}icon_space"]= array( 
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
 		"size_picker"			=> "space_size",
	); 		
	$option["{{ID}}icon_size"]=
	[
		"name"					=>  __('Icon Size','visual-builder'),
		"type"					=> "number",
		"unit"					=> 'em',
		"range"					=> true,
		"max"					=> '10',
		"step"					=>  '0.1',
		"preview"				=> true,
 		"size_picker"			=> 'font_size',		
	];	 
	$control['button_height_style']=$option;
  	 return $control; 
}
}
/*************************************************************************************************************************************************************************
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
 																	Button Hight Normal Style Options
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
**************************************************************************************************************************************************************************  */
if( ! function_exists( 'vb_button_height_normal_style_options' ) ) {
add_filter('vb_control_options', 'vb_button_height_normal_style_options');
function vb_button_height_normal_style_options($control) {
  
	$option["{{ID}}style_heading"]=
	[
		"name"					=>  "{{NAME}}",
   		"type"					=> "heading",
   	];
  
	foreach (vb_repsonsive_array() as $id =>$responsive) {
	 
  		$option["{{ID}}space{$id}"]= 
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
			"preview"				=>true,
 			"size_picker"	=> "space_size",
 		];	
		$option["{{ID}}align{$id}"]=
		[
			"name"					=> __('Alignment','visual-builder'),
			"type"					=> "choose",
			"preview"				=> true,
			"responsive"			=> $responsive,
 			"options"				=> 'align',
  		];
		
		$option["{{ID}}between{$id}"]=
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
		$option["{{ID}}height{$id}"]=
		[
			"name"					=> __('Height','visual-builder'),
			"type"					=> "size",
			"unit"					=> array(''=>'px','em'=>'em'),
			"range"					=> true,
			"max"					=> '100',
			"range_em"				=> true,
			"max_em"				=> '10',		
			"step_em"				=> '0.1',		
			"preview"				=> 	true,
			"responsive"			=> $responsive,
 		];	
		$option["{{ID}}padding{$id}"]=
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
			"default"		=> '',
 			"size_picker"			=> "space_size",
		]; 	 
	}
 
  		$option["{{ID}}color"]=
		[
			"name"					=> __('Text Color','visual-builder'),
			"type"					=> "color",
			"preview"				=> true,
 			"color_picker"			=>true,

 		]; 
	 
		$option["{{ID}}icon_color"]= 
		[
			"name"					=> __('Icon Color','visual-builder'),
			"type"					=> "color",
			"preview"				=> true,
 			"color_picker"			=>true,
		]; 	
		  
		 
	 
		$option["{{ID}}background"]= 
		[
			"name"					=> __('Background Color','visual-builder'),
			"type"					=> "gradient_color",
			"preview"				=> true,
 			"color_picker"			=>true,
		]; 	
	
		$option["{{ID}}border"]=
		[
			"name"					=> __('Border','visual-builder'),
			"type"					=> "popover",
			"preview"				=> true,
			"side_full_width" 	 	=> true,
			"number_set"			=>true,
 			"options"				=> 'border',			
 		]; 	
	  
 		
		$option["{{ID}}shadow"]= 
		[
			"name"					=> __('Box Shadow','visual-builder'),
			"type"					=> "popover",
			"preview"				=> true,
			"side_full_width"		=> true,
			"number_set"			=>true, 
			"options"				=>'shadow',					
		]; 	
 
	
 
    
  	$option["{{ID}}radius"]=
	[
		"name"					=> __('Border Radius','visual-builder'),
  		"type"					=> "multi_options",
		"preview"		 		=> true,
		"number_set"				=>true,
		
		"side_full_width"		=> true,
		"name_bottom"			=> true,
		"flex"			 		=> true,
  		"options"				=> 'radius',	
 	]; 	
	 
 
	
	$option["{{ID}}typography"]= array( 
		"name"					=> __('Typography','visual-builder'),
   		"type"					=> "popover",
  		"preview"				=> true,
  		"side_full_width"		=> true,
 		"options"				=>'typography',
  		"remove_options"		=> array('line_height'),
   	);	
	
	$option[ "{{ID}}typography_second"]=
	[
		"name"					=> __('Typography','visual-builder').' '.__('in Second Layout','visual-builder'),
   		"type"					=> "popover",
  		"preview"				=> true,
		'or_unfold'				=> [
										'start'		=>"layout",
										'top'		=>"layout",
										'end'		=>"layout",
										'center'	=>"layout",
									],
  		"side_full_width"		=> true,
   		"options"				=> 'typography',

 
  	];	
  	$option["{{ID}}icon_position"]=
	[
		"name"						=> __('Icon Position','visual-builder'),
   		"type"						=> "radio",
   		"deafult"					 => "",
    	"preview"					=> true,
		"options"					=> array(
											"" => __('Before','visual-builder'),
											"after" => __('After','visual-builder'),
										),
   	];
	
	$option["{{ID}}icon_space"]= array( 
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
 		"size_picker"			=> "space_size",
	); 		
	$option["{{ID}}icon_size"]=
	[
		"name"					=>  __('Icon Size','visual-builder'),
		"type"					=> "number",
		"unit"					=> 'em',
		"range"					=> true,
		"max"					=> '10',
		"step"					=>  '0.1',
		"preview"				=> true,
 		"size_picker"			=> 'font_size',		
	];	
	 
	
	$control['button_height_normal_style']=$option;
  	 return $control; 
}
} 