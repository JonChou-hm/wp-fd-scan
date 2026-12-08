<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit; // Exit if accessed directly.
}
/*************************************************************************************************************************************************************************
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
 																		Text Editor Options
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
**************************************************************************************************************************************************************************/
if( ! function_exists( 'vb_header_style' ) ) {
add_filter('vb_element_global_vb_header', 'vb_header_style');
function vb_header_style($global) {
 	
	
	
	$global['header_style'] = 
	[
		'name'					=> 	__('Global Style','visual-builder'),
 		'img'					=>  VISUALBUILDER_DIR.'framework/assets/image/style.png',
 		'type'					=>  'options',
	]; 
 	
	$option=[];
 
	$option['wrapper_background_heading']= 
	[
		"name"					=>  __('Background Style','visual-builder'),
		"type"					=> "heading",
		"group"					=>  __('Wrapper Style','visual-builder'),
   	];	
		
 
 
	$option['wrapper_background']=[
		"name"					=> __('Background Color','visual-builder'),
		"type"					=> "multi_control",
		"preview"				=>true,
		"group"					=>  __('Wrapper Style','visual-builder'),
		"full_width"			=>true,
 		"options"				=>  'background_mini',						
	];
	
	$option['wrapper_border_heading']= 
	[
		"name"					=>  __('Border Style','visual-builder'),
		"type"					=> "heading",
		"group"					=>  __('Wrapper Style','visual-builder'),
   	];	
	$option['wrapper_border']= [
		"name"					=> __('Border','visual-builder'),
		"type"					=> "popover",
		"preview"				=>true,
		"side_full_width" 	 		=>true,
		"options"				=>  'border',	
		"number_set"				=> true,
		"group"					=>  __('Wrapper Style','visual-builder'),
	]; 	
	   
	$option['wrapper_shadow']=[
		"name"					=> __('Box Shadow','visual-builder'),
		"type"					=> "popover",
		"preview"				=> true,
		"side_full_width" 		 	=> true,
		"options"				=>  'shadow',	
		"number_set"				=> true,
		"group"					=>  __('Wrapper Style','visual-builder'),
	]; 	
	
 
	$option['global_width']=
	[
		"name"					=> __('Contents Width','visual-builder'),
		"type"					=> "number",
		"range"					=> true,
		"max"					=> 	'1920',
		"unit"					=> 'px',
		"preview"				=> true,
		"group"					=> __('Elements Layout','visual-builder'),
	];  	 
  

 	$global['header_style']['options']=$option;
     return $global;
} 
}
 

 
 /*************************************************************************************************************************************************************************
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
 																		Text Editor Css
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
**************************************************************************************************************************************************************************/
if( ! function_exists( 'vb_header_style_css' ) ) {
add_filter('vb_element_css_header_style', 'vb_header_style_css');
function  vb_header_style_css( $args=array() ) {
	extract(vb_extract($args));
	$css='';
	$item_css='';	
	if(empty($responsive)){ 
	$item_css.=vb_var_background('--vb-wrap-bg',$data,'wrapper_background');
	$item_css.=vb_var_border('--vb-wrap',$data,'wrapper_border');
	$item_css.=vb_var_box_shadow('--vb-wrap',$data,'wrapper_shadow');
    $item_css.=vb_var_unit('--vb-global-body-wt',$data,'global_width','px');
   	$css.=vb_item_css($wrapper,$item_css);
	}
   	return $css;
 
} 
} 

/*************************************************************************************************************************************************************************
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
 																		Section JS
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
**************************************************************************************************************************************************************************/
if( ! function_exists( 'vb_preview_header_style' ) ) {
add_action('vb_preview_main_element','vb_preview_header_style');
function vb_preview_header_style() {
	?>
	<script type="text/javascript" >
 	jQuery(document).ready(function($) {
		vb_preview_element_css['header_style'] =  function($object_args){
			var $args =Object.assign({}, $object_args);

			var $key =$args.key;
			var $wrapper =$args.wrapper;
			var $data =$args.data;
			var $responsive =$args.responsive;
   			var $css='';
			var $item_css='';	
			if(vb_isset($responsive) ===''){ 
			$item_css+=vb_var_background('--vb-wrap-bg',$data,'wrapper_background');
			$item_css+=vb_var_border('--vb-wrap',$data,'wrapper_border');
			$item_css+=vb_var_box_shadow('--vb-wrap',$data,'wrapper_shadow');
			$item_css+=vb_var_unit('--vb-global-body-wt',$data,'global_width','px');
  			$css+=vb_item_css($wrapper,$item_css); 
			}
  			return vb_isset($css);  
		};
	});
	</script>
	<?php
}
}
 
 