<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit; // Exit if accessed directly.
}
/*************************************************************************************************************************************************************************
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
 																	Single Blog Category Options
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
**************************************************************************************************************************************************************************/  
if( ! function_exists( 'vb_single_blog_category_options' ) ) {
add_filter('vb_element_options_vb_single_blog', 'vb_single_blog_category_options');
function vb_single_blog_category_options($global) {
 	 
	$global['single_blog_category'] = 
	[
		'name'					=> 	__('Single Blog Category','visual-builder'),
 		'img'					=>  VISUALBUILDER_DIR.'framework/assets/image/element/blog/single_blog_category.png',
 		'type'					=>  'element',
		'group'					=>__( 'Blog', 'visual-builder' ), 
   	]; 
	
 	$option=[]; 
 
	$option['blog_category_label_type']=
	[
		"name"					=> __('Label','visual-builder'),
   		"type"					=> "radio",
  		"default"				=>  vb_element_default('blog_category_label_type'),
  		"none"					=> "hide",
     	"options"				=> array(
 										"text" 				=> __('Show','visual-builder'),
 										"hide" 			=> __('Hide','visual-builder'),
  									),
  	];
 
 	$option['blog_category_label_text']=
	[
		"name"					=> __('Label Text','visual-builder'),
   		"or_fold"				=>  array("text"  => "blog_category_label_type"),
    	"type"					=> "text",
   		"input_width"			=> "100%",
  		"placeholder"				=>  vb_translate_default('category'),
   	];
	
 	$option['blog_category_plural_label_text']=
	[
		"name"					=> __('Plural Label Text','visual-builder'),
   		"or_fold"				=>  array("text"  => "blog_category_label_type"),
    	"type"					=> "text",
   		"input_width"			=> "100%",
  		"placeholder"				=>  vb_translate_default('categories'),
   	];
		
  	$option['icon_type']=
	[
		"name"					=> __('Icon Type','visual-builder'),
  		"default"				=>  vb_element_default('blog_category_icon_type'),
  		"type"					=> "radio",
  		"none"					=> "none",

		
     	"options"				=> array(
 										"none" 			=> __('None','visual-builder'),
 										"icon"			=> __('Icon','visual-builder'),
  									),
   	];
  
 
 	$option['icon']=
	[
		"name"					=> __('Icon','visual-builder'),
   		"type"					=> "icon",
		"or_fold"				=>  array("icon"  => "icon_type"),
	];
	

  	$option['taxonomy_separator']= [
		"name"					=> __('Separator Between','visual-builder'),
   		"type"					=> "radio",
    	"options"				=> 'separator',

  
  	]; 
/*************************************************************************************************************************************************************************
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
 																	Layout
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
**************************************************************************************************************************************************************************/
 	$option['taxonomy_display']=
	[
		"name"					=> __('View','visual-builder'),
		"type"					=> "radio",
		"group"					=>  __('Layout','visual-builder'),
		"default"				=>  'stacked',
		"options"				=>   array(
 											'stacked'	=>__('Stacked','visual-builder'),
											'table'		=>__('Table','visual-builder'),
										),
	];
	foreach (vb_repsonsive_array() as $id =>$responsive) {
		$option['taxonomy_align'.$id]=
		[
			"name"					=> __('Alignment','visual-builder'),
			"type"					=> "choose",
			"preview"				=> true,
			"responsive"			=> $responsive,
			"group"					=>  __('Layout','visual-builder'),
			"options"				=>   'text_align',
		];
	   
	   
		$option['taxonomy_between'.$id]=
		[
				"name"					=> __('Space Between','visual-builder'),
				"type"					=> "number",
				"preview"				=> true,
				"unit"					=> 'px',
				"responsive"			=> $responsive,
				"group"					=>  __('Layout','visual-builder'),
				"range"					=> true,
				"max"					=> '100',
				"size_picker"					=> 'space_size',
		];	
			 
	 }
/*************************************************************************************************************************************************************************
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
 																	Label Style
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
**************************************************************************************************************************************************************************/
 	$option['tab_group'][__('Label Style','visual-builder')]=
	[
		"or_fold"			=> array(
										"text"=>'blog_category_label_type',
										"icon"=>'icon_type',
 									),
 	];

	$or_fold_icon= array('or_fold'=>array('icon'=>'icon_type'));
	$option['label_style']=
	[
			"name"					=> __('Label Style','visual-builder'),
			"type"					=> "total_control",
			"group"					=> __('Label Style','visual-builder'),
			"prefix"				=> 'label_',
			"options"				=> 'button_normal_style',
			"remove_options"		=> array(
											'label_style_start',
											'label_style_end',
											'label_space',
											'label_align',
											'label_between',
											'label_height',
											'label_icon_position', 
										),
			"change_options"		=> array(
											'label_icon_color'			=>$or_fold_icon,
											'label_icon_space'			=>$or_fold_icon,
											'label_icon_space_tablet'	=>$or_fold_icon,
											'label_icon_space_mobile'	=>$or_fold_icon,
 											'label_icon_size'			=>$or_fold_icon,
											'label_icon_size_tablet'	=>$or_fold_icon,
											'label_icon_size_mobile'	=>$or_fold_icon,
										),
										
 	];
   
/*************************************************************************************************************************************************************************
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
 																	Category Style
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
**************************************************************************************************************************************************************************/
	
	$option['taxonomy_style']=
	[
			"name"					=> __('Category Style','visual-builder'),
			"type"					=> "total_control",
			"group"					=> __('Category Style','visual-builder'),
			"prefix"				=> 'taxonomy_',
			"options"				=> 'button_style',
			"remove_options"		=> array(
											'taxonomy_style_start',
											'taxonomy_style_end',
											'taxonomy_space',
											'taxonomy_align',
											'taxonomy_between',
 											'taxonomy_icon_color', 
 											'taxonomy_icon_hover_color', 
 											'taxonomy_icon_position', 
 											'taxonomy_icon_size', 
 											'taxonomy_icon_space', 
										),
  	]; 
	   
 
	$option['element']=
	[
  		"type"					=> "total_control",
		"preview"				=> 	true,
  		"options"				=> "element", 
  	];	
	 
	 
	$global['single_blog_category']['options']=$option;
     return $global;
} 
}
  /*************************************************************************************************************************************************************************
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
 																		Single Blog Category Preview
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
**************************************************************************************************************************************************************************/
if( ! function_exists( 'vb_single_blog_category_preview' ) ) {
add_filter('vb_element_preview_single_blog_category', 'vb_single_blog_category_preview');
 function vb_single_blog_category_preview( $args=array() ) {
	extract(vb_extract($args)); 
	
	$data=is_array($data)?$data:array();
	
  	vb_taxonomy('preview',$data,'blog_category','category','categories'); 

  
 
 
}
}
 
 /*************************************************************************************************************************************************************************
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
 																		Single Blog Category Config
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
**************************************************************************************************************************************************************************/
if( ! function_exists( 'vb_single_blog_category_config' ) ) {
add_filter('vb_element_single_blog_category', 'vb_single_blog_category_config');
 function vb_single_blog_category_config( $args=array() ) {
	extract(vb_extract($args)); 
 	$data=is_array($data)?$data:array();
	wp_reset_postdata();	
   	vb_taxonomy('category',$data,'blog_category','category','categories'); 
	wp_reset_postdata();	
   
}
}
 
 