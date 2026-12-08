<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit; // Exit if accessed directly.
}
/*************************************************************************************************************************************************************************
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
 																	Single Blog Excerpt Options
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
**************************************************************************************************************************************************************************/  
if( ! function_exists( 'single_blog_excerpt_options' ) ) {
add_filter('vb_element_options_vb_single_blog', 'single_blog_excerpt_options');
function single_blog_excerpt_options($global) {
 	 
	$global['single_blog_excerpt'] = 
	[
		'name'					=> 	__('Single Blog Excerpt','visual-builder'),
 		'img'					=>  VISUALBUILDER_DIR.'framework/assets/image/element/blog/single_blog_excerpt.png',
 		'type'					=>  'element',
		'group'					=>__( 'Blog', 'visual-builder' ), 
   	]; 
	
 	$option=[]; 
    $option['excerpt']=
	[
		"name"					=> __('Example Excerpt','visual-builder'),
  		"default"				=> __('Lorem ipsum dolor sit amet, consectetur adipiscing elit, sed do eiusmod tempor incididunt ut labore et dolore','visual-builder'),
  		"type"					=> "textarea",
  		"preview"				=> true,
  		"side_full_width"		=> true,
		
 	];
  
 	$option['excerpt_style']=
	[
  		"name"					=>  __('Excerpt Style','visual-builder'),
   		"prefix"				=> "excerpt_", 
  		"type"					=> "total_control",
		"preview"				=> 	true,
  		"group"					=>  __('Content Style','visual-builder'),
   		"options"				=> "text_normal_style", 
   		"remove_options"		 => array(
 										'excerpt_space',
										'excerpt_text_stroke',
										'excerpt_typography_second',
									), 
  	];	   
	 
 
	$option['element']=
	[
  		"type"					=> "total_control",
		"preview"				=> 	true,
  		"options"				=> "element", 
  	];	  			
    
	$global['single_blog_excerpt']['options']=$option;
     return $global;
} 
}
 /*************************************************************************************************************************************************************************
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
 																	Single Blog Excerpt Preview
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
**************************************************************************************************************************************************************************/  
if( ! function_exists( 'single_blog_excerpt_preview' ) ) {
add_filter('vb_element_preview_single_blog_excerpt', 'single_blog_excerpt_preview');
 function single_blog_excerpt_preview( $args=array() ) {
	extract(vb_extract($args)); 
 	$data=is_array($data)?$data:array();
   	?>
 	<div class="vb-excerpt-wrap">
    <?php vb_element_excerpt($data);?>
    </div>
	<?php
}
}
/*************************************************************************************************************************************************************************
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
 																	Single Blog Excerpt Config
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
**************************************************************************************************************************************************************************/  
if( ! function_exists( 'single_blog_excerpt_config' ) ) {
add_filter('vb_element_single_blog_excerpt', 'single_blog_excerpt_config');
 function single_blog_excerpt_config( $args=array() ) {
		

	wp_reset_postdata();	 
	extract(vb_extract($args)); 
 	$data=is_array($data)?$data:array();
 	$data['excerpt']=  get_the_excerpt();
   	?>
 	<div class="vb-excerpt-wrap">
    <?php vb_element_excerpt($data);?>
    </div>
	<?php
}
}
 
/*************************************************************************************************************************************************************************
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
 																		Single Blog Excerpt Css
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
**************************************************************************************************************************************************************************/
if( ! function_exists( 'single_blog_excerpt_css' ) ) {
add_filter('vb_element_css_single_blog_excerpt', 'single_blog_excerpt_css');
 function  single_blog_excerpt_css( $args=array() ) {
	extract(vb_extract($args));
	return vb_item_css($wrapper.' .vb-el-'.$key.' *',vb_style_css('--vb-ex',$data,'excerpt',$responsive));
 
} 
}
 /*************************************************************************************************************************************************************************
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
 																		Single Blog Excerpt Style
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
**************************************************************************************************************************************************************************/
if( ! function_exists( 'single_blog_excerpt_style' ) ) {
add_filter('vb_element_style_single_blog_excerpt', 'single_blog_excerpt_style');
function  single_blog_excerpt_style( $args=array() ) {
	extract(vb_extract($args));
  	$style=array();
	$style=vb_style_fontfamily($style,$data,'excerpt_typography','font_family');
  	return $style;
} 
}
/*************************************************************************************************************************************************************************
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
 																		Perview Single Blog Excerpt Js
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
**************************************************************************************************************************************************************************/
 if( ! function_exists( 'vb_preview_single_blog_excerpt' ) ) {
add_action('vb_preview_main_element','vb_preview_single_blog_excerpt');
function  vb_preview_single_blog_excerpt() {
	?>
	<script type="text/javascript" >
 	jQuery(document).ready(function($) {
		vb_preview_element['single_blog_excerpt'] = function($object_args){
			var $args =Object.assign({}, $object_args);
			var $data=$args.data;
 			var html ='<div class="vb-excerpt-wrap">';
			 html+=$().vb_element_excerpt($data);
			 html+='</div>';
   		    return vb_isset(html);
		}; 
		 
		vb_preview_element_css['single_blog_excerpt'] = function($object_args){
			var $args =Object.assign({}, $object_args);
			var $key =$args.key;
			var $wrapper =$args.wrapper+' .vb-el-'+$key+' *';
			var $data =$args.data;
			var $responsive =$args.responsive;
			
   			return vb_item_css($wrapper,vb_style_css('--vb-ex',$data,'excerpt',$responsive));

  		};
		 
		vb_preview_element_style['single_blog_excerpt'] = function($object_args){
			var $args =Object.assign({}, $object_args);
			var $key =$args.key;
 			var $data =$args.data;
 			var $style = {};
  			$style=vb_style_fontfamily($style,$data,'excerpt_typography','font_family');
   		    return vb_isset($style);
 		};
 	  
		vb_preview_element_js['single_blog_excerpt'] = function($object_args){
			var $args =Object.assign({}, $object_args);
			var $key =$args.key;
			var $wrapper=$args.wrapper.find('.vb-el-'+$key+' .vb-excerpt-wrap');
  			var $data =$args.data;
 
   			var $old_html=$wrapper.html();
			  
			var $html =$().vb_element_excerpt($data);
			if($old_html!==$html){
				$wrapper.html('').append($html);
			}
    	  	};
	     
	});
	   
	</script>
	<?php
}
}