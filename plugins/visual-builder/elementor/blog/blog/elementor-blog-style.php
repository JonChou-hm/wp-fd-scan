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
	
																	Title Box Style
																			
	*//////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////
 	vb_tbox_style_elementor($this,$tab,$view_all);
	/*****************************************************************************************************************************************************
	******************************************************************************************************************************************************
	
																	Image Style
																			
	*//////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////
 
 	$image_style = vb_image_style_elementor();
	unset($image_style['image_style_heading']);
	unset($image_style['image_align']); 
	unset($image_style['image_swap_style']); 

	if(vb_element_default('blog_image_stretch')==='ratio' ){
 		   	$image_style['image_ratio']['condition']['image_stretch']=['ratio',''];
 		   	$image_style['image_ratio_second']['condition']['image_stretch']=['ratio',''];
			$image_style['object_fit']['condition']['image_stretch']= ['height', 'ratio',''];
	}
	
	if(empty($second)){
		
  	unset($image_style['image_width_second']);
	unset($image_style['image_max_width_second']);
	unset($image_style['image_height_second']);
	unset($image_style["image_ratio_second"]);
	 
 	} 	
	$image_style['image_style_start']['condition']= ['image'=>'show'];
	vb_element_builder( $this,$image_style);	 	
	/*****************************************************************************************************************************************************
	******************************************************************************************************************************************************
	
																	Post Title Style
																			
	*////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////// 
	$post_title_style = vb_text_style_elementor(__('Post Title Style','visual-builder'),'title_','--vb-tl');
	unset($post_title_style['title_style_heading']);
	unset($post_title_style['title_align']); 
 	if(empty($second)){
  		 unset($post_title_style['title_typography_second']);
  	} 		
	
	$post_title_style['title_style_start']['condition']= ['post_title'=>'show'];
	vb_element_builder( $this,$post_title_style);	 	
	/*****************************************************************************************************************************************************
	******************************************************************************************************************************************************
	
																	Excerpt Style
																			
	*////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////// 
 	$excerpt_style =  vb_text_normal_style_elementor(__('Excerpt Style','visual-builder'),'excerpt_','--vb-ex');
	unset($excerpt_style['excerpt_style_heading']);
	unset($excerpt_style['excerpt_align']); 
	if(empty($second)){
	 	unset($excerpt_style['excerpt_typography_second']);
	} 	
	$excerpt_style['excerpt_style_start']['condition']= ['excerpt'=>'show'];
	vb_element_builder( $this,$excerpt_style);	
 
/*************************************************************************************************************************************************************************
	--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
																		Meta Style
	--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
	**************************************************************************************************************************************************************************/
 	$meta_style = vb_meta_style_elementor();
	$meta_style['meta_style_start']['condition']= ['post_meta'=>'show'];
 	unset($meta_style['meta_align']);
	if(empty($second)){
 		unset($meta_style['meta_typography_second']);
  	} 	
	vb_element_builder( $this,$meta_style);
	/*****************************************************************************************************************************************************
	******************************************************************************************************************************************************
	
																	Read More Style
																			
	*//////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////  
	$read_more_style =  vb_button_style_elementor(__('Read More Style','visual-builder'),'read_more_','--vb-read');
	unset($read_more_style['read_more_style_heading']); 
	unset($read_more_style['read_more_align']); 
	unset($read_more_style['read_more_between']); 
	unset($read_more_style['read_more_icon_color']); 
	unset($read_more_style['read_more_icon_hover_color']); 
	unset($read_more_style['read_more_icon_space']); 
	unset($read_more_style['read_more_icon_size']); 
 	$read_more_style['read_more_style_start']['condition']= ['read_more'=>'show'];
	
	if(empty($second)){
  		unset($read_more_style['read_more_typography_second']);
  	} 	
	vb_element_builder( $this,$read_more_style);
 	/*****************************************************************************************************************************************************
	******************************************************************************************************************************************************
	
																	Badge Style
																			
	*//////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////  
	$category_style =  vb_button_style_elementor(__('Category Style','visual-builder'),'category_','--vb-category');
	unset($category_style['category_style_heading']); 
	unset($category_style['category_align']); 
	unset($category_style['category_between']); 
	unset($category_style['category_icon_color']); 
	unset($category_style['category_icon_hover_color']); 
	unset($category_style['category_icon_space']); 
	unset($category_style['category_icon_size']); 
	unset($category_style['category_shadow']); 
	unset($category_style['category_hover_shadow']); 
	unset($category_style['category_border']); 
	unset($category_style['category_hover_border']); 
	unset($category_style['category_typography_second']); 
 	$category_style['category_style_start']['condition']= ['category_badge'=>'show'];
	 
 	vb_element_builder( $this,$category_style);
  
	/*****************************************************************************************************************************************************
	******************************************************************************************************************************************************
	
																		Pagination Style
																			
	*//////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////
	if(!empty($pagination)){
		$pagination_style =  vb_button_height_style_elementor(__('Pagination Style','visual-builder'),'pagination_','--vb-pagination');
		
		unset($pagination_style['pagination_style_heading']); 
		unset($pagination_style['pagination_typography_second']); 
	 
 		vb_element_builder( $this,$pagination_style);
 	}
	
 	vb_element_builder( $this,vb_global_style_elementor());
	