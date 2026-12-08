<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit; // Exit if accessed directly.
}
/*************************************************************************************************************************************************************************
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
 																	Icon Options
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
**************************************************************************************************************************************************************************/  
if( ! function_exists( 'vb_icon_options' ) ) {
add_filter('vb_element_options', 'vb_icon_options');
function vb_icon_options($global) {
 	 
	$global['icon'] = 
	[
		'name'			=> 	esc_html__('Icon','visual-builder'),
 		'img'			=>  VISUALBUILDER_DIR.'framework/assets/image/element/icon.png',
 		'type'			=>  'element',
		'group'				=>__( 'Basic', 'visual-builder' ), 
   	]; 
	
 	$option=[];
 	$option['icon']=
	[
		"name"					=> __('Icon','visual-builder'),
  		"default"				=>  'vbicon-star',
  		"type"					=> "icon",
  		"preview"				=> true,
  	 
  	];
	$option['link']=
	[
    	"type"					=> "url",
   		"placeholder"			=> __('Paste URL or type','visual-builder'),
   		"side_full_width"			=> true,
  		"preview"				=> true,
   		"options"				=> 'url',
  	];
   	$option['icon_style_heading']=
	[
		"name"					=> __('Icon Style','visual-builder'),
   		"type"					=> "heading",
 		"group"					=>  __('Icon Style','visual-builder'),
  	 
  	];
 
	$option['icon_style']=
	[
  		"name"					=>  __('Icon Style','visual-builder'),
  		"type"					=> "total_control",
  		"prefix"				=> "icon_",
		"preview"				=> 	true,
  		"options"				=> "icon_style", 
 		"group"					=>  __('Icon Style','visual-builder'),
 		"remove_options"		=>  array('icon_space'),
		
  	];	
	$option['icon_style']['change_options']['icon_color']['type']= 'gradient_color';	
	$option['icon_style']['change_options']['icon_hover_color']['type']= 'gradient_color';	
 	 
	$option['element']=
	[
  		"type"					=> "total_control",
		"preview"				=> 	true,
  		"options"				=> "element", 
  	];	 
	 
	$global['icon']['options']=$option;
     return $global;
} 
}

 /*************************************************************************************************************************************************************************
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
 																		Icon Config
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
**************************************************************************************************************************************************************************/
if( ! function_exists( 'vb_icon_config' ) ) {
add_filter('vb_element_icon', 'vb_icon_config');
function  vb_icon_config( $args=array() ) {
 	extract(vb_extract($args));
	$data=is_array($data)?$data:array();
 	?>
	<div class="vb-icon-wrap <?php echo esc_attr(vb_icon_class($data));?>">
    <?php vb_element_icon($data);?>
    </div>
 	<?php
}
}
 
 
 /*************************************************************************************************************************************************************************
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
 																		Icon Css
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
**************************************************************************************************************************************************************************/
if( ! function_exists( 'vb_icon_css' ) ) {
add_filter('vb_element_css_icon', 'vb_icon_css');
function  vb_icon_css( $args=array() ) {
	extract(vb_extract($args));
  	return vb_item_css($wrapper.' .vb-el-'.$key.' *',vb_style_css('--vb-icn',$data,'icon',$responsive));
  
} 
}
/*************************************************************************************************************************************************************************
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
 																		Icon Css
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
**************************************************************************************************************************************************************************/
if( ! function_exists( 'vb_icon_style' ) ) {
add_filter('vb_element_style_icon', 'vb_icon_style');
function  vb_icon_style( $args=array() ) {
	extract(vb_extract($args));
	$style=array();
  	if(!empty($data['icon'])){ 
	$style=vb_icon_fontfamily($style,$data,'icon');
	}
   	return $style;
} 
}
/*************************************************************************************************************************************************************************
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
 																		Perview Icon
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
**************************************************************************************************************************************************************************/
if( ! function_exists( 'vb_preview_icon' ) ) {
add_action('vb_preview_main_element','vb_preview_icon');
function vb_preview_icon() {
	?>
	<script type="text/javascript" >
 	jQuery(document).ready(function($) {

		vb_preview_element['icon'] = function($args){
 			var $data=$args.data;
 			var html = '<div class="vb-icon-wrap"><i class="vb-icn-icon '+vb_empty($data,'icon')+'"></i></div>';
			return html;
		}; 
	 
		vb_preview_element_css['icon'] = function($object_args){
			var $args =Object.assign({}, $object_args);
			var $key =$args.key;
 			var $data =$args.data;
			var $responsive =$args.responsive;
			return vb_item_css($args.wrapper+' .vb-el-'+$key+' *',vb_style_css('--vb-icn',$data,'icon',$responsive));
		
		};
		
		vb_preview_element_style['icon'] = function($object_args){
			var $args =Object.assign({}, $object_args);
			var $key =$args.key;
 			var $data =$args.data;
			var $style = {};
  			$style=vb_icon_fontfamily($style,$data,'icon');
    		return vb_isset($style);
		};
	  
		vb_preview_element_js['icon'] = function($object_args){
			var $args =Object.assign({}, $object_args);
			var $key =$args.key;
			var $wrapper=$args.wrapper.find('.vb-el-'+$key+' > .vb-icon-wrap');
  			var $data =$args.data;
			var $old_html=$wrapper.html();
			var $html =$().vb_element_icon($args.data);
			if($old_html!==$html){
					$wrapper.html('').append($html);
			}
			
   			$wrapper.vb_icon_class_js($data);
		  
 	  	}; 
	});
	</script>
	<?php
}
}
 