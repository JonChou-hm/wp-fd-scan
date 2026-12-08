<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit; // Exit if accessed directly.
}
/*************************************************************************************************************************************************************************
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
 																	Product Meta Elementor
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
**************************************************************************************************************************************************************************/  
if( ! function_exists( 'vb_product_meta_elementor' ) ) {
function vb_product_meta_elementor() {
   		
 	$elementor['type']=
	[
		"label"					=> __('Type','visual-builder'),
   		"type"					=> "select",
   		"default"				=> "category",
   		"options"				=> array(
 										'category'		=>__('Category','visual-builder'),
										'tag'		=>__('Tags','visual-builder'),
  										'brand'		=>__('Brands','visual-builder'),
 									),
 	];
  
 	$elementor['count']=
	[
		"label"					=> __('Count','visual-builder'),
   		"type"					=> "number",
   		"placeholder"			=> "1", 
	];
	
  	$elementor['taxonomy_separator']= [
		"label"					=> __('Separator Between','visual-builder'),
   		"type"					=> "select",
  		"options"				=>  vb_separator_options([],'elementor'),  
  	]; 

 	 
	$elementor['before_type']=
	[
		"label"					=> __('Before','visual-builder'),
   		"type"					=> "select",
    	"options"				 => array(
											""		=>	__('Default','visual-builder'),
											"none"	=>	__('None','visual-builder'),
											"text"	=>	__('Show / Custom Text','visual-builder'),
										 ),		
  	];  
	
	$elementor['before_text']=
	[
		"label"					=> __('Custom Before Text','visual-builder'),
   		"type"					=> "text",
   		"condition"				=> ['before_type'=>'text'],
		
		
  	];  	
	return $elementor;
} 
}
 