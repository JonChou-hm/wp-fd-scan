<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit; // Exit if accessed directly.
}
/*************************************************************************************************************************************************************************
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
 																	Heading Options
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
**************************************************************************************************************************************************************************/  
if( ! function_exists( 'vb_heading_options' ) ) {
add_filter('vb_element_options', 'vb_heading_options');
function vb_heading_options($global) {
 	 
	$global['heading'] = 
	[
		'name'					=> 	__('Heading','visual-builder'),
 		'img'					=>  VISUALBUILDER_DIR.'framework/assets/image/element/heading.png',
 		'type'					=>  'element',
		'group'					=>__( 'Basic', 'visual-builder' ), 
   	]; 
	
 	$option=[]; 
    $option['title']=
	[
		"name"					=> __('Title','visual-builder'),
  		"default"				=> __('Lorem ipsum dolor sit amet','visual-builder'),
  		"type"					=> "textarea",
  		"preview"				=> true,
  		"html_preview"				=> '{{VALUE}}',
   		"full_width"			=> true,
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
	
	$option['html_tag']=
	[ 
		"name"					=> __('HTML Tag','visual-builder'),
   		"type"					=> "select",
  		"preview"				=> true,
  		"options"				=> 'html_tag',
										 
 		  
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
										'title_space', 
 
 									), 
  	];	 
	$option['title_style']['change_options']['title_color']['type']= 'gradient_color';
	$option['title_style']['change_options']['title_hover_color']['type']= 'gradient_color';
  		
 
 	 
  
  
	$option['element']=
	[
  		"type"					=> "total_control",
		"preview"				=> 	true,
  		"options"				=> "element", 
  	];	  			
    
	$global['heading']['options']=$option;
     return $global;
} 
}

 /*************************************************************************************************************************************************************************
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
 																		Heading Config
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
**************************************************************************************************************************************************************************/
if( ! function_exists( 'vb_heading_config' ) ) {
add_filter('vb_element_heading', 'vb_heading_config');
 function vb_heading_config( $args=array() ) {
	extract(vb_extract($args));
	$data=is_array($data)?$data:array();
	
  	?>
	<div class="vb-title-wrap vb-aw <?php echo esc_attr(vb_title_class($data));?>">
    <?php vb_element_title($data);?>
    </div>
	<?php
}
}
 
 
 
/*************************************************************************************************************************************************************************
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
 																		Heading Css
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
**************************************************************************************************************************************************************************/
if( ! function_exists( 'vb_heading_css' ) ) {
add_filter('vb_element_css_heading', 'vb_heading_css');
 function  vb_heading_css( $args=array() ) {
	extract(vb_extract($args));
	return vb_item_css($wrapper.' .vb-el-'.$key.' *',vb_style_css('--vb-tl',$data,'title',$responsive));
 
} 
}
 /*************************************************************************************************************************************************************************
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
 																		Heading Style
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
**************************************************************************************************************************************************************************/
if( ! function_exists( 'vb_heading_style' ) ) {
add_filter('vb_element_style_heading', 'vb_heading_style');
function  vb_heading_style( $args=array() ) {
	extract(vb_extract($args));
  	$style=array();
	$style=vb_style_fontfamily($style,$data,'title_typography','font_family');
  	return $style;
} 
}
/*************************************************************************************************************************************************************************
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
 																		Perview Heading
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
**************************************************************************************************************************************************************************/
 if( ! function_exists( 'vb_preview_heading' ) ) {
add_action('vb_preview_main_element','vb_preview_heading');
function  vb_preview_heading() {
	?>
	<script type="text/javascript" >
 	jQuery(document).ready(function($) {
		
		vb_preview_element['heading'] = function($object_args){
			var $args =Object.assign({}, $object_args);
			var $data=$args.data;
 			var html ='<div class="vb-title-wrap">';
			 html+=$().vb_element_title($data);
			 html+='</div>';
   		    return vb_isset(html);
		}; 
		 
		vb_preview_element_css['heading'] = function($object_args){
			var $args =Object.assign({}, $object_args);
			var $key =$args.key;
			var $wrapper =$args.wrapper+' .vb-el-'+$key+' *';
			var $data =$args.data;
			var $responsive =$args.responsive;
   			return vb_item_css($wrapper,vb_style_css('--vb-tl',$data,'title',$responsive));
  		};
		 
		vb_preview_element_style['heading'] = function($object_args){
			var $args =Object.assign({}, $object_args);
			var $key =$args.key;
 			var $data =$args.data;
 			var $style = {};
  			$style=vb_style_fontfamily($style,$data,'title_typography','font_family');
   		    return vb_isset($style);
 		};
 	  
		vb_preview_element_js['heading'] = function($object_args){
			var $args =Object.assign({}, $object_args);
			var $key =$args.key;
			var $wrapper=$args.wrapper.find('.vb-el-'+$key+' .vb-title-wrap');
  			var $data =$args.data;
 
   			var $old_html=$wrapper.html();
			var $html =$().vb_element_title($data);
			if($old_html!==$html){
				$wrapper.html('').append($html);
			}
			$wrapper.vb_title_class_js($data);	
   	  	};
	     
	 }); 
	</script>
	<?php
}
}