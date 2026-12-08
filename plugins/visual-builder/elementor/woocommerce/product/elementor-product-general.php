<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit; // Exit if accessed directly.
}
/*****************************************************************************************************************************************************
******************************************************************************************************************************************************

														 	 Elementor Product General
																		
*//////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////
	$elementor=[];
	$elementor['general_start']= 
	[
		"label"					=>  __('General','visual-builder'),
		"type"					=> "section_start",
   	];		
	/*****************************************************************************************************************************************************
	******************************************************************************************************************************************************
	
																	Image
																			
	*//////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////

	
	$elementor['image']=
	[
		'label'					=> __('Image','visual-builder'),
		'type'					=> 'switcher',
		'name_bold'				=> true,
		"default"				=> 'show',
		'return_value'			=> 'show',
	 
				
	];
	
	$elementor['image_swap']=
	[
		"label"					=> __('Image Swap','visual-builder'),
		"type"					=> "select",
		"options"				=> vb_image_swap_options([],true),
		'condition'				=>['image'=>'show'],
	];
	$elementor['image_size']=
	[
		"label"					=> __('Image Size','visual-builder'),
		"type"					=> "select",
		"options"				=> vb_all_image_sizes([],'elementor'),
		'condition'				=>['image'=>'show'],
	];
	
	
	$elementor['image_thumbnail_size']=
	[
		"label"					=> __('Image Thumbnail Size','visual-builder'),
		"type"					=> "select",
		"options"				=> vb_all_image_sizes([],'elementor'),
		'condition'				=> ['image_swap'=>vb_image_swap_values('thumbnail')]
	];	
	if(vb_str(vb_element_default('product_image_swap'),'thumbnail')){
		$elementor['image_thumbnail_size']['condition']['image_swap']['']='image_swap';
	}
	 
	if(!empty($second)){
		$elementor['image_second']=
		[
			'label'					=> __('Image','visual-builder').' '.__('in Second Layout','visual-builder'),
			'type'					=> 'switcher',
			'name_bold'				=> true,
			"default"				=> 'show',
			'return_value'			=> 'show',
			'condition'				=> ['layout!' =>["start","top","end","center"]],
		];
		$elementor['image_second_start']=
		[
			"type"					=> "start",
			'condition'				=> ['layout!' =>["start","top","end","center"],'image_second'=>'show'],
		];
	 
	
		$elementor['image_swap_second']=
		[
			"label"					=> __('Image Swap','visual-builder').' '.__('in Second Layout','visual-builder'),
			"type"					=> "select",
			"options"				=> vb_image_swap_options([],true),

		];
	 
		$elementor['image_size_second']=
		[
			"label"					=> __('Image Size','visual-builder').' '.__('in Second Layout','visual-builder'),
			"type"					=> "select",
 			"options"				=> vb_all_image_sizes([],'elementor'),


  		];
		$elementor['image_thumbnail_size_second']=
		[
			"label"					=> __('Image Thumbnail Size','visual-builder').' '.__('in Second Layout','visual-builder'),
			"type"					=> "select",
			"options"				=> vb_all_image_sizes([],'elementor'),
			'conditions'			=>  array(
				'relation'	=> 'or',
				'terms'		=> array(
										array('name' => 'image_swap','operator' => 'in','value' => vb_image_swap_values('thumbnail')),
										array('name' => 'image_swap_second','operator' => 'in','value' => vb_image_swap_values('thumbnail')),
									),
			)
		];			
		
		$elementor['image_second_end']=
		[
			"type"					=> "end",
			'condition'				=> ['layout!' =>["start","top","end","center"]],
		];

	}
	
	/*****************************************************************************************************************************************************
	******************************************************************************************************************************************************
	
																	Post Title
																			
	*//////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////
	$elementor['post_title']=
	[
		'label'					=> __('Product Title','visual-builder'),
		'type'					=> 'switcher',
		'default'				=> 'show',
		'separator'				=> 'before',
		'name_bold'				=> true,
		'return_value'			=> 'show',
	];
 	$elementor['post_title_tag']= 
	[	
		"label"					=> __('Product Title HTML Tag','visual-builder'),
		"type"					=> "select",
		"options"				=> vb_html_tag_options([],'elementor'),
		'condition'				=>['post_title'=>'show'],
	];
		
	$elementor['post_title_length']= 
	[ 	
			"label"					=> __('Product Title Length','visual-builder'),
			"type"					=> "number",
			'condition'				=>['post_title'=>'show'],
	];
	/*****************************************************************************************************************************************************
	******************************************************************************************************************************************************
	
																	Price
																			
	*//////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////	
 	$elementor['price']=
	[
		'label'					=> __('Price','visual-builder'),
		'type'					=> 'switcher',
		'default'				=> 'show',
		'separator'				=> 'before',
		'name_bold'				=> true,
		'return_value'			=> 'show',
 	];	
	/*****************************************************************************************************************************************************
	******************************************************************************************************************************************************
	
																	Excerpt
																			
	*//////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////	
 
	$elementor['excerpt']=
	[
		'label'					=> __('Excerpt','visual-builder'),
		'type'					=> 'switcher',
		'default'				=> 'no',
		'separator'				=> 'before',
		'name_bold'				=> true,
		'return_value'			=> 'show',
	];	
	
	if(!empty($second)){
	$elementor['excerpt_second']=
	[
		'label'					=> __('Excerpt','visual-builder').' '.__('in Second Layout','visual-builder'),
		'type'					=> 'switcher',
		'default'				=> 'show',
 		'name_bold'				=> true,
		'condition'				=> ['layout!' =>["start","top","end","center"]],		
		'return_value'			=> 'show',
				
	];	
	
	}	
	 
	$elementor['excerpt_length']= 
	[ 	
		"label"					=> __('Excerpt Length','visual-builder'),
		"type"					=> "number",
 	];
	if(!empty($second)){
		$elementor['excerpt_length']['conditions']= array(
 				'relation'	=> 'or',
 				'terms'		=> array(
								array(
										'name' => 'excerpt',
										'operator' => '==',
										'value' => 'show'
								),
								array(
										'name' => 'excerpt_second',
										'operator' => '==',
										'value' => 'show'
								),
							),
						);
	}else{
		$elementor['excerpt_length']['condition']=['excerpt' => 'show'];
		
	}
	/*****************************************************************************************************************************************************
	******************************************************************************************************************************************************
	
																	Countdown
																			
	*//////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////	
 	$elementor['countdown']=
	[
		'label'					=> __('Countdown','visual-builder'),
		'type'					=> 'switcher',
		'default'				=> 'no',
		'separator'				=> 'before',
		'name_bold'				=> true,
		'return_value'			=> 'show',
	];	
	if(!empty($second)){
	$elementor['countdown_second']=
	[
		'label'					=> __('Countdown','visual-builder').' '.__('in Second Layout','visual-builder'),
		'type'					=> 'switcher',
		'default'				=> 'no',
 		'name_bold'				=> true,
		'condition'				=> ['layout!' =>["start","top","end","center"]],		
		'return_value'			=> 'show',
				
	];	
	}	
	
	/*****************************************************************************************************************************************************
	******************************************************************************************************************************************************
	
																	Progress
																			
	*//////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////	
 	$elementor['progress']=
	[
		'label'					=> __('Sales Progress Bar','visual-builder'),
		'type'					=> 'switcher',
		'default'				=> 'no',
		'separator'				=> 'before',
		'name_bold'				=> true,
		'return_value'			=> 'show',
	];	
	if(!empty($second)){
	$elementor['progress_second']=
	[
		'label'					=> __('Sales Progress Bar','visual-builder').' '.__('in Second Layout','visual-builder'),
		'type'					=> 'switcher',
		'default'				=> 'no',
 		'name_bold'				=> true,
		'condition'				=> ['layout!' =>["start","top","end","center"]],		
		'return_value'			=> 'show',
				
	];	
	}	
	
	
	/*****************************************************************************************************************************************************
	******************************************************************************************************************************************************
	
																	  Rating
																			
	*//////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////	
	$elementor['rating']=
	[
		'label'					=> __('Rating','visual-builder'),
		'type'					=> 'switcher',
		'default'				=> 'show',
		'separator'				=> 'before',
		'name_bold'				=> true,
		'return_value'			=> 'show',
	];	
	if(!empty($second)){
	$elementor['rating_second']=
	[
		'label'					=> __('Rating','visual-builder').' '.__('in Second Layout','visual-builder'),
		'type'					=> 'switcher',
		'default'				=> 'no',
 		'name_bold'				=> true,
		'condition'				=> ['layout!' =>["start","top","end","center"]],		
		'return_value'			=> 'show',
				
	];	
	}	 
	/*****************************************************************************************************************************************************
	******************************************************************************************************************************************************
	
																	  Post Meta
																			
	*//////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////	
	$elementor['post_meta']=
	[
		'label'					=> __('Meta','visual-builder'),
		'type'					=> 'switcher',
		'default'				=> 'show',
		'separator'				=> 'before',
		'name_bold'				=> true,
		'return_value'			=> 'show',
 	];	
	if(!empty($second)){
	$elementor['post_meta_second']=
	[
		'label'					=> __('Meta','visual-builder').' '.__('in Second Layout','visual-builder'),
		'type'					=> 'switcher',
		'default'				=> 'show',
		'name_bold'				=> true,
		'return_value'			=> 'show',
		'condition'				=> ['layout!' =>["start","top","end","center"]],		
 	];	
	}
	
	$meta_default=
	[
		['type' =>  'category'],
	];	  
			
	$elementor['meta']=
	[
		"label"					=> __('Meta Data','visual-builder'),
		"type"					=> "list",
		"full_width"			=> true,
		"preview_title"			=> 'type',
		"options"				=> vb_product_meta_elementor(),
 	 
	];
 		
	if(!empty($second)){
		$elementor['meta']['conditions']=  array(
										'relation'	=> 'or',
										'terms'		=> array(
														array(
																'name' => 'post_meta',
																'operator' => '==',
																'value' => 'show'
														),
														array(
																'name' => 'post_meta_second',
																'operator' => '==',
																'value' => 'show'
														),
													),
									);
	}else{
		$elementor['meta']['condition']=['excerpt' => 'show'];
		
	}		
	$elementor['meta_separator']= [
		"label"					=> __('Meta Separator Between','visual-builder'),
		"type"					=> "select",
		"default"				=> "",
		'condition'				=>['post_meta'=>'show'],
		"options"				=>  vb_separator_options([],'elementor'),
	]; 
 	
	/*****************************************************************************************************************************************************
	******************************************************************************************************************************************************
	
																	 Product Badge
																			
	*/////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////
	$elementor['product_badge_heading']=
	[
		"label"					=> __('Badges','visual-builder'),
		"type"					=> "heading",
		'name_bold'				=> true,
		'separator'				=> 'before',
	];
  
	/*****************************************************************************************************************************************************
																	 Sale
	*///////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////
	$elementor['sale_type']=
	[
		'label'					=> __('Sale Badge','visual-builder'),
		'type'					=> 'select',
		'default'				=> '',
 		'options'				=> array(
										''				=> __('Default','visual-builder'),
										'percentage'	=> __('Percentage','visual-builder'),
										'text'			=> __('Sale / Custom Text','visual-builder'),
										'hide'			=> __('Hide','visual-builder'),
 									),
				
	];	
 		
	$elementor['sale_text']=
	[
		"name"					=> __('Custom "Sale" Text','visual-builder'),
		"type"					=> "text",
		"condition"				=> array('sale_type'=>'text'),
		"placeholder"			=> vb_translate_default('sale'),
	];
 	
	/*****************************************************************************************************************************************************
																	 Featured
	*///////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////
	$elementor['featured_type']=
	[
		'label'					=> __('Featured Badge','visual-builder'),
		'type'					=> 'select',
		'default'				=> '',
  		'options'				=> array(
										''	=> __('Default','visual-builder'),
										'text'=> __('Show / Custom Text','visual-builder'),
										'hide'=> __('Hide','visual-builder'),
									),
								
	];	
		

	$elementor['featured_text']=
	[
		"name"					=> __('Custom "Featured" Text','visual-builder'),
		"type"					=> "text",
		"condition"				 => array('featured_type'=>'text'),
		"placeholder"			=> vb_translate_default('featured'),
	];		
	/*****************************************************************************************************************************************************
																	 Featured
	*///////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////
	$elementor['comingsoon_type']=
	[
		'label'					=> __('Coming Soon Badge','visual-builder'),
		'type'					=> 'select',
		'default'				=> '',
  		'options'				=> array(
										''	=> __('Default','visual-builder'),
										'text'=> __('Show / Custom Text','visual-builder'),
										'hide'=> __('Hide','visual-builder'),
									),
								
	];	
		

	$elementor['comingsoon_text']=
	[
		"name"					=> __('Custom "Coming Soon" Text','visual-builder'),
		"type"					=> "text",
		"condition"				 => array('comingsoon_type'=>'text'),
		"placeholder"			=> vb_translate_default('comingsoon'),
	];	
	/*****************************************************************************************************************************************************
																	 Custom Badge
	*///////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////
	$elementor['custom_badge']=
	[
		'label'					=> __('Custom Badge','visual-builder'),
		'type'					=> 'select',
		'default'				=> '',
 		'options'				=> array(
										''	=> __('Default','visual-builder'),
										'show'=> __('Show','visual-builder'),
										'hide'=> __('Hide','visual-builder'),
 									),
				
	];		
	/*****************************************************************************************************************************************************
	******************************************************************************************************************************************************
	
																	 Product Buttons
																			
	*/////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////
	$elementor['product_button_heading']=
	[
		"label"					=> __('Product Buttons','visual-builder'),
		"type"					=> "heading",
		'name_bold'				=> true,
		'separator'				=> 'before',
	];
  
	$elementor['addcart']=
	[
		'label'					=> __('Add to Cart Button','visual-builder'),
		'type'					=> 'switcher',
		'default'				=> 'show',
		'return_value'			=> 'show',
	];	
 	
	$elementor['addwish']=
	[
		'label'					=> __('Add to Wish Button','visual-builder'),
		'type'					=> 'switcher',
		'default'				=> 'show',
		'return_value'			=> 'show',
	];	
	$elementor['addcompare']=
	[
		'label'					=> __('Add to Compare Button','visual-builder'),
		'type'					=> 'switcher',
		'default'				=> 'show',
		'return_value'			=> 'show',
	];
		
 
	/*****************************************************************************************************************************************************
	******************************************************************************************************************************************************
	
																	 Stock Stats
																			
	*/////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////
	$elementor['stockstats']=
	[
		"label"					=> __('Stock Status','visual-builder'),
		"type"					=> "heading",
		'name_bold'				=> true,
		'separator'				=> 'before',
	];
 
	$elementor['instock']=
	[
		'label'					=> __('Show in Stock','visual-builder'),
		'type'					=> 'switcher',
		'default'				=> 'no',
		'return_value'			=> 'show',
 	];	
	
	$elementor['instockquantity']=
	[
		'label'					=> __('Show in Stock Quantity','visual-builder'),
		'type'					=> 'number',
		'placeholder'			=> '99',
		"condition"				=>	['instock' =>'show'],
		'description'			=> __('If you specify this number, the maximum inventory will be displayed equal to the number.','visual-builder'),
	];	
	
	$elementor['outofstock']=
	[
		'label'					=> __('Show Out of Stock','visual-builder'),
		'type'					=> 'switcher',
		'default'				=> 'show',
		'return_value'			=> 'show',
 	];	
	
	$elementor['backorder']=
	[
		'label'					=> __('Show On backorder','visual-builder'),
		'type'					=> 'switcher',
		'default'				=> 'no',
		'return_value'			=> 'show',
	];	
	
	$elementor['otherstock']=
	[
		'label'					=> __('Show Other Stock','visual-builder'),
		'type'					=> 'switcher',
 		'default'				=> 'no',
		'return_value'			=> 'show',
 	];	
		
 
  
/*****************************************************************************************************************************************************
******************************************************************************************************************************************************

																Elementor Product General End
																		
*////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////// 
	$elementor['general_end']= 
	[
 		"type"					=> "section_end",
   	];	
	vb_element_builder( $this,$elementor);
	$elementor=[];