<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit; // Exit if accessed directly.
}
/*****************************************************************************************************************************************************
******************************************************************************************************************************************************

																Blog Style 
																		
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
																		
	if(vb_element_default('blog_box')!=='none' ){

		$option['box_style']["change_options"]['box_style']['or_fold']= [''=>'box'];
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
 		"remove_options"		=>  array('between'),
  		
	];	      
	if(empty($second)){
		$option['item_box_style']['remove_options'][]='item_box_second';
		$option['item_box_style']['remove_options'][]='item_padding_second';
 	} 																		
 
 	$option['item_box_style']["change_options"]['item_box']['or_unfold']= ['center'=>'layout' ,'glider_center'=>'layout'];

	if(vb_element_default('blog_item_box')!=='none' ){
 		$option['item_box_style']["change_options"]['item_box_style']['or_fold']= [''=>'item_box'];
 	}
	if(vb_element_default('blog_item_box')=='boxed'){
	   	$option['item_box_style']["change_options"]['item_style']['change_options']['item_offset']['or_fold']=[''=>'item_box'];
	}
	if(vb_element_default('blog_item_box')=='details-boxed-2'){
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
	  
	if(empty($tab)){
		$option['tbox_style']['remove_options']=array('tab_style');
	}
	if(empty($view_all)){
		$option['tbox_style']['remove_options']=array('view_all_style');
	}
	if(empty($tab) && empty($view_all)){
		$option['tbox_style']['remove_options']=array('tab_style','view_all_style');
	}
	
	 
	/*****************************************************************************************************************************************************
	******************************************************************************************************************************************************
	
																	Image Style
																			
	*//////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////
 	$option['image_style']=
	[
   		"name"					=> __('Image Style','visual-builder'),
  		"type"					=> "total_control",
		"preview"				=> 	true,
  		"options"				=> "image_style", 
   		"group"					=> __('Image Style','visual-builder'),
   		"remove_options"		=> array(
 										'image_align',  
   									),
	];	


	if(empty($second)){
		$option['image_style']['remove_options'][]='image_width_second';
		$option['image_style']['remove_options'][]='image_max_width_second';
		$option['image_style']['remove_options'][]='image_height_second';
		$option['image_style']['remove_options'][]='image_ratio_second';
 	}
	if(vb_element_default('blog_image_stretch')==='ratio' ){
 		   	$option['image_style']["change_options"]['image_ratio']['or_fold']= ['empty'=>'image_stretch','ratio'=>'image_stretch'];
  		   	$option['image_style']["change_options"]['object_fit']['or_fold']= ['empty'=>'image_stretch'];
 	}
	/*****************************************************************************************************************************************************
	******************************************************************************************************************************************************
	
																	Post Title Style
																			
	*////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////// 
  	$option['post_title_style']=
	[
  		"name"					=>  __('Post Title Style','visual-builder'),
   		"prefix"				=> "title_", 
  		"type"					=> "according",
		"preview"				=> 	true,
  		"group"					=>  __('Content Style','visual-builder'),
   		"options"				=> "text_style", 
   		"remove_options"		 => array(
 										'title_style_heading',
										'title_space',
										'title_align'
									), 
  	];	  
	if(empty($second)){
		$option['post_title_style']['remove_options'][]='title_typography_second'; 
 	}
	$option['title_style']['change_options']['title_color']['type']= 'gradient_color';	
	$option['title_style']['change_options']['title_hover_color']['type']= 'gradient_color';	
	/*****************************************************************************************************************************************************
	******************************************************************************************************************************************************
	
																	Excerpt Style
																			
	*//////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////  
  	$option['excerpt_style']=
	[
  		"name"					=>  __('Excerpt Style','visual-builder'),
   		"prefix"				=> "excerpt_", 
  		"type"					=> "according",
		"preview"				=> 	true,
  		"group"					=>  __('Content Style','visual-builder'),
   		"options"				=> "text_normal_style", 
   		"remove_options"		 => array(
										'excerpt_style_heading',
										'excerpt_align',
										'excerpt_text_stroke'
									), 
  	];	
if(empty($second)){
		$option['excerpt_style']['remove_options'][]='excerpt_typography_second'; 
 	}
	/*****************************************************************************************************************************************************
	******************************************************************************************************************************************************
	
																	Meta Style
																			
	*//////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////  
	$option['meta_style']=
	[
		"name"					=> __('Meta Style','visual-builder'),
		"type"					=> "according",
		"preview"				=> 	true,
		"group"					=>  __('Content Style','visual-builder'),
		"options"				=> "meta_style", 
		"remove_options"		=> array("meta_style_heading"), 
	];	
if(empty($second)){
		$option['meta_style']['remove_options'][]='meta_typography_second'; 
  	}
	/*****************************************************************************************************************************************************
	******************************************************************************************************************************************************
	
																	Read More Style
																			
	*//////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////  
	 
 	$option['read_more_style']=
	[
		"name"					=>  __('Read More Style','visual-builder'),
		"type"					=> "according",
		"preview"				=> 	true,
		"prefix"				=> 	'read_more_',
		"group"					=>  __('Content Style','visual-builder'),
		"options"				=> "button_style", 
		"remove_options"		=> array(
										"read_more_style_heading",
										"read_more_align",
										"read_more_between",
										"read_more_icon_color",
										"read_more_icon_hover_color",
										"read_more_icon_position",
										"read_more_icon_space",
										"read_more_icon_size"
									), 
	];	 
	if(empty($second)){
		$option['read_more_style']['remove_options'][]='read_more_typography_second'; 
  	}
	/*****************************************************************************************************************************************************
	******************************************************************************************************************************************************
	
																	Badge Style
																			
	*//////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////  
	 
	$option['category_style']=
	[
			"name"					=>  __('Category Style','visual-builder'),
			"type"					=> "according",
			"preview"				=> 	true,
			"prefix"				=> 	'category_',
			"group"					=>  __('Content Style','visual-builder'),
			"options"				=> "button_style", 
			"remove_options"		=> array(
											"category_style_heading",
											"category_align",
											"category_between",
											"category_icon_color",
											"category_icon_hover_color",
											"category_icon_position",
											"category_icon_space",
											"category_icon_size",
											"category_shadow",
											"category_border",
											"category_hover_shadow",
											"category_hover_border",
											"category_typography_second",
										), 
   	];	 
	/*****************************************************************************************************************************************************
	******************************************************************************************************************************************************
	
																		Pagination Style
																			
	*//////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////
	if(!empty($pagination)){
 		$option['tab_group'][__('Pagination Style','visual-builder')]=
		[
			"or_fold"	=> array(
							"load_more"		=>'pagination_type',
							"page_numbers"	=>'pagination_type'
							),
		];			
 	 
 		$option['pagination_style']=
		[
			"name"					=>  __('Pagination Style','visual-builder'),
			"type"					=> "total_control",
			"preview"				=> 	true,
			"prefix"				=> 	'pagination_',
			"group"					=>  __('Pagination Style','visual-builder'),
			"options"				=> "button_height_style", 
			"remove_options"		=> ['pagination_style_heading','pagination_icon_position','pagination_typography_second'], 
		 
  	 	];	
	}