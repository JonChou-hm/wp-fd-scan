<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit; // Exit if accessed directly.
}
/*************************************************************************************************************************************************************************
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
 																	Single product Title Options
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
**************************************************************************************************************************************************************************/  
if( ! function_exists( 'vb_single_product_subtitle_options' ) ) {
add_filter('vb_element_options_vb_single_product', 'vb_single_product_subtitle_options');
function vb_single_product_subtitle_options($global) {
 	 
	$global['single_product_subtitle'] = 
	[
		'name'					=> 	__('Product Subtitle','visual-builder'),
 		'img'					=>  VISUALBUILDER_DIR.'framework/assets/image/element/product/single_product_subtitle.png',
 		'type'					=>  'element',
		'group'					=>__( 'Single Product', 'visual-builder' ), 
   	]; 
	
 	$option=[]; 
 
	
    $option['subtitle']=
	[
		"name"					=> __('Example Subtitle','visual-builder'),
  		"default"				=> __('Lorem ipsum dolor sit amet','visual-builder'),
  		"type"					=> "textarea",
   		"html_preview"				=> '{{VALUE}}',
   		"full_width"			=> true,
   		"or_unfold"				=> 'template',
 	];
 
	 
	$option['html_tag']=
	[ 
		"name"					=> __('HTML Tag','visual-builder'),
   		"type"					=> "select",
    		"or_unfold"				=> 'template',
  		"options"				=> 'html_tag',
										 
 		  
	];
 
 	$option['subtitle_style']=
	[
  		"name"					=>  __('Subtitle Style','visual-builder'),
   		"prefix"				=> "subtitle_", 
  		"type"					=> "total_control",
		"preview"				=> 	true,
  		"group"					=>  __('Subtitle Style','visual-builder'),
		"options"				=> "text_normal_style", 
   		"remove_options"		 => array(
										'subtitle_style_start',
										'subtitle_style_end',
										'subtitle_space',
										'subtitle_text_stroke',
										'subtitle_text_shadow',
										'subtitle_typography_second'
									), 
	];
  		
 	 
  
	$option['element']=
	[
  		"type"					=> "total_control",
		"preview"				=> 	true,
  		"options"				=> "element", 
  	];	  			
    
	$global['single_product_subtitle']['options']=$option;
     return $global;
} 
}
  /*************************************************************************************************************************************************************************
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
 																		Single product Title Preview
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
**************************************************************************************************************************************************************************/
if( ! function_exists( 'vb_single_product_subtitle_preview' ) ) {
add_filter('vb_element_preview_single_product_subtitle', 'vb_single_product_subtitle_preview');
 function vb_single_product_subtitle_preview( $args=array() ) {
	extract(vb_extract($args)); 
	$data=is_array($data)?$data:array();
	
	wp_reset_postdata();
 	vb_woocommerce_template_single_subtitle_preview($data);
 	wp_reset_postdata();
	 
}
}
 /*************************************************************************************************************************************************************************
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
 																		Single product Title Config
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
**************************************************************************************************************************************************************************/
if( ! function_exists( 'vb_single_product_subtitle_config' ) ) {
add_filter('vb_element_single_product_subtitle', 'vb_single_product_subtitle_config');
 function vb_single_product_subtitle_config( $args=array() ) {
	extract(vb_extract($args)); 
  	$data=is_array($data)?$data:array();
	
	wp_reset_postdata();
 	vb_woocommerce_template_single_subtitle($data);
  	wp_reset_postdata();
}
}
  
/*************************************************************************************************************************************************************************
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
 																		Single product Title Css
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
**************************************************************************************************************************************************************************/
if( ! function_exists( 'vb_single_product_subtitle_css' ) ) {
add_filter('vb_element_css_single_product_subtitle', 'vb_single_product_subtitle_css');
 function  vb_single_product_subtitle_css( $args=array() ) {
	extract(vb_extract($args));
	$css='';
	$css.=vb_style_css('--vb-sub-tl',$data,'subtitle',$responsive);
	
	return vb_item_css($wrapper.' .vb-el-'.$key.' *',$css);
 
} 
}
 /*************************************************************************************************************************************************************************
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
 																		Single product Title Style
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
**************************************************************************************************************************************************************************/
if( ! function_exists( 'vb_single_product_subtitle_style' ) ) {
add_filter('vb_element_style_single_product_subtitle', 'vb_single_product_subtitle_style');
function  vb_single_product_subtitle_style( $args=array() ) {
	extract(vb_extract($args));
  	$style=array();
	$style=vb_style_fontfamily($style,$data,'subtitle_typography','font_family');
  	return $style;
} 
}
/*************************************************************************************************************************************************************************
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
 																		Preview Single product Title  
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
**************************************************************************************************************************************************************************/
if( ! function_exists( 'vb_preview_single_product_subtitle' ) ) {
add_action('vb_preview_main_element','vb_preview_single_product_subtitle');
function  vb_preview_single_product_subtitle() {
	?>
	<script type="text/javascript" >
 	jQuery(document).ready(function($) {
		
		
		vb_preview_element_css['single_product_subtitle'] = function($object_args){
			var $args =Object.assign({}, $object_args);
			var $key =$args.key;
			var $wrapper =$args.wrapper+' .vb-el-'+$key+' *';
			var $data =$args.data;
			var $responsive =$args.responsive;
			var $css='';
			$css+=vb_style_css('--vb-sub-tl',$data,'subtitle',$responsive);
   			return vb_item_css($wrapper,$css );
  		};
		 
		vb_preview_element_style['single_product_subtitle'] = function($object_args){
			var $args =Object.assign({}, $object_args);
			var $key =$args.key;
 			var $data =$args.data;
 			var $style = {};
 			$style=vb_style_fontfamily($style,$data,'subtitle_typography','font_family');
   		    return vb_isset($style);
 		};
 	  
	  
	});
	</script>
	<?php
}
}
