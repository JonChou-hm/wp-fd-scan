<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit; // Exit if accessed directly.
}
/*************************************************************************************************************************************************************************
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
 																Single Blog Navigation Options
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
**************************************************************************************************************************************************************************/
if( ! function_exists( 'vb_single_blog_navigation_options' ) ) {
add_filter('vb_element_options_vb_single_blog', 'vb_single_blog_navigation_options');
function vb_single_blog_navigation_options($global) {
 	
	
	
	$global['single_blog_navigation'] = 
	[
		'name'					=> 	__('Single Blog Navigation','visual-builder'),
 		'img'					=>  VISUALBUILDER_DIR.'framework/assets/image/element/blog/single_blog_navigation.png',
 		'type'					=>  'element',
		'group'					=>__( 'Blog', 'visual-builder' ), 
   	]; 
 	$option=[];
	
	$option['label_type']=
	[
		"name"					=> __('Label','visual-builder'),
   		"type"					=> "radio",
   		"default"				=> 'show',
		"options"				=> array(
									"show" => __( 'Show', 'visual-builder' ),
									"hide" => __( 'Hide', 'visual-builder' ),
		),
  
 	];
 
 
 	$option['previous_label']=
	[
		"name"					=> __('Previous Label','visual-builder'),
   		"type"					=> "text",
   		"input_width"			=> "100%",
   		"placeholder"			=>vb_translate_default('previous'),
   		"or_fold"				=>array('show'=>'label_type'),
   		 
  
 	];
 	$option['next_label']=
	[
		"name"					=> __('Next Label','visual-builder'),
   		"type"					=> "text",
   		"input_width"			=> "100%",
   		"placeholder"			=> vb_translate_default('next'),
   		"or_fold"				=>array('show'=>'label_type'),
  
 	];	

  	$option['arrows_type']=
	[
		"name"					=> __('Arrows Type','visual-builder'),
   		"type"					=> "radio",
   		"default"					=> "icon",
   		"separator"					=> "before",
		 
     	"options"				=> array(
 										"icon"			=> __('Icon','visual-builder'),
									 	 "none" 			=> __('None','visual-builder'),
	
  									),
   	];
  
 
 	$option['previous_icon']=
	[
		"name"					=> __('Previous Icon','visual-builder'),
   		"type"					=> "icon",
		"or_fold"				=>  array("icon"  => "arrows_type"),
	];
	
 	$option['next_icon']=
	[
		"name"					=> __('Next Icon','visual-builder'),
   		"type"					=> "icon",
		"or_fold"				=>  array("icon"  => "arrows_type"),
	];	
	

 	$option['next_icon']=
	[
		"name"					=> __('Next Icon','visual-builder'),
   		"type"					=> "icon",
		"or_fold"				=>  array("icon"  => "arrows_type"),
	];	
	
	
	$option['post_title']=
	[
		'name'			=> __('Post Title','visual-builder'),
		'type'			=> 'radio',
		'default'		=> 'show',
		'none'			=> 'hide',
   		"separator"		=> "before",
 		'options'		=> array(
							'show'=> __('Show','visual-builder'),
							'hide'=> __('Hide','visual-builder'),
							),
 			
 	];
	
	$option['post_title_tag']= 
	[ 	
		"name"					=> __('Post Title HTML Tag','visual-builder'),
   		"type"					=> "select",
   		"options"				=> 'html_tag',						
 	];
	
 
	
 
	/*************************************************************************************************************************************************************************
	--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
																		Box Style
	--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
	**************************************************************************************************************************************************************************/ 
	 $option['box_style']=
	[
		"name"					=>  __('Box Style','visual-builder'),
   		"type"					=> "total_control",
		"preview"				=> 	true,
		"prefix"				=> 	'',
 		"group"					=>  __('Box Style','visual-builder'),
  		"options"				=> "box_normal_style", 
		"default"				=>  '',

		
	];	    
   	$option['box_style']["change_options"]['box']['options']=['boxed-content'=>__('Boxed Content','visual-builder')];
																		
	if(vb_element_default('blog_box')!=='none' ){

		$option['box_style']["change_options"]['box_style']['or_fold']= [''=>'box'];
 	}
	/*****************************************************************************************************************************************************
	******************************************************************************************************************************************************
	
																	Item Style
																			
	*//////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////
 	$option['item_box_style']=
	[
		"name"					=>  __('Item Style','visual-builder'),
   		"type"					=> "total_control",
		"preview"				=> 	true,
		"prefix"				=> 	'',
 		"group"					=>  __('Box Style','visual-builder'),
  		"options"				=> "item_style", 
		"default"				=> 	'',
 		"remove_options"		=>  array('between'),
  		
	];	      
 	$option['item_box_style']['remove_options'][]='item_box_second';
	$option['item_box_style']['remove_options'][]='item_padding_second';
	$option['item_box_style']["change_options"]['item_box']['options']=[
																		'boxed-2'=>__('Boxed 2','visual-builder'),
																		'boxed-3'=>__('Boxed 3','visual-builder')
																	 	];
																		
 
	if(vb_element_default('blog_item_box')!=='none' ){
 		$option['item_box_style']["change_options"]['item_box_style']['or_fold']= [''=>'item_box'];
 	}
	
	/*************************************************************************************************************************************************************************
	--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
																		Icon Style
	--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
	**************************************************************************************************************************************************************************/ 
	$option['tab_group'][__('Icon Style','visual-builder')]=array(
		 'or_fold'=>'arrows_type',
	);
   
 
	$option['icon_style']=
	[
  		"name"					=>  __('Icon Style','visual-builder'),
  		"type"					=> "total_control",
  		"prefix"				=> "icon_",
		"preview"				=> 	true,
  		"options"				=> "icon_style", 
 		"group"					=>  __('Icon Style','visual-builder'),
 		"remove_options"		=>  array( 'icon_align'),
		
  	];	
	$option['icon_style']['change_options']['icon_color']['type']= 'gradient_color';	
	$option['icon_style']['change_options']['icon_hover_color']['type']= 'gradient_color';
	/*************************************************************************************************************************************************************************
	--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
																		Label Style
	--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
	**************************************************************************************************************************************************************************/ 

	$option['label_start']=
	[
  		"type"					=> "start",
 		"or_fold"					=> array("show"=>"label_type"),
  		"group"					=>  __('Content Style','visual-builder'),
  		  	
	];	 
 	 
 	$option['excerpt_style']=
	[
  		"name"					=>  __('Label Style','visual-builder'),
   		"prefix"				=> "excerpt_", 
  		"type"					=> "total_control",
		"preview"				=> 	true,
  		"group"					=>  __('Content Style','visual-builder'),
   		"options"				=> "text_normal_style", 
   		"remove_options"		 => array(
					 
										'excerpt_align',
										'excerpt_space',
										'excerpt_text_stroke',
										'excerpt_text_shadow',
										'excerpt_typography_second'
									), 
  	];	   
  
	$option['label_end']=
	[
  		"type"					=> "end",
 		"or_fold"					=> array("show"=>"label_type"),
  		"group"					=>  __('Content Style','visual-builder'),
  		  	
	];	
	
	
	/*************************************************************************************************************************************************************************
	--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
																		Post Title Style
	--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
	**************************************************************************************************************************************************************************/ 
	$option['post_title_start']=
	[
  		"type"					=> "start",
 		"or_fold"					=> array("show"=>"post_title"),
  		"group"					=>  __('Content Style','visual-builder'),
  		  	
	];	
 
	
	$option['title_style']=
	[
  		"name"					=>  __('Post Title Style','visual-builder'),
   		"prefix"				=> "title_", 
  		"type"					=> "total_control",
		"preview"				=> 	true,
  		"group"					=>  __('Content Style','visual-builder'),
   		"options"				=> "text_style", 
   		"remove_options"		 => array(
		
 										'title_align',
										'title_typography_second'

									), 
  	];	  
	
	$option['title_style']['change_options']['title_color']['type']= 'gradient_color';	
	$option['title_style']['change_options']['title_hover_color']['type']= 'gradient_color';		
	
	$option['post_title_end']=
	[
  		"type"					=> "end",
 		"or_fold"					=> array("show"=>"post_title"),
  		"group"					=>  __('Content Style','visual-builder'),
  		  	
	];	
	

	$option['element']=
	[
  		"type"					=> "total_control",
		"preview"				=> 	true,
  		"options"				=> "element", 
  	];	 
	  
	
	$global['single_blog_navigation']['options']=$option;
     return $global;
} 
}

/*************************************************************************************************************************************************************************
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
 																Single Blog Navigation Preview
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
**************************************************************************************************************************************************************************/
if( ! function_exists( 'vb_single_blog_navigation_preview' ) ) {
add_filter('vb_element_preview_single_blog_navigation', 'vb_single_blog_navigation_preview');
function  vb_single_blog_navigation_preview( $args=array() ) {
 	extract(vb_extract($args));
		
 	$classes = array(
 		'vb-multiple-icon-box',
 		'vb-blog-navigation',
		'vb-item-wrapper',
  		vb_module_class($data,'blog'),
    	vb_box_class($data,'blog'),
    	vb_icon_class($data),
		
	);
    
 		
	
  	?>
	<div class="<?php echo  esc_attr(join( ' ', $classes ));?>">
	<div class="vb-item-wrap">
        <div class="vb-item-list vb-flex vb-grid_2 vb-flex-tab  vb-grid_2-tab vb-flex-mob  vb-grid_1-mob">
			<?php vb_blog_navigation_previous($data,'preview');?>
            <?php vb_blog_navigation_next($data,'preview');?>
 		</div>	
	</div>	
	</div>	
    <?php
}
} 

/*************************************************************************************************************************************************************************
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
 																Single Blog Navigation Config
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
**************************************************************************************************************************************************************************/
if( ! function_exists( 'vb_single_blog_navigation_config' ) ) {
add_filter('vb_element_single_blog_navigation', 'vb_single_blog_navigation_config');
function vb_single_blog_navigation_config( $args=array() ) {
 	extract(vb_extract($args));
	$data=is_array($data)?$data:array();
	
	wp_reset_postdata();	
  	$classes = array(
 		'vb-multiple-icon-box',
 		'vb-blog-navigation',
		'vb-item-wrapper',
  		vb_module_class($data,'blog'),
    	vb_box_class($data,'blog'),
    	vb_icon_class($data),
	);
	  
 	?>
	<div class="<?php echo  esc_attr(join( ' ', $classes ));?>">
	<div class="vb-item-wrap">
        <div class="vb-item-list vb-flex vb-grid_2 vb-flex-tab  vb-grid_2-tab vb-flex-mob  vb-grid_1-mob">
            <?php vb_blog_navigation_previous($data);?>
            <?php vb_blog_navigation_next($data);?>
		</div>	
	</div>	
	</div>	
    <?php
}
} 

 /*************************************************************************************************************************************************************************
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
 																Single Blog Navigation Css
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
**************************************************************************************************************************************************************************/
if( ! function_exists( 'vb_single_blog_navigation_css' ) ) {
add_filter('vb_element_css_single_blog_navigation', 'vb_single_blog_navigation_css');
function  vb_single_blog_navigation_css( $args=array() ) {
	extract(vb_extract($args));
 	$wrapper=$wrapper.' .vb-el-'.$key.' *';
	$css='';
	$item_css='';
	$item_css=vb_style_css('--vb-icn',$data,'icon',$responsive); 	 
 	$item_css.=vb_blog_style_css($data,$responsive); 
   	$css.=vb_item_css($wrapper,$item_css);
	return $css;
 
} 
}
 /*************************************************************************************************************************************************************************
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
 																Single Blog Navigation Style
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
**************************************************************************************************************************************************************************/
if( ! function_exists( 'vb_single_blog_navigation_style' ) ) {
add_filter('vb_element_style_single_blog_navigation', 'vb_single_blog_navigation_style');
function  vb_single_blog_navigation_style( $args=array() ) {
	extract(vb_extract($args));
	$css='';
	$item_css='';
	$style=array();
 	$style=vb_icon_fontfamily($style,$data,'previous_icon');
 	$style=vb_icon_fontfamily($style,$data,'next_icon');
	
	$style=vb_style_fontfamily($style,$data,'title_typography','font_family');
	$style=vb_style_fontfamily($style,$data,'excerpt_typography','font_family');
 	
	
  	return $style;
} 
}
/*************************************************************************************************************************************************************************
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
 															Preview Single Blog Navigation JS
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
**************************************************************************************************************************************************************************/
if( ! function_exists( 'vb_preview_single_blog_navigation' ) ) {
add_action('vb_preview_main_element','vb_preview_single_blog_navigation');
function  vb_preview_single_blog_navigation() {
	?>
	<script type="text/javascript" > 
 	jQuery(document).ready(function($) {
		vb_preview_element_css['single_blog_navigation'] =function($object_args){
			var $args =Object.assign({}, $object_args);
			var $key =$args.key;
			var $wrapper =$args.wrapper+' .vb-el-'+$key+' *';
			var $data =$args.data;
			var $responsive =$args.responsive;
			var $css='';
			var $item_css=vb_style_css('--vb-icn',$data,'icon',$responsive); 	 
			$item_css+=vb_blog_style_css($data,$responsive); 
			$css = vb_item_css($wrapper,$item_css);
			return vb_isset($css);
 		};
		 
		 
		vb_preview_element_style['single_blog_navigation'] = function($object_args){
 			var $args =Object.assign({}, $object_args);
			var $key =$args.key;
 			var $data =$args.data;
 			var $style = {};	
 			$style=vb_icon_fontfamily($style,$data,'previous_icon');
			$style=vb_icon_fontfamily($style,$data,'next_icon');
 			$style=vb_style_fontfamily($style,$data,'title_typography','font_family');
			$style=vb_style_fontfamily($style,$data,'excerpt_typography','font_family');
			return vb_isset($style);
	
		}; 
	  

		vb_preview_element_js['single_blog_navigation'] = function($object_args){
			var $args =Object.assign({}, $object_args);
 			var $key =$args.key;
			var $wrapper=$args.wrapper.find('.vb-el-'+$key+'  .vb-multiple-icon-box');
  			var $data =$args.data;
 			var $count=0;
 			$wrapper.vb_box_class_js($data,'blog');
  			$wrapper.vb_icon_class_js($data);
 	 	 };
	});
	</script>
	<?php
 
}
}
 