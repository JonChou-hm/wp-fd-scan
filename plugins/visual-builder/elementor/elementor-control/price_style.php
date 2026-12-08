<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit; // Exit if accessed directly.
}
/*************************************************************************************************************************************************************************
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
 																	Price Stle Elementor
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
**************************************************************************************************************************************************************************/  
if( ! function_exists( 'vb_price_style_elementor' ) ) {

function vb_price_style_elementor() {
	$elementor=[];
	$elementor['price_style_start']= 
	[
		"label"					=>  __('Price Style','visual-builder'),
		"type"					=> "section_start",
		"tab"					=>	\Elementor\Controls_Manager::TAB_STYLE,
	];	
	
$elementor['price_space']=
	[
		"label"					=> __('Outer Spacing','visual-builder'),
		"type"					=> "slider",
 		"size_units"			=> ['px','em' ],
 		"css"					=> '--vb-price-sp',
 		"responsive"			=>true,
   	];	
		
 	$elementor['price_between']=
	[
		"label"					=> __('Space Between','visual-builder'),
		"type"					=> "slider",
  		"size_units"			=> ['px','em' ],
 		"responsive"			=>true,
 		"css"					=> '--vb-price-gap',
	];	

	 	
	
	/*************************************************************************************************************************************************************************
  																	Main Color
	 **************************************************************************************************************************************************************************/ 
 	$elementor['price_direction'] = [
		"label"					=>  __('Direction','visual-builder'),
		"type"					=> "choose",
		"default"				=> "",
		"options"				=>  array( 
											''					=> 'eicon-ban',		
											'row'				=> 'eicon-arrow-right',		
											'column'			=> 'eicon-arrow-down',
											'row-reverse'		=> 'eicon-arrow-left',
											'column-reverse'	=> 'eicon-arrow-up',
									),	 
 
	];
	$elementor['price_align']=
	[
		"label"					=> __('Alignment Horizontal','visual-builder'),
		"type"					=> "choose",
		"preview"				=> true,
		"options"				=> vb_align_options([],'elementor'),
 		"css"					=> '--vb-price-ag',
 			
	];	

	$elementor["price_align_vertical"]=
	[
		"label"					=> __('Alignment Vertical','visual-builder'),
		"type"					=> "choose",
		"preview"				=> true,
		"options"				=> vb_align_vertical_options([],'elementor'),
 		"css"					=> '--vb-price-ag-ver',
 			
	];	
	$elementor["price_currency_layout"]=
	[
		"label"					=> __('Currency Layout','visual-builder'), 
		"type"					=> "select",
		"options"				=> array(
										''=> __('Default','visual-builder'),
										'layout_1'=> __('in Top','visual-builder'),
										'layout_2'=> __('in Middle','visual-builder'),
										'layout_3'=> __('in Button','visual-builder'),
										'layout_4'=> __('in Top and Remove Regular','visual-builder'),
  										'layout_5'=> __('in Middle and Remove Regular','visual-builder'),
 										'layout_6'=> __('in Button and Remove Regular','visual-builder'),
   									), 
   	];		
	
	if(  function_exists( 'get_woocommerce_currency' ) ) {
// 	if('IRT' === get_woocommerce_currency()){
	$elementor["price_currency_symbol"]=
	[
		"label"					=> __('Currency Symbol','visual-builder'), 

		"type"					=> "select",
		"options"				=> array(
										''=> __('Default','visual-builder'),
										'symbol_1'=> __('Symbol 1','visual-builder'),
										'symbol_2'=> __('Symbol 2','visual-builder'),
 										 
  									), 
   	];		
	//}
	}
	


 	 
 	
	$price_style['price_color']= 
	[
		"label"					=> __('Main Color','visual-builder'),
		"type"					=> "color",
 		"css"					=> '--vb-price-cr',
  	];
	 
	$price_style['price_currency_color']=
	[
		"label"					=> __('Main Currency Color','visual-builder'),
   		"type"					=> "color",
 		"css"					=> '--vb-price-cur-cr',
   	];	 
 
 
	 	
	$price_style['price_typography']=
	[
		"label"					=> __('Main Typography','visual-builder'),
   		"type"					=> "popover",
   		"options"				=> vb_typography_elementor('price','--vb-price'),
		"preview"				=> true,
	 	"remove_options"		=> array('price_line_height'),		
  
  	];
 
	
	$price_style['price_currency_typography']=
	[
		"label"					=> __('Main Currency Typography','visual-builder'),
   		"type"					=> "popover",
		"options"				=> vb_typography_elementor('price_currency','--vb-price-cur'),
		"preview"				=> true,
   		"remove_options"		=> array(
										'price_currency_line_height',
										'price_currency_text_transform',
										'price_currency_font_style',
										'price_currency_text_decoration',
 									),
 
  	];	
	
 /*************************************************************************************************************************************************************************
  																	Sale Color
	 **************************************************************************************************************************************************************************/
	$price_style['price_sale_color']= 
	[
		"label"					=> __('Sale Color','visual-builder'),
		"type"					=> "color",
 		'separator'				=> 'before',
  	 	"css"					=> '--vb-price-sale-cr',
 	]; 
  
	$price_style['price_sale_currency_color']=
	[
		"label"					=> __('Sale Currency Color','visual-builder'),
   		"type"					=> "color",
  	 	"css"					=> '--vb-price-sale-cur-cr',
		
  	];	 
 

	$price_style['price_sale_typography']=
	[
		"label"					=> __('Sale Typography','visual-builder'),
   		"type"					=> "popover",
   		"options"				=> vb_typography_elementor('price_sale','--vb-price-sale'),
		"preview"				=> true,
		"remove_options"		=> array('price_sale_line_height'),		
		
	];	 
	
	$price_style['price_sale_currency_typography']=
	[
		"label"					=> __('Sale Currency Typography','visual-builder'),
   		"type"					=> "popover",
   		"options"				=> vb_typography_elementor('price_sale_currency','--vb-price-sale-cur'),
  		"preview"				=> true,
		"remove_options"		=> array(
										'price_sale_currency_line_height',
										'price_sale_currency_text_transform',
										'price_sale_currency_font_style',
										'price_sale_currency_text_decoration',
 									),
 
  	];	 
 
/*************************************************************************************************************************************************************************
  																	Regular Color
	 **************************************************************************************************************************************************************************/
	$price_style['price_regular_color']= 
	[
		"label"					=> __('Regular Color','visual-builder'),
		"type"					=> "color",
 		'separator'				=> 'before',
  	 	"css"					=> '--vb-price-regular-cr',
 	]; 
 
	$price_style['price_regular_currency_color']=
	[
		"label"					=> __('Regular Currency Color','visual-builder'),
   		"type"					=> "color",
  	 	"css"					=> '--vb-price-regular-cur-cr',
  	];	 
 
	$price_style["price_regular_line_color"]=
	[
		"label"					=> __('Regular Line Color','visual-builder'),
   		"type"					=> "color",
  		"preview"				=> true,
  	 	"css"					=> '--vb-price-regular-line-cr',
  	];	 
 
 	$price_style["price_regular_line_rotate"]=
	[
		"label"					=> __('Regular Line Rotate','visual-builder'),
		"type"					=> "slider",
		'range' => ['deg' => ['min' => 0,'max' => 45,'step' => 1,],],
        'default' => [
            'unit' => 'deg',
         ],
        'size_units' => [ 'deg' ],
		
   	 	"css"					=> '--vb-price-regular-line-rotate',
  	];	 
	$price_style['price_regular_typography']=
	[
		"label"					=> __('Regular Typography','visual-builder'),
   		"type"					=> "popover",
   		"options"				=> vb_typography_elementor('price_regular','--vb-price-regular'),
  		"preview"				=> true,
		"remove_options"		=> array('price_regular_line_height'),		
		
	];	 
	
	$price_style['price_regular_currency_typography']=
	[
		"label"					=> __('Regular Currency Typography','visual-builder'),
   		"type"					=> "popover",
   		"options"				=> vb_typography_elementor('price_regular_currency','--vb-price-regular-cur'),
  		"preview"				=> true,
		"remove_options"		=> array(
										'price_regular_currency_line_height',
										'price_regular_currency_text_transform',
										'price_regular_currency_font_style',
										'price_regular_currency_text_decoration',
 									),
 
  	];	 
 	
 	$elementor["price_styles"]= 
	[
		"label"					=>  __('Price Style','visual-builder'),
		"type"					=> "toggle",
 		"icon"					=> "vb_icn_style",
		'options'				=> $price_style,
   		
  	];	
	
 /*************************************************************************************************************************************************************************
  																	Second Color
	 **************************************************************************************************************************************************************************/
 
	$price_style_second['price_typography_second']=
	[
		"label"					=> __('Main Typography','visual-builder').' '.__('in Second Layout','visual-builder'),
   		"type"					=> "popover",
		'condition'				=> ['layout!' =>["start","top","end","center"]],		
   		"options"				=> vb_typography_second_elementor('price','--vb-price'),
		"preview"				=> true,
   		"remove_options"		=> array(
										'price_second_line_height', 
										
 									),
  
  	];
 
	
	$price_style_second['price_currency_typography_second']=
	[
		"label"					=> __('Main Currency Typography','visual-builder').' '.__('in Second Layout','visual-builder'),
   		"type"					=> "popover",
		'condition'				=> ['layout!' =>["start","top","end","center"]],		
		"options"				=> vb_typography_second_elementor('price_currency','--vb-price-cur'),
		"preview"				=> true,
   		"remove_options"		=> array(
										'price_currency_second_line_height',
										'price_currency_second_text_transform',
										'price_currency_second_font_style',
										'price_currency_second_text_decoration',
										
 									),
 
  	];	 	 

	$price_style_second['price_sale_typography_second']=
	[
		"label"					=> __('Sale Typography','visual-builder').' '.__('in Second Layout','visual-builder'),
   		"type"					=> "popover",
		'condition'				=> ['layout!' =>["start","top","end","center"]],		
   		"options"				=> vb_typography_second_elementor('price_sale','--vb-price-sale'),
		"preview"				=> true,
   		"remove_options"		=> array('price_sale_second_line_height'),		
	];	 
	
	
	
	$price_style_second['price_sale_currency_typography_second']=
	[
		"label"					=> __('Sale Currency Typography','visual-builder').' '.__('in Second Layout','visual-builder'),
   		"type"					=> "popover",
   		"options"				=> vb_typography_second_elementor('price_sale_currency','--vb-price-sale-cur'),
  		"preview"				=> true,
		'condition'				=> ['layout!' =>["start","top","end","center"]],		
   		"remove_options"		=> array(
										'price_sale_currency_second_line_height',
										'price_sale_currency_second_text_transform',
										'price_sale_currency_second_font_style',
										'price_sale_currency_second_text_decoration',
 									),
 
  	];	 	
	

	$price_style_second['price_regular_typography_second']=
	[
		"label"					=> __('Regular Typography','visual-builder').' '.__('in Second Layout','visual-builder'),
   		"type"					=> "popover",
		'condition'				=> ['layout!' =>["start","top","end","center"]],		
   		"options"				=> vb_typography_second_elementor('price_regular','--vb-price-regular'),
  		"preview"				=> true,
   		"remove_options"		=> array('price_regular_second_line_height'),		
		
	];	 
	
	$price_style_second['price_regular_currency_typography_second']=
	[
		"label"					=> __('Regular Currency Typography','visual-builder').' '.__('in Second Layout','visual-builder'),
   		"type"					=> "popover",
		'condition'				=> ['layout!' =>["start","top","end","center"]],		
   		"options"				=> vb_typography_second_elementor('price_regular_currency','--vb-price-regular-cur'),
  		"preview"				=> true,
		"remove_options"		=> array(
										'price_regular_currency_second_line_height',
										'price_regular_currency_second_text_transform',
										'price_regular_currency_second_font_style',
										'price_regular_currency_second_text_decoration',
 									),
 
  	];	 	
	$elementor['price_style_second']=
	[
		"label"					=> __('Price Style','visual-builder').' '.__('in Second Layout','visual-builder'),
		"type"					=> "toggle",
 		"icon"					=> "vb_icn_style",
		'options'				=> $price_style_second,
		'condition'				=> ['layout!' =>["start","top","end","center"]],		
	];	
	
	$elementor['price_style_end']= 
	[
 		"type"					=> "section_end",
	];	
	return $elementor;

} 
}