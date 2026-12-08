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
	vb_tbox_style_elementor($this,$tab,$view_all);
	/*****************************************************************************************************************************************************
	******************************************************************************************************************************************************
	
																	Featured Image Style
																			
	*////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////// 
	if(!empty($featured_image)){
		vb_element_builder( $this,vb_featured_image_style_elementor());
	}	
	/*****************************************************************************************************************************************************
	******************************************************************************************************************************************************
	
																	Image Style
																			
	*////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////// 
	global $image_swap_default;
 	$image_swap_default=vb_element_default('product_image_swap');
	
	$image_style = vb_image_style_elementor();
	$image_swap_default='';
	unset($image_style['image_style_heading']);
	unset($image_style['image_align']); 
	$image_style['image_style_start']['condition']= ['image'=>'show'];

	if(vb_element_default('product_image_stretch')==='ratio' ){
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
	
	$image_style['object_fit']['condition']['image_stretch']= ['height', 'ratio',''];
 	vb_element_builder( $this,$image_style);
 	/*****************************************************************************************************************************************************
	******************************************************************************************************************************************************
	
																		Details Style
																			
	*//////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////   
 	$details_style =  vb_details_style_elementor();
   	vb_element_builder( $this,$details_style);		
	/*****************************************************************************************************************************************************
	******************************************************************************************************************************************************
	
																	Post Title Style
																			
	*////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////// 
 	$post_title_style = vb_text_style_elementor(__('Post Title Style','visual-builder'),'title_','--vb-tl');
	unset($post_title_style['title_style_heading']);
	unset($post_title_style['title_align']); 
	unset($post_title_style['title_space']); 
	if(empty($second)){
  		 unset($post_title_style['title_typography_second']);
  	} 		
		
	$post_title_style['title_style_start']['condition']= ['post_title'=>'show'];
	vb_element_builder( $this,$post_title_style);	 	
	/*****************************************************************************************************************************************************
	******************************************************************************************************************************************************
	
																	Price Style
																			
	*//////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////   
	$price_style = vb_price_style_elementor();
	unset($price_style['price_style_heading']);


	if(empty($second)){
  		 unset($price_style['price_style_second']);
  		 unset($price_style['price_typography_second']);
  		 unset($price_style['price_currency_typography_second']);
  		 unset($price_style['price_currency_typography_second']);
  		 unset($price_style['price_sale_typography_second']);
  		 unset($price_style['price_sale_currency_typography_second']);
  		 unset($price_style['price_regular_typography_second']);
  		 unset($price_style['price_regular_currency_typography_second']);

	}		
	$price_style['price_style_start']['condition']= ['price'=>'show'];
	vb_element_builder( $this,$price_style);	 	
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
	/*****************************************************************************************************************************************************
	******************************************************************************************************************************************************
	
																		Countdown Style
																			
	*//////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////   
 	$countdown_style =  vb_countdown_style_elementor();
	unset($countdown_style['countdown_align']); 
	if(empty($second)){

		unset($countdown_style['countdown_text_style']['options']['countdown_number_typography_second']); 
		unset($countdown_style['countdown_text_style']['options']['countdown_text_typography_second']); 
		unset($countdown_style['countdown_text_style']['options']['countdown_icon_size_second']); 
	}
		
	$countdown_style['countdown_style_start']['condition']= ['countdown'=>'show'];
	$countdown_layout = vb_element_default('product_countdown_layout');
 	if($countdown_layout==='layout_12' || $countdown_layout==='layout_13' || $countdown_layout==='layout_14'|| $countdown_layout==='layout_15' || $countdown_layout==='layout_16' || $countdown_layout==='layout_16'  ){
		$countdown_style['countdown_box_style']['condition']['countdown_layout!'][]=''; 
	}
	
	if($countdown_layout==='layout_4' || $countdown_layout==='layout_5' || $countdown_layout==='layout_9'|| $countdown_layout==='layout_10' || $countdown_layout==='layout_11' || $countdown_layout==='layout_15' || $countdown_layout==='layout_16' || $countdown_layout==='layout_17'  ){
		$countdown_style['countdown_text_style']['options']['countdown_text_start']['condition']['countdown_layout!'][]=''; 
	}
	
	if($countdown_layout==='layout_3' || $countdown_layout==='layout_7' || $countdown_layout==='layout_8'|| $countdown_layout==='layout_13' || $countdown_layout==='layout_14'   ){
		$countdown_style['countdown_text_style']['options']['countdown_divider_color']['condition']['countdown_layout'][]=''; 
	}
	if($countdown_layout==='layout_11' || $countdown_layout==='layout_17' ){
		$countdown_style['countdown_text_style']['options']['countdown_icon_start']['condition']['countdown_layout'][]=''; 
	}
			
 	
	vb_element_builder( $this,$countdown_style);	
	
	/*****************************************************************************************************************************************************
	******************************************************************************************************************************************************
	
																		Progress Style
																			
	*//////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////   
 	$progress_style =  vb_product_progress_style_elementor();
  		
	$progress_style['progress_style_start']['condition']= ['progress'=>'show'];
 	vb_element_builder( $this,$progress_style);		
	/*****************************************************************************************************************************************************
	******************************************************************************************************************************************************
	
																		Rating Style
																			
	*////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////// 
	 
	$rating_style =  vb_rating_style_elementor();

 	unset($rating_style['rating_align']); 
	unset($rating_style['rating_text_color']); 
	unset($rating_style['rating_text_typography']); 
	if(empty($second)){
		unset($rating_style['rating_text_style']['options']['rating_star_size_second']); 
		unset($rating_style['rating_text_style']['options']['rating_text_typography_second']); 		
	}
			
	$rating_style['rating_style_start']['condition']= ['rating'=>'show'];
	
	$rating_position = vb_element_default('product_rating_position');
	$rating_layout = vb_element_default('product_rating_layout');
	
	if($rating_position=='details'){
		$rating_style['rating_space']['condition']['rating_position'][]='';
	}
	if($rating_layout=='layout_1'|| $rating_layout=='layout_3'){
		$rating_style['rating_star_style']['options']['rating_star_empty_color']['condition']['rating_layout'][]='';
 	}	
	if($rating_layout=='layout_1'||$rating_layout=='layout_2'|| $rating_layout=='layout_4'){
		$rating_style['rating_text_style']['condition']['rating_layout'][]='';
 	}		

	
	
	
	vb_element_builder( $this,$rating_style);	
	/*****************************************************************************************************************************************************
	******************************************************************************************************************************************************
	
																		Meta Style
																			
	*////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////// 
	 
 	$meta_style =  vb_meta_style_elementor();
	unset($meta_style['meta_author_color']); 
	unset($meta_style['meta_author_font_weight']); 
	unset($meta_style['meta_avatar_size']); 
	if(empty($second)){
		unset($meta_style['meta_typography_second']); 		
  	}	
	$meta_style['meta_style_start']['condition']= ['product_meta'=>'show'];
	vb_element_builder( $this,$meta_style);
	/*****************************************************************************************************************************************************
	******************************************************************************************************************************************************
	
																		Badge Style
																			
	*////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////// 
	
	$badge_style =vb_product_badge_style_elementor();
	if(empty($second)){
		unset($badge_style['badge_typography_second']); 		
  	}		
	vb_element_builder( $this,$badge_style);
	/*****************************************************************************************************************************************************
	******************************************************************************************************************************************************
	
																		Product Buttons Style
																			
	*////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////// 
	
 	$product_button= vb_product_button_style_elementor();
	if(empty($second)){
		unset($product_button['button_typography_second']); 		
		unset($product_button['addcart_typography_second']); 		
  	}	
	vb_element_builder( $this,$product_button);



	/*****************************************************************************************************************************************************
	******************************************************************************************************************************************************
	
																		Stock Style
																			
	*////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////// 	
	$stock_style =  vb_stock_style_elementor();
	unset($stock_style['stock_align']);  
	$stock_style['stock_style_start']['conditions']= 
		['relation' => 'or',
				'terms' => [
					['name' => 'instock','operator' => '==','value' => 'show'],
					['name' => 'outofstock','operator' => '==','value' => 'show'],
					['name' => 'backorder','operator' => '==','value' => 'show'],
					['name' => 'otherstock','operator' => '==','value' => 'show'],
 				],
	];
	if(empty($second)){
		unset($stock_style['stock_typography_second']); 		
  	}		
	
	$stock_position = vb_element_default('product_stock_position');	
	if($stock_position=='details'){
		$stock_style['stock_space']['condition']['stock_position'][]='';
	}elseif($stock_position=='image'){
		$stock_style['stock_box_style']['condition']['stock_position'][]='';
	}
 	vb_element_builder( $this,$stock_style);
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
