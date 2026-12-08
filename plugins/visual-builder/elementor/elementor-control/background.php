<?php
/*************************************************************************************************************************************************************************
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
 																	Box Normal Mini Style
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
**************************************************************************************************************************************************************************/  
if( ! function_exists( 'vb_background_shape_elementor' ) ) {
function vb_background_shape_elementor($prefix_id='',$prefix_css='') {
	
	$elementor["{$prefix_id}_shape"]=
	[
		"label"					=> __('Shape','visual-builder'),
		"type"					=> "select",
		"preview"				=> true, 
 		"options"				=>[	
									''			=>__('None','visual-builder'),
									'concave-cut-top'=>__('Concave Cut Top','visual-builder'),
									'concave-cut-bottom'=>__('Concave Cut Bottom','visual-builder'),
									'convex-cut-top'=>__('Convex Cut Top','visual-builder'),
									'convex-cut-bottom'=>__('Convex Cut Bottom','visual-builder'),
 									],
	]; 
	
	 
	
	
	$shape_offset="{$prefix_css}-bg-shape-offset-bl-st:{{TOP}}{{UNIT}};";
	$shape_offset.="{$prefix_css}-bg-shape-offset-bl-en:{{BOTTOM}}{{UNIT}};";
	$shape_offset.="{$prefix_css}-bg-shape-offset-in-st:{{LEFT}}{{UNIT}};";
	$shape_offset.="{$prefix_css}-bg-shape-offset-in-en:{{RIGHT}}{{UNIT}};";
	 

	
	$elementor["{$prefix_id}_offset"]=
	[
		"label"					=> __('Offset','visual-builder'),
		"type"					=> "multi_options" ,
   		"size_units"			=> ['px','em' ,'%'],
		'condition'				=>["{$prefix_id}_shape"=>'concave-cut-top'],
		"preview"				=> true ,
		"css"				=> true ,
   	 	'selectors' 			=> [
			'{{WRAPPER}} [class*="vb-el-"] *' 			=> $shape_offset,
	 
		]
									
 	];
 
	 
					
	$elementor["{$prefix_id}_left"]=
	[ 
		 
		"label"					=>  __('Cut Left','visual-builder'),
 		'type'					=> 'slider',
		'condition'				=>["{$prefix_id}_shape"=>['concave-cut-top','concave-cut-bottom','convex-cut-top','convex-cut-bottom' ]],
		'size_units'			=> ['px','%'],
		'range'					=> ['px' => [ 'max' => 250, 'min' => -250],
									'%' => [ 'min' => -200,'max' => 200],],
		'css'					=> "{$prefix_css}-bg-shape-lt",
		"preview"				=> true ,
	]; 

	$elementor["{$prefix_id}_right"]=
	[ 
		 
		"label"					=>__('Cut Right','visual-builder'),
 		'type'					=> 'slider',
		'size_units'			=> ['px','%'],
		'condition'				=>["{$prefix_id}_shape"=>['concave-cut-top','concave-cut-bottom','convex-cut-top','convex-cut-bottom' ]],
		'size_units'			=> ['px','%'],
		'range'					=> ['px' => [ 'max' => 250, 'min' => -250],
									'%' => [ 'min' => -200,'max' => 200],],
		"preview"				=> true ,
		'css'					=> "{$prefix_css}-bg-shape-rt",
	]; 
	 $radius_css="{$prefix_css}-bg-shape-rd-tl:{{TOP}}{{UNIT}};";
	 $radius_css.="{$prefix_css}-bg-shape-rd-tr:{{RIGHT}}{{UNIT}};";
	 $radius_css.="{$prefix_css}-bg-shape-rd-bl:{{LEFT}}{{UNIT}};";
	 $radius_css.="{$prefix_css}-bg-shape-rd-br:{{BOTTOM}}{{UNIT}};";
	 

	$elementor["{$prefix_id}_radius"]=
	[
		"label"					=> __('Border Radius','visual-builder'),
		"type"					=> "multi_options" ,
		'condition'				=>["{$prefix_id}_shape"=>['concave-cut-top','concave-cut-bottom','convex-cut-top','convex-cut-bottom' ]],
		"preview"				=> true ,
		'selectors' 			=> ['{{WRAPPER}} [class*="vb-el-"] *' =>  $radius_css	]
	]; 
  
	return $elementor;
}
} 

 