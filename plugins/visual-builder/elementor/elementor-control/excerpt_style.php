<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit; // Exit if accessed directly.
}
/*************************************************************************************************************************************************************************
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
 																	tbox_view_all Style Elementor
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
**************************************************************************************************************************************************************************/ 
if( ! function_exists( 'vb_excerpt_style_elementor' ) ) {
function vb_excerpt_style_elementor($widget) {
	
	$widget->start_controls_section(
		'excerpt_section',
		[
			'label' => __('Excerpt Style', 'visual-builder'),
			'tab' => \Elementor\Controls_Manager::TAB_STYLE,
			'condition' => [
				'excerpt' => 'yes',
			],
		]
	); 
	vb_size_elementor(
		$widget,
		__('Outer Spacing','visual-builder'),
		'excerpt_space',
		'--vb-ex-sp'
	); 
	 
	vb_color_elementor(
		$widget,
		__('Excerpt Color','visual-builder'),
		'excerpt_color',
		'--vb-ex-cr'
	);

	vb_typography_elementor(
		$widget,
		 __('Typography','visual-builder'),
		'excerpt',
		 '--vb-ex'
	);
	$widget->end_controls_section();
	
}
}











