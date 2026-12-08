<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit; // Exit if accessed directly.
}
/*************************************************************************************************************************************************************************
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
 																		Single Product Content Options
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
**************************************************************************************************************************************************************************/
if( ! function_exists( 'vb_single_product_content_options' ) ) {
///add_filter('vb_element_options_vb_single_product', 'vb_single_product_content_options');
function vb_single_product_content_options($global) {
 
	$global['single_product_content'] = 
	[
		'name'					=> 	__('Product Content','visual-builder'),
 		'img'					=>  VISUALBUILDER_DIR.'framework/assets/image/element/product/single_product_content.png',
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
	
	$option['text']=[
		"name"					=> __('Example Post Content','visual-builder'),
  		"default"				=> __('Lorem ipsum dolor sit amet, consectetur adipiscing elit. Nullam odio sapien, sollicitudin vel volutpat eget, faucibus at neque. Vestibulum ante ipsum primis in faucibus orci luctus et ultrices posuere cubilia Curae; Morbi vel eros odio. Phasellus metus ligula, tempus non tempor at, pellentesque ac dolor. Sed auctor diam sit amet nibh laoreet gravida. Etiam sit amet fringilla justo. Lorem ipsum dolor sit amet, consectetur adipiscing elit. Pellentesque pretium, elit vulputate euismod semper, lectus dui commodo eros, vitae sollicitudin diam ligula vitae magna. Sed aliquam rhoncus leo vitae lacinia. Phasellus facilisis odio ac mauris fringilla non aliquam est suscipit. Suspendisse eget eros id tortor sagittis suscipit vitae non dolor. Pellentesque habitant morbi tristique senectus et netus et malesuada fames ac turpis egestas. Lorem ipsum dolor sit amet, consectetur adipiscing elit. Morbi pellentesque ornare enim, et feugiat magna accumsan quis.','visual-builder'),
  		"type"					=> "editor",
  		"preview"				=> true,
		"html_preview" 			=> '{{VALUE}}',
   		"full_width"		=> true,
   		"or_unfold"				=> 'template',
 	]; 
	


	$option['tab_group'][__('Box Style','visual-builder')]=
	[
	 		"or_unfold"		=> 'template',

	];
  	$option['box_style']=
	[
		"name"					=>  __('Box Style','visual-builder'),
   		"type"					=> "total_control",
		"preview"				=> 	true,
  		"group"					=>  __('Box Style','visual-builder'),
  		"prefix"				=> "", 
  		"options"				=> "box_normal_style", 
   		"remove_options"		 => array(
										'box_style_start',
										'box_style_end' 
										), 
    ];	
	
	
	$option['tab_group'][__('Text Style','visual-builder')]=
	[
	 		"or_unfold"		=> 'template',

	];
	$option['text_style']=
	[
  		"name"					=>  __('Text Style','visual-builder'),
   		"prefix"				=> "text_", 
  		"type"					=> "total_control",
		"preview"				=> 	true,
  		"group"					=>  __('Text Style','visual-builder'),
   		"options"				=> "text_normal_style", 
   		"remove_options"		 => array(
										'text_style_start',
										'text_style_end',
										'text_space',
										'text_text_shadow',
										'text_text_stroke',
										'text_typography_second',
									), 
  	];	  
	 
	
	$option['element']=
	[
  		"type"					=> "total_control",
		"preview"				=> 	true,
  		"options"				=> "element", 
  	];	 
	  					
    
	$global['single_product_content']['options']=$option;
     return $global;
} 
}

/*************************************************************************************************************************************************************************
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
 																		Single Product Content Preview
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
**************************************************************************************************************************************************************************/
if( ! function_exists( 'vb_single_product_content_preview' ) ) {
add_filter('vb_element_preview_single_product_content', 'vb_single_product_content_preview');
function  vb_single_product_content_preview( $args=array() ) {
 	extract(vb_extract($args));
	$data=is_array($data)?$data:array();
	
	wp_reset_postdata();
   	 if(vb_empty($data,'template')==='default'){
		$product =vb_get_first_product();
 		 if(function_exists( 'woocommerce_product_description_tab' )  && !empty($product)) {

 			 woocommerce_product_description_tab();
		 }
	 }else{
		 vb_woocommerce_product_description_tab_preview($data);
 	 }
	
	wp_reset_postdata();
}
} 
 
 
/*************************************************************************************************************************************************************************
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
 																		Single Product Content Config
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
**************************************************************************************************************************************************************************/
if( ! function_exists( 'vb_single_product_content_config' ) ) {
add_filter('vb_element_single_product_content', 'vb_single_product_content_config');
function  vb_single_product_content_config( $args=array() ) {
 	extract(vb_extract($args));
		
	
	wp_reset_postdata();
	 if(vb_empty($data,'template')==='default'){
		 if(function_exists( 'woocommerce_product_description_tab' ) ) {
 			 woocommerce_product_description_tab();
		 }
	 }else{
		 vb_woocommerce_product_description_tab($data);
 	 }
	
	wp_reset_postdata();
}
} 
 
 /*************************************************************************************************************************************************************************
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
 																		Single Product Content Css
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
**************************************************************************************************************************************************************************/
if( ! function_exists( 'vb_single_product_content_css' ) ) {
add_filter('vb_element_css_single_product_content', 'vb_single_product_content_css');
function  vb_single_product_content_css( $args=array() ) {
	extract(vb_extract($args));
	$data=is_array($data)?$data:array();
	$item_css='';
	if(vb_empty($data,'template')!=='default'){
		$item_css.=vb_box_style_css($data,$responsive);
		$item_css.=vb_style_css('--vb-txt',$data,'text',$responsive);
	}
 	$css =vb_item_css($wrapper.' .vb-el-'.$key.' *',$item_css);    

	return $css;
 
} 
}
 /*************************************************************************************************************************************************************************
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
 																		Single Product Content Css
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
**************************************************************************************************************************************************************************/
if( ! function_exists( 'vb_single_product_content_style' ) ) {
add_filter('vb_element_style_single_product_content', 'vb_single_product_content_style');
function  vb_single_product_content_style( $args=array() ) {
	extract(vb_extract($args));
	$style=array();
	if(vb_empty($data,'template')!=='default'){
		$style=vb_style_fontfamily($style,$data,'text_typography','font_family');
	}
   	return $style;
} 
}
/*************************************************************************************************************************************************************************
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
 																		Preview Single Product Content JS
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
**************************************************************************************************************************************************************************/
if( ! function_exists( 'vb_preview_single_product_content' ) ) {
add_action('vb_preview_main_element','vb_preview_single_product_content');
function  vb_preview_single_product_content() {
	?>
	<script type="text/javascript" >
 	jQuery(document).ready(function($) {
		vb_preview_element['single_product_content'] = function($object_args){
			var $args =Object.assign({}, $object_args);
			var $data=$args.data;
 			return '<div class="vb-text-wrap"><div class="vb-txt-text ">'+vb_isset($data,'text',' ')+'</div></div>';
		}; 
	 
		vb_preview_element_css['single_product_content'] = function($args){
			var $key =$args.key;
			var $wrapper =$args.wrapper+' .vb-el-'+$key+' *';
			var $data =$args.data;
			var $responsive =$args.responsive;
			var $item_css='';
			if(vb_empty($data,'template')!=='default'){
 				$item_css+=vb_box_style_css($data,$responsive);
				$item_css+=vb_style_css('--vb-txt',$data,'text',$responsive);
			}
 		 	$css =vb_item_css($wrapper,$item_css );    
  		 
   		    return vb_isset($css);
 		};
		 
		vb_preview_element_style['single_product_content'] = function($args){
			var $key =$args.key;
 			var $data =$args.data; 
		 	var $style = {};
			if(vb_empty($data,'template')!=='default'){
   				$style=vb_style_fontfamily($style,$data,'text_typography','font_family');
			}
			return vb_isset($style);
 		};
 	  
		vb_preview_element_js['single_product_content'] = function($args){
			var $key =$args.key;
			var $wrapper=$args.wrapper.find('.vb-el-'+$key+' > .vb-text-wrap');
  			var $data =$args.data;
			
			if(vb_empty($data,'template')!=='default'){
 				var $old_html=$wrapper.find('.vb-txt-text').html();
				var $html =vb_isset($data,'text',' ');
				if($old_html!==$html){
					$wrapper.find('.vb-txt-text').html('').append($html);
				}
				
				 $wrapper.vb_box_class_js($data);
			}
  	 	 }; 
	 });  
	</script>
	<?php
 
}
}
 