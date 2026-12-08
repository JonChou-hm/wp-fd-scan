<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit; // Exit if accessed directly.
}
/*************************************************************************************************************************************************************************
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
 																		Single Taxonomy Css
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
**************************************************************************************************************************************************************************/
if( ! function_exists( 'vb_single_taxonomy_css' ) ) {
	
add_filter('vb_element_css_single_blog_category', 'vb_taxonomy_css');
add_filter('vb_element_css_single_blog_tag', 'vb_taxonomy_css'); 
add_filter('vb_element_css_single_product_cat', 'vb_taxonomy_css'); 
add_filter('vb_element_css_single_product_tag', 'vb_taxonomy_css'); 
add_filter('vb_element_css_single_product_brand', 'vb_taxonomy_css'); 
function  vb_taxonomy_css( $args=array() ) {
	extract(vb_extract($args));
	$css='';
 	$wrapper=$wrapper.' .vb-el-'.$key.'';
 	$css='';
	$item_css=''; 
	$item_css.=vb_style_css('--vb-label',$data,'label',$responsive,'','px','px'); 
	$item_css.=vb_style_css('--vb-taxonomy',$data,'taxonomy',$responsive); 
   	$css.=vb_item_css($wrapper,$item_css);
    
	return $css;
 
} 
}
 /*************************************************************************************************************************************************************************
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
 																		Single Taxonomy Style
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
**************************************************************************************************************************************************************************/
if( ! function_exists( 'vb_single_taxonomy_style' ) ) {
	
add_filter('vb_element_style_single_blog_category', 'vb_taxonomy_style');
add_filter('vb_element_style_single_blog_tag', 'vb_taxonomy_style'); 
add_filter('vb_element_style_single_product_cat', 'vb_taxonomy_style'); 
add_filter('vb_element_style_single_product_tag', 'vb_taxonomy_style'); 
add_filter('vb_element_style_single_product_brand', 'vb_taxonomy_style'); 
function  vb_taxonomy_style( $args=array() ) {
	extract(vb_extract($args));
  	$style=array();
 	$style=vb_icon_fontfamily($style,$data,'icon');
	$style=vb_style_fontfamily($style,$data,'taxonomy_typography','font_family');
	$style=vb_style_fontfamily($style,$data,'label_typography','font_family');
  	return $style;
} 
}
/*************************************************************************************************************************************************************************
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
 																		Perview Single Taxonomy js
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
**************************************************************************************************************************************************************************/
 if( ! function_exists( 'vb_preview_single_taxonomy' ) ) {
add_action('vb_preview_main_element','vb_preview_taxonomy');
function  vb_preview_taxonomy() {
	?>
	<script type="text/javascript" >
	
 	jQuery(document).ready(function($) {
		
 		function vb_preview_element_css_taxonomy($object_args) {
			var $args =Object.assign({}, $object_args);
 			var $key =$args.key;
			var $wrapper =$args.wrapper+' .vb-el-'+$key;
			var $data =$args.data;
			var $responsive =$args.responsive;
			
 			var $css='';
			var $item_css='';
			$item_css+=vb_style_css('--vb-label',$data,'label',$responsive,'','px','px');
			$item_css+=vb_style_css('--vb-taxonomy',$data,'taxonomy',$responsive); 
  			$css+=vb_item_css($wrapper,$item_css);
   		    return vb_isset($css);
		};
		function vb_preview_element_style_taxonomy($object_args) {
			var $args =Object.assign({}, $object_args);
			var $key =$args.key;
 			var $data =$args.data;
 			var $style = {};
 			$style=vb_icon_fontfamily($style,$data,'icon');
			$style=vb_style_fontfamily($style,$data,'taxonomy_typography','font_family');
			$style=vb_style_fontfamily($style,$data,'label_typography','font_family');
   		    return vb_isset($style);
		}; 
		
		
 		vb_preview_element_css['single_blog_category']= vb_preview_element_css_taxonomy;  
 		vb_preview_element_css['single_blog_tag']= vb_preview_element_css_taxonomy;   
 		vb_preview_element_css['single_product_cat']= vb_preview_element_css_taxonomy;   
 		vb_preview_element_css['single_product_tag']= vb_preview_element_css_taxonomy;   
 		vb_preview_element_css['single_product_brand']= vb_preview_element_css_taxonomy;   
		
		
  		vb_preview_element_style['single_blog_category']= vb_preview_element_css_taxonomy;  
 		vb_preview_element_style['single_blog_tag']= vb_preview_element_css_taxonomy;   

 		vb_preview_element_style['single_product_cat']= vb_preview_element_css_taxonomy;   
 		vb_preview_element_style['single_product_tag']= vb_preview_element_css_taxonomy;   
 		vb_preview_element_style['single_product_brand']= vb_preview_element_css_taxonomy;   
		
		 
	});
	     
	   
	</script>
	<?php
}
}