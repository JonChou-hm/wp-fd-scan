<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit; // Exit if accessed directly.
}
/*************************************************************************************************************************************************************************
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
 																	Elements Options
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
**************************************************************************************************************************************************************************/  
if( ! function_exists( 'vb_elements_options' ) ) {
 add_filter('vb_control_options', 'vb_elements_options',0);
function vb_elements_options($control) {
  		

	$option['element_global_style']=[
 		"name"					=> __('Global Style','visual-builder'),
		"type"					=> "according",
		"preview"				=>true,
		"prefix"				=>'element_global_',
  		"group"					=> __('Element Style','visual-builder'),
  		"options"				=>  'global_style',						
  		"remove_options"		=>  ['element_global_style_heading'],						
 	];
 	$option['element_space']= 
	[
		"name"					=> __('Space','visual-builder'),
		"type"					=> "according",
		"preview"				=> true,
		"options"				=> 'element_space',
  		"group"					=> __('Element Style','visual-builder'),
		
		
  	];	 	
	
	$option['element_background']=
	[
		"name"					=> __('Background','visual-builder'),
  		"type"					=> "according",
		"preview"				=> 	true,
  		"options"				=> "element_background", 
  		"group"					=> __('Element Style','visual-builder'),
 	];		
 	 					
   	$option['element_overlay']=
	[
 		"name"					=> __('Background Overlay','visual-builder'),
  		"type"					=> "according",
		"preview"				=> 	true,
  		"options"				=> "element_overlay", 
  		"group"					=> __('Element Style','visual-builder'),
 	];		
	
	$option['element_border']=
	[
		"name"					=>  __('Border','visual-builder'),
  		"type"					=> "according",
		"preview"				=> 	true,
  		"options"				=> "element_border", 
  		"group"					=> __('Element Style','visual-builder'),
 	];	 
 	  					
 	
 	$option['element_responsive']=
	[
		"name"					=>  __('Responsive','visual-builder'),
  		"type"					=> "according",
		"preview"				=> 	true,
  		"options"				=> "element_responsive", 
		"group"					=>  __('Advanced','visual-builder'),
 	];	 
 
	$option['element_motioneffects']=
	[
		"name"					=>  __('Motion Effects','visual-builder'),
  		"type"					=> "according",
		"preview"				=> 	true,
  		"options"				=> "element_motioneffects", 
		"group"					=>  __('Advanced','visual-builder'),
 	];		
	
	$option['element_attributes']=
	[
		"name"					=>  __('Attributes','visual-builder'),
    	"type"					=> "according",
		"preview"				=> 	true,
  		"options"				=> "element_attributes", 
		"group"					=>  __('Advanced','visual-builder'),
 	];			  
	 		 
	$control['element']=$option;
  	 return $control; 
}
}