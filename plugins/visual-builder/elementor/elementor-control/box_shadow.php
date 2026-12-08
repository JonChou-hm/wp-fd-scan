<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit; // Exit if accessed directly.
}
/*************************************************************************************************************************************************************************
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
 																 Shadows Elementor
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
**************************************************************************************************************************************************************************/
if( ! function_exists( 'vb_shadow_elementor' ) ) {
function vb_shadow_elementor($prefix_id='',$prefix_css='') {
 
	$elemenetor["{$prefix_id}_horizontal"]=
	[
		'label'					=> __('Horizontal', 'visual-builder'),
		'type'					=> 'slider',
		'size_units'			=> ['px'],
		'range'					=> ['px' => [ 'min' => -50, 'max' => 50 ]],
		'default'				=> ['size'=>0],
		'selectors' 			=> ['',''],
	];

	$elemenetor["{$prefix_id}_vertical"]=
	[
		'label'					=> __('Vertical', 'visual-builder'),
		'type'					=> 'slider',
		'size_units'			=> ['px'],
		'range'					=> ['px' => [ 'min' => -50, 'max' => 50 ]],
		'default'				=> ['size'=>0],
		'selectors' 			=> ['',''],
	];


	$elemenetor["{$prefix_id}_blur"]=
	[
		'label'					=> __('Blur', 'visual-builder'),
		'type'					=> 'slider',
		'size_units'			=> ['px'],
		'range'					=> ['px' => [  'min' => 0, 'max' => 100 ]],
		'default'				=> ['size'=>0],
		'selectors' 			=> ['',''],
			 
	];
  
	$elemenetor["{$prefix_id}_spread"]=
	[
		'label'					=> __('Spread', 'visual-builder'),
		'type'					=> 'slider',
		'size_units'			=> ['px'],
		'range'					=> ['px' => [  'min' => 0, 'max' => 100 ]],
		'default'				=> ['size'=>0],
		'selectors' 			=> ['',''],

			 
	];
	
	$elemenetor["{$prefix_id}_color"]=
	[
		'label'					=> __('Color', 'visual-builder'),
		'type'					=> 'color',
 		'default'				=> '',
 		'selectors' 			=> [
		'{{WRAPPER}} [class*="vb-el-"] *' => "{$prefix_css}-sd:{{{$prefix_id}_horizontal.SIZE}}px {{{$prefix_id}_vertical.SIZE}}px {{{$prefix_id}_blur.SIZE}}px {{{$prefix_id}_spread.SIZE}}px  {{{VALUE}} {{{$prefix_id}_position.VALUE}};",
		],
			 
	];
	$elemenetor["{$prefix_id}_position"]=
	[
		"label"				=> 	__('Position','visual-builder'),
		"type"				=> "select",
 		'default'				=> ' ',
		"options"			=>  array( 
									" "			=> esc_html__('Outset','visual-builder'),
									"inset"		=> esc_html__('Inset','visual-builder'),
								),
		'selectors' 			=> ['',''],
	];
  
	 return $elemenetor;	
 
}
}
 
