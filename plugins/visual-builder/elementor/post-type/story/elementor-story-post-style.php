<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit; // Exit if accessed directly.
}
/*****************************************************************************************************************************************************
******************************************************************************************************************************************************

																Elementor Blog Style 
																		
*//////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////

	/*****************************************************************************************************************************************************
	******************************************************************************************************************************************************
	
																	Image Style
																			
	*//////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////s
	$image_style = vb_image_style_elementor(true);
	unset($image_style['image_style_heading']);
	unset($image_style['image_align']); 
 	unset($image_style['image_width_second']); 
 	unset($image_style['image_max_width_second']); 
 	unset($image_style['image_stretch']); 
 	unset($image_style['image_height']); 
 	unset($image_style['image_height_second']); 
 	unset($image_style['image_ratio']); 
 	unset($image_style['image_ratio_second']); 
 	unset($image_style['object_fit']); 
 	unset($image_style['object_position']); 
 
	unset($image_style['image_swap_style']); 
    
 	$image_style['image_box_style']['options']['image_border']['options']= vb_border_gradient_mini_elementor("image_border","--vb-img");
	$image_style['image_box_style']['options']['image_hover_border']['options']=  vb_border_gradient_mini_elementor("image_hover_border","--vb-img-hv");
	 	
  
 	vb_element_builder( $this,$image_style);	 	
	/*****************************************************************************************************************************************************
	******************************************************************************************************************************************************
	
																	Post Title Style
																			
	*////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////// 
	$post_title_style = vb_text_style_elementor(__('Post Title Style','visual-builder'),'title_','--vb-tl');
	unset($post_title_style['title_style_heading']);
	unset($post_title_style['title_align']); 
	unset($post_title_style['title_typography_second']);
	$post_title_style['title_style_start']['condition']= ['post_title'=>'show'];
	vb_element_builder( $this,$post_title_style);	 	
	 