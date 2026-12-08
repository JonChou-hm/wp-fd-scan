<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit; // Exit if accessed directly.
}
/*************************************************************************************************************************************************************************
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
 																	Single product Excerpt Options
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
**************************************************************************************************************************************************************************/ 
if( ! function_exists( 'vb_single_product_note_options' ) ) {
add_filter('vb_element_options_vb_single_product', 'vb_single_product_note_options');
function vb_single_product_note_options($global) {
 	 
	$global['single_product_note'] = 
	[
		'name'					=> 	__('Product Note','visual-builder'),
 		'img'					=>  VISUALBUILDER_DIR.'framework/assets/image/element/product/single_product_note.png',
 		'type'					=>  'element',
		'group'					=>__( 'Single Product', 'visual-builder' ), 
   	]; 
	
 	$option=[]; 


    $option['note']=
	[
		"name"					=> __('Example Note','visual-builder'),
  		"default"				=> __('Lorem ipsum dolor sit amet, consectetur adipiscing elit, sed do eiusmod tempor incididunt ut labore et dolore','visual-builder'),
  		"type"					=> "textarea",
  		"preview"				=> true,
  		"side_full_width"		=> true,
 		
		
 	];
	
	$option['icon_type']=
	[
		"name"					=> __('Icon Type','visual-builder'),
   		"type"					=> "radio",
  		"preview"				=> true,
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
  		"preview"				=> true,
		"or_fold"				=>  array("icon"  => "icon_type"),
		
	];	
  	if(vb_element_default('single_product_note_icon_type')==='icon'){
		$option['icon']["or_fold"]['']='icon_type';
	}

		
	$option['tab_group'][__('Content Style','visual-builder')]=
	[
	 		"or_unfold"		=> 'template',

	];
 	$option['note_style']=
	[
  		"name"					=>  __('Note Style','visual-builder'),
   		"prefix"				=> "note_", 
  		"type"					=> "total_control",
		"preview"				=> 	true,
  		"group"					=>  __('Content Style','visual-builder'),
   		"options"				=> "button_normal_style", 
   		"remove_options"		 => array(
							 
										'note_space',
										'note_between',
										'note_text_stroke',
										'note_typography_second',
										'note_icon_position',
										'note_align'=>['responsive'],
										'note_align_tablet',
										'note_align_mobile',

									), 
  	];	   
	$option['note_style']['change_options']['note_align']['options']='text_align';
 
 
	$option['element']=
	[
  		"type"					=> "total_control",
		"preview"				=> 	true,
  		"options"				=> "element", 
  	];	  			
    
	$global['single_product_note']['options']=$option;
     return $global;
} 
}
 /*************************************************************************************************************************************************************************
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
 																	Single product Excerpt Preview
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
**************************************************************************************************************************************************************************/  
if( ! function_exists( 'vb_single_product_note_preview' ) ) {
add_filter('vb_element_preview_single_product_note', 'vb_single_product_note_preview');
 function vb_single_product_note_preview( $args=array() ) {
	extract(vb_extract($args)); 
 	$data=is_array($data)?$data:array();
	
	wp_reset_postdata();

	vb_woocommerce_template_single_note_preview($data);
 	
	wp_reset_postdata();	
}
}
/*************************************************************************************************************************************************************************
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
 																	Single product Excerpt Config
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
**************************************************************************************************************************************************************************/  
if( ! function_exists( 'vb_single_product_note_config' ) ) {
add_filter('vb_element_single_product_note', 'vb_single_product_note_config');
 function vb_single_product_note_config( $args=array() ) {
		
	extract(vb_extract($args)); 
  	$data=is_array($data)?$data:array();
	
	wp_reset_postdata();
 	vb_woocommerce_template_single_note($data);	
	wp_reset_postdata();	
	
  
}
}
 
/*************************************************************************************************************************************************************************
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
 																		Single product Excerpt Css
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
**************************************************************************************************************************************************************************/
if( ! function_exists( 'vb_single_product_note_css' ) ) {
add_filter('vb_element_css_single_product_note', 'vb_single_product_note_css');
 function  vb_single_product_note_css( $args=array() ) {
	extract(vb_extract($args));
	$item_css='';
	$item_css=vb_style_css('--vb-product-note',$data,'note',$responsive,'','px','%','em');
	return vb_item_css($wrapper.' .vb-el-'.$key.' *',$item_css);
 
} 
}
 /*************************************************************************************************************************************************************************
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
 																		Single product Excerpt Style
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
**************************************************************************************************************************************************************************/
if( ! function_exists( 'vb_single_product_note_style' ) ) {
add_filter('vb_element_style_single_product_note', 'vb_single_product_note_style');
function  vb_single_product_note_style( $args=array() ) {
	extract(vb_extract($args));
  	$style=array();

	$style=vb_style_fontfamily($style,$data,'note_typography','font_family');
  	return $style;
} 
}
/*************************************************************************************************************************************************************************
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
 																		Perview Single product Excerpt Js
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
**************************************************************************************************************************************************************************/
if( ! function_exists( 'vb_preview_single_product_note' ) ) {
add_action('vb_preview_main_element','vb_preview_single_product_note');
function  vb_preview_single_product_note() {
	?>
	<script type="text/javascript" >
 	jQuery(document).ready(function($) {


		vb_preview_element_css['single_product_note'] = function($object_args){
			var $args =Object.assign({}, $object_args);
			var $key =$args.key;
			var $wrapper =$args.wrapper+' .vb-el-'+$key+' *';
			var $data =$args.data;
			var $responsive =$args.responsive;
			var $item_css='';
			$item_css+=vb_style_css('--vb-product-note',$data,'note',$responsive,'','px','%','em');
			return vb_item_css($wrapper,$item_css);

  		};
		 
		vb_preview_element_style['single_product_note'] = function($object_args){
			var $args =Object.assign({}, $object_args);
			var $key =$args.key;
 			var $data =$args.data;
 			var $style = {};
   			$style=vb_style_fontfamily($style,$data,'note_typography','font_family');
			return vb_isset($style);
 		};
 	  
		
		
	});
	   
	</script>
	<?php
}
}