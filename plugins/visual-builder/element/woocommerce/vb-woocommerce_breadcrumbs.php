<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit; // Exit if accessed directly.
}
/*************************************************************************************************************************************************************************
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
 																	Woocommerce Breadcrumbs Options
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
**************************************************************************************************************************************************************************/  
if( ! function_exists( 'vb_woocommerce_breadcrumbs_options' ) ) {
add_filter('vb_element_options_vb_single_product', 'vb_woocommerce_breadcrumbs_options');
function vb_woocommerce_breadcrumbs_options($global) {
 	 
	$global['woocommerce_breadcrumbs'] = 
	[
		'name'					=> 	__('Woocommerce Breadcrumbs','visual-builder'),
 		'img'					=>  VISUALBUILDER_DIR.'framework/assets/image/element/breadcrumbs.png',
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
		
 	$option['breadcrumbs_separator']= [
		"name"					=> __('Separator Between','visual-builder'),
   		"type"					=> "text",
   		"or_unfold"					=> "template",
    	"placeholder"				=>  vb_translate_default('breadcrumbs_separator'),
  
  	]; 	
   /*************************************************************************************************************************************************************************
 																	Layout
**************************************************************************************************************************************************************************/
	foreach (vb_repsonsive_array() as $id =>$responsive) {
  	$option['breadcrumbs_align'.$id]=
	[
		"name"					=> __('Alignment','visual-builder'),
   		"type"					=> "choose",
  		"preview"				=> true,
  		"responsive"			=> $responsive,
  		"options"				=>   'align',
  		"group"					=>  __('Breadcrumbs Style','visual-builder'),
  	];
   
   
	$option['breadcrumbs_between'.$id]=
	[
			"name"					=> __('Space Between','visual-builder'),
			"type"					=> "number",
			"preview"				=> true,
			"unit"					=> 'px',
			"responsive"			=> $responsive,
 			"range"					=> true,
			"max"					=> '100',
  			"group"					=>  __('Breadcrumbs Style','visual-builder'),
  			"size_picker"		 	=>  'space_size',
 	];	
	 
 	}
	
  	$option['breadcrumbs_hover']=
	[
 		"type"					=> "hover",
		"preview"				=> 	true,
  		"group"					=>  __('Breadcrumbs Style','visual-builder'),
 		"options"				=>  array( 
										'normal'	=> __('Normal','visual-builder'),		
										'hover'		=> __('Hover','visual-builder'),		
  								),	
	];				
	
 	foreach (vb_hover_array() as $id =>$hover) {
 	  
		$option['breadcrumbs_link_'.$id.'color']=
		[
			"name"					=> __('Link Color','visual-builder'),
			"type"					=> "color",
			"preview"				=>  true,
			"or_fold"				=>  array($hover => 'breadcrumbs_hover') ,
  			"group"					=>  __('Breadcrumbs Style','visual-builder'),
			"color_picker"		 	=>  true,
 		]; 	
	 
	   
 	}
	
	$option['breadcrumbs_transition']=
	[
		"name"					=> __('Transition Duration','visual-builder'),
		"type"					=> "number" ,
		"range"					=>true,
		"min"					=> '0',
		"max"					=>'3000',
		"unit"					=>'ms',
		"step"					=>'100',	
  			"group"					=>  __('Breadcrumbs Style','visual-builder'),
		"preview"				=> true,
 		"or_fold"				=>	array('hover' => 'breadcrumbs_hover') ,
						
	]; 		
	$option['breadcrumbs_color']=
	[
		"name"					=> __('Text Color','visual-builder'),
		"type"					=> "color",
		"preview"				=>  true,
  			"group"					=>  __('Breadcrumbs Style','visual-builder'),
		"color_picker"		 	=>  true,
	];
    
	$option['breadcrumbs_typography']=
	 [
		"name"					=> __('Typography','visual-builder'),
   		"type"					=> "popover",
  		"preview"				=> true,
  		"side_full_width"			=> true,
  		"group"					=>  __('Breadcrumbs Style','visual-builder'),
   		"options"				=> 'typography',
  
  	];	 
 
 
	$option['element']=
	[
  		"type"					=> "total_control",
		"preview"				=> 	true,
  		"options"				=> "element", 
  	];	  			
    
	$global['woocommerce_breadcrumbs']['options']=$option;
     return $global;
} 
}

 /*************************************************************************************************************************************************************************
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
 																Woocommerce Breadcrumbs Preview
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
**************************************************************************************************************************************************************************/
 
if( ! function_exists( 'vb_woocommerce_breadcrumbs_preview' ) ) {
add_filter('vb_element_preview_woocommerce_breadcrumbs', 'vb_woocommerce_breadcrumbs_preview');
 function vb_woocommerce_breadcrumbs_preview( $args=array() ) {
	extract(vb_extract($args)); 
  	$data=is_array($data)?$data:array();
	
	wp_reset_postdata();
	
 
	if(function_exists( 'woocommerce_breadcrumb' ) ) {
		$separator = vb_empty($data,'breadcrumbs_separator',vb_translate_default('breadcrumbs_separator'));
		$home_title = vb_empty($data,'homepage',vb_translate_default('homepage'));
		echo '<ul  class="vb-breadcrumbs">';
		echo '<li><a  href="' .  esc_url(home_url( '/') ) . '" title="' . esc_attr($home_title) . '">' . esc_html($home_title) . '</a></li>';
		echo '<li> ' . esc_html($separator) . ' </li>';
		echo '<li>'.esc_html__( 'Lorem ipsum dolor sit amet, consectetur adipiscing elit', 'visual-builder' ).'</li>';
		echo '</ul>';
	}
	 
	 
 	
	wp_reset_postdata();
	 
}
}
 /*************************************************************************************************************************************************************************
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
 																	Woocommerce Breadcrumbs Config
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
**************************************************************************************************************************************************************************/
if( ! function_exists( 'vb_woocommerce_breadcrumbs_config' ) ) {
add_filter('vb_element_woocommerce_breadcrumbs', 'vb_woocommerce_breadcrumbs_config');
 function vb_woocommerce_breadcrumbs_config( $args=array() ) {
	extract(vb_extract($args)); 
	
	wp_reset_postdata();
 	
	$breadcrumbs =array(
        'wrap_before' => '<ul class="vb-breadcrumbs">',  
        'wrap_after'  => '</ul>',
        'before'		=> '<li>', 
        'after'			=> '</li>',			
		
        'delimiter'   => vb_empty($data,'breadcrumbs_separator',vb_translate_default('breadcrumbs_separator')),
	);
 
	if(vb_empty($data,'template')==='default'){
 
		 if(function_exists( 'woocommerce_breadcrumb' ) ) {
 			 woocommerce_breadcrumb();
		 }
	}else{
		 if(function_exists( 'woocommerce_breadcrumb' ) ) {
			 woocommerce_breadcrumb($breadcrumbs);
		 }
	}
 	
	wp_reset_postdata();
}
}
 
 
/*************************************************************************************************************************************************************************
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
 																	Woocommerce Breadcrumbs  Css
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
**************************************************************************************************************************************************************************/
if( ! function_exists( 'vb_woocommerce_breadcrumbs_css' ) ) {
add_filter('vb_element_css_woocommerce_breadcrumbs', 'vb_woocommerce_breadcrumbs_css');
 function  vb_woocommerce_breadcrumbs_css( $args=array() ) {
	extract(vb_extract($args));
	$wrapper=$wrapper.' .vb-el-'.$key.' *';

	$css='';
	$item_css=''; 
  	if(empty($responsive)){ 
		$item_css.=vb_var('--vb-brmb-lk-cr',$data,'breadcrumbs_link_color');
		$item_css.=vb_var('--vb-brmb-lk-hv-cr',$data,'breadcrumbs_link_hover_color');
 	}
	$item_css.=vb_var_typography('--vb-brmb',$data,'breadcrumbs_typography',$responsive);
	$item_css.=vb_style_css('--vb-brmb',$data,'breadcrumbs',$responsive);
	
  	$css.=vb_item_css($wrapper,$item_css);
	
	 
	return $css;
 
} 
}
 /*************************************************************************************************************************************************************************
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
 																		Woocommerce Breadcrumbs Style
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
**************************************************************************************************************************************************************************/
if( ! function_exists( 'vb_woocommerce_breadcrumbs_style' ) ) {
add_filter('vb_element_style_woocommerce_breadcrumbs', 'vb_woocommerce_breadcrumbs_style');
function  vb_woocommerce_breadcrumbs_style( $args=array() ) {
	extract(vb_extract($args));
  	$style=array();
	$style=vb_style_fontfamily($style,$data,'breadcrumbs_typography','font_family');
  	return $style;
} 
}
/*************************************************************************************************************************************************************************
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
 																		Perview Woocommerce Breadcrumbs
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
**************************************************************************************************************************************************************************/
if( ! function_exists( 'vb_preview_woocommerce_breadcrumbs' ) ) {
add_action('vb_preview_main_element','vb_preview_woocommerce_breadcrumbs');
function  vb_preview_woocommerce_breadcrumbs() {
	?>
	<script type="text/javascript" >
	 
 	jQuery(document).ready(function($) {

		vb_preview_element_css['woocommerce_breadcrumbs'] = function($object_args){
			var $args =Object.assign({}, $object_args);
			var $key =$args.key;
			var $wrapper =$args.wrapper+' .vb-el-'+$key+' *';
			var $data =$args.data;
			var $responsive =$args.responsive;
			var $css='';
			 var  $item_css='';
			if(vb_empty($responsive)===''){ 
				$item_css+=vb_var('--vb-brmb-lk-cr',$data,'breadcrumbs_link_color');
				$item_css+=vb_var('--vb-brmb-lk-hv-cr',$data,'breadcrumbs_link_hover_color');
		 
			}
			$item_css+=vb_var_typography('--vb-brmb',$data,'breadcrumbs_typography',$responsive);
			$item_css+=vb_style_css('--vb-brmb',$data,'breadcrumbs',$responsive);
			$css+=vb_item_css($wrapper,$item_css);
			
			return vb_isset($css);
		
		}; 
		 
		vb_preview_element_style['woocommerce_breadcrumbs'] = function($object_args){
			var $args =Object.assign({}, $object_args);
			var $key =$args.key;
 			var $data =$args.data;
 			var $style = {};
  			$style=vb_style_fontfamily($style,$data,'breadcrumbs_typography','font_family');
   		    return vb_isset($style);
 		};
	});
	   
	</script>
	<?php
}
}