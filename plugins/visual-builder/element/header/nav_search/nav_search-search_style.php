<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit; // Exit if accessed directly.
}
/*************************************************************************************************************************************************************************
	--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
																			Nav Search - Search Style
	--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
	**************************************************************************************************************************************************************************/	

	$option['search_style']=
	[
   		"name"					=>  __('Search Style','visual-builder'),
  		"type"					=> "total_control",
   		"group"					=>  __('Search Style','visual-builder'),
  		"options"				=> "search_style", 
  		"remove_responsive"		=> true, 
		 
 		
  	];
   $option['search_style']['change_options']['search_typography']['remove_responsive']=true;
   $option['search_style']['change_options']['search_category_style']['remove_responsive']=true;
   $option['search_style']['change_options']['search_button_style']['remove_responsive']=true;
   
	$option['search_style']['change_options']['search_category_style']['change_options']['search_category_typography']['remove_responsive']=true;
	$option['search_style']['change_options']['search_button_style']['change_options']['search_button_typography']['remove_responsive']=true;