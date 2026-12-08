<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit; // Exit if accessed directly.
}
/*************************************************************************************************************************************************************************
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
 																	Border Elementor 
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
**************************************************************************************************************************************************************************/  
if( ! function_exists( 'vb_border_elementor' ) ) {
function vb_border_elementor($prefix_id='',$prefix_css='') {
	
 
	$elementor["{$prefix_id}_width"]=
	[
		'label'       => __('Width','visual-builder'),
		'type'        => 'multi_options',
		'size_units'  => ['px', 'em'],
		'default'     => [
							'top' => '',
							'right' => '',
							'bottom' => '',
							'left' => '',
						],
		'css'     		=> "{$prefix_css}-br-wt"
 
	];
	$elementor["{$prefix_id}_style"]=
	[
		'label'			=> __('Style','visual-builder'),
		'type'			=> 'select',
 		'default'		=> '',
		'options'		=> [
								''         => __('Solid','visual-builder'),
								'dotted'   => __('Dotted','visual-builder'),
								'dashed'   => __('Dashed','visual-builder'),
								'double'   => __('Double','visual-builder'),
								'groove'   => __('Groove','visual-builder'),
							],
		'css'			=> "{$prefix_css}-br-st"
 
	];	


	$elementor["{$prefix_id}_color"]=
	[
		'label'			=> __('Color','visual-builder'),
		'type'			=> 'color',
 		'default'		=> '',
 		'css'			=> "{$prefix_css}-br-cr"
 
	];	  
 	return $elementor;
}
}

/*************************************************************************************************************************************************************************
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
 																	Border Elementor 
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
**************************************************************************************************************************************************************************/  
if( ! function_exists( 'vb_border_gradient_elementor' ) ) {
function vb_border_gradient_elementor($prefix_id='',$prefix_css='') {
	
 
	$elementor["{$prefix_id}_width"]=
	[
		'label'       => __('Width','visual-builder'),
		'type'        => 'multi_options',
		'size_units'  => ['px', 'em'],
		'default'     => [
							'top' => '',
							'right' => '',
							'bottom' => '',
							'left' => '',
						],
		'css'     		=> "{$prefix_css}-br-wt"
 
	];
	$elementor["{$prefix_id}_style"]=
	[
		'label'			=> __('Style','visual-builder'),
		'type'			=> 'select',
 		'default'		=> '',
		'options'		=> [
								''         => __('Solid','visual-builder'),
								'dotted'   => __('Dotted','visual-builder'),
								'dashed'   => __('Dashed','visual-builder'),
								'double'   => __('Double','visual-builder'),
								'groove'   => __('Groove','visual-builder'),
							],
		'css'			=> "{$prefix_css}-br-st"
 
	];	


	$elementor["{$prefix_id}_color"]=
	[
		'label'			=> __('Color','visual-builder'),
		'type'			=> 'color',
 		'default'		=> '',
 		'css'			=> "{$prefix_css}-br-cr"
 
	];	
	
	$elementor["{$prefix_id}_color_second"]=
	[
		'label'			=> __('Gradient Color','visual-builder'),
		'type'			=> 'color',
 		'default'		=> '',
 		'selectors' 			=> [
		
		'body {{WRAPPER}} [class*="vb-el-"] *' => "{$prefix_css}-br-cr:transparent;{$prefix_css}-br-bg:linear-gradient({{".$prefix_id."_orientation.VALUE}},{{".$prefix_id."_color.VALUE}},{{".$prefix_id."_color_second.VALUE}}) ;",
		]
	];	  	 

	$elementor["{$prefix_id}_orientation"]=
	[
		'label'			=> __('Gradient Orientation','visual-builder'),
		'type'			=> 'select',
 		'default'		=> '90deg',
 		'selectors' 	=> ['',''],
 		'options' 		=> [
							'90deg' => '→', 
							'180deg' => '↓', 
							'-225deg' => '↘', 
							'45deg' => '↗', 
						 
 		]
	];	  	 

 
	
 
	
	
 	return $elementor;
}
}

/*************************************************************************************************************************************************************************
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
 																	Between Border Elementor 
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
**************************************************************************************************************************************************************************/   
if( ! function_exists( 'vb_between_border_elementor' ) ) {
function vb_between_border_elementor($prefix_id='',$prefix_css='') {
	

 
	$elementor["{$prefix_id}_width"]=
	[
		'label'       => __('Width','visual-builder'),
		'type'        => 'slider',
		'size_units'  => ['px'],
		'default'     => ['size' => '']
  
	];
	$elementor["{$prefix_id}_style"]=
	[
		'label'			=> __('Style','visual-builder'),
		'type'			=> 'select',
 		'default'		=> '',
		'options'		=> [
								''         => __('Solid','visual-builder'),
								'dotted'   => __('Dotted','visual-builder'),
								'dashed'   => __('Dashed','visual-builder'),
								'double'   => __('Double','visual-builder'),
								'groove'   => __('Groove','visual-builder'),
							],
		'css'			=> "{$prefix_css}-br-st"
	];	


	$elementor["{$prefix_id}_color"]=
	[
		'label'			=> __('Color','visual-builder'),
		'type'			=> 'color',
 		'default'		=> '',
 		'css'			=> "{$prefix_css}-br-cr"
	];	  
  	return $elementor;
}
}


/*************************************************************************************************************************************************************************
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
 																	Border Mini Elementor 
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
**************************************************************************************************************************************************************************/  
if( ! function_exists( 'vb_border_mini_elementor' ) ) {
function vb_border_mini_elementor($prefix_id='',$prefix_css='') {
	
	
	$elementor["{$prefix_id}_width"]=
	[
		'label'       => __('Width','visual-builder'),
		'type'        => 'slider',
		'size_units'  => ['px', 'em'],
		'default'     => [
							'size' => '', 
						],
		'css'     		=> "{$prefix_css}-br-wt"
 
	];
	$elementor["{$prefix_id}_style"]=
	[
		'label'			=> __('Style','visual-builder'),
		'type'			=> 'select',
 		'default'		=> '',
		'options'		=> [
								''         => __('Solid','visual-builder'),
								'dotted'   => __('Dotted','visual-builder'),
								'dashed'   => __('Dashed','visual-builder'),
								'double'   => __('Double','visual-builder'),
								'groove'   => __('Groove','visual-builder'),
							],
		'css'			=> "{$prefix_css}-br-st"
 
	];	


	$elementor["{$prefix_id}_color"]=
	[
		'label'			=> __('Color','visual-builder'),
		'type'			=> 'color',
 		'default'		=> '',
 		'css'			=> "{$prefix_css}-br-cr"
 
	];	
 	return $elementor;
}
}


/*************************************************************************************************************************************************************************
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
 																	Border Mini Elementor 
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
**************************************************************************************************************************************************************************/  
if( ! function_exists( 'vb_border_gradient_mini_elementor' ) ) {
function vb_border_gradient_mini_elementor($prefix_id='',$prefix_css='') {
	
	
	$elementor["{$prefix_id}_width"]=
	[
		'label'       => __('Width','visual-builder'),
		'type'        => 'slider',
		'size_units'  => ['px', 'em'],
		'default'     => [
							'size' => '', 
						],
		'css'     		=> "{$prefix_css}-br-wt"
 
	];
 
$elementor["{$prefix_id}_color"]=
	[
		'label'			=> __('Color','visual-builder'),
		'type'			=> 'color',
 		'default'		=> '',
 		'css'			=> "{$prefix_css}-br-cr"
 
	];	
	
	$elementor["{$prefix_id}_color_second"]=
	[
		'label'			=> __('Gradient Color','visual-builder'),
		'type'			=> 'color',
 		'default'		=> '',
 		'selectors' 			=> [
		
		'body {{WRAPPER}} [class*="vb-el-"] *' => "{$prefix_css}-br-cr:linear-gradient({{".$prefix_id."_orientation.VALUE}},{{".$prefix_id."_color.VALUE}},{{".$prefix_id."_color_second.VALUE}}) !important;",
		]
	];	  	 

	$elementor["{$prefix_id}_orientation"]=
	[
		'label'			=> __('Gradient Orientation','visual-builder'),
		'type'			=> 'select',
 		'default'		=> '90deg',
 		'selectors' 	=> ['',''],
 		'options' 		=> [
							'90deg' => '→', 
							'180deg' => '↓', 
							'-225deg' => '↘', 
							'45deg' => '↗', 
						 
 		]
	];	  	 
 	return $elementor;
}
}