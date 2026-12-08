<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit; // Exit if accessed directly.
}
/*****************************************************************************************************************************************************
******************************************************************************************************************************************************

																Product Style 
																		
*//////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////
	
	/*****************************************************************************************************************************************************
	******************************************************************************************************************************************************
	
																	Box Style 
																			
	*//////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////
	$option['tab_group'][ __('Box Style','visual-builder')]=[];
	$option['box_style']=
	[
		"name"					=>  __('Box Style','visual-builder'),
   		"type"					=> "total_control",
		"preview"				=> 	true,
		"prefix"				=> 	'',
 		"group"					=>  __('Box Style','visual-builder'),
  		"options"				=> "box_normal_style", 
		"default"				=>  '',
 		
	];	    
   	$option['box_style']["change_options"]['box']['options']=['boxed-content'=>__('Boxed Content','visual-builder')];
	
 	if(vb_element_default('product_box')!=='none' ){
 		$option['box_style']["change_options"]['box_style']['or_fold']=[''=>'box'];
 	} 
 
	/*****************************************************************************************************************************************************
	******************************************************************************************************************************************************
	
																	Item Style 
																			
	*//////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////
	$option['item_box_style']=
	[
		"name"					=>  __('Item Style','visual-builder'),
   		"type"					=> "total_control",
		"preview"				=> 	true,
		"prefix"				=> 	'',
 		"group"					=>  __('Box Style','visual-builder'),
  		"options"				=> "item_style", 
		"default"				=> 	'',
 		"remove_options"		=>  array( 'between'),
 		
	];	      
	if(empty($second)){
		$option['item_box_style']['remove_options'][]='item_box_second';
		$option['item_box_style']['remove_options'][]='item_style_second';
 	}
	
 
	if(vb_element_default('product_item_box')!=='none'){
 		$option['item_box_style']["change_options"]['item_style']=['or_fold'=> [''=>'item_box']];
 	} 
	if(vb_element_default('product_item_box')=='boxed'){
	   	$option['item_box_style']["change_options"]['item_style']['change_options']['item_offset']['or_fold']=[''=>'item_box'];
	}
	if(vb_element_default('product_item_box')=='details-boxed-2'){
	   	$option['item_box_style']["change_options"]['item_style']['change_options']['item_details_offset']['or_fold']=[''=>'item_box'];
	}
	
	/*****************************************************************************************************************************************************
	******************************************************************************************************************************************************
	
																	Title Box Style
																			
	*//////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////
	$option['tab_group'][__('Title Box Style','visual-builder')]=
	[
		"or_fold"			=> [
									['isset'=>'tbox_text'],
									['isset'=>'tab'],
									['isset'=>'view_all']
								],
	];
	$option['tbox_style']=
	[
		"type"					=> "total_control",
		"preview"				=> 	true,
		"group"					=>  __('Title Box Style','visual-builder'),
		"options"				=> "tbox_style", 
	];	 
	  
    $option['tbox_style']['remove_options']=['tab_style','view_all_style'];
 
 	/*****************************************************************************************************************************************************
	******************************************************************************************************************************************************
	
																	Image Style
																			
	*//////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////
	$option['tab_group'][__('Image Style','visual-builder')]=[
		 'or_fold'=>['show'=>'image'],
	];
	$option['image_style']=
	[
   		"name"					=> __('Image Style','visual-builder'),
  		"type"					=> "total_control",
		"preview"				=> 	true,
  		"options"				=> "image_style", 
   		"group"					=> __('Image Style','visual-builder'),
   		"remove_options"		=> [
										'image_style_start',  
										'image_style_end',  
 										'image_align',  
   									],
		
		 
   	];	
 	if(vb_element_default('product_brand_image_stretch')==='ratio' ){
		$option['image_style']["change_options"]['image_ratio']['or_fold']= ['empty'=>'image_stretch'];
		$option['image_style']["change_options"]['object_fit']['or_fold']= ['empty'=>'image_stretch'];
 	}
	/*****************************************************************************************************************************************************
	******************************************************************************************************************************************************
	
																	Category Title Style
																			
	*//////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////  
  	$option['post_title_style']=
	[
  		"name"					=>  __('Category Title Style','visual-builder'),
   		"prefix"				=> "title_", 
  		"type"					=> "total_control",
		"preview"				=> 	true,
  		"group"					=>  __('Category Title Style','visual-builder'),
   		"options"				=> "text_style", 
   		"remove_options"		=>[
 										'title_style_start',
 										'title_style_end',
 										'title_space',
										'title_align'
									], 
  	];	  
	
	$option['tab_group'][__('Category Title Style','visual-builder')]=[
		 'or_fold'=>['show'=>'category_title'],
	];
  	$option['post_title_style']['change_options']['title_color']['type']= 'gradient_color';	
	$option['post_title_style']['change_options']['title_hover_color']['type']= 'gradient_color';	

	/*****************************************************************************************************************************************************
	******************************************************************************************************************************************************
	
																	Category Title Count
																			
	*////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////// 
	$option['title_count_style_start']= 
	[
 		"type"					=> 'start',
		"or_fold"					=> ['show'=>'category_count'],
  		"group"					=>  __('Category Title Style','visual-builder'),
  	];	
	 
	$option['title_count_heading']= 
	[
		"name"					=>  __('Count Style','visual-builder'),
		"type"					=> "heading",
  		"group"					=>  __('Category Title Style','visual-builder'),
  	];	

	$option['title_count_color']= [
		"name"					=> __('Count Color','visual-builder'),
   		"type"					=> "color",
  		"preview"				=> true,
  		"group"					=>  __('Category Title Style','visual-builder'),
		"color_picker"		 	=>  true,	
  	]; 	
	
	$option['title_count_typography']=
	[
		"name"					=> __('Typography','visual-builder'),
   		"type"					=> "popover",
  		"preview"				=> true,
  		"side_full_width"			=> true,
  		"options"				=>  'typography',
  		"group"					=>  __('Category Title Style','visual-builder'),
  		"remove_options"		=>  array(
										'font_family',
										'line_height',
										'font_style',
										'text_transform',
										'letter_spacing',
										'word_spacing',
										'text_decoration'
									),
		 
   	];	
	$option['title_count_typography_second']=
	[
		"name"					=> __('Typography','visual-builder').' '.__('in Second Layout','visual-builder'),
   		"type"					=> "popover",
  		"preview"				=> true,
  		"side_full_width"			=> true,
  		"options"				=>  'typography',
		'or_unfold' => ['start'=>"layout",'top'=>"layout",'end'=>"layout",'center'=>"layout"],
  		"group"					=>  __('Category Title Style','visual-builder'),
  		"remove_options"		=>  array(
										'font_family',
										'line_height',
										'font_style',
										'text_transform',
										'letter_spacing',
										'word_spacing',
										'text_decoration'
									),
		 
   	];	
	
	$option['title_count_style_end']= 
	[
 		"type"					=> 'end',
  		"group"					=>  __('Category Title Style','visual-builder'),
		"or_fold"				=> ['show'=>'category_count']
   		 
  	];	
	 