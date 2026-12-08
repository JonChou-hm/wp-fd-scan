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
	/****************************************************************************************************************************************************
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
		$option['tbox_style']['remove_options']=['tab_style'];
	}
	if(empty($view_all)){
		$option['tbox_style']['remove_options']=['view_all_style'];
	}
	if(empty($tab) && empty($view_all)){
		$option['tbox_style']['remove_options']=['tab_style','view_all_style'];
	}
	/*****************************************************************************************************************************************************
	******************************************************************************************************************************************************
	
																	Image Style
																			
	*//////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////
	$option['tab_group'][__('Image Style','visual-builder')]=[
		 'or_fold'=>[['show'=>'image'],['show'=>'image_second']],
	];
	if(!empty($featured_image)){
 	$option['featured_image_style']=
	[
   		"name"					=> __('Featured Image Style','visual-builder'),
  		"type"					=> "total_control",
		"preview"				=> 	true,
  		"options"				=> "featured_image_style", 
   		"group"					=> __('Image Style','visual-builder'),


	];
	}
	$option['image_style']=
	[
   		"name"					=> __('Image Style','visual-builder'),
  		"type"					=> "total_control",
		"preview"				=> 	true,
  		"options"				=> "image_style", 
   		"group"					=> __('Image Style','visual-builder'),
   		"remove_options"		=> [
 										'image_align',  
   									],
		
		 
   	];	
	
	if(empty($second)){
		$option['image_style']['remove_options'][]='image_width_second';
		$option['image_style']['remove_options'][]='image_max_width_second';
		$option['image_style']['remove_options'][]='image_height_second';
		$option['image_style']['remove_options'][]='image_ratio_second';
 	}
		
 	if(vb_element_default('product_image_stretch')==='ratio' ){
		$option['image_style']["change_options"]['image_ratio']['or_fold']= ['empty'=>'image_stretch'];
		$option['image_style']["change_options"]['image_ratio_tablet']['or_fold']= ['empty'=>'image_stretch'];
		$option['image_style']["change_options"]['image_ratio_mobile']['or_fold']= ['empty'=>'image_stretch'];
		$option['image_style']["change_options"]['object_fit']['or_fold']= ['empty'=>'image_stretch'];
 	}
	$option['image_swap_style']=
	[
   		"name"					=> __('Image Swap Style','visual-builder'),
  		"type"					=> "toggle",
		"preview"				=> 	true,
		"icon"					=> 	'vb_icn_style',
  		"options"				=> "image_swap_style", 
   		"group"					=> __('Image Style','visual-builder'),
   		"or_fold"				=> ['{{slider}}' =>"image_swap",
									'{{thumbnail}}' =>  "image_swap",
									'{{scrubbing}}' =>  "image_swap",
									['{{slider}}' 	=>"image_swap_second"],
									['{{thumbnail}}' =>  "image_swap_second"],
									['{{scrubbing}}' =>  "image_swap_second"]
									
									]
   	];	
	
	$image_swap = ['slider', 'scrubbing', 'thumbnail'];
	$image_swap_fold= [''=> "image_swap"];
  	if(vb_str(vb_element_default('product_image_swap'),$image_swap)){
		$option['image_swap_style']['or_fold']['or_fold']['']='image_swap';
 	}

	if(vb_str(vb_element_default('product_image_swap'),'slider')){
		$option['image_swap_style']["change_options"]['image_arrow_color']['and_folds'][1]['or_fold']=$image_swap_fold;
		$option['image_swap_style']["change_options"]['image_arrow_hover_color']['and_folds'][1]['or_fold']= $image_swap_fold;
   }elseif(vb_str(vb_element_default('product_image_swap'),'scrubbing')){
		$option['image_swap_style']["change_options"]['image_pager_color']['and_folds'][1]['or_fold']=$image_swap_fold;
		$option['image_swap_style']["change_options"]['image_pager_hover_color']['and_folds'][1]['or_fold']= $image_swap_fold;
   }elseif(vb_str(vb_element_default('product_image_swap'),'thumbnail')){
		$option['image_swap_style']["change_options"]['image_thumbnail_between']['or_fold']= $image_swap_fold;
		$option['image_swap_style']["change_options"]['image_thumbnail_between_tablet']['or_fold']= $image_swap_fold;
		$option['image_swap_style']["change_options"]['image_thumbnail_between_mobile']['or_fold']= $image_swap_fold;

		$option['image_swap_style']["change_options"]['image_thumbnail_border']['and_folds'][1]['or_fold']= $image_swap_fold;
		$option['image_swap_style']["change_options"]['image_thumbnail_hover_border']['and_folds'][1]['or_fold']= $image_swap_fold;
		$option['image_swap_style']["change_options"]['image_thumbnail_shadow']['and_folds'][1]['or_fold']= $image_swap_fold;
		$option['image_swap_style']["change_options"]['image_thumbnail_hover_shadow']['and_folds'][1]['or_fold']= $image_swap_fold;
		$option['image_swap_style']["change_options"]['image_thumbnail_radius']['or_fold']= $image_swap_fold;
 		
   }
/*****************************************************************************************************************************************************
	******************************************************************************************************************************************************
	
																	Details Style
																			
	*//////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////  
  	$option['details_style']=
	[
  		"name"					=>  __('Details Style','visual-builder'),
   		"type"					=> "according",
  		"group"					=>  __('Content Style','visual-builder'),
   		"options"				=> "details_style", 
   	 
									
  	];	  	
	$positions = ['position_8', 'position_9', 'position_10'];
	
	$option['details_style']['change_options']['details_bottom_style_start']['or_fold'] = [
		array_fill_keys($positions, 'details_top_element_position'),
		array_fill_keys($positions, 'details_start_element_position')
	];
	
	if (empty($second)) {
		$option['details_style']['change_options']['details_bottom_style_start']['or_fold'][0][3] = array_fill_keys($positions, 'details_top_element_position_second');
		$option['details_style']['change_options']['details_bottom_style_start']['or_fold'][0][4] = array_fill_keys($positions, 'details_start_element_position_second');
	}
 	
	if (in_array(vb_element_default('details_top_element_position'), $positions, true)) {
		$option['details_style']['change_options']['details_bottom_style_start']['or_fold'][0][0] = [
			'' => 'details_top_element_position'
		];
	}
	
 	if (in_array(vb_element_default('details_top_element_position'), $positions, true)) {
		$option['details_style']['change_options']['details_bottom_style_start']['or_fold'][0][1] = [
			'' => 'details_start_element_position'
		];
	}
	/*****************************************************************************************************************************************************
	******************************************************************************************************************************************************
	
																	Title Style
																			
	*//////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////  
  	$option['post_title_style']=
	[
  		"name"					=>  __('Product Title Style','visual-builder'),
   		"prefix"				=> "title_", 
  		"type"					=> "according",
  		"group"					=>  __('Content Style','visual-builder'),
   		"options"				=> "text_style", 
   		"or_fold"				=> ['show'=>'post_title'], 
   		"remove_options"		=>[
 										'title_style_heading',
										'title_space',
										'title_align'
									], 
									
  	];	  
	if(empty($second)){
		$option['post_title_style']['remove_options'][]='title_typography_second'; 
 	}
	$option['post_title_style']['change_options']['title_color']['type']= 'gradient_color';	
	$option['post_title_style']['change_options']['title_hover_color']['type']= 'gradient_color';	
	/*****************************************************************************************************************************************************
	******************************************************************************************************************************************************
	
																	Price Style
																			
	*//////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////  
	$option['price_style']=
	[
 		"name"					=>  __('Price Style','visual-builder'),
		"type"					=> "according",
		"group"					=>  __('Content Style','visual-builder'),
		"options"				=> "price_style", 
		"or_fold"				=>['show'=>'price'], 
		"remove_options"		=>array("price_style_heading"), 
	];	 
	
	if(empty($second)){
		$option['price_style']['remove_options'][]= 'price_style_second';	
		$option['price_style']['remove_options'][]= 'price_typography_second';	
		$option['price_style']['remove_options'][]= 'price_currency_typography_second';	
		$option['price_style']['remove_options'][]= 'price_sale_typography_second';	
		$option['price_style']['remove_options'][]= 'price_sale_currency_typography_second';	
		$option['price_style']['remove_options'][]= 'price_regular_typography_second';	
		$option['price_style']['remove_options'][]= 'price_regular_currency_typography_second';	
	}
	/*****************************************************************************************************************************************************
	******************************************************************************************************************************************************
	
																	Excerpt Style
																			
	*//////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////   
	if(empty($hide_excerpt)){
	$option['excerpt_style']=
	[
  		"name"					=>  __('Excerpt Style','visual-builder'),
   		"prefix"				=> "excerpt_", 
  		"type"					=> "according",
  		"group"					=>  __('Content Style','visual-builder'),
   		"options"				=> "text_normal_style", 
 		"or_fold"				=>  [['show'=>'excerpt'],['show'=>'excerpt_secound']],
   		"remove_options"		 => array(
										'excerpt_style_heading',
										'excerpt_align',
										'excerpt_text_stroke'
									), 
									
  	];	
	if(empty($second)){
		$option['excerpt_style']['remove_options'][]='excerpt_typography_second'; 
 	}
 	}
	/*****************************************************************************************************************************************************
	******************************************************************************************************************************************************
	
																		Countdown Style
																			
	*////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////// 
	if(empty($hide_countdown)){
	$option['countdown_style']=
	[
		"name"					=>  __('Countdown Style','visual-builder'),
		"type"					=> "according",
 		"group"					=>  __('Content Style','visual-builder'),
		"options"				=> "countdown_style",
		"or_fold"				=>  [['show'=>'countdown'],['show'=>'countdown_secound']],
		"remove_options"		 => array('countdown_style_heading','countdown_align'), 
	];	 
	if(empty($second)){
 		$option['countdown_style']['remove_options']['countdown_text_style']['remove_options'][]='countdown_number_typography_second'; 
		$option['countdown_style']['remove_options']['countdown_text_style']['remove_options'][]='countdown_text_typography_second'; 
		$option['countdown_style']['remove_options']['countdown_text_style']['remove_options'][]='countdown_icon_size_second'; 
	}
	
	 
 
 	$countdown_layout = vb_element_default('product_countdown_layout');
	
	if (in_array($countdown_layout, ['layout_12', 'layout_13', 'layout_14', 'layout_15', 'layout_16'], true)) {
		$option['countdown_style']['change_options']['countdown_box_style']['or_unfold'] = ['' => 'countdown_layout'];
	}
	
	if (in_array($countdown_layout, ['layout_4', 'layout_5', 'layout_9', 'layout_10', 'layout_11', 'layout_15', 'layout_16', 'layout_17'], true)) {
		$countdown_style['countdown_style']['change_options']['countdown_text_style']['change_options']['countdown_text_start']['or_unfold'] = ['' => 'countdown_layout'];
	}
	
	if (in_array($countdown_layout, ['layout_3', 'layout_7', 'layout_8', 'layout_13', 'layout_14'], true)) {
		$countdown_style['countdown_style']['change_options']['countdown_text_style']['change_options']['countdown_divider_color']['or_fold'] = ['' => 'countdown_layout'];
	}
	
	if (in_array($countdown_layout, ['layout_11', 'layout_17'], true)) {
		$countdown_style['countdown_style']['change_options']['countdown_text_style']['change_options']['countdown_icon_start']['or_fold'] = ['' => 'countdown_layout'];
	}
	
	}
	
	/*****************************************************************************************************************************************************
	******************************************************************************************************************************************************
	
																		Progesser Style
																			
	*////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////// 
	if(empty($hide_countdown)){
	$option['progress_style']=
	[
		"name"					=>  __('Sales Progress Bar Style','visual-builder'),
		"type"					=> "according",
 		"group"					=>  __('Content Style','visual-builder'),
		"options"				=> "product_progress_style",
		"or_fold"				=>  [['show'=>'progress'],['show'=>'progress_secound']],
		"remove_options"		 =>['progress_style_heading'], 
	];	  
	}
	
	/*****************************************************************************************************************************************************
	******************************************************************************************************************************************************
	
																		Rating Style
																			
	*////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////// 
	$option['rating_style']=
	[
		"name"					=>  __('Rating Style','visual-builder'),	
		"type"					=> "according",
		"group"					=>  __('Content Style','visual-builder'),
		"options"				=> "rating_style", 
		"or_fold"				=>  [['show'=>'rating'],['show'=>'rating_second']],
		"remove_options"		=>array(
									"rating_style_heading",
									'rating_align',
									),  
	];	 
	$rating_position = vb_element_default('product_rating_position');
	$rating_layout = vb_element_default('product_rating_layout');
	
	if ($rating_position === 'details') {
		$option['rating_style']['change_options']['rating_space']['or_fold'] = ['' => 'rating_position'];
	}
	
	if (in_array($rating_layout, ['layout_1', 'layout_3'], true)) {
		$option['rating_style']['change_options']['rating_star_style']['change_options']['rating_star_empty_color']['or_fold'] = ['' => 'rating_layout'];
	}
	
	if (in_array($rating_layout, ['layout_1', 'layout_2', 'layout_4'], true)) {
		$option['rating_style']['change_options']['rating_text_style']['or_fold'] = ['' => 'rating_layout'];
	}
	
	if (empty($second)) {
		$option['rating_style']['change_options']['rating_star_style']['remove_options'][] = 'rating_star_size_second';
		$option['rating_style']['change_options']['rating_text_style']['remove_options'][] = 'rating_text_typography_second';
	}

	 
	/*****************************************************************************************************************************************************
	******************************************************************************************************************************************************
	
																		Meta Style
																			
	*//////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////  
	$option['meta_style']=
	[
			"type"					=> __('Meta Style','visual-builder'),
			"type"					=> "according",
 			"group"					=>  __('Content Style','visual-builder'),
			"options"				=> "meta_style", 
			"or_fold"				=>  [['show'=>'post_meta'],['show'=>'post_meta']],

			"remove_options"		 =>array( 'meta_style_heading','meta_author_color','meta_author_font_weight','meta_avatar_size'), 
	];	 

	if(empty($second)){
		$option['meta_style']['remove_options'][]='meta_typography_second'; 
  	}
	
	 
	/*****************************************************************************************************************************************************
	******************************************************************************************************************************************************
	
																		Sale Style
																			
	*////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////// 
 
	$option['badge_style']=
	[
		"name"					=>  __('Badges Style','visual-builder'),	
		"type"					=> "according",
 		"group"					=>  __('Content Style','visual-builder'),
		"options"				=> "product_badge_style", 
 
		"remove_options"				=> ['badge_style_heading','badge_align'], 
	];	

 	$option['badge_style']['or_fold']=[
																				['percentage'=>'sale_type','text'=>'sale_type'],
																				['text'=>'featured_type'],
																				['text'=>'comingsoon_type'],
 																				['show'=>'custom_badge']
																			];
		
			
   	$option['badge_style']['change_options']['sale_style']['or_fold']= ['percentage'=>'sale_type','text'=>'sale_type'];	
	if(vb_element_default('product_sale_type')!=='hide'){
	
		$option['badge_style']['or_fold'][0]= ['hide!'=>'sale_type'];	
   		$option['badge_style']['change_options']['sale_style']['or_fold']=['hide!'=>'sale_type'];
   	}  

  	$option['badge_style']['change_options']['featured_style']['or_fold']= ['text'=>'featured_type'];	
  	if(vb_element_default('product_featured_type')!=='hide'){
		$option['badge_style']['or_fold'][1]= ['hide!'=>'featured_type'];	
   		$option['badge_style']['change_options']['featured_style']['or_fold']=['hide!'=>'featured_type'];	
 	}

 	$option['badge_style']['change_options']['comingsoon_style']['or_fold']= ['text'=>'comingsoon_type'];	
 	if(vb_element_default('product_comingsoon_type')!=='hide'){
		$option['badge_style']['or_fold'][2]= ['hide!'=>'comingsoon_type'];	
   		$option['badge_style']['change_options']['comingsoon_style']['or_fold']=['hide!'=>'comingsoon_type'];	
 	}
  
 	$option['badge_style']['change_options']['custom_badge_style']['or_fold']= ['show'=>'custom_badge'];	
 	if(vb_element_default('product_custom_badge')!=='hide'){
 		$option['badge_style']['or_fold'][4]= ['hide!'=>'custom_badge'];	
 		$option['badge_style']['change_options']['custom_badge_style']['or_fold']['hide!']='custom_badge';
 	}  
	$badge_array=array(
		'sale',
		'featured',
		'comingsoon',
		'custom_badge',
	);
	foreach($badge_array as $badge_id ){
  	if(vb_element_default("product_{$badge_id}_position")=='image' || vb_element_default("product_{$badge_id}_position")=='wrap'){
 		$option['badge_style']['change_options']["{$badge_id}_style"]['change_options']["{$badge_id}_image_layout"]['or_fold']['']="{$badge_id}_position";
 		$option['badge_style']['change_options']["{$badge_id}_style"]['change_options']["{$badge_id}_image_position"]['or_fold']['']="{$badge_id}_position";
 	}else{
 		$option['badge_style']['change_options']["{$badge_id}_style"]['change_options']["{$badge_id}_details_layout"]['or_fold']['']="{$badge_id}_position";
  	}
	}
	/*****************************************************************************************************************************************************
	******************************************************************************************************************************************************
	
																		Product Buttons Style
																			
	*////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////// 
 	if(empty($hide_button)){

  	$option['product_button_style']=
	[
		"name"					=>  __('Buttons Style','visual-builder'),	
		"type"					=> "according",
 		"group"					=>  __('Content Style','visual-builder'),
		"options"				=> "product_button_style", 
 	];	
	 
	$option['product_button_style']['change_options']['button_style']['or_fold']=[
		['show' =>'addcart'],
		['show' =>'addwish'],
		['show' =>'addcompare']
	]; 
	$option['product_button_style']['change_options']['addcart_style_start']['or_fold']= [
		['show' =>'addcart'],
	]; 
	
	 
	$addcart_position = vb_element_default('product_addcart_position');
 	if (in_array($addcart_position, ['image-bottom', 'details', 'details-hover','wrap','wrap-hover'], true)) {
		$option['product_button_style']['change_options']['addcart_icon_type']['or_fold'] = ['' => 'addcart_position'];
	}
	
	if (empty($addcart_position) || in_array($addcart_position, ['image-bottom', 'details', 'details-hover', 'before-price','wrap','wrap-hover'], true)) {
		$option['product_button_style']['change_options']['addcart_style']['or_fold'] = ['' => 'addcart_position'];
	}
	
	if (empty($second)) {
		$option['product_button_style']['change_options']['button_style']['remove_options'][7] = 'button_typography_second';
		$option['product_button_style']['change_options']['addcart_style']['remove_options'][6] = 'addcart_typography_second';
	}
	}
	/*****************************************************************************************************************************************************
	******************************************************************************************************************************************************
	
																		Stock Style
																			
	*////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////// 	
	if(empty($hide_stock)){
 	$option['stock_style']=
	[
		"name"					=>  __('Stock Style','visual-builder'),
		"type"					=> "according",
 		"group"					=>  __('Content Style','visual-builder'),
		"options"				=> "stock_style", 
		"remove_options"		=> array("stock_style_heading",'stock_align'), 
	];	
	
			 
	$option['stock_style']['or_fold']=[
 		['show' =>'outofstock'],
		['show' =>'instock'],
		['show' =>'backorder'], 
		['show' =>'otherstock'], 
 	];
	$stock_position = vb_element_default('product_stock_position');
	if($stock_position=='details'){
		$option['stock_position']['change_options']['stock_position']['or_fold']=[''=>'stock_position'];
	}
	if($stock_position =='image' ){
 		$option['stock_style']['change_options']['stock_box_style']['or_fold']=[''=>'stock_position'];
 	}	
	if(empty($second)){
		$option['stock_style']['remove_options'][]='stock_typography_second'; 
  	}
 	
	}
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
			"remove_options"		=> ['pagination_style_heading'], 
		 
  	 	];	
	}