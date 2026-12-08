<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit; // Exit if accessed directly.
}
/*************************************************************************************************************************************************************************
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
																Single product rating Options
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
**************************************************************************************************************************************************************************/  
if( ! function_exists( 'vb_single_product_rating_options' ) ) {
add_filter('vb_element_options_vb_single_product', 'vb_single_product_rating_options');
function vb_single_product_rating_options($global) {
 	 
	$global['single_product_rating'] = 
	[
		'name'					=> 	__('Product Rating','visual-builder'),
 		'img'					=>  VISUALBUILDER_DIR.'framework/assets/image/element/product/single_product_rating.png',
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
  		"placeholder"				=>  vb_translate_default('rating'),
   	];
	if(vb_element_default('single_product_countdown_label_type')=='text'){
		$option['label_text']['or_fold']['']='label_type';
	}
	$option['tab_group'][__('Label Style','visual-builder')]=
	[
		"or_fold"			=> array(
										"text"=>'label_type',
 									),
 	];
	if(vb_element_default('single_product_rating_label_type')=='text'){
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
 
	
  	$option['customer_review']=
	[
 		"name"					=>  __('Single Customer Review','visual-builder'),
  		"type"					=> "text",
  		"input_width"					=> "100%",
  		"or_unfold"					=> "template",
  		"placeholder"			 => vb_translate_default('customer_review'),
 
	];		
	
	$option['customer_reviews']=
	[
 		"name"					=>  __('Plural Customer Reviews','visual-builder'),
  		"type"					=> "text",
  		"input_width"					=> "100%",
  		"or_unfold"					=> "template",
  		"placeholder"			 => vb_translate_default('customer_reviews'),
 
	];		
	$option['tab_group'][__('Rating Style','visual-builder')]=
	[
	 		"or_unfold"		=> 'template',
 	];
 foreach (vb_repsonsive_array() as $id =>$responsive) {
  	$option['rating_align'.$id]=
	[
		"name"					=> __('Alignment','visual-builder'),
   		"type"					=> "choose",
  		"preview"				=> true,
  		"responsive"			=> $responsive,
 		"group"					=>  __('Rating Style','visual-builder'),
 		"options"				=>   'align',
  	];
   
   
	$option['rating_between'.$id]=
	[
			"name"					=> __('Space Between','visual-builder'),
			"type"					=> "number",
			"preview"				=> true,
			"unit"					=> 'px',
			"responsive"			=> $responsive,
 		"group"					=>  __('Rating Style','visual-builder'),
			"range"					=> true,
			"max"					=> '100',
 	];	
 		 
 }


	$option['rating_style']=
	[
		"name"					=> __('Rating Star Style','visual-builder'),
		"type"					=> "total_control",
		"group"					=> __('Rating Style','visual-builder'),
		"options"				=> 'rating_style',
		"remove_options"		=> array(
									'rating_style_start',
									'rating_style_end',
									'rating_style_heading',
									'rating_space',
									'rating_position',
									'rating_star_size_second',
									'rating_text_typography_second'
								//	'rating_typography_second',
  								),
  	]; 
	$rating_layout = vb_element_default('single_product_rating_layout');
	if($rating_layout=='layout_1'|| $rating_layout=='layout_3'){
		$option['rating_style']['change_options']['rating_star_style']['change_options']['rating_star_empty_color']['or_fold']=[''=>'rating_layout'];
 	}	
	if($rating_layout=='layout_1'||$rating_layout=='layout_2'|| $rating_layout=='layout_4'){
		$option['rating_style']['change_options']['rating_text_style']['or_fold']=[''=>'rating_layout'];
 	}		

	


	
	$option['rating_style']['change_options']['rating_style_start']['or_fold']=['show'=>'rating'];	
	 
 
	$option['element']=
	[
  		"type"					=> "total_control",
		"preview"				=> 	true,
  		"options"				=> "element", 
  	];	
	 
	$global['single_product_rating']['options']=$option;
     return $global;
} 
}
 
 /*************************************************************************************************************************************************************************
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
 																		Single product rating Preview
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
**************************************************************************************************************************************************************************/
if( ! function_exists( 'vb_single_product_rating_preview' ) ) {
add_filter('vb_element_preview_single_product_rating', 'vb_single_product_rating_preview');
 function vb_single_product_rating_preview( $args=array() ) {
	extract(vb_extract($args)); 
 	$data=is_array($data)?$data:array(); 
	
	if(vb_empty($data,'template')==='default'){
		$product =vb_get_first_product();
 		 if(function_exists( 'woocommerce_template_single_rating' )  && !empty($product)) {
 			woocommerce_template_single_rating();
		 }
	 }else{
		 vb_woocommerce_template_single_rating_preview($data);
 	 }
}
}
  
   /*************************************************************************************************************************************************************************
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
 																		Single product rating Config
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
**************************************************************************************************************************************************************************/
if( ! function_exists( 'vb_single_product_rating_config' ) ) {
add_filter('vb_element_single_product_rating', 'vb_single_product_rating_config');
 function vb_single_product_rating_config( $args=array() ) {
	extract(vb_extract($args)); 	
	$data=is_array($data)?$data:array();
 	
	wp_reset_postdata();	
	 if(vb_empty($data,'template')==='default'){
 		 
		 if(function_exists( 'woocommerce_template_single_title' ) ) {
 			 woocommerce_template_single_rating();
		 }
	 }else{
		 vb_woocommerce_template_single_rating($data);
 	 }
	 
  	
	wp_reset_postdata();	
}
}
  
/*************************************************************************************************************************************************************************
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
 																		Single product rating Css
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
**************************************************************************************************************************************************************************/
if( ! function_exists( 'vb_single_product_rating_css' ) ) {
add_filter('vb_element_css_single_product_rating', 'vb_single_product_rating_css');
 function  vb_single_product_rating_css( $args=array() ) {
	extract(vb_extract($args));
	$css='';
 	$wrapper=$wrapper.' .vb-el-'.$key.' *';
 	$css='';
	$item_css=''; 
 	$item_css.=vb_rating_style_css($data,$responsive);
   	$css.=vb_item_css($wrapper,$item_css);
    
	if(vb_empty($data,'template')!=='default'){
		return $css ;
	}else{
		return '';
	} 
 
} 
}
 /*************************************************************************************************************************************************************************
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
 																		Single product rating Style
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
**************************************************************************************************************************************************************************/
if( ! function_exists( 'vb_single_product_rating_style' ) ) {
add_filter('vb_element_style_single_product_rating', 'vb_single_product_rating_style');
function  vb_single_product_rating_style( $args=array() ) {
	extract(vb_extract($args));
  	$style=array();
  	$style=vb_style_fontfamily($style,$data,'rating_typography','font_family');
	if(vb_empty($data,'template')!=='default'){
		return $style ;
	}else{
		return '';
	} 
} 
}
/*************************************************************************************************************************************************************************
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
 																		Perview Single product rating
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
**************************************************************************************************************************************************************************/
 if( ! function_exists( 'vb_preview_single_product_rating' ) ) {
add_action('vb_preview_main_element','vb_preview_single_product_rating');
function  vb_preview_single_product_rating() {
	?>
	<script type="text/javascript" >
	
 	jQuery(document).ready(function($) {
		vb_preview_element_css['single_product_rating'] = function($object_args){
			var $args =Object.assign({}, $object_args);
 			var $key =$args.key;
			var $wrapper =$args.wrapper+' .vb-el-'+$key+' *';
			var $data =$args.data;
			var $responsive =$args.responsive;
			
 			var $css='';
			var $item_css='';
			$item_css+=vb_rating_style_css($data,$responsive);
  			$css+=vb_item_css($wrapper,$item_css);
			if(vb_empty($data,'template')!=='default'){
				return vb_isset($css);
			}else{
				return '';
			} 
  		};
		 
		vb_preview_element_style['single_product_rating'] = function($object_args){
			var $args =Object.assign({}, $object_args);
			var $key =$args.key;
 			var $data =$args.data;
 			var $style = {};
  			$style=vb_style_fontfamily($style,$data,'rating_typography','font_family');
			if(vb_empty($data,'template')!=='default'){
				return vb_isset($style);
			}else{
				return {};
			} 
 		};
 	  
	});
	     
	   
	</script>
	<?php
}
}