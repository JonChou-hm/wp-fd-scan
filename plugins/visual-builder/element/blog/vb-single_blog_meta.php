<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit; // Exit if accessed directly.
}
/*************************************************************************************************************************************************************************
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
 																		Single Blog Meta Options
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
**************************************************************************************************************************************************************************/
if( ! function_exists( 'vb_single_blog_meta_options' ) ) {
add_filter('vb_element_options_vb_single_blog', 'vb_single_blog_meta_options');
function vb_single_blog_meta_options($global) {
 	 
	$global['single_blog_meta'] = 
	[
		'name'					=> 	__('Single Blog Meta','visual-builder'),
 		'img'					=>  VISUALBUILDER_DIR.'framework/assets/image/element/blog/single_blog_meta.png',
 		'type'					=>  'element',
		'group'					=>__( 'Blog', 'visual-builder' ), 
   	]; 
 	$option=[];
 	$default=array(
		'l'.wp_rand(100000000, 999999999)	=>  array( 
 			'type' =>  'author',
		),
		'l'.wp_rand(100000000, 999999999)	=> array( 
		  			'type' =>  'category',
		),
		'l'.wp_rand(100000000, 999999999)	=> array( 
		  			'type' =>  'tags',
		), 	
		'l'.wp_rand(100000000, 999999999)	=> array( 
		  			'type' =>  'date',
		), 	
		'l'.wp_rand(100000000, 999999999)	=> array( 
		  			'type' =>  'time',
		), 	
		'l'.wp_rand(100000000, 999999999)	=> array( 
		  			'type' =>  'comments',
		), 		
			 
	);	 
	
	
	
 
	
	
 	$option['meta']=
	[
		"name"					=> __('Meta Data','visual-builder'),
   		"type"					=> "list",
   		"full_width"			=> true,
   		"preview_title"			=> 'type',
   		"options"				=> 'blog_meta',
		 "default" 				=> $default,
	];
	
	
	$option['meta_separator']= [
		"name"					=> __('Meta Separator Between','visual-builder'),
		"type"					=> "radio",
		"default"					=> "",
 		"options"				=>  'separator',
	  
	]; 

	
	
	
	$option['meta_style_heading']=
	[
		"name"					=> __('Meta Style','visual-builder'),
 		"type"					=> "heading",
		"group"					=>  __('Meta Style','visual-builder'),
		
		
		
  		  	
	];	 	
	
	foreach (vb_repsonsive_array() as $id =>$responsive) {
 		 
		$option['meta_align'.$id]=
		[
			"name"					=> __('Meta Alignment','visual-builder'),
			"type"					=> "choose",
			"preview"				=> true,
			"responsive"			=> $responsive,
			"group"					=>  __('Meta Style','visual-builder'),
			"options"				=>   'text_align',
		];
 	}	
	
	$option['meta_style']=
 	[
  		"type"					=> "total_control",
		"preview"				=> 	true,
		"group"					=>  __('Meta Style','visual-builder'),
  		"options"				=> "meta_style", 
  		"remove_options"		=>array(
									'meta_style_start',
									'meta_style_end',
									'meta_space',
									'meta_typography_second'
									), 
		
		
	 ];
	
	$option['element']=
	[
  		"type"					=> "total_control",
		"preview"				=> 	true,
  		"options"				=> "element", 
  	];	 
	  					
    
	$global['single_blog_meta']['options']=$option;
     return $global;
} 
}
 /*************************************************************************************************************************************************************************
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
 																		Single Blog Meta Preview
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
**************************************************************************************************************************************************************************/
if( ! function_exists( 'vb_single_blog_meta_preview' ) ) {
add_filter('vb_element_preview_single_blog_meta', 'vb_single_blog_meta_preview');
 function vb_single_blog_meta_preview( $args=array() ) {
	extract(vb_extract($args)); 
 	$data=is_array($data)?$data:array();
 	$meta = vb_empty($data,'meta');
	
  	?>
      
	<ul class="vb-meta-wrap vb-single-blog-meta">
    <?php 
	 
	$count=0;
	if(!empty($meta)){
	foreach($meta as $key => $value){
		$count++;
		if($count > 1){
			echo wp_kses(vb_meta_separator($data,'meta_separator','blog_meta_separator'),vb_kses());
		}
		$type= vb_empty($value,'type');
 		
		if($type==='author'){ 
	 		vb_blog_meta_author($value,true);
		}elseif($type==='category'){ 
			vb_meta_terms($value,__('Category','visual-builder'),'category','blog_meta_category',true);
		}elseif($type==='tag'){ 
			vb_meta_terms($value,__('Tag','visual-builder'),'post_tag','blog_meta_tag',true);
		}elseif($type==='date'){ 
	 		vb_blog_meta_date($value,true);
		}elseif($type==='time'){ 
	 		vb_blog_meta_time($value,true);
		}elseif($type==='comments'){ 
	 		vb_blog_meta_comments($value,true);
		}	
 		
 	 }
	 }?>

    </ul>
	<?php
}
}
  /*************************************************************************************************************************************************************************
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
 																		Single Blog Meta Config
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
**************************************************************************************************************************************************************************/
if( ! function_exists( 'vb_single_blog_meta_config' ) ) {
add_filter('vb_element_single_blog_meta', 'vb_single_blog_meta_config');
 function vb_single_blog_meta_config( $args=array() ) {
	extract(vb_extract($args)); 
	
	$data=is_array($data)?$data:array();
		

	wp_reset_postdata();	

	$meta = vb_empty($data,'meta');
 
 	?>
      
	<ul class="vb-meta-wrap vb-single-blog-meta">
    <?php 
	
	 
	$count=0;
	if(!empty($meta)){
	foreach($meta as $key => $value){
		$count++;
		if($count > 1){
			 echo wp_kses(vb_meta_separator($data,'meta_separator','blog_meta_separator'),vb_kses());
		}
		$type= vb_empty($value,'type');
 		if($type==='author'){ 
	 		vb_blog_meta_author($value);
		}elseif($type==='category'){ 
			vb_meta_terms($value,__('Category','visual-builder'),'category','blog_meta_category');
		}elseif($type==='tag'){ 
			vb_meta_terms($value,__('Tag','visual-builder'),'post_tag','blog_meta_tag');
		}elseif($type==='date'){ 
	 		vb_blog_meta_date($value);
		}elseif($type==='time'){ 
	 		vb_blog_meta_time($value);
		}elseif($type==='comments'){ 
	 		vb_blog_meta_comments($value);
		}	
 		
 	 }
	 }?>

    </ul>
	<?php
}
}
 
/*************************************************************************************************************************************************************************
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
 																		Single Blog Meta Css
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
**************************************************************************************************************************************************************************/
if( ! function_exists( 'vb_single_blog_meta_css' ) ) {
add_filter('vb_element_css_single_blog_meta', 'vb_single_blog_meta_css');
 function  vb_single_blog_meta_css( $args=array() ) {
	extract(vb_extract($args));
	return vb_item_css($wrapper.' .vb-el-'.$key.' *',vb_meta_style_css($data,$responsive));
 
} 
}
 /*************************************************************************************************************************************************************************
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
 																		Single Blog Meta Style
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
**************************************************************************************************************************************************************************/
if( ! function_exists( 'vb_single_blog_meta_style' ) ) {
add_filter('vb_element_style_single_blog_meta', 'vb_single_blog_meta_style');
function  vb_single_blog_meta_style( $args=array() ) {
	extract(vb_extract($args));
  	$style=array();
	$style=vb_style_fontfamily($style,$data,'meta_typography','font_family');
  	return $style;
} 
}
/*************************************************************************************************************************************************************************
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
 																		Preview Single Blog Meta JS
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
**************************************************************************************************************************************************************************/
 if( ! function_exists( 'vb_preview_single_blog_meta' ) ) {
add_action('vb_preview_main_element','vb_preview_single_blog_meta');
function  vb_preview_single_blog_meta() {
	?>
	<script type="text/javascript" >
 	jQuery(document).ready(function($) {
		vb_preview_element_css['single_blog_meta'] = function($object_args){
			var $args =Object.assign({}, $object_args);
			var $key =$args.key;
			var $wrapper =$args.wrapper+' .vb-el-'+$key+' *';
			var $data =$args.data;
			var $responsive =$args.responsive;
   			return vb_item_css($wrapper,vb_meta_style_css($data,$responsive));
  		};
		 
		vb_preview_element_style['single_blog_meta'] = function($object_args){
			var $args =Object.assign({}, $object_args);
			var $key =$args.key;
 			var $data =$args.data;
 			var $style = {};
  			$style=vb_style_fontfamily($style,$data,'meta_typography','font_family');
   		    return vb_isset($style);
 		};
	});
  
	</script>
	<?php
}
}