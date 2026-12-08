<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit; // Exit if accessed directly.
}
/*************************************************************************************************************************************************************************
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
 																	Nav Cart - Product
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
**************************************************************************************************************************************************************************/ 
/*************************************************************************************************************************************************************************
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
 																	Prouct Image
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
**************************************************************************************************************************************************************************/  
	 
 
	$option['product_item_start']= 
	[
		"name"					=>   __('Product Item Style','visual-builder'),
		"type"					=> "according_start",
 		"group"					=>  __('Products','visual-builder'),
  		
  	];		
			
	$option['layout_align']=
	[
		"name"					=> __('Image Vertical','visual-builder'),
		"type"					=> "choose",
		"preview"				=> true,
 		"group"					=>  __('Products','visual-builder'),
 		"options"				=>   array(
											''				=> 'none',		
											'start'				=> 'align-item-top',		
											'center'			=> 'align-item-center',
											'end'				=> 'align-item-bottom',
										),
	];		
			
			
	$option['between']=
	[
			"name"					=> __('Space Between','visual-builder'),
			"type"					=> "number",
			"preview"				=> true,
			"unit"					=> 'px',
			"range"					=> true,
			"max"					=> '100',
 		"group"					=>  __('Products','visual-builder'),
			
 	];	
	$option['between_border']=
	[
 		"name"				=>  __('Between Border','visual-builder'),
  		"type"					=> "popover",
		"preview"				=> 	true,
		"side_full_width"				=> 	true,
 		"group"					=>  __('Products','visual-builder'),
  		"options"				=> "border_mini", 
  	];	  
	$option['product_item_end']= 
	[
 		"group"					=>  __('Products','visual-builder'),
	
 		"type"					=> "according_end",
   		
  	];		
			
 
	
/*************************************************************************************************************************************************************************
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
 																	Prouct Image
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
**************************************************************************************************************************************************************************/  
 
   
	
	 
	$option['image_style']=
	[
 		"name"					=>  __('Product Image Style','visual-builder'),
  		"type"					=> "total_control",
		"preview"				=> 	true,
  		"options"				=> "image_style", 
 		"group"					=>  __('Products','visual-builder'),
		"remove_options" 		=>  array('image_opacity','image_align','image_style_heading','image_hover_opacity','image_transition'),
 		"remove_responsive" 		=>  true,
  	];	
  	
/*************************************************************************************************************************************************************************
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
 																	Prouct Title
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
**************************************************************************************************************************************************************************/ 
 
	$option['product_content_start']= 
	[
		"name"					=>   __('Product Content Style','visual-builder'),
		"type"					=> "according_start",
 		"group"					=>  __('Products','visual-builder'),
  		
  	];	
 	$option['price_space']=
	[
		"name"					=> __('Price Space','visual-builder'),
		"type"					=> "size",
 		"unit"					=> [''=>'px','em'=>'em','%'=>'%' ],
 		"range"					=>  true,
 		"max"					=>  100,
 		"range_em"				=>  true,
 		"max_em"				=>  10,
 		"step_em"				=>  0.1,
 		"range_%"				=>  true,
 		"max_%"					=>  200,
 		"step_%"				=>  1,
 		"preview"				=> true,
		"group"					=>  __('Products','visual-builder'),
   	];	
  	$option['product_hover']=
	[
 		"type"					=> "hover",
		"preview"				=> 	true,
			"group"					=>  __('Products','visual-builder'),
 		"options"				=>  array( 
										'normal'					=> __('Normal','visual-builder'),		
										'hover'					=> __('Hover','visual-builder'),		
  								),	
	];	
		
 	foreach (vb_hover_array() as $id =>$hover) {
		$option['title_'.$id.'color']=
		[
			"name"					=> __('Product Title Color','visual-builder'),
			"type"					=> "color",
			"preview"				=> true,
			"group"					=>  __('Products','visual-builder'),
			"or_fold"				=> array(
											$hover => 'product_hover'
									) ,
		]; 
		$option['remove_'.$id.'color']=
		[
			"name"					=> __('Remove Product Color','visual-builder'),
			"type"					=> "color",
			"preview"				=> true,
			"group"					=>  __('Products','visual-builder'),
			"or_fold"				=> array(
											$hover => 'product_hover'
									) ,
		];  
	 
 	}
  
 	$option['price_color']=
	[
		"name"					=> __('Product Price Color','visual-builder'),
		"type"					=> "color",
		"preview"				=> true,
		"group"					=>  __('Products','visual-builder'),

	]; 
	
 	$option['quantity_color']=
	[
		"name"					=> __('Quantity Color','visual-builder'),
		"type"					=> "color",
		"preview"				=> true,
		"group"					=>  __('Products','visual-builder'),

	]; 
		
	$option['title_typography']=
	 [
		"name"				=> __('Product Title Typography','visual-builder'),
   		"type"				=> "popover",
  		"preview"			=> true,
  		"side_full_width"		=> true,
		"group"					=>  __('Products','visual-builder'),
  		"options"			=> 'typography_mini',
 
  	];	 
 	$option['remove_size']=
	[
		"name"					=> __('Remove Product Size','visual-builder'),
		"type"					=> "size",
 		"unit"					=> [''=>'px','em'=>'em','%'=>'%' ],
 		"range"					=>  true,
 		"max"					=>  100,
 		"range_em"				=>  true,
 		"max_em"				=>  10,
 		"step_em"				=>  0.1,
 		"range_%"				=>  true,
 		"max_%"					=>  200,
 		"step_%"				=>  1,
 		"preview"				=> true,
		"group"					=>  __('Products','visual-builder'),
  	];
	
	$option['price_typography']=
	 [
		"name"				=> __('Product Price Typography','visual-builder'),
   		"type"				=> "popover",
  		"preview"			=> true,
  		"side_full_width"		=> true,
		"group"				=>  __('Products','visual-builder'),
  		"options"			=> 'typography_mini',
   		"remove_options"		=> array('line_height'),

  	];		
	
	$option['quantity_typography']=
	 [
		"name"				=> __('Quantity Typography','visual-builder'),
   		"type"				=> "popover",
  		"preview"			=> true,
  		"side_full_width"		=> true,
		"group"					=>  __('Products','visual-builder'),
  		"options"			=> 'typography_mini',
   		"remove_options"		=> array('line_height'),
 
  	];		 
 	$option['product_content_end']= 
	[
 		"group"					=>  __('Products','visual-builder'),
	
 		"type"					=> "according_end",
   		
  	];		
			