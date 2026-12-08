<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit; // Exit if accessed directly.
}
/*************************************************************************************************************************************************************************
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
																Single product rating Options
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
**************************************************************************************************************************************************************************/  
if( ! function_exists( 'vb_single_product_stock_options' ) ) {
add_filter('vb_element_options_vb_single_product', 'vb_single_product_stock_options');
function vb_single_product_stock_options($global) {
 	 
	$global['single_product_stock'] = 
	[
		'name'					=> 	__('Product Stock','visual-builder'),
 		'img'					=>  VISUALBUILDER_DIR.'framework/assets/image/element/product/single_product_stock.png',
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
	$option['template_start']=
	[
		"type"					=> "start",
   		"or_unfold"				=> 'template',
	];
 	$option['preview_stock']=
		[
			"name"					=> __('Perview Stock','visual-builder'),
			"type"					=> "radio",
			"default"				=> 'instock',
  			'options'				=> array(
										'instock'			=>__('in Stock','visual-builder'),
										'instockquantity'	=>__('in Stock Quantity','visual-builder'),
										'outofstock'		=>__('Out of Stock','visual-builder'),
										'backorder'			=>__('Show On backorder','visual-builder'),
										'otherstock'			=>__('Show Other','visual-builder'),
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
  		"placeholder"				=>  vb_translate_default('availability'),
   	];
	if(vb_element_default('single_product_stock_label_type')=='text'){
		$option['label_text']['or_fold']['']='label_type';
	}
 	
	
	$option['instock']=
	[
		'name'			=> __('Show in Stock','visual-builder'),
		'type'			=> 'radio',
		'default'		=> 'show',
		'none'			=> 'hide',
		'options'		=> array(
							'show'=> __('Show','visual-builder'),
							'hide'=> __('Hide','visual-builder'),
							),
								
	];	
	
	$option['instockquantity']=
	[
		'name'			=> __('Show in Stock Quantity','visual-builder'),
		'type'			=> 'number',
		'default'		=> '99',
		'none'			=> 'hide',
		"or_fold"		=>	array('show' =>'instock'),
		'desc'			=> __('If you specify this number, the maximum inventory will be displayed equal to the number.','visual-builder'),
	];	
	$option['outofstock']=
	[
		'name'			=> __('Show Out of Stock','visual-builder'),
		'type'			=> 'radio',
		'default'		=> 'show',
		'none'			=> 'hide',
		'options'		=> array(
								'show'=> __('Show','visual-builder'),
								'hide'=> __('Hide','visual-builder'),
								),
								
	];	
	$option['backorder']=
	[
		'name'			=> __('Show On backorder','visual-builder'),
		'type'			=> 'radio',
		'default'		=> 'show',
		'none'			=> 'hide',
		'options'		=> array(
								'show'=> __('Show','visual-builder'),
								'hide'=> __('Hide','visual-builder'),
								),
								
	];	
	$option['otherstock']=
	[
		'name'			=> __('Show Other Stock','visual-builder'),
		'type'			=> 'radio',
		'default'		=> 'show',
		'none'			=> 'hide',
		'options'		=> array(
								'show'=> __('Show','visual-builder'),
								'hide'=> __('Hide','visual-builder'),
								),
								
	];	
	$option['template_end']=
	[
		"type"					=> "end",
   		"or_unfold"				=> 'template',
	];
	
	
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
	if(vb_element_default('single_product_stock_label_type')=='text'){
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

	
	
	$option['tab_group'][__('Stock Style','visual-builder')]=
	[
	 		"or_unfold"		=> 'template',

	];
 	 
	
	
	$option['stock_style']=
	[
		"name"					=>  __('Stock Style','visual-builder'),
 		"type"					=> "total_control",
		"preview"				=> 	true,
		"group"					=>  __('Stock Style','visual-builder'),
		"options"				=> "stock_style", 
		"remove_options"		=>array("stock_style_start","stock_position_second","stock_position","stock_style_end","stock_space","stock_box_style",'stock_typography_second'), 
	];	
		 
 
	$option['element']=
	[
  		"type"					=> "total_control",
		"preview"				=> 	true,
  		"options"				=> "element", 
  	];	
	 
	$global['single_product_stock']['options']=$option;
     return $global;
} 
}
 
 /*************************************************************************************************************************************************************************
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
 																		Single product rating Preview
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
**************************************************************************************************************************************************************************/
if( ! function_exists( 'vb_single_product_stock_preview' ) ) {
add_filter('vb_element_preview_single_product_stock', 'vb_single_product_stock_preview');
 function vb_single_product_stock_preview( $args=array() ) {
	extract(vb_extract($args)); 
 	$data=is_array($data)?$data:array();
	
	wp_reset_postdata();
	 if(vb_empty($data,'template')==='default'){
		$product =vb_get_first_product();
		 if(function_exists( 'wc_get_stock_html' )  && !empty($product)) {
 			 echo wp_kses(wc_get_stock_html($product),vb_kses());
		 }
	 }else{
		 vb_woocommerce_template_single_stock_preview($data);
 	 }
	
	wp_reset_postdata();
}
}
  
   /*************************************************************************************************************************************************************************
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
 																		Single product rating Config
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
**************************************************************************************************************************************************************************/
if( ! function_exists( 'vb_single_product_stock_config' ) ) {
add_filter('vb_element_single_product_stock', 'vb_single_product_stock_config');
 function vb_single_product_stock_config( $args=array() ) {
	extract(vb_extract($args)); 
  	$data=is_array($data)?$data:array();
	
	wp_reset_postdata();
	 if(vb_empty($data,'template')==='default'){
 		global $product;		 
		 if(function_exists( 'wc_get_stock_html' )  && !empty($product)) {
 			echo wp_kses(wc_get_stock_html($product),vb_kses());
		 }
	 }else{
		 vb_woocommerce_template_single_stock($data);
 	 }
	
	wp_reset_postdata();
}
}
  
/*************************************************************************************************************************************************************************
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
 																		Single product rating Css
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
**************************************************************************************************************************************************************************/
if( ! function_exists( 'vb_single_product_stock_css' ) ) {
add_filter('vb_element_css_single_product_stock', 'vb_single_product_stock_css');
 function  vb_single_product_stock_css( $args=array() ) {
	extract(vb_extract($args));
	$css='';
 	 
	$wrapper=$wrapper.' .vb-el-'.$key.' *';

	$css='';
	$item_css=''; 
	$item_css.=vb_style_css('--vb-label',$data,'label',$responsive); 	
 	$item_css.=vb_stock_style_css($data,$responsive);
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
 																		Single product rating Style
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
**************************************************************************************************************************************************************************/
if( ! function_exists( 'vb_single_product_stock_style' ) ) {
add_filter('vb_element_style_single_product_stock', 'vb_single_product_stock_style');
function  vb_single_product_stock_style( $args=array() ) {
	extract(vb_extract($args));
  	$style=array();
	$style=vb_style_fontfamily($style,$data,'label_typography','font_family');
  	$style=vb_style_fontfamily($style,$data,'stock_typography','font_family');
	if(vb_empty($data,'template')!=='default'){
		return $style;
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
if( ! function_exists( 'vb_preview_single_product_stock' ) ) {
add_action('vb_preview_main_element','vb_preview_single_product_stock');
function  vb_preview_single_product_stock() {
	?>
	<script type="text/javascript" >
	
 	jQuery(document).ready(function($) {
		vb_preview_element_css['single_product_stock'] = function($object_args){
			var $args =Object.assign({}, $object_args);
 			var $key =$args.key;
			var $wrapper =$args.wrapper+' .vb-el-'+$key+' *';
			var $data =$args.data;
			var $responsive =$args.responsive;
			
 			var $css='';
			var $item_css='';
			$item_css+=vb_style_css('--vb-label',$data,'label',$responsive); 	
 			$item_css+=vb_stock_style_css($data,$responsive);
  			$css+=vb_item_css($wrapper,$item_css);
   		    return vb_isset($css);
			if(vb_empty($data,'template')!=='default'){
				return vb_isset($css);
			}else{
				return '';
			} 
  		};
		 
		vb_preview_element_style['single_product_stock'] = function($object_args){
			var $args =Object.assign({}, $object_args);
			var $key =$args.key;
 			var $data =$args.data;
 			var $style = {};
	 		$style=vb_style_fontfamily($style,$data,'label_typography','font_family');
  			$style=vb_style_fontfamily($style,$data,'stock_typography','font_family');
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