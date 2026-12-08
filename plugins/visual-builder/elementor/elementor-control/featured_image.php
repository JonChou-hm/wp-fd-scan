<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit; // Exit if accessed directly.
}
/*************************************************************************************************************************************************************************
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
 																	Rating Style Elementor
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
**************************************************************************************************************************************************************************/  
if( ! function_exists( 'vb_featured_image_elementor' ) ) {
function vb_featured_image_elementor() {
	$elementor['featured_image_start']= 
	[
		"label"					=> __('Featured Image','visual-builder'),
		"type"					=> "section_start",
   	];	
	 
	 
	
 	$elementor['featured_image']=
	[
		'label'					=> __('Featured Image','visual-builder'),
		'type'					=> 'switcher',
		'name_bold'				=> true,
 		'return_value'			=> 'show',
	];
	


	$elementor['featured_image_type']=
	[
		'label'					=> __('Featured Image Type','visual-builder'),
		'type'					=> 'select',
		'condition'				=> ['featured_image'=> 'show'],
		'default'				=> 'slider',
   		'options'				=> [
										"slider"	=> __('Visual Slider','visual-builder'),
										"image"		=> 	__('Custom Image','visual-builder'),
										"src"		=> __('Image Src','visual-builder'),
									],
				
	];	
 
  	
	
 	$elementor['featured_image_slider']=
	[
		'label'					=> __('Select a Slider','visual-builder'),
		'type'					=> 'select',
		'options'				=> vb_visualslider_options([],true),
		'conditions' 			=> [
			'relation'			=> 'and',
			'terms'				=> [
 				[
					'name' => 'featured_image_type',
					'operator' => '==',
					'value' => 'slider'
				],
				[
					'name' => 'featured_image',
					'operator' => '==',
					'value' => 'show'
				]
			]
		],
 				
	];
	
	$elementor['featured_image_image']=
	[
		'label'					=> __('Custom Image','visual-builder'),
		'type'					=> 'image',
		'conditions' 			=> [
			'relation'				=> 'and',
			'terms'					=> [
 				[
					'name' => 'featured_image_type',
					'operator' => '==',
					'value' => 'image'
				],
				[
					'name' => 'featured_image',
					'operator' => '==',
					'value' => 'show'
				]
			]
		],
		
	];	
	
	$elementor['featured_image_image_size']=
	[
		'label'					=> __('Image Size','visual-builder'),
		'type'					=> 'select',
		'options'				=> vb_all_image_sizes([],true),
		'conditions' 			=> [
			'relation'				=> 'and',	
			'terms'					=> [
 				[
					'name' => 'featured_image_type',
					'operator' => '==',
					'value' => 'image'
				],
				[
					'name' => 'featured_image',
					'operator' => '==',
					'value' => 'show'
				]
			]
		]
	];	
	
	
	$elementor['featured_image_src']=
	[
		'label'					=> __('Image Src','visual-builder'),
		'type'					=> 'text',
		'input_width'			 => '100%',
		'conditions' 			=> [
			'relation'				=> 'and',	
			'terms'					=> [
 				[
					'name' => 'featured_image_type',
					'operator' => '==',
					'value' => 'src'
				],
				[
					'name' => 'featured_image',
					'operator' => '==',
					'value' => 'show'
				]
			]
		]
	];	
	 
	$elementor['featured_image_link']=
	[
    	"label"					=> __('Featured Image Link','visual-builder'),
    	"type"					=> "url",
   		"placeholder"			=> __('Paste URL or type','visual-builder'),
     	"options"				=> 'url',
		'conditions' 			=> [
			'relation'				=> 'and',	
			'terms'					=> [

				[
					'name' => 'featured_image_type',
					'operator' => '!==',
					'value' => 'slider'
				],
				[
					'name' => 'featured_image',
					'operator' => '==',
					'value' => 'show'
				]
			]	
		],		
		
 	];
	
	

 	$elementor['featured_image_end']= 
	[
		"type"					=> "section_end",
 
 		 
  	];	 

	return $elementor;
}
}

/*************************************************************************************************************************************************************************
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
 																	Rating Style Elementor
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
**************************************************************************************************************************************************************************/  
if( ! function_exists( 'vb_featured_image_style_elementor' ) ) {
function vb_featured_image_style_elementor() {
	$elementor['featured_image_style_start']= 
	[
		"label"					=> __('Featured Image Style','visual-builder'),
		"type"					=> "section_start",
		"tab"					=> \Elementor\Controls_Manager::TAB_STYLE,
		'condition'				=> ['featured_image'=>'show'] 
   	];	
	 

 	$elementor['featured_image_object_fit']=
	[
		"label"					=> __('Object Fit','visual-builder'),
		"type"					=> "select" ,
		"css"					=> '--vb-featured-img-ob-fit',
		'condition'			=> ['featured_image_type!' => 'slider']	,
		 
	 
  		"options"				=>  array(
										''				=>	__('Default','visual-builder'),
										'fill'			=>	__('Fill','visual-builder'),
										'cover'			=>	__('Cover','visual-builder'),
										'contain'		=>	__('Contain','visual-builder'),
 									),
						
											 
  
	]; 	
	
 
 	$elementor['featured_image_object_position']=
	[ 
		"label"					=> __('Object Fit Position','visual-builder'),
		"type"					=> "select" ,
		"css"					=> '--vb-featured-img-ob-pos',
  		"options"				=> vb_object_position_options([],true),		
		'conditions' 			=> [
			'relation'				=> 'and',	
			'terms'					=> [
 				[
					'name' => 'featured_image_object_fit',
					'operator' => '==',
					'value' => 'cover'
				],
				[
					'name' => 'featured_image_type',
					'operator' => '!==',
					'value' => 'slider'
				]
		
			]	
		]	
		
 	]; 	
	 
  	$elementor['featured_image_width']=
	[
		"label"					=> __('Featured Image Width','visual-builder'),
		"type"					=> "slider" ,
		'size_units' 			=> ['%', 'px', 'em'],
		'range'					=> ['px' => [  'min' => 0, 'max' => 1000 ]],
 		"css"					=> '--vb-featured-img-wt',
				

   	];
	
	$featured_image_box_style = vb_prefix_style_elementor( __('Featured Image','visual-builder'),'featured_image_','--vb-featured-img');
	unset($featured_image_box_style['featured_image_color']);
	unset($featured_image_box_style['featured_image_hover_color']);
	unset($featured_image_box_style['featured_image_icon_color']);
	unset($featured_image_box_style['featured_image_icon_hover_color']);
	unset($featured_image_box_style['featured_image_background']);
	unset($featured_image_box_style['featured_image_hover_background']);
  	$featured_image_box_style['featured_image_tabs_start']['condition']= ['featured_image'=>'show'];
	$elementor = array_replace($elementor, $featured_image_box_style);

 	$elementor['featured_image_style_end']= 
	[
		"type"					=> "section_end",
 
 		 
  	];	 

	return $elementor;
}
}