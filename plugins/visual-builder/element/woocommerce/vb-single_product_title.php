<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit; // Exit if accessed directly.
}
/*************************************************************************************************************************************************************************
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
 																	Single product Title Options
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
**************************************************************************************************************************************************************************/  
if( ! function_exists( 'vb_single_product_title_options' ) ) {
add_filter('vb_element_options_vb_single_product', 'vb_single_product_title_options');
function vb_single_product_title_options($global) {
 	 
	$global['single_product_title'] = 
	[
		'name'					=> 	__('Product Title','visual-builder'),
 		'img'					=>  VISUALBUILDER_DIR.'framework/assets/image/element/product/single_product_title.png',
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
	
	
	
    $option['title']=
	[
		"name"					=> __('Example Title','visual-builder'),
  		"default"				=> __('Lorem ipsum dolor sit amet','visual-builder'),
  		"type"					=> "textarea",
  		"preview"				=> true,
  		"html_preview"				=> '{{VALUE}}',
   		"full_width"			=> true,
   		"or_unfold"				=> 'template',
 	];
	
   	$option['title_link']=
	[
		"name"					=> __('Link','visual-builder'),
   		"type"					=> "radio",
  		"preview"				=> true,
  		"none"					=> '',
   		"or_unfold"				=> 'template',
     	"options"				=> array(
											''=>__('None','visual-builder'),
											'permalink'=>__('Post Url','visual-builder'),
									),
									
  	];
 
	 
	$option['html_tag']=
	[ 
		"name"					=> __('HTML Tag','visual-builder'),
   		"type"					=> "select",
  		"preview"				=> true,
   		"or_unfold"				=> 'template',
  		"options"				=> 'html_tag',
										 
 		  
	];
	$option['tab_group'][__('Title Style','visual-builder')]=
	[
	 		"or_unfold"		=> 'template',

	];
 	 
 	$option['title_style']=
	[
  		"name"					=>  __('Title Style','visual-builder'),
   		"prefix"				=> "title_", 
  		"type"					=> "total_control",
		"preview"				=> 	true,
  		"group"					=>  __('Title Style','visual-builder'),
   		"options"				=> "text_box_style", 
   		"remove_options"		 => array(
										'title_style_start',
										'title_style_end',
										'title_space', 
 
 									), 
  	];	 
	$option['title_style']['change_options']['title_color']['type']= 'gradient_color';
	$option['title_style']['change_options']['title_hover_color']['type']= 'gradient_color';
  		
 
	$option['fake_style']=
	[
		"name"						=>  __('Fake Style','visual-builder'),
		"type"						=> "total_control",
		"preview"					=> 	true,
		"prefix"					=> 	'fake_',
		"group"						=>  __('Fake Style','visual-builder'),
		"options"					=> "button_normal_style", 
		"remove_options"			=> array(
											"fake_style_start",
											"fake_style_end",
											"fake_align",
											"fake_between",
											"fake_icon_color",
											"fake_icon_hover_color",
											"fake_icon_position",
											"fake_icon_space",
											"fake_icon_size",
											"fake_shadow",
											"fake_border",
											"fake_hover_shadow",
											"fake_space",
											"fake_typography_second",
										), 
	];	 
  
  
 
	$option['element']=
	[
  		"type"					=> "total_control",
		"preview"				=> 	true,
  		"options"				=> "element", 
  	];	  			
    
	$global['single_product_title']['options']=$option;
     return $global;
} 
}
  /*************************************************************************************************************************************************************************
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
 																		Single product Title Preview
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
**************************************************************************************************************************************************************************/
if( ! function_exists( 'vb_single_product_title_preview' ) ) {
add_filter('vb_element_preview_single_product_title', 'vb_single_product_title_preview');
 function vb_single_product_title_preview( $args=array() ) {
	extract(vb_extract($args)); 
	$data=is_array($data)?$data:array();
	
	wp_reset_postdata();
   	 if(vb_empty($data,'template')==='default'){
		$product =vb_get_first_product();
 		 if(function_exists( 'woocommerce_template_single_title' )  && !empty($product)) {
 			 woocommerce_template_single_title();
		 }
	 }else{
		 vb_woocommerce_template_single_title_preview($data);
 	 }
	
	wp_reset_postdata();
	 
}
}
 /*************************************************************************************************************************************************************************
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
 																		Single product Title Config
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
**************************************************************************************************************************************************************************/
if( ! function_exists( 'vb_single_product_title_config' ) ) {
add_filter('vb_element_single_product_title', 'vb_single_product_title_config');
 function vb_single_product_title_config( $args=array() ) {
	extract(vb_extract($args)); 
  	$data=is_array($data)?$data:array();
	
	wp_reset_postdata();
	 if(vb_empty($data,'template')==='default'){
 		 
		 if(function_exists( 'woocommerce_template_single_title' ) ) {
 			 woocommerce_template_single_title();
		 }
	 }else{
		 vb_woocommerce_template_single_title($data);
 	 }
	
	wp_reset_postdata();
}
}
 
/*************************************************************************************************************************************************************************
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
 																		Single product Title Css
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
**************************************************************************************************************************************************************************/
if( ! function_exists( 'vb_single_product_title_css' ) ) {
add_filter('vb_element_css_single_product_title', 'vb_single_product_title_css');
 function  vb_single_product_title_css( $args=array() ) {
	extract(vb_extract($args));
	$css='';
	if(vb_empty($data,'template')!=='default'){
		$css.=vb_style_css('--vb-tl',$data,'title',$responsive);
		$css.=vb_style_css('--vb-fake',$data,'fake',$responsive);
	}
	return vb_item_css($wrapper.' .vb-el-'.$key.' *',$css);
 
} 
}
 /*************************************************************************************************************************************************************************
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
 																		Single product Title Style
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
**************************************************************************************************************************************************************************/
if( ! function_exists( 'vb_single_product_title_style' ) ) {
add_filter('vb_element_style_single_product_title', 'vb_single_product_title_style');
function  vb_single_product_title_style( $args=array() ) {
	extract(vb_extract($args));
  	$style=array();
	if(vb_empty($data,'template')!=='default'){
	$style=vb_style_fontfamily($style,$data,'title_typography','font_family');
	$style=vb_style_fontfamily($style,$data,'fake_typography','font_family');
	}
  	return $style;
} 
}
/*************************************************************************************************************************************************************************
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
 																		Preview Single product Title  
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
**************************************************************************************************************************************************************************/
if( ! function_exists( 'vb_preview_single_product_title' ) ) {
add_action('vb_preview_main_element','vb_preview_single_product_title');
function  vb_preview_single_product_title() {
	?>
	<script type="text/javascript" >
 	jQuery(document).ready(function($) {
		vb_preview_element['single_product_title'] = function($object_args){
			var $args =Object.assign({}, $object_args);
			var $data=$args.data;
 			var html ='<div class="vb-title-wrap">';
			 html+=$().vb_element_title($data,true);
			 html+='</div>';
   		    return vb_isset(html);
		}; 
		 
		vb_preview_element_css['single_product_title'] = function($object_args){
			var $args =Object.assign({}, $object_args);
			var $key =$args.key;
			var $wrapper =$args.wrapper+' .vb-el-'+$key+' *';
			var $data =$args.data;
			var $responsive =$args.responsive;
			var $css='';
			if(vb_empty($data,'template')!=='default'){
				$css+=vb_style_css('--vb-tl',$data,'title',$responsive);
				$css+=vb_style_css('--vb-fake',$data,'fake',$responsive);
			}
   			return vb_item_css($wrapper,$css );
  		};
		 
		vb_preview_element_style['single_product_title'] = function($object_args){
			var $args =Object.assign({}, $object_args);
			var $key =$args.key;
 			var $data =$args.data;
 			var $style = {};
			if(vb_empty($data,'template')!=='default'){
			$style=vb_style_fontfamily($style,$data,'title_typography','font_family');
			$style=vb_style_fontfamily($style,$data,'fake_typography','font_family');
			}
   		    return vb_isset($style);
 		};
 	  
		vb_preview_element_js['single_product_title'] = function($object_args){
			var $args =Object.assign({}, $object_args);
			var $key =$args.key;
			var $wrapper=$args.wrapper.find('.vb-el-'+$key+' .vb-title-wrap');
  			var $data =$args.data;
			if(vb_empty($data,'template')!=='default'){
   			var $old_html=$wrapper.html();
 			var	$title_link = vb_empty($data,'title_link');
 			if($title_link=='permalink'){
			   $data.link = $data.link || {};  
				$data.link.url = '#';
			}
			
			var $html =$().vb_element_title($data,true);
			if($old_html!==$html){
				$wrapper.html('').append($html);
			}
			$wrapper.vb_title_class_js($data);	
			}
   	  	};
	     
	});
	</script>
	<?php
}
}