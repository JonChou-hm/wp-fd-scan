<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit; // Exit if accessed directly.
}
/*************************************************************************************************************************************************************************
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
 																	Single Product Price Options
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
**************************************************************************************************************************************************************************/  
if( ! function_exists( 'vb_product_price_options' ) ) {
add_filter('vb_element_options_vb_single_product', 'vb_single_product_price_options');
function vb_single_product_price_options($global) {
 	 
	$global['single_product_price'] = 
	[
		'name'					=> 	__('Product Price','visual-builder'),
 		'img'					=>  VISUALBUILDER_DIR.'framework/assets/image/element/product/single_product_price.png',
 		'type'					=>  'element',
		'group'					=>__( 'Single Product', 'visual-builder' ), 
   	]; 
	
 	$option=[]; 
 	$option['template']=
	[
 		"name"					=>  __('Template','visual-builder'),
  		"type"					=> "radio",
		"options"				=> array(
										""   	=>  __('Visual Builder','visual-builder'),
										"default"   	=>  __('Default','visual-builder'),
 									)
	];	
	$option['tab_group'][__('Price Style','visual-builder')]=
	[
	 		"or_unfold"		=> 'template',

	];
	
  	$option['label_type']=
	[
		"name"					=> __('Label','visual-builder'),
   		"type"					=> "radio",
        	"options"				=> array(
 										"" 			=> __('Default','visual-builder'),
 										"hide" 			=> __('Hide','visual-builder'),
 										"text" 				=> __('Show','visual-builder'),
  									),
  	];
 
 	$option['label_text']=
	[
		"name"					=> __('Label Text','visual-builder'),
   		"or_fold"				=>  array("text"  => "label_type"),
    	"type"					=> "text",
		"input_width"			=> "100%",
  		"placeholder"				=>  vb_translate_default('price'),
   	];
	if(vb_element_default('single_product_price_label_type')=='text'){
		$option['label_text']['or_fold']['']='label_type';
	}
 
 	/*************************************************************************************************************************************************************************
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
 																	Label Style
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
**************************************************************************************************************************************************************************/
 	$option['tab_group'][__('Label Style','visual-builder')]=
	[
		"or_fold"			=> array(
										"text"=>'label_type',
 									),
 	];
	if(vb_element_default('single_product_price_label_type')=='text'){
		$option['tab_group'][__('Label Style','visual-builder')]['or_fold']['']='label_type';
	}
	$option['label_color']=
	[
		"name"					=> __('Text Color','visual-builder'),
		"type"					=> "color",
		"color_picker"			=>true,
		"preview"				=> true,
		"group"					=>  __('Label Style','visual-builder'),
		
 	]; 	
	$option['label_typography']=
	[
		"name"					=> __('Label Typography','visual-builder'),
   		"type"					=> "popover",
		"options"				=> 'typography',
		"preview"				=> true,
 		"group"					=>  __('Label Style','visual-builder'),
		
   	];	 

 	$option['price_style']=
	[
		"type"					=> "total_control",
		"preview"				=> 	true,
		"group"					=>  __('Price Style','visual-builder'),
		"options"				=> "price_style", 
		"remove_options"		=> array(
										"price_space",
 										'price_style_second',	
										'price_typography_second',	
										'price_currency_typography_second',
										'price_sale_typography_second',
										'price_sale_currency_typography_second',
										'price_regular_typography_second',	
										'price_regular_currency_typography_second',	
										
										), 
	];	 
  		 
  
 
	$option['element']=
	[
  		"type"					=> "total_control",
		"preview"				=> 	true,
  		"options"				=> "element", 
  	];	  			
    
	$global['single_product_price']['options']=$option;
     return $global;
} 
}
 
  /*************************************************************************************************************************************************************************
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
 																		Single Product Price Preview
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
**************************************************************************************************************************************************************************/
if( ! function_exists( 'vb_single_product_price_preview' ) ) {
add_filter('vb_element_preview_single_product_price', 'vb_single_product_price_preview');
 function vb_single_product_price_preview( $args=array() ) {
	extract(vb_extract($args)); 
	
	$data=is_array($data)?$data:array();
	if(vb_empty($data,'template')==='default'){
		$product =vb_get_first_product();
 		 if(function_exists( 'woocommerce_template_single_price' )  && !empty($product)) {
 			 woocommerce_template_single_price();
		 }
	 }else{
		 vb_woocommerce_template_single_price_preview($data);
 	 }
}
}
 /*************************************************************************************************************************************************************************
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
 																		Single Product Price Config
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
**************************************************************************************************************************************************************************/
if( ! function_exists( 'vb_single_product_price_config' ) ) {
add_filter('vb_element_single_product_price', 'vb_single_product_price_config');
 function vb_single_product_price_config( $args=array() ) {
	extract(vb_extract($args)); 
	
	wp_reset_postdata();
	 if(vb_empty($data,'template')==='default'){
		 if(function_exists( 'woocommerce_template_single_price' ) ) {
 			 woocommerce_template_single_price();
		 }
	 }else{
		 vb_woocommerce_template_single_price($data);
 	 }
	
	wp_reset_postdata();
}
}
 
/*************************************************************************************************************************************************************************
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
 																		Single Product Price Css
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
**************************************************************************************************************************************************************************/
if( ! function_exists( 'vb_single_product_price_css' ) ) {
add_filter('vb_element_css_single_product_price', 'vb_single_product_price_css');
 function  vb_single_product_price_css( $args=array() ) {
	extract(vb_extract($args));
	$item_css='';
	if(vb_empty($data,'template')!=='default'){
		$item_css.=vb_style_css('--vb-label',$data,'label',$responsive); 	
		$item_css.=vb_price_style_css($data,$responsive);
 	}
	return vb_item_css($wrapper.' .vb-el-'.$key.' *',$item_css);
 
} 
}
 /*************************************************************************************************************************************************************************
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
 																		Single Product Price Style
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
**************************************************************************************************************************************************************************/
if( ! function_exists( 'vb_single_product_price_style' ) ) {
add_filter('vb_element_style_single_product_price', 'vb_single_product_price_style');
function  vb_single_product_price_style( $args=array() ) {
	extract(vb_extract($args));
  	$style=array();
	if(vb_empty($data,'template')!=='default'){
	 	$style=vb_style_fontfamily($style,$data,'label_typography','font_family');
		
		$style=vb_style_fontfamily($style,$data,'price_typography','font_family'); 	  
		$style=vb_style_fontfamily($style,$data,'price_sale_typography','font_family'); 	  
		$style=vb_style_fontfamily($style,$data,'price_regular_typography','font_family'); 
	}
   	return $style;
} 
}
/*************************************************************************************************************************************************************************
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
 																		Preview Single Product Price  
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
**************************************************************************************************************************************************************************/
 if( ! function_exists( 'vb_preview_single_product_price' ) ) {
add_action('vb_preview_main_element','vb_preview_single_product_price');
function  vb_preview_single_product_price() {
	?>
	<script type="text/javascript" >
 	jQuery(document).ready(function($) {
 
		 
		vb_preview_element_css['single_product_price'] = function($object_args){
			var $args =Object.assign({}, $object_args);
			var $key =$args.key;
			var $wrapper =$args.wrapper+' .vb-el-'+$key+' *';
			var $data =$args.data;
			var $responsive =$args.responsive;
			   
			var $item_css='';
			if(vb_empty($data,'template')!=='default'){
				$item_css+=vb_style_css('--vb-label',$data,'label',$responsive); 
		
 				$item_css+=vb_price_style_css($data,$responsive);
 			}
			return vb_item_css($wrapper,$item_css);
  		};
		 
		vb_preview_element_style['single_product_price'] = function($object_args){
			var $args =Object.assign({}, $object_args);
			var $key =$args.key;
 			var $data =$args.data;
 			var $style = {};
			if(vb_empty($data,'template')!=='default'){
	 			$style=vb_style_fontfamily($style,$data,'label_typography','font_family');
			
				$style=vb_style_fontfamily($style,$data,'price_typography','font_family'); 	  
				$style=vb_style_fontfamily($style,$data,'price_sale_typography','font_family'); 	  
				$style=vb_style_fontfamily($style,$data,'price_regular_typography','font_family'); 
			}
   		    return vb_isset($style);
 		};
 
	     
	});
	</script>
	<?php
}
}