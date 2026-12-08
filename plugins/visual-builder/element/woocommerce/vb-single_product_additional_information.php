<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit; // Exit if accessed directly.
}
/*************************************************************************************************************************************************************************
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
																Single product additional_information Options
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
**************************************************************************************************************************************************************************/  
if( ! function_exists( 'vb_single_product_additional_information_options' ) ) {
add_filter('vb_element_options_vb_single_product', 'vb_single_product_additional_information_options');
function vb_single_product_additional_information_options($global) {
 	 
	$global['single_product_additional_information'] = 
	[
		'name'					=> 	__('Additional Information','visual-builder'),
 		'img'					=>  VISUALBUILDER_DIR.'framework/assets/image/element/product/single_product_additional_information.png',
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
	
/*************************************************************************************************************************************************************************
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
 																	Tablet Style
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
**************************************************************************************************************************************************************************/
	$option['tab_group'][__('Table Style','visual-builder')]=
	[
		"or_unfold"		=> 'template',
 	];
 	$option['table_style']=
	[
			"name"					=> __('Table Style','visual-builder'),
			"type"					=> "total_control",
			"group"					=> __('Table Style','visual-builder'),
 			"options"				=> 'table_style',
		 
 
										
 	];
    
	$option['element']=
	[
  		"type"					=> "total_control",
		"preview"				=> 	true,
  		"options"				=> "element", 
  	];	
	 
	$global['single_product_additional_information']['options']=$option;
     return $global;
} 
}
 
 /*************************************************************************************************************************************************************************
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
 																		Single Product Additional Information Preview
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
**************************************************************************************************************************************************************************/
if( ! function_exists( 'vb_single_product_additional_information_preview' ) ) {
add_filter('vb_element_preview_single_product_additional_information', 'vb_single_product_additional_information_preview');
 function vb_single_product_additional_information_preview( $args=array() ) {
	extract(vb_extract($args)); 
 	$data=is_array($data)?$data:array(); 
	
	wp_reset_postdata();
	$data=is_array($data)?$data:array();
  	 if(vb_empty($data,'template')==='default'){
		$product =vb_get_first_product();
 		 if(function_exists( 'woocommerce_product_additional_information_tab' )  && !empty($product)) {
 			woocommerce_product_additional_information_tab();
		 }
	 }else{
		 vb_woocommerce_product_additional_information_tab_preview($data);
 	 }
	
	wp_reset_postdata();
	 
 
}
}
  
   /*************************************************************************************************************************************************************************
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
 																		Single Product Additional Information Config
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
**************************************************************************************************************************************************************************/
if( ! function_exists( 'vb_single_product_additional_information_config' ) ) {
add_filter('vb_element_single_product_additional_information', 'vb_single_product_additional_information_config');
 function vb_single_product_additional_information_config( $args=array() ) {
	extract(vb_extract($args)); 	
	$data=is_array($data)?$data:array();
	
	wp_reset_postdata();
	 if(vb_empty($data,'template')==='default'){
  		 if(function_exists( 'woocommerce_product_additional_information_tab' ) ) {
 			woocommerce_product_additional_information_tab();
		 }
	 }else{
		 vb_woocommerce_product_additional_information_tab($data);
 	 }
	
	wp_reset_postdata();
}
}
  
/*************************************************************************************************************************************************************************
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
 																		Single Product Additional Information Css
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
**************************************************************************************************************************************************************************/
if( ! function_exists( 'vb_single_product_additional_information_css' ) ) {
add_filter('vb_element_css_single_product_additional_information', 'vb_single_product_additional_information_css');
 function  vb_single_product_additional_information_css( $args=array() ) {
	extract(vb_extract($args));
	$css='';
 	 
	$wrapper=$wrapper.' .vb-el-'.$key.' *';

	$css='';
	$item_css=''; 
	$item_css.=vb_table_style_css($data,$responsive); 
   	$css.=vb_item_css($wrapper,$item_css);
	if(vb_empty($data,'template')!=='default'){
 		return $css;
	}else{
 		return '';
	}
} 
}
 /*************************************************************************************************************************************************************************
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
 																		Single Product Additional Information Style
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
**************************************************************************************************************************************************************************/
if( ! function_exists( 'vb_single_product_additional_information_style' ) ) {
add_filter('vb_element_style_single_product_additional_information', 'vb_single_product_additional_information_style');
function  vb_single_product_additional_information_style( $args=array() ) {
	extract(vb_extract($args));
  	$style=array();
 	$style=vb_style_fontfamily($style,$data,'table_label_typography','font_family');
	$style=vb_style_fontfamily($style,$data,'table_value_typography','font_family');
	if(vb_empty($data,'template')!=='default'){
 		return $style;
	}else{
 		return '';
	}
} 
}
/*************************************************************************************************************************************************************************
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
 																		Preview Single Product Additional Information Style js
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
**************************************************************************************************************************************************************************/
if( ! function_exists( 'vb_preview_single_product_additional_information' ) ) {
add_action('vb_preview_main_element','vb_preview_single_product_additional_information');
function  vb_preview_single_product_additional_information() {
	?>
	<script type="text/javascript" >
	
 	jQuery(document).ready(function($) {
		vb_preview_element_css['single_product_additional_information'] = function($object_args){
			var $args =Object.assign({}, $object_args);
 			var $key =$args.key;
			var $wrapper =$args.wrapper+' .vb-el-'+$key+' *';
			var $data =$args.data;
			var $responsive =$args.responsive;
			
 			var $css='';
			var $item_css='';
 			$item_css+=vb_table_style_css($data, $responsive); 
   			$css+=vb_item_css($wrapper,$item_css);
 			if(vb_empty($data,'template')!=='default'){
					return vb_isset($css);
			}else{
				return '';
			}
			
  		};
		 
		vb_preview_element_style['single_product_additional_information'] = function($object_args){
			var $args =Object.assign({}, $object_args);
			var $key =$args.key;
 			var $data =$args.data;
 			var $style = {};
			$style=vb_style_fontfamily($style,$data,'table_label_typography','font_family');
			$style=vb_style_fontfamily($style,$data,'table_value_typography','font_family');
 			if(vb_empty($data,'template')!=='default'){
					return vb_isset($style);
			}else{
				return '';
			}
			
 		};
 	  
	});
	     
	   
	</script>
	<?php
}
}