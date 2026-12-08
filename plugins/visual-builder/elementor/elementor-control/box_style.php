<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit; // Exit if accessed directly.
}
/*************************************************************************************************************************************************************************
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
 																	Item Style
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
**************************************************************************************************************************************************************************/  
  if( ! function_exists( 'vb_item_style_elementor' ) ) {
function vb_item_style_elementor() {
	
 	$elementor['item_style_start']= 
	[
		"label"					=> __('Item Style','visual-builder'),
		"type"					=> "section_start",
		"tab"					=> \Elementor\Controls_Manager::TAB_LAYOUT,
	];	 
 	 
 	 
	$elementor['between_border']=
	[
 		"label"					=>  __('Between Border','visual-builder'),
  		"type"					=> "popover",
		"options"				=>  vb_between_border_elementor('between_border','--vb-bw'),
	];	
 
	$elementor['item_box']=
	[
		"label"					=> __('Item Box Style','visual-builder'),
 		"type"					=> "select",
  		"default"				=> '',
 	 	'condition' 			=> ['layout!'=> ['center','glider_center']],
  		"options"			=> array(
  										""			=> __('Default','visual-builder'),
										'none'		=>__('None','visual-builder'),
										'boxed'		=>__('Boxed','visual-builder'),
										'boxed-2'	=>__('Boxed 2','visual-builder'),
										'boxed-3'	=>__('Boxed 3','visual-builder'),
										'details-boxed'=>__('Details Boxed','visual-builder'),
										'details-boxed-2'=>__('Details Boxed 2','visual-builder'),												
 		  							)	
	];	
	
	
 	$conditions=array( 'relation'	=> 'or',
						'terms'		=> array(
											array('name' => 'item_box','operator' => 'in','value' =>["boxed","boxed-2","boxed-3","details-boxed","details-boxed-2"]),
											array('name' => 'layout','operator' => 'in','value' => ["center","glider_center","glider_center_start","glider_center_end","glider_center_top"]),
										),
						);

/*************************************************************************************************************************************************************************
  																	Hover Tabs End
 **************************************************************************************************************************************************************************/  

  	$elementor['item_style']=
	[
		"label"					=> __('Item Box Style','visual-builder'),
 		"type"					=> "toggle",
  		"icon"					=> 'vb_icn_style',
		"conditions" 			=> $conditions,
		"options"				=> vb_item_mini_style_elementor('item_','--vb-item')
	];	

	$elementor['item_box_second']=
	[
		"label"					=> __('Item Box Style','visual-builder').' '.__('in Second Layout','visual-builder'),
 		"type"					=> "select",
  		"default"				=> '',
		"separator"			=> "before",
 	 	'condition' 			=> ['layout!'=> ['start','top','end','center','glider_center']],
  		"options"			=> array(
   										""			=> __('Default','visual-builder'),
  										"none"			=> __('None','visual-builder'),
										"boxed" 		=> __('Boxed','visual-builder'),
										"boxed-2" 		=> __('Boxed 2','visual-builder'),
										"boxed-3" 		=> __('Boxed 3','visual-builder'),
										"details-boxed" 		=> __('Details Boxed','visual-builder'),
										"details-boxed-2" 		=> __('Details Boxed 2','visual-builder'),
 		  							)	
	];	
	 
	 $item_padding_css='--vb-item-pd:{{TOP}}{{UNIT}} {{RIGHT}}{{UNIT}} {{BOTTOM}}{{UNIT}} {{LEFT}}{{UNIT}};';
	$item_style_second['item_padding_second']=
	[
		"label"					=> __('Padding','visual-builder'),
		"type"					=> "multi_options" ,
		"responsive"			=> true,
  		"size_units"			=> ['px','em' ,'%'],
   	 	'selectors' 			=> [
			'{{WRAPPER}} [class*="vb-el-"] .vb-second *' 			=> $item_padding_css,
			'{{WRAPPER}} [class*="vb-el-"] .vb-second-font-size *'	=> $item_padding_css,
			'(tablet){{WRAPPER}} [class*="vb-el-"] .vb-second *'			=> $item_padding_css,
			'(tablet){{WRAPPER}} [class*="vb-el-"] .vb-second-font-size_tablet *'  => $item_padding_css,
			'(mobile){{WRAPPER}} [class*="vb-el-"] .vb-second *'			=> $item_padding_css,
			'(mobile){{WRAPPER}} [class*="vb-el-"] .vb-second-font-size_mobile *'  => $item_padding_css,
	 
		]


 	];	  
 
   	$elementor['item_style_second']=
	[
		"label"					=> __('Item Box Style','visual-builder').' '.__('in Second Layout','visual-builder'),
 		"type"					=> "toggle",
  		"icon"					=> 'vb_icn_style',
 	 	'condition' 			=>['item_box_second!' =>'none', 'layout!'=> ['start','top','end','center']],		
 		"options"				=> $item_style_second
	];	
 
 	$elementor['item_style_end']= 
	[
		"type"					=> "section_end",
	];
	return $elementor;
}
 }



/*************************************************************************************************************************************************************************
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
 																	Box Normal Style
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
**************************************************************************************************************************************************************************/  
if( ! function_exists( 'vb_box_normal_style_elementor' ) ) {
function vb_box_normal_style_elementor() {
	
	
 	$elementor['box_style_start']= 
	[
		"label"					=> __('Box Style','visual-builder'),
		"type"					=> "section_start",
		"tab"					=> \Elementor\Controls_Manager::TAB_LAYOUT,
	];	 
	$elementor['box']=
	[
		"label"					=> __('Box Style','visual-builder'),
 		"type"					=> "select",
  		"default"				=> '',
   		"options"				=> array(
  										""			=> __('Default','visual-builder'),
  										"none"			=> __('None','visual-builder'),
										"boxed" 		=> __('Boxed','visual-builder'),
 		  							)	
	];	
	
 
 	$elementor['box_style']=
	[
		"label"					=> __('Box Style','visual-builder'),
 		"type"					=> "toggle",
  		"icon"					=> 'vb_icn_style',
		"condition" 			=> ["box" => ["boxed","boxed-content"]],
		"options"				=> vb_box_normal_shape_style_elementor('box_','--vb-box')
	];	
	

	 
	  
 	$elementor['box_style_end']= 
	[
		"type"					=> "section_end",
	];	 
	return $elementor;
}
} 

/*************************************************************************************************************************************************************************
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
 																	Box Normal Mini Style
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
**************************************************************************************************************************************************************************/  
if( ! function_exists( 'vb_box_mini_style_elementor' ) ) {
function vb_box_mini_style_elementor($prefix_id='',$prefix_css='',$hover_prefix_id='') {
	$elementor["{$prefix_id}padding"]=
	[
		"label"					=> __('Padding','visual-builder'),
		"type"					=> "multi_options" ,
		"responsive"			=>	true,
 		"size_units"			=> ['px','em' ,'%'],
		"css"				=> "{$prefix_css}-pd",
	];
	
 /*************************************************************************************************************************************************************************
  																	Hover Tabs Start
 **************************************************************************************************************************************************************************/ 
	$elementor["{$prefix_id}{$hover_prefix_id}tabs_start"]=[ 
		"type"			=>"tabs_start",
 
	];	
 	foreach (vb_hover_array() as $id =>$hover) {
		$css=!empty($id)?'-hv':'';
		$elementor["{$prefix_id}{$hover_prefix_id}{$hover}_start"]=
		[	
			"label"				=> 	empty($id)? __('Normal','visual-builder'):__('Hover','visual-builder'),
			"type"				=> "tab_start",
		];	
 		/*****************************************************************  Hover Tab  Start  ************************************************************************************/  	
	 
		$elementor["{$prefix_id}{$id}background"]=
		[
			"label"					=> __('Background Color','visual-builder'),
			"type"					=> "color" ,
 			"css"					=> "{$prefix_css}{$css}-bg",
 		];
		
			
		$elementor["{$prefix_id}{$id}border"]=
		[
			"label"					=> __('Border','visual-builder'),
			"type"					=> "popover" ,
			"options"				=>	vb_border_elementor("{$prefix_id}{$id}border","{$prefix_css}{$css}"),
 			"preview"				=> true,
  		];
		
		$elementor["{$prefix_id}{$id}shadow"]=
		[
			"label"					=> __('Box Shadow','visual-builder'),
			"type"					=> "popover" ,
			"options"				=>	vb_shadow_elementor("{$prefix_id}{$id}shadow","{$prefix_css}{$css}"),
 			"preview"				=> true,
 		];
 
  		/*****************************************************************  Hover Tab  END  ************************************************************************************/  	
    		$elementor["{$prefix_id}{$hover_prefix_id}{$hover}_end"]=["type"=> "tab_end"];		
				
	}
   	$elementor["{$prefix_id}{$hover_prefix_id}tabs_end"]=["type"=> "tabs_end"];			
/*************************************************************************************************************************************************************************
  																	Hover Tabs End
 **************************************************************************************************************************************************************************/  

	$elementor["{$prefix_id}radius"]=
	[
		"label"					=> __('Border Radius','visual-builder'),
		"type"					=> "multi_options" ,
 		"css"					=>"{$prefix_css}-rd",
	];
 
  
	return $elementor;
}
} 


/*************************************************************************************************************************************************************************
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
 																	Box Normal Mini Style
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
**************************************************************************************************************************************************************************/  
if( ! function_exists( 'vb_box_normal_mini_style_elementor' ) ) {
function vb_box_normal_mini_style_elementor($prefix_id='',$prefix_css='') {
	
	$elementor["{$prefix_id}padding"]=
	[
		"label"					=> __('Padding','visual-builder'),
		"type"					=> "multi_options" ,
		"responsive"			=>	true,
		"preview"				=> true ,		
		"size_units"			=> ['px','em' ,'%'],		
		"css"				=> "{$prefix_css}-pd",

 	];
	
  	$elementor["{$prefix_id}background"]=
	[
		"label"					=> __('Background Color','visual-builder'),
		"type"					=> "color",
		"css"					=> "{$prefix_css}-bg",
		"preview"				=> true ,
		
	];  
		
	$elementor["{$prefix_id}border"]=
	[
		"label"					=> __('Border','visual-builder'),
		"type"					=> "popover" ,
 		"options"				=>	vb_border_elementor("{$prefix_id}border","{$prefix_css}"),
		"preview"				=> true ,
	];
		
	$elementor["{$prefix_id}shadow"]=
	[
		"label"					=> __('Box Shadow','visual-builder'),
		"type"					=> "popover" ,
 		"options"				=>	vb_shadow_elementor("{$prefix_id}shadow" ,"{$prefix_css}"),
		"preview"				=> true ,
	];
	

	$elementor["{$prefix_id}radius"]=
	[
		"label"					=> __('Border Radius','visual-builder'),
		"type"					=> "multi_options" ,
		"preview"				=> true ,
		
 		"css"					=> "{$prefix_css}-rd",
	];
	return $elementor;
}
} 


/*************************************************************************************************************************************************************************
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
 																	Box Normal Mini Style
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
**************************************************************************************************************************************************************************/  
if( ! function_exists( 'vb_item_mini_style_elementor' ) ) {
function vb_item_mini_style_elementor($prefix_id='',$prefix_css='',$hover_prefix_id='') {
	$elementor["{$prefix_id}padding"]=
	[
		"label"					=> __('Padding','visual-builder'),
		"type"					=> "multi_options" ,
		"responsive"			=>	true,
 		"size_units"			=> ['px','em' ,'%'],
		"css"				=> "{$prefix_css}-pd",
	];
 
	$elementor["{$prefix_id}offset"] = array(
		"label"					=> __('Item Box Offset','visual-builder'),
		"type"					=> "select",
		"default"				=> '',
		"condition"				=> ["{$prefix_id}box"=>'boxed'],
		"preview"				=> true,
		"options"				=> array(
										""					=> __('Default','visual-builder'),
										"normal"	=> __('Normal','visual-builder'),
										"start"		=> __('Start of Image','visual-builder'),
										"center"	=> __('Center of Image','visual-builder'),
										"end"		=> __('End of Image','visual-builder'),
			)
	);
	 
	$elementor["{$prefix_id}details_offset"] = array(
		"label"					=> __('Details Box Offset','visual-builder'),
		"type"					=> "select",
		"default"				=> '',
		"condition"				=> ["{$prefix_id}box"=>'details-boxed-2'],
		"preview"				=> true,
		"options"				=> array(
										""				=> __('Default','visual-builder'),
										"normal"			=> __('Normal','visual-builder'),
										"small"				=> __('Small Offset','visual-builder'),
										"large"				=> __('Large Offset','visual-builder'),
  			)
	);	
	global $item_box_default;
	if($item_box_default=='boxed'){
		$elementor["{$prefix_id}offset"]["condition"]=["{$prefix_id}box"=>['boxed','']];
	}
	if($item_box_default=='details-boxed-2'){
		$elementor["{$prefix_id}details_offset"]["condition"]=["{$prefix_id}box"=>['details-boxed-2','']];
	}
	
	
 /*************************************************************************************************************************************************************************
  																	Hover Tabs Start
 **************************************************************************************************************************************************************************/ 
	$elementor["{$prefix_id}{$hover_prefix_id}tabs_start"]=[ 
		"type"			=>"tabs_start",
 
	];	
 	foreach (vb_hover_array() as $id =>$hover) {
		$css=!empty($id)?'-hv':'';
		$elementor["{$prefix_id}{$hover_prefix_id}{$hover}_start"]=
		[	
			"label"				=> 	empty($id)? __('Normal','visual-builder'):__('Hover','visual-builder'),
			"type"				=> "tab_start",
		];	
 		/*****************************************************************  Hover Tab  Start  ************************************************************************************/  	
	 
		$elementor["{$prefix_id}{$id}background"]=
		[
			"label"					=> __('Background Color','visual-builder'),
			"type"					=> "color" ,
 			"css"					=> "{$prefix_css}{$css}-bg",
 		];
		
			
		$elementor["{$prefix_id}{$id}border"]=
		[
			"label"					=> __('Border','visual-builder'),
			"type"					=> "popover" ,
			"options"				=>	vb_border_gradient_elementor("{$prefix_id}{$id}border","{$prefix_css}{$css}"),
 			"preview"				=> true,
  		];
		
		$elementor["{$prefix_id}{$id}shadow"]=
		[
			"label"					=> __('Box Shadow','visual-builder'),
			"type"					=> "popover" ,
			"options"				=>	vb_shadow_elementor("{$prefix_id}{$id}shadow","{$prefix_css}{$css}"),
 			"preview"				=> true,
 		];
 
  		/*****************************************************************  Hover Tab  END  ************************************************************************************/  	
    		$elementor["{$prefix_id}{$hover_prefix_id}{$hover}_end"]=["type"=> "tab_end"];		
				
	}
   	$elementor["{$prefix_id}{$hover_prefix_id}tabs_end"]=["type"=> "tabs_end"];			
/*************************************************************************************************************************************************************************
  																	Hover Tabs End
 **************************************************************************************************************************************************************************/  

	$elementor["{$prefix_id}radius"]=
	[
		"label"					=> __('Border Radius','visual-builder'),
		"type"					=> "multi_options" ,
 		"css"					=>"{$prefix_css}-rd",
	];
 
  
	return $elementor;
}
} 
/*************************************************************************************************************************************************************************
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
 																	Box Normal Shape Style
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
**************************************************************************************************************************************************************************/  
if( ! function_exists( 'vb_box_normal_shape_style_elementor' ) ) {
function vb_box_normal_shape_style_elementor($prefix_id='',$prefix_css='') {
	
	$elementor["{$prefix_id}padding"]=
	[
		"label"					=> __('Padding','visual-builder'),
		"type"					=> "multi_options" ,
		"responsive"			=>	true,
		"preview"				=> true ,		
		"size_units"			=> ['px','em' ,'%'],		
		"css"				=> "{$prefix_css}-pd",

 	];
	
  	$elementor["{$prefix_id}background"]=
	[
		"label"					=> __('Background Color','visual-builder'),
		"type"					=> "color",
		"css"					=> "{$prefix_css}-bg",
		"preview"				=> true ,
		
		
	];  
 	$elementor["{$prefix_id}background_shape"]=
	[
		"label"					=> __('Background Shape','visual-builder'),
		"type"					=> "popover",
		"options"				=> vb_background_shape_elementor("{$prefix_id}background_shape","{$prefix_css}"),
		"preview"				=> true ,
 		
	];  
				
	$elementor["{$prefix_id}border"]=
	[
		"label"					=> __('Border','visual-builder'),
		"type"					=> "popover" ,
 		"options"				=>	vb_border_gradient_elementor("{$prefix_id}border","{$prefix_css}"),
		"preview"				=> true ,
		"condition"				=> ["{$prefix_id}background_shape_shape"=>''],
	];
		
	$elementor["{$prefix_id}shadow"]=
	[
		"label"					=> __('Box Shadow','visual-builder'),
		"type"					=> "popover" ,
 		"options"				=>	vb_shadow_elementor("{$prefix_id}shadow" ,"{$prefix_css}"),
		"preview"				=> true ,
		"condition"				=> ["{$prefix_id}background_shape_shape"=>''],
	];
	

	$elementor["{$prefix_id}radius"]=
	[
		"label"					=> __('Border Radius','visual-builder'),
		"type"					=> "multi_options" ,
		"preview"				=> true ,
		"condition"				=> ["{$prefix_id}background_shape_shape"=>''],
  		"css"					=> "{$prefix_css}-rd",
	];
	return $elementor;
}
} 
