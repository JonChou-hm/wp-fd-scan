<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit; // Exit if accessed directly.
}
/*************************************************************************************************************************************************************************
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
 																	Module Ekementor
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
**************************************************************************************************************************************************************************/  
if( ! function_exists( 'vb_module_elementor' ) ) {
function vb_module_elementor() {
	$elementor['layout_start']= 
	[
		"label"					=>  __('Layout','visual-builder'),
		"type"					=> "section_start",
		"tab"					=> \Elementor\Controls_Manager::TAB_LAYOUT,
   	]; 	
	$elementor['layout']=
	[
		'label'					=> __('Layout Position', 'visual-builder'),
		'type'					=>'choose',
		'default' 				=> 'top',
		"responsive"			=> true,
		'options'				=> array(
										'start' =>  'eicon-h-align-left',
										'top' =>   'eicon-v-align-top',
										'end' =>  'eicon-h-align-right',
									),
 	 
	];


	$elementor['layout_align']=
	[
		'label'					=> __('Image Alignment', 'visual-builder'),
		'type'					=>'choose',
		'default' 				=> '',
		"responsive"			=> true,
		'options'				=> array(
										''			=>  'eicon-ban',
										'start' 	=>  'eicon-v-align-top',
										'center' 		=>   'eicon-v-align-middle',
										'end' 		=>  'eicon-v-align-bottom',
									),
		"css"					=>  '--vb-layout-ag: {{VALUE}};',
 	 
	];
	 

	$elementor['align']=
	[
		'label'					=> __('Details Alignment', 'visual-builder'),
		'type'					=>'choose',
		'default' 				=> '',
		"responsive"			=> true,
		'options'				=>  vb_text_align_options([],'elementor'),
		"css"					=>  '--vb-ag: {{VALUE}};',
 	 
	];
	
 
	$elementor['grid']=
	[
		'label'					=> __('Columns', 'visual-builder'),
		'type'					=>'select',
 		'default'				=> '3',
 		"responsive"			=> true,
		'options'				=>  vb_column_carousel_options([],true),
  	]; 
	
	$elementor['row']=
	[
		'label'					=> __('Row', 'visual-builder'),
		'type'					=>'select',
 		'default'				=> '',
 		'options'				=> array(
										'' => __('Default', 'visual-builder'),
										'1' => '1',
										'2' => '2',
										'3' => '3', 
									),
  	]; 

	$elementor['between']=
	[
		'label'					=> __('Space Between Item', 'visual-builder'),
		'type'					=>'slider',
 		'responsive'			=> true,
		'size_units' 			=> ['px'],
		'css' 					=> '--vb-gap',

  	]; 
 	$elementor['layout_end']= 
	[
 		"type"					=> "section_end",
   	]; 	 
	return $elementor;

 }
}

/*************************************************************************************************************************************************************************
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
 																	Module Ekementor
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
**************************************************************************************************************************************************************************/  
if( ! function_exists( 'vb_post_module_glider_elementor' ) ) {
function vb_post_module_glider_elementor() {
	$elementor['layout_start']= 
	[
		"label"					=>  __('Layout','visual-builder'),
		"type"					=> "section_start",
		"tab"					=> \Elementor\Controls_Manager::TAB_LAYOUT,
   	]; 	
	$elementor['layout']=
	[
		'label'					=> __('Layout Position', 'visual-builder'),
		'type'					=>'choose',
		'default' 				=> 'top',
		"label_block"			=> true,
		'options'				=> array(
										'start'					=>  'vb-image-start',
										'top'					=>   'vb-image-top',
										'end'					=>  'vb-image-end',
										'center'				=>  'vb-image-center',
										"glider_start"			=>  'vb-image-glider_start',  
										"glider_top"			=>  'vb-image-glider_top',  
										"glider_end"			=>  'vb-image-glider_end',  
										"glider_center"			=>  'vb-image-glider_center', 
 										"glider_top_start"		=>  'vb-image-glider_top_start',  
										"glider_top_end"		=>  'vb-image-glider_top_end', 
										"glider_center_start"	=>  'vb-image-glider_center_start', 
										"glider_center_end"		=>  'vb-image-glider_center_end', 
										"glider_center_top"		=>  'vb-image-glider_center_top', 
									),
 	 
	];

	$elementor['grid']=
	[
		'label'					=> __('Columns', 'visual-builder'),
		'type'					=>'select',
 		'default'				=> '3',
 		"responsive"			=> true,
		'tablet_default' => '',
        'mobile_default' => '',
		"condition"		 		=> array('layout'=>["start","end","top","center"]),		
 		'options'				=>  vb_column_carousel_options([],true),
   	]; 
	$glider=[
		'glider_start'			=> 3,
		'glider_top'			=> 9,
		'glider_end'			=> 3,
		'glider_center'			=> 30,
		'glider_top_start'		=> 8,
		'glider_top_end'		=> 8,
		'glider_center_start'	=> 8,
		'glider_center_end'		=> 8,
		'glider_center_top'		=> 18,
	
	];
	
	foreach($glider as $glider_layout => $glider_item){
		$glider_options = array();
		for($i = 1; $i <= $glider_item; $i++) {
			$glider_name =str_replace('glider_', '', $glider_layout);
			$glider_options["{$glider_name}_{$i}"] =  "vb-image-{$glider_name}_{$i}";
		}
		$elementor["{$glider_layout}"]=
		[
			"label"					=> __('Glider','visual-builder'),
			'type'					=>'choose',
			'default' 				=> "{$glider_name}_1",
			"label_block"			=> true,
			"condition"		 		=> array('layout'=>"{$glider_layout}"),		
 			"options"				=> $glider_options,	
		];		
	}
	/*************************************************************************************************************************************************************************
	--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
																		Layout Align
	--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
	**************************************************************************************************************************************************************************/
	$elementor['layout_align']=
	[
		'label'					=> __('Image Alignment', 'visual-builder'),
		'type'					=>'choose',
		'default' 				=> '',
		"condition"		 		=> array('layout!'=>["glider_center","center"]),		
		'options'				=> array(
										''			=>  'eicon-ban',
										'start' 	=>  'eicon-v-align-top',
										'center' 	=>   'eicon-v-align-middle',
										'end' 		=>  'eicon-v-align-bottom',
									),
		"css"					=>  '--vb-layout-ag: {{VALUE}};',

	];
	
	$elementor['layout_align_second']=
	[
		'label'					=> __('Image Alignment', 'visual-builder').' '.__('in Second Layout','visual-builder'),
		'type'					=>'choose',
		'default' 				=> '',
		"condition"		 		=> array('layout'=>["glider_start","glider_top","glider_top","glider_top","glider_top_start","glider_top_end"]),
		'options'				=> array(
										''			=>  'eicon-ban',
										'start' 	=>  'eicon-v-align-top',
										'center' 	=>   'eicon-v-align-middle',
										'end' 		=>  'eicon-v-align-bottom',
									),
  	 	'selectors' 			=> ['{{WRAPPER}} [class*="vb-el-"] .vb-second *' =>  '--vb-layout-ag:{{VALUE}};']
	];	
	 

	/*************************************************************************************************************************************************************************
	--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
																		 Align
	--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
	**************************************************************************************************************************************************************************/
	$elementor['align']=
	[
		'label'					=> __('Details Alignment', 'visual-builder'),
		'type'					=>'choose',
		'default' 				=> '',
		"responsive"			=> true,
		'options'				=>  vb_text_align_options([],'elementor'),
		"css"					=>  '--vb-ag: {{VALUE}};',
 	 
	];
	

	$elementor['align_second']=
	[
		'label'					=> __('Details Alignment', 'visual-builder').' '.__('in Second Layout','visual-builder'),
		'type'					=>'choose',
		'default' 				=> '',
		"responsive"			=> true,
		'options'				=>  vb_text_align_options([],'elementor'),
		"condition"		 		=> array('layout'=>['glider_top_start','glider_top_end','glider_center_start','glider_center_end','glider_center_top']),
  	 	'selectors' 			=> ['{{WRAPPER}} [class*="vb-el-"] .vb-second *' =>  '--vb-ag:{{VALUE}};']
 	 
	];
		
 
 
	$elementor['between']=
	[
 
		'label' => __( 'Space Between Item', 'visual-builder' ),
		'type' => 'vb_slider',
		'size_units' => array( 'px', 'em', 'rem' ),
		'min' => 0,
		'max' => 100,
		'step' => 1,
		'default' => array(
			'size' => 10,
			'unit' => 'px',
		),
		'global_sizes' => array(
			'' => __( 'Custom', 'visual-builder' ),
			'var(--vb-fn-sz-xs)' => __( 'Extra Small', 'visual-builder' ),
			'var(--vb-fn-sz-s)' => __( 'Small', 'visual-builder' ),
			'var(--vb-fn-sz-m)' => __( 'Medium', 'visual-builder' ),
			'var(--vb-fn-sz-l)' => __( 'Large', 'visual-builder' ),
			'var(--vb-fn-sz-xl)' => __( 'Extra Large', 'visual-builder' ),
			'var(--vb-fn-sz-xxl)' => __( 'XX-Large', 'visual-builder' ),
		
	)
];
 
	$elementor["hide_scrollbar"]=
	[
		"label"					=> __('Hide Scrollbar','visual-builder'),
		"type"					=> "switcher",
 
   		"group"				=>__('Layout','visual-builder'),
 	]; 
 	$elementor['layout_end']= 
	[
 		"type"					=> "section_end",
   	]; 	 
	return $elementor;

 }
}


/*************************************************************************************************************************************************************************
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
 																	Module Ekementor
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
**************************************************************************************************************************************************************************/  
if( ! function_exists( 'vb_post_module_carousel_elementor' ) ) {
function vb_post_module_carousel_elementor() {
	$elementor['layout_start']= 
	[
		"label"					=>  __('Layout','visual-builder'),
		"type"					=> "section_start",
		"tab"					=> \Elementor\Controls_Manager::TAB_LAYOUT,
   	]; 	
	$elementor['layout']=
	[
		'label'					=> __('Layout Position', 'visual-builder'),
		'type'					=>'choose',
		'default' 				=> 'top',
		"label_block"			=> true,
		'options'				=> array(
										'start'					=>  'vb-image-start',
										'top'					=>   'vb-image-top',
										'end'					=>  'vb-image-end',
										'center'				=>  'vb-image-center',
										 
									),
 	 
	];

	$elementor['grid']=
	[
		'label'					=> __('Columns', 'visual-builder'),
		'type'					=>'select',
 		'default'				=> '3',
		'tablet_default' => '',
        'mobile_default' => '',
		"responsive"			=> true,
 
 		'options'				=>  vb_column_carousel_options([],true),
   	]; 
	$elementor['row']=
	[
		'label'					=> __('Row', 'visual-builder'),
		"type"					=> "select",
 		"options"				=> array(
										'' 				 => __('Default','visual-builder'),
										'1' 				 => '1',
										'2' 				 => '2',
										'3' 				 => '3', 
									),	
 	 
	];
	/*************************************************************************************************************************************************************************
	--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
																		Layout Align
	--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
	**************************************************************************************************************************************************************************/
	$elementor['layout_align']=
	[
		'label'					=> __('Image Alignment', 'visual-builder'),
		'type'					=>'choose',
		'default' 				=> '',
		"condition"		 		=> array('layout!'=>["center"]),		
		'options'				=> array(
										''			=>  'eicon-ban',
										'start' 	=>  'eicon-v-align-top',
										'center' 	=>   'eicon-v-align-middle',
										'end' 		=>  'eicon-v-align-bottom',
									),
		"css"					=>  '--vb-layout-ag: {{VALUE}};',

	];
	
	 

	/*************************************************************************************************************************************************************************
	--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
																		 Align
	--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
	**************************************************************************************************************************************************************************/
	$elementor['align']=
	[
		'label'					=> __('Details Alignment', 'visual-builder'),
		'type'					=>'choose',
		'default' 				=> '',
		"responsive"			=> true,
		'options'				=>  vb_text_align_options([],'elementor'),
		"css"					=>  '--vb-ag: {{VALUE}};',
 	 
	];
	
 
	
 
	$elementor['between']=
	[
		'label'					=> __('Space Between Item', 'visual-builder'),
		'type'					=>'slider',
 		'responsive'			=> true,
		'size_units' 			=> ['px'],
		'css' 					=> '--vb-gap',

  	]; 
 
	$elementor["hide_scrollbar"]=
	[
		"label"					=> __('Hide Scrollbar','visual-builder'),
		"type"					=> "switcher",
  	]; 
 	$elementor['layout_end']= 
	[
 		"type"					=> "section_end",
   	]; 	 
	return $elementor;

 }
}