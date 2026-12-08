<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit; // Exit if accessed directly.
}
/*************************************************************************************************************************************************************************
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
 																	Single Blog Title Options
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
**************************************************************************************************************************************************************************/  
if( ! function_exists( 'vb_single_blog_title_options' ) ) {
add_filter('vb_element_options_vb_single_blog', 'vb_single_blog_title_options');
function vb_single_blog_title_options($global) {
 	 
	$global['single_blog_title'] = 
	[
		'name'					=> 	__('Single Blog Title','visual-builder'),
 		'img'					=>  VISUALBUILDER_DIR.'framework/assets/image/element/blog/single_blog_title.png',
 		'type'					=>  'element',
		'group'					=>__( 'Blog', 'visual-builder' ), 
   	]; 
	
 	$option=[]; 
    $option['title']=
	[
		"name"					=> __('Example Title','visual-builder'),
  		"default"				=> __('Lorem ipsum dolor sit amet','visual-builder'),
  		"type"					=> "textarea",
  		"preview"				=> true,
  		"html_preview"				=> '{{VALUE}}',
   		"full_width"			=> true,
 	];
	
   	$option['title_link']=
	[
		"name"					=> __('Link','visual-builder'),
   		"type"					=> "radio",
  		"preview"				=> true,
     	"options"				=> array(
											''=>__('None','visual-builder'),
											'permalink'=>__('Post Url','visual-builder'),
									),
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
    
	$global['single_blog_title']['options']=$option;
     return $global;
} 
}
  /*************************************************************************************************************************************************************************
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
 																		Single Blog Title Preview
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
**************************************************************************************************************************************************************************/
if( ! function_exists( 'vb_single_blog_title_preview' ) ) {
add_filter('vb_element_preview_single_blog_title', 'vb_single_blog_title_preview');
 function vb_single_blog_title_preview( $args=array() ) {
	extract(vb_extract($args)); 
	
	$data=is_array($data)?$data:array();
	
	$title_link = vb_empty($data,'title_link');
 	if($title_link=='permalink'){
		$data['link']['url']='#';
	}
 	 
	$data['html_tag']=vb_empty($data,'html_tag','h1');		
 	?>
      
	<div class="vb-title-wrap  <?php echo esc_attr(vb_title_class($data));?>">
    <?php vb_element_title($data);?>
    </div>
	<?php
}
}
 /*************************************************************************************************************************************************************************
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
 																		Single Blog Title Config
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
**************************************************************************************************************************************************************************/
if( ! function_exists( 'vb_single_blog_title_config' ) ) {
add_filter('vb_element_single_blog_title', 'vb_single_blog_title_config');
 function vb_single_blog_title_config( $args=array() ) {
	extract(vb_extract($args)); 
  	$data=is_array($data)?$data:array();
	
	wp_reset_postdata();
	$title_link = vb_empty($data,'title_link');
 
	$data['title']=get_the_title();
	if($title_link=='permalink'){
		$data['link']['url']=get_permalink();
	}
	$data['html_tag']=vb_empty($data,'html_tag','h1');		
 	?>
      
	<div class="vb-title-wrap  <?php echo esc_attr(vb_title_class($data));?>">
    <?php vb_element_title($data);?>
    </div>
	<?php
}
}
 
/*************************************************************************************************************************************************************************
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
 																		Single Blog Title Css
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
**************************************************************************************************************************************************************************/
if( ! function_exists( 'vb_blog_title_css' ) ) {
add_filter('vb_element_css_single_blog_title', 'vb_single_blog_title_css');
 function  vb_single_blog_title_css( $args=array() ) {
	extract(vb_extract($args));
	return vb_item_css($wrapper.' .vb-el-'.$key.' *',vb_style_css('--vb-tl',$data,'title',$responsive));
 
} 
}
 /*************************************************************************************************************************************************************************
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
 																		Single Blog Title Style
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
**************************************************************************************************************************************************************************/
if( ! function_exists( 'vb_single_blog_title_style' ) ) {
add_filter('vb_element_style_single_blog_title', 'vb_single_blog_title_style');
function  vb_single_blog_title_style( $args=array() ) {
	extract(vb_extract($args));
  	$style=array();
	$style=vb_style_fontfamily($style,$data,'title_typography','font_family');
  	return $style;
} 
}
/*************************************************************************************************************************************************************************
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
 																		Preview Single Blog Title  
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
**************************************************************************************************************************************************************************/
 if( ! function_exists( 'vb_preview_single_blog_title' ) ) {
add_action('vb_preview_main_element','vb_preview_single_blog_title');
function  vb_preview_single_blog_title() {
	?>
	<script type="text/javascript" >
 	jQuery(document).ready(function($) {
		vb_preview_element['single_blog_title'] = function($object_args){
			var $args =Object.assign({}, $object_args);
			var $data=$args.data;
 			var html ='<div class="vb-title-wrap">';
			 html+=$().vb_element_title($data);
			 html+='</div>';
   		    return vb_isset(html);
		}; 
		 
		vb_preview_element_css['single_blog_title'] = function($object_args){
			var $args =Object.assign({}, $object_args);
			var $key =$args.key;
			var $wrapper =$args.wrapper+' .vb-el-'+$key+' *';
			var $data =$args.data;
			var $responsive =$args.responsive;
   			return vb_item_css($wrapper,vb_style_css('--vb-tl',$data,'title',$responsive));
  		};
		 
		vb_preview_element_style['single_blog_title'] = function($object_args){
			var $args =Object.assign({}, $object_args);
			var $key =$args.key;
 			var $data =$args.data;
 			var $style = {};
  			$style=vb_style_fontfamily($style,$data,'title_typography','font_family');
   		    return vb_isset($style);
 		};
 	  
		vb_preview_element_js['single_blog_title'] = function($object_args){
			var $args =Object.assign({}, $object_args);
			var $key =$args.key;
			var $wrapper=$args.wrapper.find('.vb-el-'+$key+' .vb-title-wrap');
  			var $data =$args.data;
 
   			var $old_html=$wrapper.html();
 			var	$title_link = vb_empty($data,'title_link');
 			if($title_link=='permalink'){
			   $data.link = $data.link || {};  
				$data.link.url = '#';
			}
			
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