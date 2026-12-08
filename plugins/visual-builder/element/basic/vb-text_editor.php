<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit; // Exit if accessed directly.
}
/*************************************************************************************************************************************************************************
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
 																		Text Editor Options
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
**************************************************************************************************************************************************************************/
if( ! function_exists( 'vb_text_editor_options' ) ) {
add_filter('vb_element_options', 'vb_text_editor_options');
function vb_text_editor_options($global) {
 	
	
	
	$global['text_editor'] = 
	[
		'name'					=> 	__('Text Editor','visual-builder'),
 		'img'					=>  VISUALBUILDER_DIR.'framework/assets/image/element/text_editor.png',
 		'type'					=>  'element',
		'group'					=>__( 'Basic', 'visual-builder' ), 
   	]; 
 	$option=[];
	$option['text']=[
		"name"					=> __('Text Editor','visual-builder'),
  		"default"				=> __('Lorem ipsum dolor sit amet, consectetur adipiscing elit. Ut elit tellus, luctus nec ullamcorper mattis, pulvinar dapibus leo.','visual-builder'),
  		"type"					=> "editor",
  		"preview"				=> true,
		"html_preview" 			=> '{{VALUE}}',
   		"full_width"		=> true,
 	];
  
  	$option['box_style']=
	[
		"name"					=>  __('Box Style','visual-builder'),
   		"type"					=> "total_control",
		"preview"				=> 	true,
  		"group"					=>  __('Box Style','visual-builder'),
  		"prefix"				=> "", 
  		"options"				=> "box_normal_style", 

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
	  					
    
	$global['text_editor']['options']=$option;
     return $global;
} 
}

/*************************************************************************************************************************************************************************
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
 																		Text Editor Config
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
**************************************************************************************************************************************************************************/
if( ! function_exists( 'vb_text_editor_config' ) ) {
add_filter('vb_element_text_editor', 'vb_text_editor_config');
function  vb_text_editor_config( $args=array() ) {
 	extract(vb_extract($args));
  	?>
	<div class="vb-text-wrap <?php echo esc_attr(vb_box_class($data));?>"> 
  		<?php vb_box_class($data,'box','boxed');?>  
  	<div class="vb-txt-text"><?php  
 		echo wp_kses(vb_empty($data,'text',' '),vb_kses()); 
	  ?></div>
	</div>
    
   <?php 
}
} 
 
 /*************************************************************************************************************************************************************************
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
 																		Text Editor Css
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
**************************************************************************************************************************************************************************/
if( ! function_exists( 'vb_text_editor_css' ) ) {
add_filter('vb_element_css_text_editor', 'vb_text_editor_css');
function  vb_text_editor_css( $args=array() ) {
	extract(vb_extract($args));
	$data=is_array($data)?$data:array();
	
	$item_css=vb_box_style_css($data,$responsive);
	$item_css.=vb_style_css('--vb-txt',$data,'text',$responsive);
 	$css =vb_item_css($wrapper.' .vb-el-'.$key.' *',$item_css);    
	return $css;
 
} 
}
 /*************************************************************************************************************************************************************************
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
 																		Text Editor Css
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
**************************************************************************************************************************************************************************/
if( ! function_exists( 'vb_text_editor_style' ) ) {
add_filter('vb_element_style_text_editor', 'vb_text_editor_style');
function  vb_text_editor_style( $args=array() ) {
	extract(vb_extract($args));
 
	$style=array();
	$style=vb_style_fontfamily($style,$data,'text_typography','font_family');
  	return $style;
} 
}
/*************************************************************************************************************************************************************************
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
 																		Text Editor JS
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
**************************************************************************************************************************************************************************/
if( ! function_exists( 'vb_preview_text_editor' ) ) {
add_action('vb_preview_main_element','vb_preview_text_editor');
function  vb_preview_text_editor() {
	?>
	<script type="text/javascript" >
 	jQuery(document).ready(function($) {
		
		vb_preview_element['text_editor'] = function($object_args){
			var $args =Object.assign({}, $object_args);
			var $data=$args.data;
 			return '<div class="vb-text-wrap"><div class="vb-txt-text ">'+vb_isset($data,'text',' ')+'</div></div>';
		}; 
	 
 
		
		vb_preview_element_css['text_editor'] = function($args){
			var $key =$args.key;
			var $wrapper =$args.wrapper+' .vb-el-'+$key+' *';
			var $data =$args.data;
			var $responsive =$args.responsive;
			var $css='';
			var $item_css=vb_box_style_css($data,$responsive);
			$item_css+=vb_style_css('--vb-txt',$data,'text',$responsive);
 		 	$css =vb_item_css($wrapper,$item_css );    
  		 
   		    return vb_isset($css);
 		};
		 
		vb_preview_element_style['text_editor'] = function($args){
			var $key =$args.key;
 			var $data =$args.data; 
		 	var $style = {};
  			$style=vb_style_fontfamily($style,$data,'text_typography','font_family');
			return vb_isset($style);
 		};
 	  
		vb_preview_element_js['text_editor'] = function($args){
			var $key =$args.key;
			var $wrapper=$args.wrapper.find('.vb-el-'+$key+' > .vb-text-wrap');
  			var $data =$args.data;
			var $old_html=$wrapper.find('.vb-txt-text').html();
			var $html =vb_isset($data,'text',' ');
 			if($old_html!==$html){
				$wrapper.find('.vb-txt-text').html('').append($html);
			}
			
			 $wrapper.vb_box_class_js($data);
			  
 	  }; 
	 }); 

	</script>
	<?php
 
}
}
 