<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit; // Exit if accessed directly.
}
/*************************************************************************************************************************************************************************
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
 																	Pager Options
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
**************************************************************************************************************************************************************************/  
if( ! function_exists( 'vb_pager_options' ) ) {
add_filter('vb_control_options', 'vb_pager_options');
function vb_pager_options($control ) {
	
  	$option['pager_start']=
	[
		"name"					=> __('Pager','visual-builder'),
		"type"					=> "according_start",
   	]; 	
	
 	$option['pager']=
	[
		"name"					=> __('Pager','visual-builder'),
		"type"					=> "switcher",
		"default"				=>  true,
  	]; 	
	
	$option['pager_content_start']=
	[
   		"or_fold"				=>  'pager',
 		"type"					=> "start",
 	]; 		
		
	
 	$option['pager_visibility']=
	[
		"name"					=> __('Pager visibility','visual-builder'),
  		"group"					=>  __('Pager','visual-builder'),
 		"type"					=> "radio",
 		"options"				=> array( 
										""		 =>  __('Default','visual-builder'),
										"hover" =>  __('Hover','visual-builder'),
										"fixed" =>  __('Fixed','visual-builder')
									),
  		
  	]; 	 
	
	
	 
 	$option['pager_position']=
	[
		"name"					=> __('Pager Position','visual-builder'),
  		"type"					=> "radio",
  		"options"				=> array( 
										""		 =>  __('Default','visual-builder'),		
										"top" =>  __('Top','visual-builder'),
										"bottom" =>  __('Bottom','visual-builder')
								),
  		
  	]; 	 
	
	foreach (vb_repsonsive_array() as $id =>$responsive) {
 	$option["pager_space{$id}"]= 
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

			"size_picker"			=> "space_size"
			];	
	}
 	$option['pager_hover']=
	[
 		"type"					=> "hover",
		"preview"				=> 	true,
  		"options"				=>  array( 
										'normal'	=> __('Normal','visual-builder'),		
										'hover'		=> __('Active','visual-builder'),		
  								),	
	];			
 
 	foreach (vb_hover_array() as $id =>$active) {
 	
		$option["pager_{$id}color"]= 
		[
			"name"					=> __('Pager Color','visual-builder'),
			"type"					=> "color" ,
			"preview"				=>true,

			"color_picker"			=>true,
			"or_fold"				=> array($active => 'pager_hover') ,
			
		];		
 		
 	} 
 	 
	$option['pager_content_end']= 
	[
 		"type"					=> "end",
  	];		
	
  	$option['pager_end']=
	[
		"name"					=> __('Pager','visual-builder'),
		"type"					=> "according_end",
   	]; 	
$control['pager']=$option;
 
	 return $control;   

}
}
 