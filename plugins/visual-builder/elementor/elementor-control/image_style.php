<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit; // Exit if accessed directly.
}
/*************************************************************************************************************************************************************************
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
 																	Tbox Style Elementor
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
**************************************************************************************************************************************************************************/  
if( ! function_exists( 'vb_image_style_elementor' ) ) {
function vb_image_style_elementor($notread=false) {
	
	$elementor['image_style_start']= 
	[
		"label"					=>  __('Image Style', 'visual-builder'),
		"type"					=> "section_start",
		"tab"					=> \Elementor\Controls_Manager::TAB_STYLE,
  	];	
	 
	$elementor['image_space']=
	[
		"label"					=> __('Outer Spacing','visual-builder'),
		"type"					=> "slider" ,
		'size_units' 			=> ['px', 'em'],
		"responsive"			=>	true,
		"css"					=> '--vb-img-sp',
	];
	
	
	$elementor['image_width']=
	[
		"label"					=> __('Image Width','visual-builder'),
		"type"					=> "slider" ,
		'size_units' 			=> ['%', 'px', 'em'],
		'range'					=> ['px' => [  'min' => 0, 'max' => 1000 ]],
		"responsive"			=>	true,
		"css"					=> '--vb-img-wt',
	];
	
	
	$elementor['image_width_second']=
	[
		"label"					=> __('Image Width','visual-builder').' '.__('in Second Layout','visual-builder'),
		"type"					=> "slider" ,
		'size_units' 			=> ['%', 'px', 'em'],
 		'condition'				=> ['layout!'=> ['start','top','end','center']],		
		"responsive"			=>	true,
  	 	'selectors' 			=> [
			'{{WRAPPER}} [class*="vb-el-"] .vb-second *' 						=> '--vb-img-wt:{{SIZE}}{{UNIT}};',
			'{{WRAPPER}} [class*="vb-el-"] .vb-second-width *'					=> '--vb-img-wt:{{SIZE}}{{UNIT}};',
			'(tablet){{WRAPPER}} [class*="vb-el-"] .vb-second *'				=> '--vb-img-wt:{{SIZE}}{{UNIT}};',
			'(tablet){{WRAPPER}} [class*="vb-el-"] .vb-second-width_tablet *'   => '--vb-img-wt:{{SIZE}}{{UNIT}};',
			'(mobile){{WRAPPER}} [class*="vb-el-"] .vb-second *'				=> '--vb-img-wt:{{SIZE}}{{UNIT}};',
			'(mobile){{WRAPPER}} [class*="vb-el-"] .vb-second-width_mobile *'   => '--vb-img-wt:{{SIZE}}{{UNIT}};',
	 
		]		
	];
	
	$elementor['image_max_width']=
	[
		"label"					=> __('Image Max Width','visual-builder'),
		"type"					=> "slider" ,
		'size_units' 			=> ['%', 'px', 'em'],
		'range'					=> ['px' => [  'min' => 0, 'max' => 1000 ]],
		"responsive"			=>	true,
		"css"					=> '--vb-img-mx-wt',
	];	

	$elementor['image_max_width_second']=
	[
		"label"					=> __('Image Max Width','visual-builder').' '.__('in Second Layout','visual-builder'),
		"type"					=> "slider" ,
		'size_units' 			=> ['%', 'px', 'em'],
		'range'					=> ['px' => [  'min' => 0, 'max' => 1000 ]],
 		'condition'				=> ['layout!'=> ['start','top','end','center']],		
		"responsive"			=>	true,
  	 	'selectors' 			=> [
			'{{WRAPPER}} [class*="vb-el-"] .vb-second *' 						=> '--vb-img-mx-wt:{{SIZE}}{{UNIT}};',
			'{{WRAPPER}} [class*="vb-el-"] .vb-second-width *'					=> '--vb-img-mx-wt:{{SIZE}}{{UNIT}};',
			'(tablet){{WRAPPER}} [class*="vb-el-"] .vb-second *'				=> '--vb-img-mx-wt:{{SIZE}}{{UNIT}};',
			'(tablet){{WRAPPER}} [class*="vb-el-"] .vb-second-width_tablet *'   => '--vb-img-mx-wt:{{SIZE}}{{UNIT}};',
			'(mobile){{WRAPPER}} [class*="vb-el-"] .vb-second *'				=> '--vb-img-mx-wt:{{SIZE}}{{UNIT}};',
			'(mobile){{WRAPPER}} [class*="vb-el-"] .vb-second-width_mobile *'   => '--vb-img-mx-wt:{{SIZE}}{{UNIT}};',
	 
		]		
	];

	$elementor['image_stretch']=
	[
		"label"					=> __('Image Stretch','visual-builder'),
		"type"					=> "select" ,
		'options'				 => [
										''       =>  __('Default', 'visual-builder'),
										 'auto'   =>  __('Auto', 'visual-builder'),
										 'height' =>  __('Height', 'visual-builder'),
										 'ratio'  =>   __('Ratio', 'visual-builder'),
									],
 	];	
	 	  
  
	$elementor['image_height']=
	[
		"label"					=> __('Image Height','visual-builder'),
		"type"					=> "slider" ,
		'size_units' 			=> ['px', '%', 'em'],
		'range'					=> ['px' => [  'min' => 0, 'max' => 1000 ]],
		"responsive"			=>	true,
		"css"					=> '--vb-img-ht',
 		'condition'				=> ['image_stretch' => 'height'],
	];
 

	$elementor['image_height_second']=
	[
		"label"					=> __('Image Height','visual-builder').' '.__('in Second Layout','visual-builder'),
		"type"					=> "slider" ,
		'size_units' 			=> ['%', 'px', 'em'],
		'range'					=> ['px' => [  'min' => 0, 'max' => 1000 ]],
		"responsive"			=>	true,
 		'condition'				=> ['image_stretch' => 'height','layout!'=> ['start','top','end','center']],		
  	 	'selectors' 			=> [
			'{{WRAPPER}} [class*="vb-el-"] .vb-second *' 						=> '--vb-img-ht:{{SIZE}}{{UNIT}};',
			'{{WRAPPER}} [class*="vb-el-"] .vb-second-width *'					=> '--vb-img-ht:{{SIZE}}{{UNIT}};',
			'(tablet){{WRAPPER}} [class*="vb-el-"] .vb-second *'				=> '--vb-img-ht:{{SIZE}}{{UNIT}};',
			'(tablet){{WRAPPER}} [class*="vb-el-"] .vb-second-width_tablet *'   => '--vb-img-ht:{{SIZE}}{{UNIT}};',
			'(mobile){{WRAPPER}} [class*="vb-el-"] .vb-second *'				=> '--vb-img-ht:{{SIZE}}{{UNIT}};',
			'(mobile){{WRAPPER}} [class*="vb-el-"] .vb-second-width_mobile *'   => '--vb-img-ht:{{SIZE}}{{UNIT}};',
	 
		]		
	]; 
 
 	$elementor['image_ratio']=
	[
		"label"					=> __('Image Ratio','visual-builder'),
		"type"					=> "slider" ,
		'size_units' 			=> ['px'],
      	'range'    				=> ['px' => ['min' => 0,'max' => 2,'step' => 0.01]],
		"responsive"			=>	true,
 	 	'css'					=> '--vb-img-ratio',
 	 	'remove_unit'					=> true,
 		'condition'				=> ['image_stretch' => 'ratio'],
 	];
 
 	$elementor["image_ratio_second"]=
	[
		"label"					=> __('Image Ratio','visual-builder').' '.__('in Second Layout','visual-builder'),
		"type"					=> "slider" ,
		'size_units' 			=> ['px'],
      	'range'    				=> ['px' => ['min' => 0,'max' => 2,'step' => 0.01]],
		"responsive"			=>	true,
 	 	'css'					=> '--vb-img-ratio',
 	 	'remove_unit'			=> true,
 		'condition'				=> ['image_stretch' => 'ratio','layout!'=> ['start','top','end','center']],		
		'selectors' 			=> [
			'{{WRAPPER}} [class*="vb-el-"] .vb-second *' 							=> '--vb-img-ratio:{{SIZE}};',
			'{{WRAPPER}} [class*="vb-el-"] .vb-second-stretch *'					=> '--vb-img-ratio:{{SIZE}};',
 			'(tablet){{WRAPPER}} [class*="vb-el-"] .vb-second-stretch_tablet *'  	=> '--vb-img-ratio:{{SIZE}};',
 			'(mobile){{WRAPPER}} [class*="vb-el-"] .vb-second-stretch_mobile *'		=> '--vb-img-ratio:{{SIZE}};',
	 
		]		
 	];
 
 	$elementor['object_fit']=[
		"label"					=> __('Object Fit','visual-builder'),
		"type"					=> "select" ,
 		'condition' 			=> ['image_stretch' => ['height', 'ratio']],
  		"options"				=>  array(
										''			=>	__('Default','visual-builder'),
										'fill'			=>	__('Fill','visual-builder'),
										'cover'			=>	__('Cover','visual-builder'),
										'contain'			=>	__('Contain','visual-builder'),
 									),
		"css"					=> '--vb-img-ob-fit',
 	]; 	
	
 
 	$elementor['object_position']=[ 
		"label"					=> __('Object Fit Position','visual-builder'),
		"type"					=> "select" ,
  		"condition"				=> ['object_fit'=>'cover'],
 		"options"				=>  vb_object_position_options([],true),
		"css"					=> '--vb-img-ob-pos',
 	]; 	
 
	$image_style['image_padding']=
	[
		"label"					=> __('Padding','visual-builder'),
		"type"					=> "slider" ,
		'size_units' 			=> [ 'px', 'em','%'],
		'range'					=> ['px' => [  'min' => 0, 'max' => 1000 ]],
		"responsive"			=>	true,
		"css"					=> '--vb-img-pd',
	];
	
/*************************************************************************************************************************************************************************
  																	Hover Tabs Start
 **************************************************************************************************************************************************************************/ 
	$image_style['image_tabs_start']=["type"=>"tabs_start"];	
  
 	foreach ( vb_hover_array() as $id =>$hover) {
 	 
		$name=__('Normal','visual-builder');
		$css='';
		if($id==='hover_'){
			$name=__('Hover','visual-builder');
			$css='-hv';
		}
		$image_style["image_{$hover}_start"]=
		[	
			"label"				=> $name,
			"type"				=> "tab_start",
		];	
  	 
		$image_style["image_{$id}background"]=
		[
			"label"					=> __('Background','visual-builder'),
			"type"					=> "color",
			"css"					=> "--vb-img{$css}-bg",
  		]; 
	
		$image_style["image_{$id}overlay"]=
		[
			"label"					=> __('Background Overlay','visual-builder'),
			"type"					=> "color",
			"css"					=> "--vb-img{$css}-ol",
  		]; 
	
			
		$image_style["image_{$id}border"]=
		[
			"label"					=> __('Border','visual-builder'),
			"type"					=> "popover" ,
 			"options"				=>	vb_border_elementor("image_{$id}border","--vb-img{$css}"),
			"preview"				=> true,
		];
		
		$image_style["image_{$id}shadow"]=
		[
			"label"					=> __('Box Shadow','visual-builder'),
			"type"					=> "popover" ,
			"options"				=>	vb_shadow_elementor("image_{$id}shadow", "--vb-img{$css}"),
			"preview"				=> true,
		];

  		/*****************************************************************  Hover Tab  END  ************************************************************************************/
    	$image_style["image_{$hover}_end"]=["type"=> "tab_end"];			
	} 
	 if(!empty($notread)){
		$name=__('Not Read','visual-builder');
		$css='-notread';
		$image_style["image_notread_start"]=
		[	
			"label"				=> __('Not Read','visual-builder'),
			"type"				=> "tab_start",
		];	
  	  
		$image_style["image_notread_border"]=
		[
			"label"					=> __('Border','visual-builder'),
			"type"					=> "popover" ,
 			"options"				=>	vb_border_gradient_mini_elementor("image_notread_border","--vb-img-notread"),
			"preview"				=> true,
		];
    	$image_style["image_notread_end"]=["type"=> "tab_end"];			
	 }
	 
   	$image_style['image_tabs_end']=["type"=> "tabs_end"];			
	/*************************************************************************************************************************************************************************
  																	Hover Tabs End
 	**************************************************************************************************************************************************************************/  
 
	$image_style['image_radius']=
	[
		"label"					=> __('Border Radius','visual-builder'),
		"type"					=> "multi_options" ,
 		"css"					=> '--vb-img-rd',
	]; 
	$elementor['image_box_style']=
	[
		"label"					=>  __('Box Style','visual-builder'),
   		"type"					=> "toggle",
		"icon"					=> 	'vb_icn_style',
		"options"				=> 	$image_style
 	];   
	
	$elementor['image_swap_style']=
	[
		"label"					=>  __('Image Swap Style','visual-builder'),
   		"type"					=> "toggle",
		"icon"					=> 	'vb_icn_style',
 
		"options"				=> 	vb_image_swap_style_elementor(),
		'condition'				=>array(
 										'image_swap'    => vb_image_swap_values('all'),
 										'image_swap_second'    => vb_image_swap_values('all'),
	 									),		
  
 		];
 	$elementor['image_style_end']= 
	[
		"type"					=> "section_end",
	];	
	return $elementor;
	
}
}
 
/*************************************************************************************************************************************************************************
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
 																	Image Swap Values
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
**************************************************************************************************************************************************************************/
if( ! function_exists( 'vb_image_swap_values' ) ) {
function vb_image_swap_values($group='') {


		global $image_swap_default;

		$values['slider'] = array(
			'slider-2',
			'slider-3',
			'slider-4',
			'slider-5',
			'slider-max',
		);

		if(in_array($image_swap_default, $values['slider'])) {
			$values['slider'][5] = '';
		}

		$values['scrubbing'] = array_merge(
			array(
				'scrubbing-horizontal-2',
				'scrubbing-horizontal-3',
				'scrubbing-horizontal-4',
				'scrubbing-horizontal-5',
				'scrubbing-horizontal-max',
			),
			array(
				'scrubbing-2-vertical',
				'scrubbing-3-vertical',
				'scrubbing-4-vertical',
				'scrubbing-5-vertical',
				'scrubbing-max-vertical',
			)
		);

		if(in_array($image_swap_default, $values['scrubbing'])) {
			$values['scrubbing'][10] = '';
		}

		$values['thumbnail'] = array_merge(
			array(
				'thumbnail-horizontal-3',
				'thumbnail-horizontal-4',
				'thumbnail-horizontal-5',
				'thumbnail-horizontal-6',
			),
			array(
				'thumbnail-vertical-3',
				'thumbnail-vertical-4',
				'thumbnail-vertical-5',
				'thumbnail-vertical-6',
			)
		);

		if(in_array($image_swap_default, $values['thumbnail'])) {
			$values['thumbnail'][8] = '';
		}

		$values['all'] = array_merge(
			$values['slider'],
			$values['scrubbing'],
			$values['thumbnail']
		);

		return empty($group) ? $values : $values[$group];
	

}
}

/*************************************************************************************************************************************************************************
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
 																	Image Swap Style Elementor
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
**************************************************************************************************************************************************************************/
if( ! function_exists( 'vb_image_swap_style_elementor' ) ) {
function vb_image_swap_style_elementor() {

	$or_swap = array(
						'slider'		=> vb_image_swap_values('slider'),
						'scrubbing'		=> vb_image_swap_values('scrubbing'),
						'thumbnail'		=> vb_image_swap_values('thumbnail'),
					);

 
	$elementor['image_thumbnail_between']=
	[
		"label"					=> __('Space Between','visual-builder'),
		"type"					=> "slider" ,
		'size_units' 			=> ['px', 'em'],
		'range'					=> ['px' => [ 'min' => 0, 'max' => 100 ]],
		"responsive"			=>	true,
		"css"					=> '--vb-img-thumb-gap',
		"conditions" 			=> vb_image_swap_condition($or_swap['thumbnail']),
	];
	

 	
	$elementor['image_swap_tabs_start']=["type"=>"tabs_start"];	
  	foreach ( vb_hover_array() as $id =>$hover) {
 		$name=__('Normal','visual-builder');
		$css='';
		if($id==='hover_'){
			$name=__('Hover & Active','visual-builder');
			$css='-hv';
		}	
	
	 	$elementor["image_swap_{$hover}_start"]=
		[	
			"label"				=> $name,
			"type"				=> "tab_start",
		];	
		 
		$elementor["image_arrow_{$id}color"]=
		[
			"label"					=> __('Arrows Color','visual-builder'),
			"type"					=> "color",
			"css"					=> "--vb-img-aw{$css}-cr",
			"conditions" 			=> vb_image_swap_condition($or_swap['slider']),
		];

		$elementor["image_pager_{$id}color"]=
		[
			"label"					=> __('Pager Color','visual-builder'),
			"type"					=> "color",
			"css"					=> "--vb-img-pg{$css}-cr",
			"conditions" 			=> vb_image_swap_condition($or_swap['scrubbing']),
		];

		$elementor["image_thumbnail_{$id}border"]=
		[
			"label"					=> __('Thumbnail Border','visual-builder'),
			"type"					=> "popover" ,
			"options"				=>	vb_border_elementor("image_thumbnail_{$id}border","--vb-img-thumb{$css}"),
			"preview"				=> true,
			"conditions" 			=> vb_image_swap_condition($or_swap['thumbnail']),
		];

		$elementor["image_thumbnail_{$id}shadow"]=
		[
			"label"					=> __('Thumbnail Box Shadow','visual-builder'),
			"type"					=> "popover" ,
			"options"				=>	vb_shadow_elementor("image_thumbnail_{$id}shadow","--vb-img-thumb{$css}"),
			"preview"				=> true,
			"conditions" 			=> vb_image_swap_condition($or_swap['thumbnail']),
		];

		/*****************************************************************  Hover Tab  END  ************************************************************************************/
    	$elementor["image_swap_{$hover}_end"]=["type"=> "tab_end"];			
	}
	$elementor['image_swap_tabs_end']=["type"=> "tabs_end"];	
	

	$elementor['image_thumbnail_radius']=
	[
		"label"					=> __('Thumbnail Border Radius','visual-builder'),
		"type"					=> "multi_options" ,
		"css"					=> '--vb-img-thumb-rd',
		"conditions" 			=> vb_image_swap_condition($or_swap['thumbnail']),
	];

	 
	return $elementor;

}
}

/*************************************************************************************************************************************************************************
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
 																	Image Swap Condition
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
**************************************************************************************************************************************************************************/
if( ! function_exists( 'vb_image_swap_condition' ) ) {
function vb_image_swap_condition($values) {
global $secound;

$terms = array(
	array(
		'name'     => 'image_swap',
		'operator' => 'in',
		'value'    => $values,
	),
);

if (!empty($secound)) {
	$terms[] = array(
		'name'     => 'image_swap_second',
		'operator' => 'in',
		'value'    => $values,
	);
}

return array(
	'relation' => 'or',
	'terms'    => $terms,
);
}
}
 