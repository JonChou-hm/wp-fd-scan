<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit; // Exit if accessed directly.
}
/*************************************************************************************************************************************************************************
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
 																		Button Options
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
**************************************************************************************************************************************************************************/
if( ! function_exists( 'vb_button_options' ) ) {
add_filter('vb_element_options', 'vb_button_options');
function vb_button_options($global) {
 	 
	$global['button'] = 
	[
		'name'					=> 	esc_html__('Button','visual-builder'),
 		'img'					=>  VISUALBUILDER_DIR.'framework/assets/image/element/button.png',
 		'type'					=>  'element',
		'group'					=>__( 'Basic', 'visual-builder' ), 
   	]; 
	
 	$option=[];
   	$option['button']=
	[
		"name"					=> __('Button Text','visual-builder'),
  		"default"				=> __('Button','visual-builder'),
  		"type"					=> "text",
		"html_preview" 			=> '{{VALUE}}',
   		"preview"				=> true,
  	]; 
	
   	$option['link']=
	[
		"name"					=> __('Link','visual-builder'),
   		"type"					=> "url",
   		"placeholder"			=> __('Paste URL or type','visual-builder'),
   		"side_full_width"			=> true,
  		"preview"				=> true,
   		"options"				=> 'url',
 	];
	 
  	$option['button_icon']=
	[
		"name"					=> __('Button Icon','visual-builder'),
   		"type"					=> "icon",
  		"preview"				=> true,
  	];
    
 
	 
	
	$option['button_style']=
	[
 		"name"					=> __('Button Style','visual-builder'),		
  		"type"					=> "total_control",
		"preview"				=> 	true,
 		"prefix"				=> 	'button_',
 		"group"					=> __('Button Style','visual-builder'),		
  		"options"				=> "button_style", 
	 	"remove_options"		=>  array(	
 										'button_space', 
 										'button_between' ,
										'button_typography_second',

									),
  	];	 
	$option['button_style']['change_options']['button_icon_color']['and_fold']=['isset'=>'button_icon'];
	$option['button_style']['change_options']['button_icon_hover_color']['and_fold']=['isset'=>'button_icon'];
	
	$option['button_style']['change_options']['button_icon_position']['and_fold']=['isset'=>'button_icon'];
	$option['button_style']['change_options']['button_icon_space']['and_fold']=['isset'=>'button_icon'];
	$option['button_style']['change_options']['button_icon_size']['and_fold']=['isset'=>'button_icon'];
	  
	 
	  
	$option['element']=
	[
  		"type"					=> "total_control",
		"preview"				=> 	true,
  		"options"				=> "element", 
  	];	 
	  						
    
	$global['button']['options']=$option;
     return $global;
} 
}

 /*************************************************************************************************************************************************************************
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
 																		Button Config
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
**************************************************************************************************************************************************************************/
if( ! function_exists( 'vb_button_config' ) ) {
add_filter('vb_element_button', 'vb_button_config');
function  vb_button_config( $args=array() ) {
	extract(vb_extract($args));
	$data=is_array($data)?$data:array();
	
	$button = vb_empty($data,'button');
 	$button_icon = '';
 
	 
 	?>
     <div class="vb-button-wrap <?php echo esc_attr(vb_button_class($data));?>">
	 <?php vb_element_button($data);?>
     </div>
 	<?php
 
}
}
 
 /*************************************************************************************************************************************************************************
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
 																		Button Css
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
**************************************************************************************************************************************************************************/
if( ! function_exists( 'vb_button_css' ) ) {
add_filter('vb_element_css_button', 'vb_button_css');
function  vb_button_css( $args=array() ) {
	extract(vb_extract($args));
 	return vb_item_css($wrapper.' .vb-el-'.$key.' *',vb_style_css('--vb-btn',$data,'button',$responsive,'','px','%','em'));
 }
}

 
 
 
 /*************************************************************************************************************************************************************************
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
 																		Button Style
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
**************************************************************************************************************************************************************************/
if( ! function_exists( 'vb_button_style' ) ) {
add_filter('vb_element_style_button', 'vb_button_style');
function vb_button_style( $args=array() ) {
	extract(vb_extract($args));
	$css='';
	$item_css='';
	$style=array();
	$style=vb_style_fontfamily($style,$data,'button_typography','font_family');
	$style=vb_icon_fontfamily($style,$data,'button_icon');
  	return $style;
} 
}
/*************************************************************************************************************************************************************************
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
 																		Preview Button
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
**************************************************************************************************************************************************************************/
if( ! function_exists( 'vb_preview_button' ) ) {
add_action('vb_preview_main_element','vb_preview_button');
function  vb_preview_button() {
	?>
	<script type="text/javascript" >
	jQuery(document).ready(function($) {
		
 		vb_preview_element['button'] = function($object_args){
			var $args =Object.assign({}, $object_args);
			var $key =$args.key;
			var $data=$args.data;
 			var html = '<div class="vb-button-wrap"><a class="vb-btn-button">'+vb_isset($data,'button')+'</a></div>';
			return html;
		}; 
 		 
		vb_preview_element_css['button'] = function($object_args){
			var $args =Object.assign({}, $object_args);
			var $key =$args.key;
 			var $data =$args.data;
			var $responsive =$args.responsive;
			return vb_item_css($args.wrapper+' .vb-el-'+$key+' *',vb_style_css('--vb-btn',$data,'button',$responsive,'','px','%','em'));
		
		};
 		 
		vb_preview_element_style['button'] = function($object_args){
			var $args =Object.assign({}, $object_args);
			var $key =$args.key;
 			var $data =$args.data;
  			 var $style = {};
 			$style=vb_style_fontfamily($style,$data,'button_typography','font_family');
 			$style=vb_icon_fontfamily($style,$data,'button_icon');
			return vb_isset($style);
 		
		};
		 
		vb_preview_element_js['button'] = function($object_args){
			var $args =Object.assign({}, $object_args);
			var $key =$args.key;
			var $wrapper=$args.wrapper.find('.vb-el-'+$key+' .vb-button-wrap');
  			var $data =$args.data;
			var $old_html=$wrapper.html();
			var $html =$().vb_element_button($args.data);
			if($old_html!==$html){
				 $wrapper.html('').append($html);
			}
  			$wrapper.vb_button_class_js($data);
		}; 
	 }); 
	</script>
	<?php
}
}
 