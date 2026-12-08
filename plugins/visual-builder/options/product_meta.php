<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit; // Exit if accessed directly.
}
/*************************************************************************************************************************************************************************
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
 																	Motione Effects Options
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
**************************************************************************************************************************************************************************/  
if( ! function_exists( 'vb_product_meta_options' ) ) {
add_filter('vb_control_options', 'vb_product_meta_options');
function vb_product_meta_options($control ) {
   		
 	 
	 
	$option['type']=
	[
		"name"					=> __('Type','visual-builder'),
   		"type"					=> "radio",
   		"default"					=> "category",
   		"options"				=> array(
 										'category'		=>__('Category','visual-builder'),
										'tag'		=>__('Tags','visual-builder'),
  										'brand'		=>__('Brands','visual-builder'),
 		
									),
 	];
 
 
 
 
/*************************************************************************************************************************************************************************
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
 																	Avatar
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
**************************************************************************************************************************************************************************/ 
 
 
 	$option['count']=
	[
		"name"					=> __('Count','visual-builder'),
   		"type"					=> "number",
   		"placeholder"			=> "3", 
   		"child_or_fold"			=> array("category"=>"type","tag"=>"type","brand"=>"type"),
   	];
 
  	$option['taxonomy_separator']= [
		"name"					=> __('Separator Between','visual-builder'),
   		"type"					=> "radio",
   		"child_or_fold"			=> array("category"=>"type","tag"=>"type","brand"=>"type"),
 		"options"				=>  vb_separator_options([],true),  
  	];  

 	 
	$option['before_type']=
	[
		"name"					=> __('Before','visual-builder'),
   		"type"					=> "radio",
    	"options"				 => array(
										""		=>	__('Default','visual-builder'),
										"none"	=>	__('None','visual-builder'),
										"text"	=>	__('Show / Custom Text','visual-builder'),
									 ),		
  	];  
	
	$option['before_text']=
	[
		"name"					=> __('Custom Before Text','visual-builder'),
   		"type"					=> "text",
   		"child_or_fold"			=> ['text'=>'before_type'],
		
		
  	];  	
	
	$option['icon_type']=
	[
		"name"					=> __('Icon','visual-builder'),
   		"type"					=> "radio",
    	"options"				 => array(
										""		=>	__('Default','visual-builder'),
										"none"	=>	__('None','visual-builder'),
										"icon"	=>	__('Icon / Custom Icon','visual-builder'),
									 ),
  	];
	
	
	$option['icon']=
	[
		"name"					=> __('Custom Icon','visual-builder'),
   		"type"					=> "icon",
   		"child_or_fold"			=> ["icon"=>"icon_type"],
  	];
	
	$control['product_meta']=$option;
  	 return $control; 
} 
}
 
 