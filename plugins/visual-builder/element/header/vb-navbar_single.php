<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit; // Exit if accessed directly.
}
/*************************************************************************************************************************************************************************
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
 																		navbar_single Options
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
**************************************************************************************************************************************************************************/
if( ! function_exists( 'vb_navbar_single_options' ) ) {
add_filter('vb_element_options_vb_header', 'vb_navbar_single_options');
function vb_navbar_single_options($global) {
 	 
	$global['navbar_single'] = 
	[
		'name'					=> 	esc_html__('Navbar 1 Column','visual-builder'),
		'img'					=>  VISUALBUILDER_DIR.'framework/assets/image/element/header/navbar_single.png',
 		'column'				=>  array('center'=>'100%'),
 		'type'					=>  'section',
 		'group'				=>__( 'Header', 'visual-builder' ), 
   	]; 
	
 	$option=[]; 
	 /*************************************************************************************************************************************************************************
	--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
																			Layout
	--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
	**************************************************************************************************************************************************************************/	
 
 	
	$option['layout_width'] =
	[
		"name"					=> __( 'Layout Width', 'visual-builder' ),
		"type"					=> "radio",
		"preview"				=> true,
  		"group" 				=> __( 'Layout', 'visual-builder' ),
 		"options" 				=> array(
										""			=> __( 'Content Boxed', 'visual-builder' ),
										"full"			=> __( 'Content Full Width', 'visual-builder' ),
										"fit"					=> __( 'Fit Content', 'visual-builder' ),
								),
	 ];	 
 	

   	$option['width']=
	[
 		"name"					=> __('Content Width','visual-builder'),
		"type"					=> "number",
		"range"					=> true,
		"unit"					=> 'px',
		"max"					=> '1920',
		"group"					=>  __('Layout','visual-builder'),
		"preview"				=> true,
		"or_unfold"				=> array(
										"full"				=> 'layout_width',
								),
    ];  

 			
  	$option['height']= 
	[
		"name"					=> __('Height','visual-builder'),
		"type"					=> "number",
		"unit"					=> 'px',
		"range"					=> true,
		"max"					=> '500',
   		"group"					=>  __('Layout','visual-builder'),
		"preview"				=> true,
 	]; 
 
 
	$option['sticky'] =
	[
		"name" 					=> esc_html__( 'Make it Sticky', 'visual-builder' ),
 		"type" 					=> "radio",
   		"group"					=>  __('Layout','visual-builder'),
   		"preview"					=>  true,
		
 		"options"				=>	array(   
										"" 			=>esc_html__( 'Disable', 'visual-builder' ),
										"top" 		=>esc_html__( 'Top', 'visual-builder' ),
										"bottom" 		=>esc_html__( 'Bottom', 'visual-builder' ),
 									),
  	];	 
	   
	   
 			
  	$option['sticky_height']= 
	[
		"name"					=> __('Sticky Height','visual-builder'),
		"type"					=> "number",
		"unit"					=> 'px',
		"range"					=> true,
		"or_fold"			=> 'sticky',
		
		"max"					=> '500',
   		"group"					=>  __('Layout','visual-builder'),
		"preview"				=> true,
 	]; 
	
	$option["gap"]= 
		[
			"name"					=>  __('Gap Element','visual-builder'),
			"type"					=> "multi_options",
			"default"				=> "",
			"group"					=>  __('Layout','visual-builder'),
  			"preview"				=> true,
 			"number_set"		 	=> true,
			"options"				=> 'gap',
		];	  
	 /*************************************************************************************************************************************************************************
	--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
																			navbar_single Style
	--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
	**************************************************************************************************************************************************************************/	
	$option['element_background_heading']= 
	[
		"name"					=>  __('Background','visual-builder'),
		"type"					=> "heading",
   		"group"					=>  __('Navbar Style','visual-builder'),
   	];	
		
 
 
	$option['element_background']=[
		"name"					=> __('Background','visual-builder'),
		"type"					=> "multi_control",
		"preview"				=>true,
   		"group"					=>  __('Navbar Style','visual-builder'),
		"full_width"			=>true,
 		"options"				=>  'background_mini',						
	];
   

 
	$option['element_border_heading']= 
	[
		"name"					=>  __('Border','visual-builder'),
		"type"					=> "heading",
    	"group"					=>  __('Navbar Style','visual-builder'),
   	];	
 
	
 	
 	
	$option['element_border']= [
			"name"					=> __('Border','visual-builder'),
			"type"					=> "popover",
			"preview"				=>true,
			"full_width" 	 		=>true,
			"number_set"				=> true,
			"options"				=>  'border',	
   			"group"					=>  __('Navbar Style','visual-builder'),
	]; 	
	   
	$option['element_shadow']=[
			"name"					=> __('Box Shadow','visual-builder'),
			"type"					=> "popover",
			"preview"				=> true,
			"side_full_width" 		 	=> true,
			"options"				=>  'shadow',	
			"number_set"				=> true,
   			"group"					=>  __('Navbar Style','visual-builder'),
	]; 	
	
	
 
 
    
  	$option['element_radius']=
	[
		"name"					=> __('Border Radius','visual-builder'),
  		"type"					=> "multi_options",
		"preview"		 		=> true,
		"side_full_width"		=> true,
		"name_bottom"			=> true,
		"flex"			 		=> true,
 		"options"				=> 'radius',
		"number_set"				=> true,
   		"group"					=>  __('Navbar Style','visual-builder'),
	]; 	 
	  
	 /*************************************************************************************************************************************************************************
	--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
																			 Overlay Heading
	--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
	**************************************************************************************************************************************************************************/	
	
	
	$option['overlay_heading']= 
	[
		"name"					=>  __('Overlay','visual-builder'),
		"type"					=> "heading",
   		"group"					=>  __('Navbar Style','visual-builder'),
   	];	
		
	$option['overlay_position'] = [
		"name"		=> __('Overlay Position', 'visual-builder'),
		"type"		=> "select",
		"preview"		=> true,
		"group"		=> __('Navbar Style', 'visual-builder'),
		"options"	=> array(
			''								=> __('None', 'visual-builder'),
			'content'						=> __('Content', 'visual-builder'), 
		),
	];	
	$option['overlay_start'] = [
 		"type"					=> "start",
 		"or_fold"				=> "overlay_position",
		"group"					=> __('Navbar Style', 'visual-builder'),
	];	
	$option["overlay_background"]= 
	[
		"name"					=> __('Background Color','visual-builder'),
		"type"					=> "gradient_color" ,
 		"number_set"			=> true,
		"preview"					=> true,
 		"color_picker"			=> true ,
   		"group"					=>  __('Navbar Style','visual-builder'),
  	 
	];	
		 
	$option["overlay_background_shape"] =
	[
		'name'					=> __('Background Shape', 'visual-builder'),
		"type"					=> "popover",
		'options'     			=> 'background_shape',
		"preview"				=> true,
		"remove_options"		=> ['height_offset'],
		"side_full_width"		=> true,
		"group"					=>  __('Navbar Style','visual-builder'),
	];	
	$option['overlay_border']= [
			"name"					=> __('Border','visual-builder'),
			"type"					=> "popover",
			"preview"				=>true,
			"full_width" 	 		=>true,
			"number_set"				=> true,
			
			"options"				=>  'border',	
   			"group"					=>  __('Navbar Style','visual-builder'),
	]; 	
	   
	$option['overlay_shadow']=[
			"name"					=> __('Box Shadow','visual-builder'),
			"type"					=> "popover",
			"preview"				=> true,
			"full_width" 		 	=> true,
			"options"				=>  'shadow',	
			"number_set"				=> true,
			
   			"group"					=>  __('Navbar Style','visual-builder'),
	]; 	
	
	
 
 
    
  	$option['overlay_radius']=
	[
		"name"					=> __('Border Radius','visual-builder'),
  		"type"					=> "multi_options",
		"preview"		 		=> true,
		"side_full_width"		=> true,
		"name_bottom"			=> true,
		"flex"			 		=> true,
 		"options"				=> 'radius',
			"number_set"				=> true,
   		"group"					=>  __('Navbar Style','visual-builder'),
	]; 
	$option['overlay_end'] = [
 		"type"					=> "end",
 		"or_fold"				=> "overlay_position",
		"group"					=> __('Navbar Style', 'visual-builder'),
	];  
 	 /*************************************************************************************************************************************************************************
	--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
																			 Elements Style
	--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
	**************************************************************************************************************************************************************************/	
  	$option['height_element']= 
	[
		"name"					=> __('Elements Height','visual-builder'),
		"type"					=> "number",
		"unit"					=> 'px',
		"range"					=> true,
		"max"					=> '500',
   		"group"					=>  __('Elements Style','visual-builder'),
		"preview"				=> true,
 	];  
 	    			 
 	$option['sticky_height_element']= 
	[
		"name"					=> __('Sticky Elements Height','visual-builder'),
		"type"					=> "number",
		"unit"					=> 'px',
		"range"					=> true,
		"max"					=> '500',
		"or_fold"			=> 'sticky',
		
   		"group"					=>  __('Elements Style','visual-builder'),
		"preview"				=> true,
 	];  
 	    
 	$elements_style=vb_menu_style_options('nav_',__('Elements Style','visual-builder'),__('Elements Style','visual-builder'));	
	unset($elements_style['nav_style_heading']);
	unset($elements_style['nav_between_border']);
	unset($elements_style['nav_background_shape']);

	$elements_style['nav_primary_background']['name']= __('Primary Background Color','visual-builder');
	$elements_style['nav_primary_color']['name']= __('Primary Text Color','visual-builder');
	$elements_style['nav_primary_hover_background']['name']= __('Primary Background Color','visual-builder');
	$elements_style['nav_primary_hover_color']['name']= __('Primary Text Color','visual-builder');	
 	$option=array_replace($option,$elements_style);	
	  					
 	$global['navbar_single']['options']=$option;
     return $global;
} 
}
/*************************************************************************************************************************************************************************
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
 																		navbar_single Config
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
**************************************************************************************************************************************************************************/
if( ! function_exists( 'vb_navbar_single_config' ) ) {
add_filter('vb_element_navbar_single', 'vb_navbar_single_config');
function  vb_navbar_single_config( $args=array() ) {
	extract(vb_extract($args));
$args_center= $args;
	$args_center['element']=!empty($args['element']['center']['element']) ?$args['element']['center']['element']:'';
	
	?>
	<div class="vb-middle-navbar">
		<?php vb_background_shape($data,'overlay','content');?>
        <div class="vb-container  vb-column-center <?php echo esc_attr($container_class.' '.$column_class);?> ">
            <?php vb_config_list($args_center);?>
        </div>
  	</div>
   
 <?php
	
}
}
/*************************************************************************************************************************************************************************
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
 																		navbar_single Class
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
**************************************************************************************************************************************************************************/
if( ! function_exists( 'vb_navbar_single_class' ) ) {
add_filter('vb_element_class_navbar_single', 'vb_navbar_single_class');
function  vb_navbar_single_class( $args=array() ) {
	extract(vb_extract($args));
   	$content_width_calss=vb_empty($data,'layout_width')?' vb-navbar-width-'.$data['layout_width']:'';	
  	$content_height_calss=vb_empty($data,'layout_height')?' vb-navbar-height-custom':'';	
  	$sticky=vb_empty($data,'sticky')?' vb-sticky-'.$data['sticky']:'';	
  	$overlay_position_class=vb_empty($data,'overlay_position')?' vb-overlay-'.$data['overlay_position']:'';	
  	$class = array(
	
		$sticky,
   		$content_width_calss,
 		$content_height_calss,
		$overlay_position_class,
		vb_element_items_class($data),
	); 
	return $class;
}
}
  
 
/*************************************************************************************************************************************************************************
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
 																		navbar_single JS
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
**************************************************************************************************************************************************************************/
if( ! function_exists( 'vb_preview_navbar_single' ) ) {
add_action('vb_preview_main_element','vb_preview_navbar_single');
function vb_preview_navbar_single() {
	?>
	<script type="text/javascript" >
 	jQuery(document).ready(function($) {
	
		vb_preview_element['navbar_single'] =  function($object_args){
			var $args =Object.assign({}, $object_args);
			var html='';
 			var $args_start= $args;
			$args_start.element=$args.element && $args.element.start && $args.element.start.element ? $args.element.start.element:{};
  	
			var html=' <div class="vb-middle-navbar">';
 		 	html +='<div class="vb-container vb-column-center  vb_container_preview  vb_column_preview">';
   			html+='</div>';
   			html+='</div>';
 			
			return html; 
		}; 
		
	 
	});
	   
	</script>
	<?php
}
}
 
 
 