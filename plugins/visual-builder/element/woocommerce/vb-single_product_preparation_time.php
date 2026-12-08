<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit; // Exit if accessed directly.
}
/*************************************************************************************************************************************************************************
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
 																	Single Preparation Time Options
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
**************************************************************************************************************************************************************************/ 
if( ! function_exists( 'vb_single_product_preparation_time_options' ) ) {
add_filter('vb_element_options_vb_single_product', 'vb_single_product_preparation_time_options');
function vb_single_product_preparation_time_options($global) {
 	 
	$global['single_product_preparation_time'] = 
	[
		'name'					=> 	__('Preparation Time','visual-builder'),
 		'img'					=>  VISUALBUILDER_DIR.'framework/assets/image/element/product/single_product_preparation_time.png',
 		'type'					=>  'element',
		'group'					=>__( 'Single Product', 'visual-builder' ), 
   	]; 
	
 	$option=[]; 
 
 	$option['preparation_time_text']=
	[
		"name"					=> __('Label Text','visual-builder'),
    	"type"					=> "text",
   		"input_width"			=> "100%",
  		"placeholder"			=>  vb_translate_default('readtoship'),
   	];

 
 	$option['preparation_time_active_text']=
	[
		"name"					=> __('Active Label Text','visual-builder'),
    	"type"					=> "text",
   		"input_width"			=> "100%",
  		"placeholder"			=>  vb_translate_default('shipinbusiness'),
   	];


  	$option['icon_type']=
	[
		"name"					=> __('Icon Type','visual-builder'),
    		"type"					=> "radio",
     	"options"				=> array(
 										"" 			=> __('Default','visual-builder'),
 										"none" 			=> __('None','visual-builder'),
 										"icon"			=> __('Icon','visual-builder'),
  									),
   	];
  
 
 	$option['icon']=
	[
		"name"					=> __('Icon','visual-builder'),
   		"type"					=> "icon",
 		"or_fold"				=>  array("icon"  => "icon_type"),
	];		
	if(vb_element_default('preparation_time_icon_type')==='icon'){
	$option['icon']['or_fold']['']='icon_type';
	}
	
	$option['preparation_time_style']=
	[
 		"name"					=> __('Preparation Time Style','visual-builder'),		
  		"type"					=> "total_control",
		"preview"				=> 	true,
 		"prefix"				=> 	'preparation_time_',
 		"group"					=> __('Preparation Time Style','visual-builder'),		
		"options"				=> "button_normal_style", 
   		"remove_options"		=> array(
										"preparation_time_style_start",
										"preparation_time_style_end",
 										"preparation_time_between",
										"preparation_time_space",
										"preparation_time_icon_position",
										"preparation_time_typography_second",
										 
  									), 
									
  
  	];	 
	$option['preparation_time_style']['add_options'][10]["preparation_time_active_icon_color"]=[
 		"name"					=> __('Active Icon Color','visual-builder'),		
		"type"					=> "color" ,
		"color_picker"			=> true,
 		"group"					=> __('Preparation Time Style','visual-builder'),		
		"preview"				=> 	true,
  	];		
 	
	
	$option['element']=
	[
  		"type"					=> "total_control",
		"preview"				=> 	true,
  		"options"				=> "element", 
  	];	  			
    
	$global['single_product_preparation_time']['options']=$option;
     return $global;
} 
}
 
 /*************************************************************************************************************************************************************************
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
 																		Single Product Preparation Time Config
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
**************************************************************************************************************************************************************************/
if( ! function_exists( 'vb_single_product_preparation_time_config' ) ) {
add_filter('vb_element_preview_single_product_preparation_time', 'vb_single_product_preparation_time_preview');
 function vb_single_product_preparation_time_preview( $args=array() ) {
	extract(vb_extract($args)); 
  	$data=is_array($data)?$data:array();

	
	wp_reset_postdata();
	 vb_woocommerce_template_single_preparation_time_preview($data);
	
	wp_reset_postdata();
  
}
}
 
  /*************************************************************************************************************************************************************************
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
 																		Single Product  Preparation Time  Config
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
**************************************************************************************************************************************************************************/
if( ! function_exists( 'vb_single_product_preparation_time_config' ) ) {
add_filter('vb_element_single_product_preparation_time', 'vb_single_product_preparation_time_config');
 function vb_single_product_preparation_time_config( $args=array() ) {
	extract(vb_extract($args)); 
  	$data=is_array($data)?$data:array();

	
	wp_reset_postdata();
	 vb_woocommerce_template_single_preparation_time($data);
 	wp_reset_postdata();
  
}
}
 
/*************************************************************************************************************************************************************************
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
 																		Single product  Preparation Time  Css
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
**************************************************************************************************************************************************************************/
if( ! function_exists( 'vb_single_product_preparation_time_css' ) ) {
add_filter('vb_element_css_single_product_preparation_time', 'vb_single_product_preparation_time_css');
 function  vb_single_product_preparation_time_css( $args=array() ) {
	extract(vb_extract($args));
	
  	$wrapper=$wrapper.' .vb-el-'.$key.' *';

	$css=''; 
	$item_css=''; 
 	$item_css.=vb_style_css('--vb-pretime',$data,'preparation_time',$responsive,'','','px','em'); 
 	$item_css.=vb_var('--vb-pretime-active-icn-cr',$data,'preparation_time_active_icon_color'.$responsive); 
  	$css.=vb_item_css($wrapper,$item_css);
	
	return $css;
	 
		
} 
}
 /*************************************************************************************************************************************************************************
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
 																		Single product  Preparation Time  Style
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
**************************************************************************************************************************************************************************/
if( ! function_exists( 'vb_single_product_preparation_time_style' ) ) {
add_filter('vb_element_style_single_product_preparation_time', 'vb_single_product_preparation_time_style');
function  vb_single_product_preparation_time_style( $args=array() ) {
	extract(vb_extract($args));
  	$style=array();
 	$style=vb_icon_fontfamily($style,$data,'icon');
 	$style=vb_style_fontfamily($style,$data,'preparation_time_typography','font_family'); 
 	
	return $style;
	 
} 
}
/*************************************************************************************************************************************************************************
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
 																		Preview Single product  Preparation Time   
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
**************************************************************************************************************************************************************************/
 if( ! function_exists( 'vb_preview_single_product_preparation_time' ) ) {
add_action('vb_preview_main_element','vb_preview_single_product_preparation_time');
function  vb_preview_single_product_preparation_time() {
	?>
	<script type="text/javascript" >
 	jQuery(document).ready(function($) {
 
		vb_preview_element_css['single_product_preparation_time'] = function($object_args){
			var $args =Object.assign({}, $object_args);
			var $key =$args.key;
			var $wrapper =$args.wrapper+' .vb-el-'+$key+' *';
			var $data =$args.data;
			var $responsive =$args.responsive;
			var $item_css=''; 
  			$item_css+=vb_style_css('--vb-pretime',$data,'preparation_time',$responsive,'','','px','em'); 
 			$item_css+=vb_var('--vb-pretime-active-icn-cr',$data,'preparation_time_active_icon_color'+$responsive); 
			
	 		return vb_item_css($wrapper,$item_css);
		
		
   		};
		 
		vb_preview_element_style['single_product_preparation_time'] = function($object_args){
			var $args =Object.assign({}, $object_args);
			var $key =$args.key;
 			var $data =$args.data;
 			var $style = {};
   			$style=vb_style_fontfamily($style,$data,'preparation_time_typography','font_family'); 
 			$style=vb_icon_fontfamily($style,$data,'icon');
			return vb_isset($style);
		 
			
 		};
 	 
	     
	});
	</script>
	<?php
}
}