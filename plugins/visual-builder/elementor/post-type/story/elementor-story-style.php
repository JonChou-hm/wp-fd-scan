<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit; // Exit if accessed directly.
}
/*****************************************************************************************************************************************************
******************************************************************************************************************************************************

																Elementor Blog Style 
																		
*//////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////

 
	$elementor['story_style_start']= 
	[
		"label"					=>  __('Story Box Style', 'visual-builder'),
		"type"					=> "section_start",
		"tab"					=> \Elementor\Controls_Manager::TAB_STYLE,
  	];
	$elementor["story_backdrop"]=
	[
		"label"					=> __('BackDrop Color','visual-builder'),
		"type"					=> "color",
   	]; 
		
	$elementor['story_box_height']=
	[
		"label"					=> __('Height','visual-builder'),
		"type"					=> "slider" ,
		'size_units' 			=> [ '%','px', 'em'],
		'range'					=> ['px' => [  'min' => 0, 'max' => 1000 ]],
		"responsive"			=>	true,
 
	];

	$elementor['story_box_max_height']=
	[
		"label"					=> __('Max Height','visual-builder'),
		"type"					=> "slider" ,
		'size_units' 			=> [ '%','px', 'em'],
		'range'					=> ['px' => [  'min' => 0, 'max' => 1000 ]],
		"responsive"			=>	true,
 
	];	
 	
	$elementor['story_box_ratio']=
	[
		"label"					=> __('Ratio','visual-builder'),
		"type"					=> "slider" ,
		'size_units' 			=> ['px'],
      	'range'    				=> ['px' => ['min' => 0,'max' => 2,'step' => 0.01]],
		"responsive"			=>	true,
 	 	'remove_unit'			=> true,
 
	];	
 	
 
 	$elementor['story_box_style_end']= 
	[
		"type"					=> "section_end",
	];		
	
 	vb_element_builder( $this,$elementor);
	$elementor=[];
 	vb_element_builder( $this,vb_global_style_elementor());
