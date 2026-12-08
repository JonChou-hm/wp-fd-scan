<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit; // Exit if accessed directly.
}
/*************************************************************************************************************************************************************************
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
 																	Image Slider Options
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
**************************************************************************************************************************************************************************/  
if( ! function_exists( 'vb_single_product_images_options' ) ) {
add_filter('vb_element_options_vb_single_product', 'vb_single_product_images_options');
function vb_single_product_images_options($global) {
 	
	
	$global['single_product_images'] = 
	[
		'name'					=> 	esc_html__('Product Images','visual-builder'),
 		'img'					=>  VISUALBUILDER_DIR.'framework/assets/image/element/single_product_images.png',
 		'type'					=>  'element',
		'group'					=>__( 'Single Product', 'visual-builder' ), 
   	]; 
 	$option=[];
	$option['template']=
	[
 		"name"					=>  __('Template','visual-builder'),
  		"type"					=> "radio",
		"options"				=> array(
										""   	=>  __('Visual Builder','visual-builder'),
										"default"   	=>  __('Default','visual-builder'),
 									)
	];	 
 
 	$option['template_start']=
	[
 		"type"					=>  'start',
		"or_unfold"				=> 'template',
 	];	 
 
   	$option['image']=
	[
		"name"					=> __('Preview Images','visual-builder'),
   		"type"					=> "gallery",
   		"side_full_width"		=> "100%",
    		"default"				 => array(
										'g'.wp_rand(100000000, 999999999)	=>   VISUALBUILDER_DIR.'assets/image/image.jpg',
										'g'.wp_rand(100000000, 999999999)	=>   VISUALBUILDER_DIR.'assets/image/image.jpg',
										'g'.wp_rand(100000000, 999999999)	=>   VISUALBUILDER_DIR.'assets/image/image.jpg',
										'g'.wp_rand(100000000, 999999999)	=>   VISUALBUILDER_DIR.'assets/image/image.jpg',
										'g'.wp_rand(100000000, 999999999)	=>   VISUALBUILDER_DIR.'assets/image/image.jpg'
 									),	
									
   	];
   	$option['fallback_image']=
	[
		"name"					=> __('Fallback Featured Image','visual-builder'),
   		"type"					=> "image",
    	];	
	
 	$option['image_size']=
	[
		"name"					=> __('Image Size','visual-builder'),
   		"type"					=> "select",
   		"options"				=> "image_size",
   	];
		
 
 		
 
 	$option['link_to']=
	[
		"name"					=> __('Link','visual-builder'),
   		"type"					=> "radio",
   		"default"				=> "",
   		"preview"				=> true,
   		"none"					=> 'none',
      	"options"				=> array(
										""			=> __('None','visual-builder'),
										"media"		=> __('Media File','visual-builder'),
 		),
 	];
	
	$option['lightbox']=
	[
		"name"					=> __('Lightbox','visual-builder'),
    	"type"					=> "switcher",
		
   		"or_fold"					=> array("media"=>'link_to'),
		
 	];

	
	
/*************************************************************************************************************************************************************************
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
 															Zoom
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
**************************************************************************************************************************************************************************/
	$option['zoomove']=
	[
		"name"				=> __('Zoom and Move','visual-builder'),
    	"type"				=> "radio",
    	"separator"			=> "before",
		'name_bold'			=> true,
  		'options'			=> array(
								''=> __('Default','visual-builder'),
								'show'=> __('Show','visual-builder'),
								'hide'=> __('Hide','visual-builder'),
								),
 	];
	
 
	$option['zoomove_size']=
	[
		"name"				=> __('Zoom and Move Size','visual-builder'),
    	"type"				=> "number",
  		'or_fold'			=> array('show'=>'zoomove'),
  		'placeholder'		=> '2',
	 
 	];
	
 	if(vb_element_default('single_product_zoomove')==='show'){
		$option['zoomove_size']['or_fold']['']='zoomove';
		
	}
	
	/*****************************************************************************************************************************************************
	******************************************************************************************************************************************************
	
																	 Product Badge
																			
	*/////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////
 	$option['product_badge_heading']=
	[
		"name"					=> __('Badges','visual-builder'),
		"type"					=> "heading-mini",
		"preview"				=> true,
		'name_bold'				=> true,
		'separator'				=> 'before',
	]; 	  
	/*****************************************************************************************************************************************************	
																	 Sade Badge
	*///////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////
  	$option['sale_type']=
	[
		'name'					=> __('Sale Badge','visual-builder'),
		'type'					=> 'radio',
		'default'				=> '',
		'none'					=> 'hide',
		'options'				=> array(
										''				=> __('Default','visual-builder'),
										'percentage'	=> __('Percentage','visual-builder'),
										'text'			=> __('Sale / Custom Text','visual-builder'),
										'hide'			=> __('Hide','visual-builder'),
									),
				
	];	
	 
 	$option['sale_text']=
	[
		"name"					=> __('Custom "Sale" Text','visual-builder'),
		"type"					=> "text",
		"or_fold"				 => ['text'=>'sale_type'],
		'input_width'			=> '100%',
		"placeholder"			=> vb_translate_default('sale'),
	];
 
	/*****************************************************************************************************************************************************	
																	 Featured
	*///////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////
	$option['featured_type']=
	[
		'name'					=> __('Featured Badge','visual-builder'),
		'type'					=> 'radio',
		'default'				=>  '',
		'none'					=> 'hide',
		'options'				=> array(
										''	=> __('Default','visual-builder'),
										'text'=> __('Show / Custom Text','visual-builder'),
										'hide'=> __('Hide','visual-builder'),
									),
								
	];	
 
	$option['featured_text']=
	[
		"name"					=> __('Custom "Featured" Text','visual-builder'),
		"type"					=> "text",
		"or_fold"				=> array('text'=>'featured_type'),
		'input_width'			=> '100%',
		"placeholder"			=> vb_translate_default('featured'),
	];		
 		
	/*****************************************************************************************************************************************************	
																	 Coming Soon
	*///////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////
 
	$option['comingsoon_type']=
	[
		'name'					=> __('Coming Soon Badge','visual-builder'),
		'type'					=> 'radio',
		'default'				=>  '',
		'none'					=> 'hide',
		'options'				=> array(
										''	=> __('Default','visual-builder'),
										'text'=> __('Show / Custom Text','visual-builder'),
										'hide'=> __('Hide','visual-builder'),
									),
								
	];	
 
	$option['comingsoon_text']=
	[
		"name"					=> __('Custom "Coming Soon" Text','visual-builder'),
		"type"					=> "text",
		"or_fold"				=> array('text'=>'comingsoon_type'),
		'input_width'			=> '100%',
		"placeholder"			=> vb_translate_default('comingsoon'),
	];		
 		
	/*****************************************************************************************************************************************************	
																	 Coming Soon
	*///////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////

 
	$option['custom_badge']=
	[
		'name'					=> __('Custom Badge','visual-builder'),
		'type'					=> 'radio',
		'default'				=>  '',
		'none'					=> 'hide',
		'options'				=> array(
										''	=> __('Default','visual-builder'),
										'show'=> __('Show','visual-builder'),
										'hide'=> __('Hide','visual-builder'),
									),
								
	];	
 		
/*************************************************************************************************************************************************************************
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
 																	 Buttons
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
**************************************************************************************************************************************************************************/  
	$option['button_heading']=
	[
		"name"				=> __('Buttons','visual-builder'),
    	"type"				=> "heading-mini",
 		'name_bold'			=> true,
		'separator'				=> 'before',
	];
				
		
 
	$option['lightbox_button']=
	[
		"name"				=> __('Lightbox Button','visual-builder'),
    	"type"				=> "radio",
		'default'			=> 'show',
		'none'				=> 'hide',
 		'options'			=> array(
 								'show'=> __('Show','visual-builder'),
								'hide'=> __('Hide','visual-builder'),
								),
 	];
 
		
	$option['addwish']=
	[
		'name'					=> __('Add to Wish Button','visual-builder'),
		'type'					=> 'radio',
		'default'					=> 'show',
		'none'				=> 'hide',
		'options'				=> array(
									'show'	=> __('Show','visual-builder'),
									'hide'	=> __('Hide','visual-builder'),
								),
								
	];	

	
	$option['addcompare']=
	[
		'name'					=> __('Add to Compare Button','visual-builder'),
		'type'					=> 'radio',
		'default'					=> 'show',
		'none'				=> 'hide',
 		'options'				=> array(
									'show'	=> __('Show','visual-builder'),
									'hide'	=> __('Hide','visual-builder'),
								),
								
	];	
 

	$option['share']=
	[
		"name"					=> __('Share Buttons','visual-builder'),
		'type'					=> 'radio',
 		'default'					=> 'show',
		'none'				=> 'hide',
   		'options'				=> array(
 										'show'=> __('Show','visual-builder'),
										'hide'=> __('Hide','visual-builder'),
									),
 	]; 


 	$share['share_label_text']=
	[
		"name"					=> __('Label Text','visual-builder'),
     	"type"					=> "text",
   		"input_width"			=> "100%",
   		"placeholder"			=>  vb_translate_default('share'),
   	];
	 

   	$share['share_list']=[
		"name"					=> __('Share Buttons List','visual-builder'),
   		"type"					=> "radio",
    	"default"				=>  vb_element_default( 'share_list'),
  		"options"				=> array(
 										"" 			=> __('Default','visual-builder'),
 										"custom"			=> __('Custom','visual-builder'),
										),
   	];
	 
   	$share_buttons['network']=[
		"name"					=> __('Network','visual-builder'),
   		"type"					=> "select",
		"options"				=> vb_recommended_share(''),
   	];
    
   	 
	$share_buttons['share_custom_label']=[
		"name"					=> __('Custom Label','visual-builder'),
   		"type"					=> "text",
   		"input_width"			 => '100%',
	];
    
	$default=array(
		'l'.wp_rand(100000000, 999999999)	=>  array( 
			"network"		=> "facebook",
 			),
		'l'.wp_rand(100000000, 999999999)	=> array( 
			"network"		=> "twitter",
   			),
		'l'.wp_rand(100000000, 999999999)	=> array( 
			"network"		=> "linkedin",

 			), 		 
 	);	 
 
 	$share['share_buttons']=
	[
		"name"					=> __('Share Buttons','visual-builder'),
   		"type"					=> "list",
   		"full_width"			=> true,
   		"preview"				=> true,
   		"preview_title"				=> 'network',
   		"options"				=> $share_buttons,
   		"or_fold"				=> ['custom'=>'share_list'],
  	 	"default" 				=>$default,
	];
 	$share['share_view']=
	[
		"name"					=> __('View','visual-builder'),
   		"type"					=> "radio",
		"preview"				=> true,
 		
		"options"				=>array(
									''			=>__('Default','visual-builder'),
									'icon-text'	=>__('Icon & Text','visual-builder'),
									'icon'		=>__('Icon','visual-builder'),
									'text'		=>__('Text','visual-builder'),
									
									),
 	];

	$share['share_target_url' ]=
	[
		"name"			=> __('Target Url','visual-builder'),			
		"type"			=> "radio",
		"default"		=> "current_page",
 		"preview"		=> true,
		"options"		=>array(
									''=>__('Default','visual-builder'),
									'current_page'=>__('Current Page','visual-builder'),
 									'custom'=>__('Custom','visual-builder'),
 									),
	];
	$share['share_custom_url' ]=
	[
		"name"			=> __('Custom Url','visual-builder'),			
		"type"			=> "text",
		"preview"		=> true,
 		"or_fold"		=>array("custom"=>"target_url"),
		"input_width"		=>'100%',
 	];
	
	$share['share_custom_title' ]=
	[
		"name"			=> __('Custom Title','visual-builder'),			
		"type"			=> "text",
		"preview"		=> true,
 		"or_fold"		=>array("custom"=>"target_url"),
		"input_width"		=>'100%',
	];	


	$option['share_options']=
	[
		"name"					=> __('Share Buttons Options','visual-builder'),
		'type'					=> 'toggle',
 		'icon'					=> 'vb_icn_setting',
 		'or_fold'					=> ['show'=>'share',''=>'share'],
 		'options'				=> $share,
  		 
 	]; 	 		
 	$option['template_end']=
	[
 		"type"					=>  'end',
		"or_unfold"				=> 'template',
 	];	
		
/*************************************************************************************************************************************************************************
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
 																	Layout
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
**************************************************************************************************************************************************************************/  
	$option['tab_group'][__('Layout','visual-builder')]=
	[
		"or_unfold"		=> 'template',
 	];
 	 
	$default=is_rtl()?'_rtl':'';
	$end=is_rtl()?'start':'end';
	$start=is_rtl()?'end':'start'; 
	 
	$option['layout']=
	[ 
		"name"					=> __('Layout','visual-builder'),
 		"id"					=> "layout",
 		"type"					=> "radio_image",
		"column_500"			=> "3",
		"column_width_700"		=> "70px",
		"column_width"			=> "100px",
		
 		"group"					=>__('Layout','visual-builder'),
   		"options"				=>  array( 
										""						=>  VISUALBUILDER_DIR.'framework/assets/image/slider_default'.$default.'.png',
										"normal"				=>  VISUALBUILDER_DIR.'framework/assets/image/slider_normal.png',
										"horizontal"			=>  VISUALBUILDER_DIR.'framework/assets/image/slider_horizontal.png',
										"vertical-end"			=>   VISUALBUILDER_DIR.'framework/assets/image/slider_vertical_'.$end.'.png',
										"vertical-start"		=> VISUALBUILDER_DIR.'framework/assets/image/slider_vertical_'.$start.'.png',
 		),	 						
 		
  	]; 
	$layout =vb_element_default('single_product_image_layout');

 	foreach (vb_repsonsive_array() as $id =>$responsive) {
    	$option["thumbnail_item{$id}"]=
	[ 
		"name"					=> __('Thumbnail Item','visual-builder'),
 		"id"					=> "thumbnail_item",
 		"group"					=>__('Layout','visual-builder'),
 		"placeholder"			=>  '5', 
  		"or_fold"				=> array( 
										"horizontal" => "layout" ,
										"vertical-start" => "layout",
										"vertical-end" => "layout"
		),
 		"responsive"			=>  $responsive,
  		"type"					=> "select",
		"options"				=> array(
										'' 				 => __('Default','visual-builder'),
										'1' 				 => '1',
										'2' 				 => '2',
										'3' 				 => '3',
										'4' 				 => '4',
										'5' 				 => '5',
										'6' 				 => '6',
										'7' 				 => '7',
										'8' 				 => '8',
										'9' 				 => '9',
										'10' 				 => '10',
										'11' 				 => '11',
										'12' 				 => '12',
				),						
		
  		
  	]; 	 
 	if($layout=='horizontal' || $layout=='vertical-start'|| $layout=='vertical-end'){
		$option["thumbnail_item{$id}"]['or_fold']['']='layout';
	}
	if(empty($id)){
		unset($option['thumb_item']['options']['']);	
	}
  
	$option['between'.$id]=
	[
			"name"					=> __('Space Between','visual-builder'),
			"type"					=> "number",
 			"unit"					=> 'px',
			"responsive"			=> $responsive,
			"range"					=> true,
			"max"					=> '100',
 		"group"					=>__('Layout','visual-builder'),
		"size_picker"		 	=>  'space_size',

 	];	
		 
	}
/*************************************************************************************************************************************************************************
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
 																	Slider
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
**************************************************************************************************************************************************************************/  
	$option['tab_group'][__('Slider','visual-builder')]=
	[
		"or_unfold"		=> 'template',
 	];
	
	$option['slider']=
	[
  		"name"					=> __('Slider','visual-builder'),
  		"type"					=> "total_control",
		"preview"				=> 	true,
  		"options"				=> "slider", 
   		"group"					=>  __('Slider','visual-builder'),
    	];	 
	
  
 	$option['arrows']=
	[
  		"name"					=> __('Arrows','visual-builder'),
  		"type"					=> "total_control",
		"preview"				=> 	true,
  		"options"				=> "arrows", 
		"default" 				=> array(
									"arrows"			 => "1",
  								),
 		"group"					=>  __('Slider','visual-builder'),
   		"remove_options"		=> array( 'arrows_position','arrows_between'),

  	];	
	
 	$option['thumbnail_arrows']=
	[
  		"name"					=> __('Thumbnail Arrows','visual-builder'),
  		"type"					=> "total_control",
		"preview"				=> 	true,
  		"options"				=> "thumbnail_arrows", 
		"default" 				=> array(
									"thumbnail_arrows"			 => "1",
  								),
								
								
 		"group"					=>  __('Slider','visual-builder'),
   	];	
 
  
 
 	$option['pager']=
	[
  		"name"					=> __('Pager','visual-builder'),
  		"type"					=> "according",
		"preview"				=> 	true,
  		"options"				=> "pager",
		
 		"default" 				=> array(
									"pager"			 => "1",
 								),	
								
 		"group"				=>  __('Slider','visual-builder'),
   		"remove_options"		=> ['pager_start','pager_end'],
   		
  	];
 	if($layout=='normal' ){
		$option["pager"]['or_fold']['']='layout';
	}
 
 
 /*************************************************************************************************************************************************************************
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
 																	Slider
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
**************************************************************************************************************************************************************************/  
 	$option['tab_group'][__('Image Style','visual-builder')]=
	 [
		"or_unfold"		=> ['default'=>'template'  ],
 	 ]; 
	 
	 
	$option['image_style']=
	[
   		"name"					=> __('Image Style','visual-builder'),
	
  		"type"					=> "total_control",
		"preview"				=> 	true,
  		"options"				=> "image_style", 
   		"group"					=> __('Image Style','visual-builder'),
   		"remove_options"		=>array(
										'image_style_start', 
										'image_style_end', 
										'image_align', 
 										'image_space',
 										'image_width', 				
 										'image_max_width', 				
 										'image_stretch'=>array('options','preview'),
										 'image_width_second',
										 'image_max_width_second',
										 'image_height_second',
										 'image_ratio_second', 				
 										 
					),			
	];	

 
	 $option['image_style']['change_options']['image_stretch']=	array(
																'options'=>array(
																			'' =>__('Default','visual-builder'),
																			'auto' =>__('Auto','visual-builder'),
																			'height' =>__('Height','visual-builder'),
																			'ratio' =>__('Ratio','visual-builder')
																),
										); 
	if(vb_element_default('single_product_image_stretch')==='height'){
		$option['image_style']['change_options']['image_height']['or_fold']=[''=>'image_stretch']; 
		$option['image_style']['change_options']['image_height_tablet']['or_fold']=[''=>'image_stretch']; 
		$option['image_style']['change_options']['image_height_mobile']['or_fold']=[''=>'image_stretch']; 
 	}
 
										
	if(vb_element_default('single_product_image_stretch')==='ratio'){
		$option['image_style']['change_options']['image_ratio']['or_fold']=[''=>'image_stretch']; 
		$option['image_style']['change_options']['image_ratio_tablet']['or_fold']=[''=>'image_stretch']; 
		$option['image_style']['change_options']['image_ratio_mobile']['or_fold']=[''=>'image_stretch']; 
 	}
 
	if(vb_element_default('single_product_image_stretch')==='height' || vb_element_default('single_product_image_stretch')==='ratio'){
		$option['image_style']['change_options']['object_fit']['or_fold']=[''=>'image_stretch']; 
 	}
	
	if(vb_element_default('single_product_object_fit')==='cover'){
		$option['image_style']['change_options']['object_position']['or_fold']=[''=>'object_fit']; 
 	}
	
	
 
	$option['image_style']['change_options']['image_stretch']['default']=''; 
	$option['image_style']['change_options']['image_height']['preview']=''; 
	$option['image_style']['change_options']['image_height_tablet']['preview']=''; 
	$option['image_style']['change_options']['image_height_mobile']['preview']=''; 
	$option['image_style']['change_options']['image_ratio']['preview']=''; 
	$option['image_style']['change_options']['image_ratio_tablet']['preview']=''; 
	$option['image_style']['change_options']['image_ratio_mobile']['preview']=''; 
 
	
	$option['zoomove_background']=
	[
		"name"					=> __('Zoom and Move Background Color','visual-builder'),
   		"type"					=> "color",
		"preview"				=> 	true,
 		'separator'				=> 'before',
   		"group"					=> __('Image Style','visual-builder'),
 		'or_fold'				=> array('show'=>'zoomove'),
		"color_picker"		 	=>  true,
		
     ];	
	

	
	/********************************************* Thumb ***********************************************/
	$option['tab_group'][__('Thumbnail Style','visual-builder')]=
	 [
		 'or_fold'			=>	array('horizontal' => 'layout' ,'vertical-start' => 'layout','vertical-end' => 'layout'),
		 
	 ]; 
 	if($layout=='horizontal' || $layout=='vertical-start'|| $layout=='vertical-end'){
		$option['tab_group'][__('Thumbnail Style','visual-builder')]['or_fold']['']='layout';
	}
	 
	 $option['thumbnail_style']=
	[
  		"type"					=> "total_control",
		"preview"				=> 	true,
  		"options"				=> "thumbnail_style", 
   		"group"					=> __('Thumbnail Style','visual-builder'),
   		"remove_options"		=>array(
										'thumbnail_style_start', 
										'thumbnail_style_end', 
	 				
 										 
					),			
    ];	
	if(vb_element_default('single_product_thumbnail_object_fit')==='cover'){
		$option['thumbnail_style']['change_options']['thumbnail_object_position']['or_fold']=[''=>'thumbnail_object_fit']; 
 	}
	
	/*************************************************************************************************************************************************************************
	--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
																		lightbox button style
	--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
	**************************************************************************************************************************************************************************/   
	$button_style['button_position']=
	[
		"name"				=> __('Button Position','visual-builder'),
    	"type"				=> "select",
		"group"					=>  __('Content Style','visual-builder'),
		'name_bold'			=> true,
  		'options'			=> array(
								''=> __('Default','visual-builder'),
								'outside-top'   => __('Outside (Top)', 'visual-builder'),
								'outside-center'   => __('Outside (Center)', 'visual-builder'),
								'outside-bottom-center' => __('Outside (Bottom Center)', 'visual-builder'),
								'inside-top'    => __('Inside (Top)', 'visual-builder'),
								'inside-center'    => __('Inside (Center)', 'visual-builder'),
								'inside-bottom' => __('Inside (Bottom)', 'visual-builder'),
 								'inside-bottom-center' => __('Inside (Bottom Center)', 'visual-builder'),
 								),
 	];
	foreach (vb_repsonsive_array() as $id =>$responsive) { 
  		$button_style["button_space{$id}"]= 
		[
			"name"					=> __('Outer Spacing','visual-builder'),
			"type"					=> "size",
			"unit"					=> [''=>'%','px'=>'px','em'=>'em'  ],
			"range"					=>  true,
			"min"					=>  '-200',
			"max"					=>  '200',
			
			"range_px"				=>  true,
			"min_px"				 =>  '-100',
			"max_px"				 =>  '100',
			"step_px"				=>  '1',
			"range_em"				=>  true,
			"min_em"				=>  '-10',
			"max_em"				=>  '10',
			"step_em"				=>  '0.1',
 			"responsive"			=> $responsive,
			"preview"				=>true,
			"size_picker"	=> "space_size",
 		];	
		
			
		$button_style["button_between{$id}"]=
		[
			"name"					=> __('Space Between','visual-builder'),
			"type"					=> "number",
			"unit"					=> "px",
			"range"					=> true,
			"max"					=> '100',
			"preview"				=> true,
 			"responsive"			=> $responsive,
			"size_picker"	=> "space_size",
 		]; 
		
 	 
 
	 
	}
	
  	$button_style['button_style']=
	[
 		"name"					=>  __('Buttons Style','visual-builder'),
 		"type"					=> "toggle",
		"prefix"				=> 	'button_',
		"icon"					=> 	'vb_icn_style',
 		"options"				=>  'prefix_style',
		"remove_options"		 =>  array(
										'button_icon_color',
										'button_icon_hover_color',
										'button_text_shadow',
										'button_hover_text_shadow',
										'button_text_stroke',
										'button_hover_text_stroke',
										'button_transition',
									),
  		  
	];	
	foreach (vb_repsonsive_array() as $id =>$responsive) { 
		
		$button_style['button_style']['add_options'][0]["button_size{$id}"]=
		[
			"name"					=>  __('Size','visual-builder'),
			"type"					=> "size",
			"unit"					=> [''=>'px','em'=>'em' ],
			"range"					=> true,
			"max"					=> '200',
			"range_em"				=> true,
			"max_em"				=>  '10',
			"step_em"				=>  '0.1',
			"responsive"			=> $responsive,
			"preview"				=> true,
			"size_picker"				=> 'font_size',		
 		];	
 		$button_style['button_style']['add_options'][0]["button_padding{$id}"]=
		[
			"name"					=> __('Padding','visual-builder'),
			"type"					=> "size",
			"unit"					=> [''=>'px','em'=>'em' ],
			"range"					=>  true,
			"max"					=>  '100',
			"range_em"				=>  true,
			"max_em"				=>  '10',
			"step_em"				=>  '0.1',
			"preview"				=> 	true,
			"responsive"			=> $responsive,
			"default"		=> '',
			"size_picker"			=> "space_size",
		]; 	  	
 	}
	$button_style['button_style']['change_options']['button_color']['name']=__('Icon Color','visual-builder');
	$button_style['button_style']['change_options']['button_hover_color']['name']=__('Icon Color','visual-builder');
	
	
	$option['button_style_option']=
	[
		"name"					=>  __('Buttons Style','visual-builder'),
		"type"					=> "according",
		"preview"				=> 	true,
		"prefix"				=> 	'button_',
		"group"					=>  __('Content Style','visual-builder'),
		"options"				=> $button_style, 
 
	];	 
 
	
 
	/*****************************************************************************************************************************************************
	******************************************************************************************************************************************************
	
																		Badge Style
																			
	*////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////// 
	$option['badge_style']=
	[
		"name"					=>  __('Badges Style','visual-builder'),	
		"type"					=> "according",
		"preview"				=> 	true,
		"group"					=>  __('Content Style','visual-builder'),
		"options"				=> "product_badge_style", 
		"remove_options"		=> ['badge_style_heading','badge_style_start','badge_style_end'], 
	];	

 	$option['badge_style']['change_options']['badge_style_start']['or_fold']=[
																				['percentage'=>'sale_type','text'=>'sale_type'],
																				['text'=>'featured_type'],
																				['text'=>'comingsoon_type'],
 																				['show'=>'custom_badge']
																			];
		
			
   	$option['badge_style']['change_options']['sale_style']['or_fold']= ['percentage'=>'sale_type','text'=>'sale_type'];
   	$option['badge_style']['change_options']['sale_style']['remove_options']= ['sale_position'];
		
	if(vb_element_default('single_product_sale_type','product_sale_type')!=='hide'){
	
		$option['badge_style']['change_options']['badge_style']['or_fold'][0]= ['hide!'=>'sale_type'];	
   		$option['badge_style']['change_options']['sale_style']['or_fold']=['hide!'=>'sale_type'];	
  	}  
   	$option['badge_style']['change_options']['featured_style']['remove_options']= ['featured_position'];
  	$option['badge_style']['change_options']['featured_style']['or_fold']= ['text'=>'featured_type'];	
	
  	if(vb_element_default('single_product_featured_type','product_featured_type')!=='hide'){
		$option['badge_style']['change_options']['featured_style']['or_fold'][1]= ['hide!'=>'featured_type'];	
   		$option['badge_style']['change_options']['featured_style']['or_fold']=['hide!'=>'featured_type'];	
 	}
	
   	$option['badge_style']['change_options']['comingsoon_style']['remove_options']= ['comingsoon_position'];
 	$option['badge_style']['change_options']['comingsoon_style']['or_fold']= ['text'=>'comingsoon_type'];	
 	if(vb_element_default('single_product_comingsoon_type','product_comingsoon_type')!=='hide'){
		$option['badge_style']['change_options']['badge_style']['or_fold'][2]= ['hide!'=>'comingsoon_type'];	
   		$option['badge_style']['change_options']['comingsoon_style']['or_fold']=['hide!'=>'comingsoon_type'];	
 	}
   	$option['badge_style']['change_options']['custom_badge_style']['remove_options']= ['custom_badge_position'];
 	$option['badge_style']['change_options']['custom_badge_style']['or_fold']= ['show'=>'custom_badge'];	
 	if(vb_element_default('single_product_custom_badge','product_custom_badge')!=='hide'){
 		$option['badge_style']['change_options']['badge_style']['or_fold'][4]= ['hide!'=>'custom_badge'];	
 		$option['badge_style']['change_options']['custom_badge_style']['or_fold']['hide!']='custom_badge';
 	}  
 	


 /*************************************************************************************************************************************************************************
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
 																	Share Buttons Style
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
**************************************************************************************************************************************************************************/
	$option['share_buttons_style']=
	[
		"name"					=>  __('Share Buttons Style','visual-builder'),	
		"type"					=> "according",
		"preview"				=> 	true,
		"group"					=>  __('Content Style','visual-builder'),
		"options"				=> "share_buttons_style", 
		"remove_options"		=> array(
										"share_style_heading",
										"share_style_start",
										"share_style_end",
									),

	];	
 	/********************************************* Element ***********************************************/
	$option['element']=
	[
  		"type"					=> "total_control",
		"preview"				=> 	true,
  		"options"				=> "element", 
  	];
	$global['single_product_images']['options']=$option;
     return $global;
} 
}

 /*************************************************************************************************************************************************************************
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
 																		Image Slider Config
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
**************************************************************************************************************************************************************************/
 
if( ! function_exists( 'vb_single_product_images_config' ) ) {
add_filter('vb_element_single_product_images', 'vb_single_product_images_config');
function  vb_single_product_images_config( $args=array() ) {
 
	extract(vb_extract($args));
  	$data=is_array($data)?$data:array();
	
	wp_reset_postdata();
	 if(vb_empty($data,'template')==='default'){
		 if(!empty($preview)){
		  $product =vb_get_first_product();
		 }
    		 if(function_exists( 'vb_woocommerce_show_product_images' )) {
 			 woocommerce_show_product_images();
		 }
		 
		 
	 }else{
		 vb_woocommerce_show_product_images($data,$preview);
 	 }
	
	wp_reset_postdata();
     
}
}

 

 /*************************************************************************************************************************************************************************
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
 																		Image Slider Css
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
**************************************************************************************************************************************************************************/
if( ! function_exists( 'vb_single_product_images_css' ) ) {
add_filter('vb_element_css_single_product_images', 'vb_single_product_images_css');
function  vb_single_product_images_css( $args=array() ) {
	extract(vb_extract($args));
 
	$wrapper=$wrapper.' .vb-el-'.$key.' *';
 
	$css='';
	$item_css='';  
	$layout=vb_empty($data,'layout','normal');
  	$item_css.=vb_slider_style_css($data,$responsive); 
	$item_css.=vb_image_style_css($data,$responsive); 
	$item_css.=vb_module_style_css($data,$responsive); 
   	if($layout == 'horizontal' || $layout == 'vertical-start' || $layout == 'vertical-end' ){
  		$item_css.=vb_thumbnail_style_css($data,$responsive); 

  	}  
	$item_css.=vb_style_css('--vb-product-btn',$data,'button',$responsive); 
	$item_css.=vb_product_badge_css($data,$responsive);
    
 	$css.=vb_item_css($wrapper,$item_css);
	
	$share_css =vb_style_css('--vb-share',$data,'share',$responsive,'','px','%','em'); 
 	$css.=vb_item_css('body .vb-sub-'.$key.' *',$share_css);

 	if(vb_empty($data,'template')!=='default'){
		return $css;
	}else{
		return array();
	}
} 
}
 /*************************************************************************************************************************************************************************
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
 																		Single product add_to_cart Style
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
**************************************************************************************************************************************************************************/
if( ! function_exists( 'vb_single_product_images_style' ) ) {
add_filter('vb_element_style_single_product_images', 'vb_single_product_images_style');
function  vb_single_product_images_style( $args=array() ) {
	extract(vb_extract($args));
  	$style=array();
 	$style=vb_icon_fontfamily($style,$data,'lightbox_button_icon');
 	$style=vb_icon_fontfamily($style,$data,'share_icon');
 	$style=vb_style_fontfamily($style,$data,'badge_typography','font_family'); 
		 
		 
	if(vb_empty($data,'template')!=='default'){
		return $style;
	}else{
		return array();
	}
	
} 
}
  /*************************************************************************************************************************************************************************
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
 																		Preview Image Slider
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
**************************************************************************************************************************************************************************/
if( ! function_exists( 'vb_preview_single_product_images' ) ) {
add_action('vb_preview_main_element','vb_preview_single_product_images');
function  vb_preview_single_product_images() {
	?>
	<script type="text/javascript" > 
 	jQuery(document).ready(function($) {
		vb_preview_element_css['single_product_images'] = function($object_args){
			var $args =Object.assign({}, $object_args);

			var $key =$args.key;
			var $wrapper =$args.wrapper+' .vb-el-'+$key+' *';
			var $data =$args.data;
			var $responsive =$args.responsive;
			
 			var $css='';
			var $item_css='';
			var $layout=vb_isset($data,'layout',vb_empty(vb_element_default,'single_product_image_layout'));

			$item_css+= vb_slider_style_css($data,$responsive); 
   			$item_css+=vb_module_style_css($data,$responsive); 
			$item_css+=vb_image_style_css($data,$responsive); 
 			 
 			if($layout == 'horizontal' || $layout == 'vertical' ){
				$item_css+=vb_thumbnail_style_css($data,$responsive); 

			} 
			$item_css+=vb_style_css('--vb-product-btn',$data,'button',$responsive); 
			$item_css+=vb_product_badge_css($data,$responsive);
 			$css+=vb_item_css($wrapper,$item_css);
 
			$share_css =vb_style_css('--vb-share',$data,'share',$responsive,'','px','%','em'); 
			$css+=vb_item_css('body .vb-sub-'+$key+' *',$share_css);
  			if(vb_empty($data,'template')!=='default'){
				return vb_isset($css);
			}else{
				return {};
			}
		
		};
		 
			 
		vb_preview_element_style['single_product_images'] = function($object_args){
			var $args =Object.assign({}, $object_args);
			var $key =$args.key;
 			var $data =$args.data;
 			var $style = {};
			$style=vb_icon_fontfamily($style,$data,'lightbox_button_icon');
			$style=vb_icon_fontfamily($style,$data,'share_icon');
			$style=vb_style_fontfamily($style,$data,'badge_typography','font_family'); 
			
 			if(vb_empty($data,'template')!=='default'){
				return vb_isset($style);
			}else{
				return {};
			}
  		};
 	   
	 }); 
 
	</script>
	<?php
 
}
 
}