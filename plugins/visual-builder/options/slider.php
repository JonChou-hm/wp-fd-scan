<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit; // Exit if accessed directly.
}
/*************************************************************************************************************************************************************************
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
 																	Slider Options
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
**************************************************************************************************************************************************************************/  
if( ! function_exists( 'vb_slider_options' ) ) {
add_filter('vb_control_options', 'vb_slider_options');
function vb_slider_options($control ) {
	
	$option['slider_start']=
	[
		"name"					=> __('Slider','visual-builder'),
   		"type"					=> "according_start",
  	]; 	

	
	$option['auto']=[
		"name"					=> __('Auto Play','visual-builder'),
   		"type"					=> "switcher",
		"default"				=>  true,
	]; 	 	  		 
  	  		 
		  
	$option['effect']=
	[
		"name"					=> __('Effect','visual-builder'),
 		"id"					=> "effect",
  		"type"					=> "radio",
		"options"				=>  array( 
										""				=> __('Default','visual-builder'),
										"slide"			=> __('Slide','visual-builder'),
										"fade"			=> __('Fade','visual-builder'),
									),
  	]; 	

	$option['loop']=
	[
		"name"					=> __('Loop','visual-builder'),
  		"group"					=>  __('Slider','visual-builder'),
  		"type"					=> "switcher",
  	]; 	
	$option['speed']=
	[
		"name"					=> __('Animation Speed','visual-builder'),
 		"placeholder"				=>  '500',
 		"min"					=>  '0',
		"max"					=>  '10000',
		"step"					=>  '100',
 		"unit"					=>  'ms',
		"range"					=>  'ms',
 		"type"					=> "number",
   	]; 	 
	
	$option['pause']=
	[
		"name"					=> __('Animation Pause Time','visual-builder'),
		"placeholder"				=>  '10000',
		"max"					=>  '20000',
		"step"					=>  '100',
 		"unit"					=>  'ms',
 		"min"					=>  '0',
		"range"					=>  'ms',
 		"type"					=> "number",
   	]; 	   	
	$option['slider_end']=
	[
    		"type"					=> "according_end",
  	]; 	

	$control['slider']=$option;
  	 return $control; 
 
}
}