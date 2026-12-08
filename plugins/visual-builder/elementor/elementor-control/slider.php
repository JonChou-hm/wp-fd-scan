<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit; // Exit if accessed directly.
}
/*************************************************************************************************************************************************************************
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
 																	Slider Elementor
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
**************************************************************************************************************************************************************************/  
if( ! function_exists( 'vb_slider_elementor' ) ) {
function vb_slider_elementor() {
	$elementor=[];
	$elementor['slider_start']= 
	[
		"label"					=>  __('Slider','visual-builder'),
		"type"					=> "section_start",
		"tab"					=> \Elementor\Controls_Manager::TAB_LAYOUT,
  	];	
	
	$elementor['auto']=[
		"label"					=> __('Auto Play','visual-builder'),
   		"type"					=> "switcher",
		"default"				=>  '',
	]; 	 	  		 
  	  		 
		  
	$elementor['effect']=
	[
		"label"					=> __('Effect','visual-builder'),
   		"type"					=> "select",
		"default"				=>  'slide',
		"options"				=>  array( 
										""			=> __('Default','visual-builder'),
										"slide"			=> __('Slide','visual-builder'),
										"fade"			=> __('Fade','visual-builder'),
									),
									 
  	]; 	

	$elementor['loop']=
	[
		"label"					=> __('Loop','visual-builder'),
   		"type"					=> "switcher",
		"default"				=>  '',
  	]; 	
	$elementor['speed']=
	[
		"label"					=> __('Animation Speed','visual-builder'),
 		"placeholder"			=>  '1000', 
 		"type"					=> "number",
   	]; 	 
	
	$elementor['pause']=
	[
		"label"					=> __('Animation Pause Time','visual-builder'),
 		"placeholder"			=>  '10000', 
  		"type"					=> "number",
  		"width"					=> "1000px",
   	]; 	   	
 
	$elementor['slider_end']= 
	[
 		"type"				=> "section_end",
  	];	
	return $elementor;
} 
}
/*************************************************************************************************************************************************************************
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
 																	Pager Elementor
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
**************************************************************************************************************************************************************************/  
if( ! function_exists( 'vb_pager_elementor' ) ) {
function vb_pager_elementor() {
	
	$elementor['pager_start']= 
	[
		"label"					=>  __('Pager','visual-builder'),
		"type"					=> "section_start",
		"tab"					=> \Elementor\Controls_Manager::TAB_LAYOUT,
  	];	
	
	 
	$elementor['pager']=[
		"label"					=> __( 'Pager', 'visual-builder' ),
   		"type"					=> "switcher",
		"default"				=>  '',
	]; 	 	  		 


	$elementor['pager_visibility']=[
		"label"					=> __( 'Visibility', 'visual-builder' ),
   		"type"					=> "select",
 		'default'				=> 'hover',
		'condition' 			=> ['pager' => 'yes'],
		'options'   			=> array(
										'hover' => __( 'Hover', 'visual-builder' ),
										'fixed' => __( 'Fixed', 'visual-builder' ),
									),
	]; 	 	
	 
 
	$elementor['pager_space']=
	[
		"label"					=> __('Outer Spacing','visual-builder'),
		"type"					=> "slider" ,
		'size_units' 			=> ['px', 'em'],
		"responsive"			=>	true,
		'condition' 			=> ['pager' => 'yes'],
		"css"					=> '--vb-pg-sp',
	];
	
	$elementor["pager_tabs_start"]=[
		"type"					=>"tabs_start",
		'condition' 			=> ['pager' => 'yes'],
		
	];	
 	foreach (vb_hover_array() as $id =>$hover) {
		$css = !empty($id) ? '-hv' : '';
		$elementor["pager_{$hover}_start"]=
		[	
			"label"				=> 	empty($id)? __('Normal','visual-builder'):__('Active','visual-builder'),
			"type"				=> "tab_start",
		];	
	 
 		$elementor["pager_{$id}color"]=
		[
			"label"					=> __('Pager Color','visual-builder'),
			"type"					=> "color",
			"css"					=> "--vb-pg{$css}-cr",
  		]; 
	  
    	$elementor["pager_{$hover}_end"]=["type"=> "tab_end"];			
	}
   	$elementor["pager_tabs_end"]=["type"=> "tabs_end"];		
	
	$elementor["pager_end"]= 
	[
 		"type"					=> "section_end",
	];	
		
	return 	$elementor;	
 
}
}
/*************************************************************************************************************************************************************************
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
 																	Arrows Elementor
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
**************************************************************************************************************************************************************************/
if( ! function_exists( 'vb_arrows_elementor' ) ) {
function vb_arrows_elementor() {
	
	$elementor['arrows_start']= 
	[
		"label"					=>  __('Arrows','visual-builder'),
		"type"					=> "section_start",
		"tab"					=> \Elementor\Controls_Manager::TAB_LAYOUT,
  	];	

	$elementor['arrows']=[
		"label"					=> __( 'Arrows', 'visual-builder' ),
   		"type"					=> "switcher",
		"default"				=>  'yes',
	]; 	 	  		 

		  
	$elementor['arrows_position']=
	[
		"label"					=> __('Position','visual-builder'),
   		"type"					=> "select",
		'condition' 			 => [
				'arrows'          => 'yes',
 		],
		'default'  				 => '',
		'options'  				 => [
				"" 		=>  __('Default','visual-builder'),
				'tbox'    => __( 'in Title Box', 'visual-builder' ),
				'content' => __( 'in Content', 'visual-builder' ),
			],
  	]; 	

  		  
	$elementor['arrows_visibility']=
	[
		"label"					=> __('Visibility','visual-builder'),
   		"type"					=> "select",

		'condition'				 => [
										'arrows'          => 'yes',
										'arrows_position' => 'content',
									],		
		'options' 				  => [
										"" 		=>  __('Default','visual-builder'),
										'hover' => __( 'Hover', 'visual-builder' ),
										'fixed' => __( 'Fixed', 'visual-builder' ),
									 ],
  	]; 	

	

	$elementor['arrows_space']=
	[
		'label'					=> __( 'Outer Spacing', 'visual-builder' ),
   		"type"					=> "slider",
		'size_units'			=> [ '%', 'px', 'em' ],
		'range'   				=> [
										'px' => [ 'min' => -100, 'max' => 100 ],
										'em' => [ 'min' => -10, 'max' => 10, 'step' => 0.1 ],
										'%'  => [ 'min' => -200, 'max' => 200 ],
									],
		'condition' 			 => [
										'arrows'          => 'yes',
										'arrows_position' => 'content',
									],
		'css' 					=>  '--vb-aw-sp: {{SIZE}}{{UNIT}};',
			
		
	];
	
 
 
	$elementor["arrows_between"]=
	[
		"label"					=> __('Space Between','visual-builder'),
		"type"					=> "slider" ,
		'size_units' 			=> ['px', 'em'],
 		"css"					=> "--vb-aw-gap",
		'condition'				 => [
										'arrows'          => 'yes',
  										'arrows_position' => 'tbox',
									]		
	];
	
  	if(vb_element_default('arrows_position')==='content'){
		$elementor['arrows_visibility']['condition']=['arrows'=> 'yes','arrows_position!'=>'tbox'];
		$elementor['arrows_space']['condition']=['arrows'=> 'yes','arrows_position!'=>'tbox'];
		$elementor["arrows_between"]['condition']=['arrows'=> 'yes','arrows_position'=>'tbox'];
	}
	if(vb_element_default('arrows_position')==='tbox'){
		$elementor['arrows_visibility']['condition']=['arrows'=> 'yes','arrows_position'=>'content'];
		$elementor['arrows_space']['condition']=['arrows'=> 'yes','arrows_position'=>'content'];		
		$elementor["arrows_between"]['condition']=['arrows'=> 'yes','arrows_position!'=>'content'];
	}
	 
	$arrow_style['arrows_size']=
	[
		"label"					=> __('Size','visual-builder'),
		"type"					=> "slider" ,
		'size_units' 			=> ['px', 'em'],
		"responsive"			=>	true,
		'condition'				 => [
										'arrows'          => 'yes',
 									],
		"css"					=> '--vb-aw-sz',
	];
	 

	$arrow_style["arrows_padding"]=
	[
		"label"					=> __('Padding','visual-builder'),
		"type"					=> "multi_options" ,
		"responsive"			=>	true,
		"size_units"			=> ['px','em' ,'%'],
		'condition'				 => [
										'arrows'          => 'yes',
 									],
		"css"					=> "--vb-aw-pd",
	]; 
	 


	  
	$arrow_style= array_replace($arrow_style,vb_prefix_style_elementor(__('Arrows Color','visual-builder'),'arrows_','--vb-aw'));	

  	unset($arrow_style['arrows_icon_color']);
	unset($arrow_style['arrows_icon_hover_color']); 
 
 	$elementor['arrows_style']=
	[
		"label"					=> __('Box Style','visual-builder'),
		"type"					=> "toggle",
		"icon"					=> "vb_icn_style",
  		"options"				=> $arrow_style,
		"condition"			=> ['arrows'=>["yes"]],
	];
	  ; 
  	  
 
  	$elementor["arrows_end"]= 
	[
 		"type"					=> "section_end",
	];	
	 
	return $elementor;
	 
}
}
