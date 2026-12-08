<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit; // Exit if accessed directly.
}
/*************************************************************************************************************************************************************************
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
 																	Single product Excerpt Options
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
**************************************************************************************************************************************************************************/  
if( ! function_exists( 'vb_single_product_short_description_options' ) ) {
add_filter('vb_element_options_vb_single_product', 'vb_single_product_short_description_options');
function vb_single_product_short_description_options($global) {
 	 
	$global['single_product_short_description'] = 
	[
		'name'					=> 	__('Short Description','visual-builder'),
 		'img'					=>  VISUALBUILDER_DIR.'framework/assets/image/element/product/single_product_short_description.png',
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
		
    $option['excerpt']=
	[
		"name"					=> __('Example Short Description','visual-builder'),
  		"default"				=> __('Lorem ipsum dolor sit amet, consectetur adipiscing elit, sed do eiusmod tempor incididunt ut labore et dolore','visual-builder'),
  		"type"					=> "textarea",
  		"preview"				=> true,
  		"side_full_width"		=> true,
   		"or_unfold"				=> 'template',
		
		
 	];
	$option['tab_group'][__('Content Style','visual-builder')]=
	[
	 		"or_unfold"		=> 'template',

	];
 	$option['excerpt_style']=
	[
  		"name"					=>  __('Short Description Style','visual-builder'),
   		"prefix"				=> "excerpt_", 
  		"type"					=> "total_control",
		"preview"				=> 	true,
  		"group"					=>  __('Content Style','visual-builder'),
   		"options"				=> "text_normal_style", 
   		"remove_options"		 => array(
	 
										'excerpt_space',
										'excerpt_text_stroke',
										'excerpt_typography_second'
									), 
  	];	   
	 
 
	$option['element']=
	[
  		"type"					=> "total_control",
		"preview"				=> 	true,
  		"options"				=> "element", 
  	];	  			
    
	$global['single_product_short_description']['options']=$option;
     return $global;
} 
}
 /*************************************************************************************************************************************************************************
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
 																	Single product Excerpt Preview
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
**************************************************************************************************************************************************************************/  
if( ! function_exists( 'vb_single_product_short_description_preview' ) ) {
add_filter('vb_element_preview_single_product_short_description', 'vb_single_product_short_description_preview');
 function vb_single_product_short_description_preview( $args=array() ) {
	extract(vb_extract($args)); 
 	$data=is_array($data)?$data:array();
	
	wp_reset_postdata();
	
	if(vb_empty($data,'template')==='default'){
		$product =vb_get_first_product();
 		 if(function_exists( 'woocommerce_template_single_title' ) && !empty($product) ) {
 			 woocommerce_template_single_excerpt();
		 }
	 }else{
		 vb_woocommerce_template_single_excerpt_preview($data);
	}
	 
	
	wp_reset_postdata();	
}
}
/*************************************************************************************************************************************************************************
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
 																	Single product Excerpt Config
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
**************************************************************************************************************************************************************************/  
if( ! function_exists( 'vb_single_product_short_description_config' ) ) {
add_filter('vb_element_single_product_short_description', 'vb_single_product_short_description_config');
 function vb_single_product_short_description_config( $args=array() ) {
		
	extract(vb_extract($args)); 
  	$data=is_array($data)?$data:array();
	
	wp_reset_postdata();
	 if(vb_empty($data,'template')==='default'){
		 if(function_exists( 'woocommerce_template_single_title' ) ) {
 			 woocommerce_template_single_excerpt();
		 }
	 }else{
		 vb_woocommerce_template_single_excerpt($data);
 	 }
	
	wp_reset_postdata();	
	
  
}
}
 
/*************************************************************************************************************************************************************************
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
 																		Single product Excerpt Css
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
**************************************************************************************************************************************************************************/
if( ! function_exists( 'vb_single_product_short_description_css' ) ) {
add_filter('vb_element_css_single_product_short_description', 'vb_single_product_short_description_css');
 function  vb_single_product_short_description_css( $args=array() ) {
	extract(vb_extract($args));
	$item_css='';
	if(vb_empty($data,'template')!=='default'){
		$item_css=vb_style_css('--vb-ex',$data,'excerpt',$responsive);
	}
	return vb_item_css($wrapper.' .vb-el-'.$key.' *',$item_css);
 
} 
}
 /*************************************************************************************************************************************************************************
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
 																		Single product Excerpt Style
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
**************************************************************************************************************************************************************************/
if( ! function_exists( 'vb_single_product_short_description_style' ) ) {
add_filter('vb_element_style_single_product_short_description', 'vb_single_product_short_description_style');
function  vb_single_product_short_description_style( $args=array() ) {
	extract(vb_extract($args));
  	$style=array();
	if(vb_empty($data,'template')!=='default'){
		$style=vb_style_fontfamily($style,$data,'excerpt_typography','font_family');
	}
  	return $style;
} 
}
/*************************************************************************************************************************************************************************
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
 																		Perview Single product Excerpt Js
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
**************************************************************************************************************************************************************************/
if( ! function_exists( 'vb_preview_single_product_short_description' ) ) {
add_action('vb_preview_main_element','vb_preview_single_product_short_description');
function  vb_preview_single_product_short_description() {
	?>
	<script type="text/javascript" >
 	jQuery(document).ready(function($) {
		vb_preview_element['single_product_short_description'] = function($object_args){
			var $args =Object.assign({}, $object_args);
			var $data=$args.data;
 			var html ='<div class="vb-excerpt-wrap">';
			 html+=$().vb_element_excerpt($data);
			 html+='</div>';
   		    return vb_isset(html);
		}; 
		 
		vb_preview_element_css['single_product_short_description'] = function($object_args){
			var $args =Object.assign({}, $object_args);
			var $key =$args.key;
			var $wrapper =$args.wrapper+' .vb-el-'+$key+' *';
			var $data =$args.data;
			var $responsive =$args.responsive;
			var $item_css='';
			if(vb_empty($data,'template')!=='default'){
				 $item_css+=vb_style_css('--vb-ex',$data,'excerpt',$responsive);
			}
   			return vb_item_css($wrapper,$item_css);

  		};
		 
		vb_preview_element_style['single_product_short_description'] = function($object_args){
			var $args =Object.assign({}, $object_args);
			var $key =$args.key;
 			var $data =$args.data;
 			var $style = {};
			if(vb_empty($data,'template')!=='default'){
  			$style=vb_style_fontfamily($style,$data,'excerpt_typography','font_family');
			}
   		    return vb_isset($style);
 		};
 	  
		vb_preview_element_js['single_product_short_description'] = function($object_args){
			var $args =Object.assign({}, $object_args);
			var $key =$args.key;
			var $wrapper=$args.wrapper.find('.vb-el-'+$key+' .vb-excerpt-wrap');
  			var $data =$args.data;
			if(vb_empty($data,'template')!=='default'){
				var $old_html=$wrapper.html();
				  
				var $html =$().vb_element_excerpt($data);
				if($old_html!==$html){
					$wrapper.html('').append($html);
				}
				};
			}
	     
	});
	   
	</script>
	<?php
}
}