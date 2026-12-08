<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit; // Exit if accessed directly.
}
/*************************************************************************************************************************************************************************
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
 																	Product Buttons Style Elementor
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
**************************************************************************************************************************************************************************/  
if( ! function_exists( 'vb_product_badge_style_elementor' ) ) {
function vb_product_badge_style_elementor() {
	  
	$elementor["badge_style_start"]= 
	[
		"label"					=>  __('Badges Style','visual-builder'),
		"type"					=> "section_start",
		"tab"					=> \Elementor\Controls_Manager::TAB_STYLE,
  	];	
	$elementor["badge_space"]=
	[
		"label"					=> __('Outer Spacing','visual-builder'),
		"type"					=> "slider" ,
		'size_units' 			=> ['px', 'em'],
		"responsive"			=>	true,
		"css"					=> "--vb-product-badge-sp",
	];
 
	$elementor["badge_between"]=
	[
		"label"					=> __('Space Between','visual-builder'),
		"type"					=> "slider" ,
		'size_units' 			=> ['px', 'em'],
		"css"					=> "--vb-product-badge-gap",
	];
	$elementor["badge_padding"]=
	[
		"label"					=> __('Padding','visual-builder'),
		"type"					=> "multi_options" ,
		"responsive"			=>	true,
		"size_units"			=> ['px','em' ,'%'],		
		"css"				=> "--vb-product-badge-pd",

 	]; 
		
 
	$elementor["badge_radius"]=
	[
		"label"					=> __('Border Radius','visual-builder'),
		"type"					=> "multi_options" ,
 		"css"					=> "--vb-product-badge-rd",
	];
	
	$elementor["badge_typography"]=
	[
		"label"					=> __('Typography','visual-builder'),
		"type"					=> "popover" ,
 		"options"				=>	vb_typography_elementor("badge","--vb-product-badge"),
 		"preview"				=>true,
	];
 
	$elementor['badge_style_start']['conditions']= 
			['relation' => 'or',
			'terms' => [
					['name' => 'sale_type','operator' => '==','value' => ['percentage','text']],
					['name' => 'featured_type','operator' => '==','value' => 'text'],
					['name' => 'comingsoon_type','operator' => '==','value' => 'text'],
					['name' => 'custom_badge','operator' => '==','value' => 'text'],
   				],
	]; 
	if(vb_element_default('product_sale_type')!=='hide'){
		$elementor['badge_style_start']['conditions']['terms'][0]['operator']='!='; 
		$elementor['badge_style_start']['conditions']['terms'][0]['value']='hide'; 
	}
	if(vb_element_default('product_featured_type')!=='hide'){
		$elementor['badge_style_start']['conditions']['terms'][1]['operator']='!='; 
		$elementor['badge_style_start']['conditions']['terms'][1]['value']='hide'; 
	}
	if(vb_element_default('product_comingsoon_type')!=='hide'){
		$elementor['badge_style_start']['conditions']['terms'][2]['operator']='!='; 
		$elementor['badge_style_start']['conditions']['terms'][2]['value']='hide'; 
	}
	if(vb_element_default('product_custom_badge')!=='hide'){
		$elementor['badge_style_start']['conditions']['terms'][3]['operator']='!='; 
		$elementor['badge_style_start']['conditions']['terms'][3]['value']='hide'; 
	}
	 
	
	/*************************************************************************************************************************************************************************
  																	Sale Style
	 **************************************************************************************************************************************************************************/  

	$badge_array=array(
		'sale'				=>__('Sale Style','visual-builder'),
		'featured'			=>__('Featured Style','visual-builder'),
		'comingsoon'		=>__('Coming Soon Style','visual-builder'),
		'custom_badge'		=>__('Custom Badge Style','visual-builder'),
	);
	foreach($badge_array as $badge_id => $badge_name){
	
	if($badge_id==='sale'){
		
		$badge_condition= ['sale_type'=> ['percentage','text']];
		if(vb_element_default('product_sale_type')!=='hide'){
		$badge_condition= ['sale_type!'=> "hide"];
		}
		$badge_css='--vb-sale';	
		
	}elseif($badge_id==='featured'){
		
		$badge_condition= ['featured_type'=> 'text'];
		if(vb_element_default('product_featured_type')!=='hide'){
			$badge_condition= ['featured_type!'=> "hide"];
		}	 
		$badge_css='--vb-featured';	
		
	}elseif($badge_id==='comingsoon'){
		$badge_condition= ['comingsoon_type'=> 'text'];
		if(vb_element_default('product_comingsoon_type')!=='hide'){
			$badge_condition= ['comingsoon_type!'=> "hide"];
		}	
		$badge_css='--vb-comingsoon';	
		
	}elseif($badge_id==='custom_badge'){
	
		$badge_condition= ['custom_badge_type'=> 'show'];
		if(vb_element_default('product_custom_badge')!=='hide'){
			$badge_condition= ['custom_badge!'=> "hide"];
		}		
		$badge_css='--vb-custom-badge';	
	}
		

	$badge=[];
  	$badge["{$badge_id}_position"]=
	[
		"label"					=> __('Position','visual-builder'),
		"type"					=> "select",
		"options"				=> array(
										''				=>__('Default','visual-builder'),
										'image'			=>__('Image','visual-builder'),
										'wrap'			=>__('Wrap','visual-builder'),
										'details'		=>__('Details','visual-builder'),
  									), 
	];
	if($badge_id ==='sale'){
	$badge["{$badge_id}_position"]['options']['price']=__('Sale Price','visual-builder');
	$badge["{$badge_id}_position"]['options']['before-price']=__('Before Price','visual-builder');
	}
  
	$badge["{$badge_id}_image_layout"]=
	[
		"label"					=> __('Layout','visual-builder'),
		"type"					=> "select",
		"condition"				=> ["{$badge_id}_position"=>["image","wrap" ]],
		"options"				 => vb_product_badge_layout_options([],true),
   	];	
 
	
 	$badge["{$badge_id}_details_layout"]=
	[
		"label"					=> __('Layout','visual-builder'),
		"type"					=> "select",
		"options"				 =>  vb_product_badge_layout_options([],true),
 		"condition"				=> ["{$badge_id}_position"=>["details","before-price","price" ]],

		
   	];	
	unset($badge["{$badge_id}_details_layout"]['options']['vb-path-corner']);
	unset($badge["{$badge_id}_details_layout"]['options']['vb-path-corner-ribbon']);
	unset($badge["{$badge_id}_details_layout"]['options']['vb-quarter-circle']);
 	
 
 	$badge["{$badge_id}_image_position"]=
	[
		"label"					=> __('Position','visual-builder'),
		"type"					=> "select",
		"condition"				=> ["{$badge_id}_position"=>["image","wrap" ]],
 		"options" 				=> vb_product_badge_image_position_options([],true),
		
   	];
	if(vb_element_default("product_{$badge_id}_position")=='image' || vb_element_default("product_{$badge_id}_position")=='wrap'){
 		$badge["{$badge_id}_image_layout"]["condition"]=["{$badge_id}_position"=>["","image","wrap" ]];
 		$badge["{$badge_id}_image_position"]["condition"]=["{$badge_id}_position"=>["","image","wrap" ]];
  	}else{
 		$badge["{$badge_id}_details_layout"]["condition"]=["{$badge_id}_position"=>["details","before-price","price","" ]];
  	}	

 	$badge["{$badge_id}_ratio"]=
	[
		"label"					=> __('Ratio','visual-builder'),
		"type"					=> "radio",
		"options"				 =>	[
										''				=>__('Default','visual-builder'),
										'auto'			=>__('Auto','visual-builder'),
										'square'			=>__('Square','visual-builder'),
 									],
		
   	];	
 	$badge["{$badge_id}_background"]=
	[
		"label"					=> __('Background Color','visual-builder'),
		"type"					=> "color",
		"css"					=>"{$badge_css}-bg",
	]; 
 	$badge["{$badge_id}_color"]=
	[
		"label"					=> __('Text Color','visual-builder'),
		"type"					=> "color",
		"css"					=> "{$badge_css}-cr",
	]; 
 	$elementor["{$badge_id}_style"]=
	[
		"label"					=> $badge_name,
   		"type"					=> 'toggle',
   		"icon"					=> 'vb_icn_style',
  		"condition"					=> $badge_condition,
  		"options"					=> $badge,
	];  
	};
 	 

 	$elementor["badge_style_end"]= 
	[
		"type"					=> "section_end",
	];		 
	
	
	return $elementor;
 }
}