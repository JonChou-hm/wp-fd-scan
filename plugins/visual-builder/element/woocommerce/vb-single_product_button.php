<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit; // Exit if accessed directly.
}
/*************************************************************************************************************************************************************************
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
 																	Image Slider Options
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
**************************************************************************************************************************************************************************/  
if( ! function_exists( 'vb_single_product_button_options' ) ) {
add_filter('vb_element_options_vb_single_product', 'vb_single_product_button_options');
function vb_single_product_button_options($global) {
 	
	
	$global['single_product_button'] = 
	[
		'name'					=> 	esc_html__('Product Buttons','visual-builder'),
 		'img'					=>  VISUALBUILDER_DIR.'framework/assets/image/element/single_product_button.png',
 		'type'					=>  'element',
		'group'					=>__( 'Single Product', 'visual-builder' ), 
   	]; 
 	$option=[];
	$option['addwish']=
	[
		'name'					=> __('Add to Wish Button','visual-builder'),
		'type'					=> 'radio',
		'none'					=> 'show',
 		'options'				=> array(
 									'show'	=> __('Show','visual-builder'),
									'hide'	=> __('Hide','visual-builder'),
								),
								
	];	
	$option['addcompare']=
	[
		'name'					=> __('Add to Compare Button','visual-builder'),
		'type'					=> 'radio',
		'none'					=> 'show',
		'options'				=> array(
 									'show'	=> __('Show','visual-builder'),
									'hide'	=> __('Hide','visual-builder'),
								),
								
	];	
	
 	$option['view']=
	[
		"name"					=> __('View','visual-builder'),
   		"type"					=> "radio",
 		"options"				=>array(
									''=>__('Default','visual-builder'),
									'icon-text'=>__('Icon & Text','visual-builder'),
									'icon'=>__('Icon','visual-builder'),
									'text'=>__('Text','visual-builder'),
									
									),
 	];
 
	$option['button_style']=
	[
 		"name"					=> __('Buttons Style','visual-builder'),		
  		"type"					=> "total_control",
		"preview"				=> 	true,
 		"prefix"				=> 	'button_',
   		"group"					=>  __('Buttons Style','visual-builder'),
		"options"				=> "button_height_style", 
   		"remove_options"		=> array(
 										"button_style_heading",
 										"button_space",
 										"button_align_tablet",
										"button_align_mobile",
 										'button_typography_second'
  									), 
  
  	];	 
	$view= vb_element_default('single_product_button_view'); 
	if($view==='text' || $view==='icon-text'){
 		$option['button_style']['change_options']['button_padding']['or_fold']=['icon!'=>'view'];
 		$option['button_style']['change_options']['button_padding_tablet']['or_fold']=['icon!'=>'view'];
 		$option['button_style']['change_options']['button_padding_mobile']['or_fold']=['icon!'=>'view'];
 	}else{
 		$option['button_style']['change_options']['button_padding']['or_fold']=['icon-text'=>'view','text'=>'view'];
 		$option['button_style']['change_options']['button_padding_tablet']['or_fold']=['icon-text'=>'view','text'=>'view'];
 		$option['button_style']['change_options']['button_padding_mobile']['or_fold']=['icon-text'=>'view','text'=>'view'];

	}
	
 	$option['button_style']['change_options']['button_icon_color']['and_fold']=['text!'=>'view'];
	$option['button_style']['change_options']['button_icon_hover_color']['and_fold']=['text!'=>'view'];
	
	
	
	if($view==='icon-text'){
		$option['button_style']['change_options']['button_icon_space']['or_fold']=['icon-text'=>'view',''=>'view'];
  	}else{
		$option['button_style']['change_options']['button_icon_space']['or_fold']=['icon!'=>'view'];
 	}
	
	if($view==='icon'){
 		$option['button_style']['change_options']['button_icon_size']['or_fold']=['text!'=>'view'];
 	}else{
 		$option['button_style']['change_options']['button_icon_size']['or_fold']=['icon'=>'view','icon-text'=>'view'];
	}
	$option['button_style']['change_options']['button_align']['options']='align_between';
	 
	 
	$option['element']=
	[
  		"type"					=> "total_control",
		"preview"				=> 	true,
  		"options"				=> "element", 
  	];
	$global['single_product_button']['options']=$option;
     return $global;
} 
}


 /*************************************************************************************************************************************************************************
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
 																		Image Slider Config
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
**************************************************************************************************************************************************************************/
 
if( ! function_exists( 'vb_single_product_button_preview' ) ) {
add_filter('vb_element_preview_single_product_button', 'vb_single_product_button_preview');
 function vb_single_product_button_preview( $args=array() ) {
	extract(vb_extract($args)); 
	
	$data=is_array($data)?$data:array();
	
	wp_reset_postdata();
 vb_woocommerce_template_single_product_button_preview($data);

	
	wp_reset_postdata();
 
}
}

if( ! function_exists( 'vb_single_product_button_config' ) ) {
add_filter('vb_element_single_product_button', 'vb_single_product_button_config');
function  vb_single_product_button_config( $args=array() ) {
 
	extract(vb_extract($args));
  	$data=is_array($data)?$data:array();
	wp_reset_postdata();
	 vb_woocommerce_template_single_product_button($data);
 
	wp_reset_postdata();
     
}
}

 

 /*************************************************************************************************************************************************************************
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
 																		Image Slider Css
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
**************************************************************************************************************************************************************************/
if( ! function_exists( 'vb_single_product_button_css' ) ) {
add_filter('vb_element_css_single_product_button', 'vb_single_product_button_css');
function  vb_single_product_button_css( $args=array() ) {
	extract(vb_extract($args));
 
	$wrapper=$wrapper.' .vb-el-'.$key.' *';
 
	$css='';
 	$item_css =vb_style_css('--vb-atw',$data,'button',$responsive,'','px','%','em'); 
 	$css.=vb_item_css($wrapper,$item_css);
	return $css;
 
} 
}
 /*************************************************************************************************************************************************************************
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
 																		Single product add_to_cart Style
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
**************************************************************************************************************************************************************************/
if( ! function_exists( 'vb_single_product_button_style' ) ) {
add_filter('vb_element_style_single_product_button', 'vb_single_product_button_style');
function  vb_single_product_button_style( $args=array() ) {
	extract(vb_extract($args));
  	$style=array();
  	$style=vb_style_fontfamily($style,$data,'button_typography','font_family'); 
		 
		 
	return $style;
	 
	
} 
}
  /*************************************************************************************************************************************************************************
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
 																		Preview Image Slider
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
**************************************************************************************************************************************************************************/
if( ! function_exists( 'vb_preview_single_product_button' ) ) {
add_action('vb_preview_main_element','vb_preview_single_product_button');
function  vb_preview_single_product_button() {
	?>
	<script type="text/javascript" > 
 	jQuery(document).ready(function($) {
		vb_preview_element_css['single_product_button'] = function($object_args){
			var $args =Object.assign({}, $object_args);

			var $key =$args.key;
			var $wrapper =$args.wrapper+' .vb-el-'+$key+' *';
			var $data =$args.data;
			var $responsive =$args.responsive;
			
 			var $css='';
			var $item_css='';
 			$item_css+=vb_style_css('--vb-atw',$data,'button',$responsive,'','px','%','em'); 
 			$css+=vb_item_css($wrapper,$item_css);
 		 
			return vb_isset($css);
			 
		
		};
 
			 
		vb_preview_element_style['single_product_button'] = function($object_args){
			var $args =Object.assign({}, $object_args);
			var $key =$args.key;
 			var $data =$args.data;
 			var $style = {};
 			$style=vb_style_fontfamily($style,$data,'button_typography','font_family'); 
 			return vb_isset($style);
				 
  		};
 	   
	 }); 
 
	</script>
	<?php
 
}
 
}