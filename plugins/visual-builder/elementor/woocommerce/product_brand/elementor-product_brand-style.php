<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit; // Exit if accessed directly.
}
/*****************************************************************************************************************************************************
******************************************************************************************************************************************************

																Elementor Product Style 
																		
*//////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////
 
	/*****************************************************************************************************************************************************
	******************************************************************************************************************************************************
	
																	Title Box Style
																			
	*//////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////

	vb_tbox_style_elementor($this,'','');
	/*****************************************************************************************************************************************************
	******************************************************************************************************************************************************
	
																	Image Style
																			
	*//////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////  


	$image_style = vb_image_style_elementor();
	unset($image_style['image_style_heading']);
	unset($image_style['image_align']); 
	unset($image_style['image_swap_style']); 
	$image_style['image_style_start']['condition']= ['image'=>'show'];
	vb_element_builder( $this,$image_style);	 	
	/*****************************************************************************************************************************************************
	******************************************************************************************************************************************************
	
																	Brand Title Style
																			
	*////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////// 
	
 	$brand_title_style = vb_text_style_elementor(__('Brand Title Style','visual-builder'),'title_','--vb-tl');

	unset($brand_title_style['title_style_heading']);
	unset($brand_title_style['title_align']); 
	unset($brand_title_style['title_style_end']); 

 
 	$brand_title_style["title_count_color"]=
	[
		"label"					=> __('Brand Count Color','visual-builder'),
		"type"					=> "color",
		"css"					=> "--vb-tl-count-cr",
		'separator'				=> 'before',
		'condition'				=>  ['brand_title'=>'show'],
 	]; 	

	$typography_count=vb_typography_elementor("title_count_", "--vb-tl-count");
	unset($typography_count['title_count_line_height']);
	unset($typography_count['title_count_font_style']);
	unset($typography_count['title_count_text_transform']);
 	unset($typography_count['title_count_word_spacing']);
 	
									 
	$brand_title_style["title_count_typography"]=
	[
		"label"					=> __('Brand Count Typography','visual-builder'),
		"type"					=> "popover",
		"condition"				=> ['brand_title'=>'show'],
  		"options"				=> $typography_count,
		"preview"				=> true,
	]; 

	$typography_count_second=vb_typography_second_elementor("title_count_", "--vb-tl-count");
	unset($typography_count_second['title_count_line_height']);
	unset($typography_count_second['title_count_font_style']);
	unset($typography_count_second['title_count_text_transform']);
 	unset($typography_count_second['title_count_word_spacing']);
 								 
	$brand_title_style["title_count_typography_second"]=
	[
		"label"					=> __('Category Count Typography','visual-builder').' '.__('in Second Layout','visual-builder'),
		"type"					=> "popover",
		"condition"				=> ['brand_title'=>'show','layout!' =>["start","top","end","center"]],
  		"options"				=> $typography_count_second,
		"preview"				=> true,
	]; 
		
 	$brand_title_style["title_style_end"]= 
	[
 		"type"					=> "section_end",
	];	
		
 	vb_element_builder( $this,$brand_title_style);	 	
 
 	vb_element_builder( $this,vb_global_style_elementor());
