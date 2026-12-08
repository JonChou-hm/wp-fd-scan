<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit; // Exit if accessed directly.
}
/*************************************************************************************************************************************************************************
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
 																		Section Options
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
**************************************************************************************************************************************************************************/
if( ! function_exists( 'vb_section_options' ) ) {
add_filter('vb_element_options', 'vb_section_options');
function vb_section_options($global) {
 	 
	$global['section'] = 
	[
		'name'					=> 	esc_html__('Section','visual-builder'),
		'img'					=>  VISUALBUILDER_DIR.'framework/assets/image/element/section.png',
		'container'				=>  true,
		'type'					=>  'section',
 		'group'				=>__( 'Container', 'visual-builder' ), 
		
   	]; 
	
 	$option=[]; 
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
 	
 	foreach (vb_repsonsive_array() as $id =>$responsive) {
   	$width=$responsive=='tablet'?'1024':'1920';
   	$width=$responsive=='mobile'?'750':$width;
   	$option['width'. $id]=
	[
 		"name"					=> __('Content Width','visual-builder'),
		"type"					=> "number",
		"range"					=> true,
		"max"					=> 	$width,
		"unit"					=> 'px',
		"responsive"			=> $responsive,
		"group"					=>  __('Layout','visual-builder'),
		"preview"				=> true,
		"or_unfold"				=> array(
										"full"				=> 'layout_width',
								),
    ];  
	} 
	  
 	$option['layout_height'] =
	[
		"name"					=> __( 'Layout Height', 'visual-builder' ),
		"type"					=> "radio",
  		"group" 				=> __( 'Layout', 'visual-builder' ),
		"preview"				=> true,
		"options" 				=> array(
										""			=> __( 'Full Height', 'visual-builder' ),
										"custom"		=> __( 'Custom Height', 'visual-builder' ),
  								),
	 ];	
	 
	 
			
 	foreach (vb_repsonsive_array() as $id =>$responsive) {
 	$option['min_height'. $id]= 
	[
		"name"					=> __('Min Height','visual-builder'),
		"type"					=> "size",
		"unit"					=> array(''=>'px','%'=>'%'),
		"range"					=> true,
		"max"					=> '1500',
		"range_%"				=> true,
		"max_%"					=> '100',		
		"responsive"			=> $responsive,
 		"group"					=>  __('Layout','visual-builder'),
		"preview"				=> true,
		"or_fold"				=> "layout_height",
	]; 
	} 
	
	$option['items']=
	[
  		"type"					=> "total_control",
		"preview"				=> 	true,
  		"options"				=> "items", 
  		"group"					=> __('Layout','visual-builder'),
 	];	 
 	   
	 	global $element_id;
  
	 $element_id='section';
   
	   
	$option['element']=
	[
  		"type"					=> "total_control",
		"preview"				=> 	true,
  		"options"				=> "element", 
  	];	 
	  					
 	$global['section']['options']=$option;
     return $global;
} 
}
/*************************************************************************************************************************************************************************
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
 																		Section Config
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
**************************************************************************************************************************************************************************/
if( ! function_exists( 'vb_section_config' ) ) {
add_filter('vb_element_section', 'vb_section_config');
function  vb_section_config( $args=array() ) {
	extract(vb_extract($args));
	?>
  	<div class="vb-container <?php echo esc_attr($container_class);?>">
 	<?php  vb_config_list($args);?>
	</div>
 <?php
}
}
/*************************************************************************************************************************************************************************
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
 																		Section Class
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
**************************************************************************************************************************************************************************/
if( ! function_exists( 'vb_section_class' ) ) {
add_filter('vb_element_class_section', 'vb_section_class');
function  vb_section_class( $args=array() ) {
	extract(vb_extract($args));
  	$content_width_calss=vb_empty($data,'layout_width')?' vb-section-width-'.$data['layout_width']:'';	
  	$content_height_calss=vb_empty($data,'layout_height')?' vb-section-height-custom':'';	
  	$class = array(
  		$content_width_calss,
 		$content_height_calss,
		vb_element_items_class($data),
	); 
	return $class;
}
}
 
 /*************************************************************************************************************************************************************************
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
 																		Section Css
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
**************************************************************************************************************************************************************************/
if( ! function_exists( 'vb_section_css' ) ) {
add_filter('vb_element_css_section', 'vb_section_css');
function  vb_section_css( $args=array() ) {
	extract(vb_extract($args));
	$css='';
	 $item_css='';
	 $tablet_item_css='';
	 $mobile_item_css='';
	$wrapper=$wrapper.' .vb-el-'.$key;

     $item_css.=vb_var_unit('--vb-sec-wt',$data,'width'.$responsive,'px');
	if(vb_empty($data,'layout_height')){
 		$item_css.=vb_var_size('--vb-sec-min-ht',$data,'min_height'.$responsive,'px');
	}
  	$item_css.=vb_var_items($data,$responsive);
  	$css.=vb_item_css($wrapper,$item_css);
	return $css;
}
}

 
/*************************************************************************************************************************************************************************
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
 																		Section JS
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
**************************************************************************************************************************************************************************/
if( ! function_exists( 'vb_preview_section' ) ) {
add_action('vb_preview_main_element','vb_preview_section');
function vb_preview_section() {
	?>
	<script type="text/javascript" >
		vb_preview_element['section'] =  function($object_args){
			var $args =Object.assign({}, $object_args);

			var html ='<div class="vb-container '+$args.container_class+'">';
				 html+=jQuery().vb_config_list($args);
				html+='</div>'
				return html;
		}; 
		
		vb_preview_element_css['section'] =  function($object_args){
			var $args =Object.assign({}, $object_args);

			var $key =$args.key;
			var $wrapper =$args.wrapper;
			var $data =$args.data;
			var $responsive =$args.responsive;
  			$wrapper=$wrapper+' .vb-el-'+$key;
 			var $css='';
 			var $item_css='';
  			$item_css+=vb_var_unit('--vb-sec-wt',$data,'width'+$responsive,'px');
			if(vb_isset($data['layout_height'])){
 			 	$item_css+=vb_var_size('--vb-sec-min-ht',$data,'min_height'+$responsive,'px');
			}
 			$item_css+=vb_var_items($data,$responsive);
			
   			$css+=vb_item_css($wrapper,$item_css,$responsive);
			   
			return vb_isset($css);  
		};
	  
		vb_preview_element_js['section'] =  function($object_args){
			var $args =Object.assign({}, $object_args);

			var $key =$args.key;
			var $wrapper=$args.wrapper.find('.vb-el-'+$key+'');
  			var $data =$args.data;
 			$wrapper.vb_add_class(
 				$data,
				'layout_width',
				'vb-section-width-{{VALUE}}',
				'vb-section-width-full vb-section-width-fit'
  			);
			$wrapper.vb_add_class(
 				$data,
				'layout_height',
				'vb-section-height-custom',
				'vb-section-height-custom'
  			);
 		 
			$wrapper.vb_var_items_js($data);
    	};
	   
	</script>
	<?php
}
}
 
 
 