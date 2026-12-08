<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit; // Exit if accessed directly.
}
/*****************************************************************************************************************************************************
******************************************************************************************************************************************************
 
														Elementor Product Title Box
 
*/////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////
	$elementor=[];
	$elementor['tbox_start']= 
	[
		"label"					=>  __('Title Box','visual-builder'),
		"type"					=> "section_start",
   	];
 
	$elementor['tbox_text']= 
	[
		"label"					=> __('Title Box Text','visual-builder'),
		"type"					=> "text",
 		"default"				=> $tbox_text ,
		"label_block"			=> true ,
	];
	$elementor['tbox_icon_type']=
	[
		"label"					=> __('Title Box Icon Type','visual-builder'),
  		"default"				=> '',
  		"none"					=> '',
  		"type"					=> "select",
     	"options"				=> array(
 										"" 				=> __('Default','visual-builder'),
 										"none" 			=> __('None','visual-builder'),
 										"icon"			=> __('Icon','visual-builder'),
 										"image"			=> __('Image','visual-builder'),
  									),
   	];
	$elementor['tbox_icon']= 
 	[
		'label'			=> __( 'Title Box Icon', 'visual-builder' ),
			'type'					=> 'vb_icon',
		'condition'		=> array('tbox_icon_type'=>'icon' ),
	];  	
 	$elementor['tbox_image']= 
 	[
		'label'			=> __( 'Title Box Image', 'visual-builder' ),
		'type'			=> 'image',
		'condition'		=> array('tbox_icon_type'=>'image' ),
	];  		
	$elementor['tbox_tag']= 
	[
		"label"					=> __('Title Box HTML Tag','visual-builder'),
		"type"					=> "select",
		"options"				=> vb_html_tag_options([],'elementor'),
	];	 

 	/*****************************************************************************************************************************************************
	******************************************************************************************************************************************************
	 
																	Product Tab
	 
	*/////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////
	if(!empty($tab)){
		$elementor['tab']= 
		[
			"label"					=> __('Show Tabs','visual-builder'),
			"type"					=> "switcher",
			"default"				=> '' ,
			"separator"				=> "before",
			"name_bold"				=> true ,
		];
		$elementor['disable_ajax']=
		[
				"label"					=> __( 'Disable Ajax','visual-builder'),
				"type"					=> "switcher",
				'condition'				=>['tab'=> 'yes'],
		]; 
	 
		$elementor['tab_all_text']= 
		[
			"label"					=> __('Tab All Text','visual-builder'),
			"type"					=> "text",
			"default"				=> '' ,
			"separator"				=> "before",
			"name_bold"				=> true ,
			'placeholder'		=>vb_translate_default('all'),		
			'condition'				=>['tab'=> 'yes'],
		];
		$elementor['tab_icon_type']=
		[
			"label"					=> __('Tab All Icon Type','visual-builder'),
			"default"				=> '',
			"none"					=> 'none',
			"type"					=> "select",
			'condition'				=>['tab'=> 'yes'],
			"options"				=> array(
											"" 			=> __('Default','visual-builder'),
											"none" 			=> __('None','visual-builder'),
											"icon" 			=> __('Icon','visual-builder'),
											"image"			=> __('Image','visual-builder'),
										),
		];
		$elementor['tab_all_icon']= 
		[
			'label'			=> __( 'Tab All Icon', 'visual-builder' ),
			'type'			=> 'vb_icon',
			'condition'		=> array('tab_icon_type'=>'icon'  ),
		]; 	
		$elementor['tab_all_image']= 
		[
			'label'			=> __( 'Tab All Image', 'visual-builder' ),
			'type'			=> 'image',
			'condition'		=> array('tab_icon_type'=>'image'  ),
		]; 		
		$tab=[];
		$tab['tab_text']= 
		[
			"label"					=> __('Title Tab','visual-builder'),
			"type"					=> "text",
			'default'				=> vb_translate_default('tab'),
		]; 
		$tab['tab_icon_type']=
		[
			"label"					=> __('Tab Icon Type','visual-builder'),
			"default"				=> '',
			"none"					=> 'none',
			"type"					=> "select",
			"options"				=> array(
											"" 			=> __('Default','visual-builder'),
											"none" 			=> __('None','visual-builder'),
											"icon" 			=> __('Icon','visual-builder'),
											"image"			=> __('Image','visual-builder'),
										),
		];
		$tab['tab_icon']= 
		[
			'label'					=> __( 'Title Tab Icon', 'visual-builder' ),
			'type'					=> 'vb_icon',
			'condition'				=> array('tab_icon_type'=>'icon'  ),
		]; 				
		
		$tab['tab_image']= 
		[
			'label'					=> __( 'Title Tab Image', 'visual-builder' ),
			'type'					=> 'image',
			'condition'				=> array('tab_icon_type'=>'image'  ),
		]; 				
		
		$tab['category']=
		[
			'label'					=> __('Category','visual-builder'),
			'type'					=> 'select',
			'options'				=>  vb_product_category_options([],'elementor'),
					
		];
			
		$tab['brand']=
		[
			'label'					=> __('Brands','visual-builder'),
			'type'					=> 'select',
			'options'				=>  vb_product_brand_options([],'elementor'),
					
		]; 
		
		$tab['date']=
		[
			'label'				=> __('Date','visual-builder'),
			'type'				=> 'select',
			'options'			=>   vb_blog_date_options([],'elementor'),
				
		];
		
		$tab['orderby']=
		[
			'label'				=> __('Orderby','visual-builder'),
			'type'				=> 'select',
			'options'			=>  vb_product_orderby_options([],'elementor'),
				
		];
		 
		$tab['order']=
		[
			'label'				=> __('Order','visual-builder'),
			'type'				=> 'select',
			'options'			=> vb_blog_order_options([],'elementor'),
					
		];
		   
		   
		$elementor['tabs']=
		[
			'label'				=> __('Add tabs','visual-builder'),
			'type'				=> 'list',
			'condition'			=> ['tab'=> 'yes'],
			'options'			=> $tab,
			'title_field' 		=> '{{{ tab_text }}}',		
		];
			
	}
				 
	/*****************************************************************************************************************************************************
	******************************************************************************************************************************************************
	 
																	View All
	 
	*/////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////
	if(!empty($view_all)){
	 
		$elementor['view_all']= 
		[
			"label"					=>  __('Show View All','visual-builder'),
			"type"					=> "switcher",
			"default"				=> '' ,
			"separator"				=> "before",
			"name_bold"				=> true ,
		]; 
	  
 		$elementor['view_all_text']= 
		[
			"label"					=>  __('View all Text','visual-builder'),
			"type"					=> "text",
			'placeholder'			=>  vb_translate_default('view_all'),
			'condition'				=>['view_all'=> 'yes'],
		]; 
	   
		$elementor['view_all_link']= 
		[
			"label"					=>  __('View all Custom Link','visual-builder'),
			"type"					=> "url",
			'condition'				=> ['view_all'=> 'yes'],
		]; 
		 
	}
/*************************************************************************************************************************************************************************
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
														Elementor Product Title Box End
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
**************************************************************************************************************************************************************************/
	$elementor['tbox_end']= 
	[
 		"type"					=> "section_end",
   	];
	
	vb_element_builder( $this,$elementor);
	$elementor=[];