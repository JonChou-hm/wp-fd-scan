<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit; // Exit if accessed directly.
}
/*************************************************************************************************************************************************************************
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
 																	Blog Meta Options
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
**************************************************************************************************************************************************************************/  
if( ! function_exists( 'vb_blog_meta_options' ) ) {
add_filter('vb_control_options', 'vb_blog_meta_options');
function vb_blog_meta_options($control) { 
	 
	$option['type']=
	[
		"name"					=> __('Type','visual-builder'),
   		"type"					=> "radio",
   		"default"					=> "author",
   		"options"				=> array(
										'author'		=>__('Author','visual-builder'),
										'category'		=>__('Category','visual-builder'),
										'tag'		=>__('Tags','visual-builder'),
										'date'			=>__('Date','visual-builder'),
										'time'			=>__('Time','visual-builder'),
 										'comments'		=>__('Comments','visual-builder'),
 		
									),
 	];
 
 
/*************************************************************************************************************************************************************************
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
 																	Avatar
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
**************************************************************************************************************************************************************************/  
	$option['avatar']=
	[
		"name"					=> __('Avatar','visual-builder'),
   		"type"					=> "radio",
   		"options"				=> array(
				""			=>__('Default','visual-builder'),
				"show"	=>	__('Show','visual-builder'),		
				"hide"	=>	__('Hide','visual-builder'),
 		),
					 
   		"child_or_fold"				 => array("author"=>"type"),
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
   		"placeholder"			=> "1", 
   		"child_or_fold"			=> array("category"=>"type","tag"=>"type"),
   	];
	 
	 
  	$option['taxonomy_separator']= [
		"name"					=> __('Separator Between','visual-builder'),
   		"type"					=> "radio",
   		"child_or_fold"			=> array("category"=>"type","tag"=>"type"),
   		"options"				=> 'separator',	
  
  	]; 
	 
/*************************************************************************************************************************************************************************
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
 																	Date Format
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
**************************************************************************************************************************************************************************/  
	$option['date_format']=
	[
		"name"					=> __('Date Format','visual-builder'),
   		"type"					=> "select",
   		 
   		"child_or_fold"			=> array("date"=>"type"),
		"options"				=>  array(	
										""			=>__('Default','visual-builder'),
										"1"			=>__('February 1, 2025 (F j, Y)','visual-builder'),
										"2"			=>__('2025-02-01 (Y-m-d)','visual-builder'),
										"3"			=>__('02/01/2025 (m/d/Y)','visual-builder'),
										"4"			=>__('01/02/2025 (d/m/Y)','visual-builder'),
										"data_format"	=>__( 'General Settings WordPress','visual-builder'),
										"custom"	=>__('Custom','visual-builder'),
 		) 
  	];
 
  	$option['date_format_custom']=
	[
		"name"					=> __('Custom Date Format','visual-builder'),
   		"type"					=> "text",
   		"description"			 => __('Use the letters: l D d j S F m M n Y y','visual-builder'),
   		"placeholder"			=> "F j, Y", 
   		"child_or_fold"			=> array("custom"=>"date_format"),
   	];
 

/*************************************************************************************************************************************************************************
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
 																	Time Format
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
**************************************************************************************************************************************************************************/  
	$option['time_format']=
	[
		"name"					=> __('Time Format','visual-builder'),
   		"type"					=> "select",
   		 
   		"child_or_fold"			=> array("time"=>"type"),
		"options"				=>  array(	
										""			=>__('Default','visual-builder'),
										"1"			=>__('4:21 pm (g:i a)','visual-builder'),
										"2"			=>__('4:21 PM (g:i A)','visual-builder'),
										"3"			=>__('16:21 (H:i)','visual-builder'),
										"time_format"	=>__( 'General Settings WordPress','visual-builder'),
 										"custom"			=>__('Custom','visual-builder'),
 		) 
  	];
 
  	$option['time_format_custom']=
	[
		"name"					=> __('Custom Time Format','visual-builder'),
   		"type"					=> "text",
   		"description"			 => __('Use the letters: g G H i a A','visual-builder'),
		 
   		"placeholder"			=> "g:i a",
   		"child_or_fold"			=> array("custom"=>"time_format"),
   	];
 
/*************************************************************************************************************************************************************************
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
 																	Time Format
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
**************************************************************************************************************************************************************************/  
	$option['comments_format']=
	[
		"name"					=> __('Comments Format','visual-builder'),
   		"type"					=> "switcher",
		"child_or_fold"			=> array("comments"=>"type"),
	  
  	];
 

  	$option['no_comments']=
	[
		"name"					=> __('No Comments','visual-builder'),
   		"type"					=> "text",
    	"placeholder"			=> __('No Comments','visual-builder'),
   		"child_or_fold"			=> 'comments_format',
   	];
 
	
  	$option['one_comment']=
	[
		"name"					=> __('1 Comment','visual-builder'),
   		"type"					=> "text",
    	"placeholder"			=> __('1 Comment','visual-builder'),
   		"child_or_fold"			=> 'comments_format',
   	];
 
	
  	$option['comments']=
	[
		"name"					=> __('Comments','visual-builder'),
   		"type"					=> "text",
    	"placeholder"			=> __('% Comments','visual-builder'),
   		"child_or_fold"			=> 'comments_format',
   	];
 
	
	$option['comments_off']=
	[
		"name"					=> __('Comments Off','visual-builder'),
   		"type"					=> "text",
    	"placeholder"			=> __('Comments Off','visual-builder'),
   		"child_or_fold"			=> 'comments_format',
		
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
   		"child_or_fold"			=> array('text'=>'before_type'),
		
		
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
   		"child_or_fold"			=> array("icon"=>"icon_type"),
  	];
 
	
	$control['blog_meta']=$option;
  	 return  $control; 

} 
}
 