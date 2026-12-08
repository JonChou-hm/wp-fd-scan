<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit; // Exit if accessed directly.
}
/*************************************************************************************************************************************************************************
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
																Single product countdown Options
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
**************************************************************************************************************************************************************************/  
if( ! function_exists( 'vb_single_product_countdown_options' ) ) {
add_filter('vb_element_options_vb_single_product', 'vb_single_product_countdown_options');
function vb_single_product_countdown_options($global) {
 	 
	$global['single_product_countdown'] = 
	[
		'name'					=> 	__('Product Countdown','visual-builder'),
 		'img'					=>  VISUALBUILDER_DIR.'framework/assets/image/element/product/single_product_countdown.png',
 		'type'					=>  'element',
		'group'					=>__( 'Single Product', 'visual-builder' ), 
   	]; 
	
	$option=[]; 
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
  		"placeholder"				=>  vb_translate_default('specialsale'),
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
	if(vb_element_default('single_product_price_label_type')=='text'){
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
 

	$option['countdown_style']=
		[
			"type"					=> "total_control",
			"preview"				=> 	true,
			"group"					=>  __('Countdown Style','visual-builder'),
			"options"				=> "countdown_style",
			"remove_options"		 => array(
										 
											'countdown_position',
											'countdown_space',
											'countdown_style_heading',
											'countdown_number_typography_second',
											'countdown_text_typography_second'
										), 
	];
	
	
 	$option['countdown_style']['remove_options']=['countdown_style_heading'];
	 
  	$option['countdown_style']['remove_options']['countdown_box_style']=['or_fold'];
	
 	$option['countdown_style']['change_options']['countdown_text_style']['remove_options'][]='countdown_number_typography_second';
 	$option['countdown_style']['change_options']['countdown_text_style']['remove_options'][]='countdown_text_typography_second';
 	$option['countdown_style']['change_options']['countdown_text_style']['remove_options'][]='countdown_icon_size_second';
 

	$countdown_layout = vb_element_default('single_product_countdown_layout');
 	if($countdown_layout==='layout_12' || $countdown_layout==='layout_13' || $countdown_layout==='layout_14'|| $countdown_layout==='layout_15' || $countdown_layout==='layout_16' || $countdown_layout==='layout_16'  ){
		$option['countdown_style']['change_options']['countdown_box_style']['or_unfold']= [''=>'countdown_layout'];	
	}
	 
	if($countdown_layout==='layout_4' || $countdown_layout==='layout_5' || $countdown_layout==='layout_9'|| $countdown_layout==='layout_10' || $countdown_layout==='layout_11' || $countdown_layout==='layout_15' || $countdown_layout==='layout_16' || $countdown_layout==='layout_17'  ){
		$countdown_style['countdown_style']['change_options']['countdown_text_style']['change_options']['countdown_text_start']['or_unfold'] =  [''=>'countdown_layout']; 
	}
	
	if($countdown_layout==='layout_3' || $countdown_layout==='layout_7' || $countdown_layout==='layout_8'|| $countdown_layout==='layout_13' || $countdown_layout==='layout_14'   ){
		$countdown_style['countdown_style']['change_options']['countdown_text_style']['change_options']['countdown_divider_color']['or_fold']= [''=>'countdown_layout']; 
	}
	if($countdown_layout==='layout_11' || $countdown_layout==='layout_17' ){
		$countdown_style['countdown_style']['change_options']['countdown_text_style']['change_options']['countdown_icon_start']['or_fold']= [''=>'countdown_layout']; 
	} 	 
     
	$option['element']=
	[
  		"type"					=> "total_control",
		"preview"				=> 	true,
  		"options"				=> "element", 
  	];	
	 
	$global['single_product_countdown']['options']=$option;
     return $global;
} 
}
 
 /*************************************************************************************************************************************************************************
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
 																		Single product countdown Preview
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
**************************************************************************************************************************************************************************/
if( ! function_exists( 'vb_single_product_countdown_preview' ) ) {
add_filter('vb_element_preview_single_product_countdown', 'vb_single_product_countdown_preview');
 function vb_single_product_countdown_preview( $args=array() ) {
	extract(vb_extract($args)); 
 	$data=is_array($data)?$data:array();
	$coutndown = current_time( 'timestamp' ) + wp_rand(20 * DAY_IN_SECONDS,30 * DAY_IN_SECONDS);
	$layout=vb_empty($data,'countdown_layout','layout_1');
	
	wp_reset_postdata();
	echo '<div class="vb-countdown-wrap">';
	vb_countdown($data,'single_',true);
	echo '</div>';
 	wp_reset_postdata();
	 
}
}
  
   /*************************************************************************************************************************************************************************
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
 																		Single product countdown Config
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
**************************************************************************************************************************************************************************/
if( ! function_exists( 'vb_single_product_countdown_config' ) ) {
add_filter('vb_element_single_product_countdown', 'vb_single_product_countdown_config');
 function vb_single_product_countdown_config( $args=array() ) {
	extract(vb_extract($args)); 	
	$data=is_array($data)?$data:array();
 	
	wp_reset_postdata();	
	echo '<div class="vb-countdown-wrap">';
	vb_countdown($data,'single_');
	echo '</div>';
 	wp_reset_postdata();	
}
}
  
/*************************************************************************************************************************************************************************
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
 																		Single product countdown Css
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
**************************************************************************************************************************************************************************/
if( ! function_exists( 'vb_single_product_countdown_css' ) ) {
add_filter('vb_element_css_single_product_countdown', 'vb_single_product_countdown_css');
 function  vb_single_product_countdown_css( $args=array() ) {
	extract(vb_extract($args));
	$css='';
 	 
	$wrapper=$wrapper.' .vb-el-'.$key.' *';

	$css='';
 	$item_css =vb_countdown_style_css($data,$responsive); 
	$item_css.=vb_style_css('--vb-label',$data,'label',$responsive); 
   	$css.=vb_item_css($wrapper,$item_css);
    
	return $css;
 
} 
}
 /*************************************************************************************************************************************************************************
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
 																		Single product countdown Style
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
**************************************************************************************************************************************************************************/
if( ! function_exists( 'vb_single_product_countdown_style' ) ) {
add_filter('vb_element_style_single_product_countdown', 'vb_single_product_countdown_style');
function  vb_single_product_countdown_style( $args=array() ) {
	extract(vb_extract($args));
  	$style=array();
	$style=vb_style_fontfamily($style,$data,'countdown_typography','font_family');
	$style=vb_style_fontfamily($style,$data,'countdown_number_typography','font_family');
	$style=vb_style_fontfamily($style,$data,'countdown_text_typography','font_family');
  	return $style;
} 
}
/*************************************************************************************************************************************************************************
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
 																		Perview Single product countdown
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
**************************************************************************************************************************************************************************/
 if( ! function_exists( 'vb_preview_single_product_countdown' ) ) {
add_action('vb_preview_main_element','vb_preview_single_product_countdown');
function  vb_preview_single_product_countdown() {
	?>
	<script type="text/javascript" >
	
 	jQuery(document).ready(function($) {
		vb_preview_element_css['single_product_countdown'] = function($object_args){
			var $args =Object.assign({}, $object_args);
 			var $key =$args.key;
			var $wrapper =$args.wrapper+' .vb-el-'+$key+' *';
			var $data =$args.data;
			var $responsive =$args.responsive;
			
 			var $css='';
 		 	var $item_css =vb_countdown_style_css($data,$responsive); 
			$item_css+=vb_style_css('--vb-label',$data,'label',$responsive); 
  		 	$css+=vb_item_css($wrapper,$item_css);
 
			return vb_isset($css);
  		};
		 
		vb_preview_element_style['single_product_countdown'] = function($object_args){
			var $args =Object.assign({}, $object_args);
			var $key =$args.key;
 			var $data =$args.data;
 			var $style = {};
  			$style=vb_style_fontfamily($style,$data,'countdown_typography','font_family');
			$style=vb_style_fontfamily($style,$data,'countdown_number_typography','font_family');
  			$style=vb_style_fontfamily($style,$data,'countdown_text_typography','font_family');
   		    return vb_isset($style);
 		};
 	  
	});
	     
	   
	</script>
	<?php
}
}