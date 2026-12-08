<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit; // Exit if accessed directly.
}
/*************************************************************************************************************************************************************************
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
 																		Text Editor Options
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
**************************************************************************************************************************************************************************/
if( ! function_exists( 'vb_global_style' ) ) {
add_filter('vb_element_global', 'vb_global_style',1);
add_filter('vb_element_global_vb_footer', 'vb_global_style',1);
add_filter('vb_element_global_vb_single_blog', 'vb_global_style',1);
function vb_global_style($global) {
 	 
	$global['global_style'] = 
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
	
	
	
	
	
	$option['element_layout_heading']= 
	[
		"name"					=>  __('Elements Layout','visual-builder'),
		"type"					=> "heading",
 			"group"					=> __('Elements Layout','visual-builder'),
   	];		
	 
 	foreach (vb_repsonsive_array() as $id =>$responsive) {
		$width=$responsive=='tablet'?'1024':'1920';
		$width=$responsive=='mobile'?'750':$width;
		$option['global_width'. $id]=
		[
			"name"					=> __('Content Width','visual-builder'),
			"type"					=> "number",
			"range"					=> true,
			"max"					=> 	$width,
			"unit"					=> 'px',
			"responsive"			=> $responsive,
 			"preview"				=> true,
 			"group"					=> __('Elements Layout','visual-builder'),
		];  	 
 
		$option['global_element_margin'.$id]= 
		[
			"name"					=> __('Elements Margin','visual-builder'),
			"type"					=> "multi_options" ,
			"side_full_width"		=> true,
			"name_bottom"		 	=> true,
			"flex"			 		=> true,
			"preview"				=> true,
			"responsive"			=> $responsive,
			"options"				=> 'padding' ,
 			"group"					=> __('Elements Layout','visual-builder'),
			
		];		
		
		
		$option['global_element_padding'.$id]= 
		[
			"name"					=> __('Elements Padding','visual-builder'),
			"type"					=> "multi_options" ,
			"name_bottom"			=> true,
			"side_full_width"		=> true,
			"flex"		 			=> true,
			"preview"				=> true,
			"responsive"			=> $responsive,
			"options"				=> 'padding' ,
 			"group"					=> __('Elements Layout','visual-builder'),
			
		];		
	}
 	 

	$option['global_style']=[
 		"name"					=> __('Elements Style','visual-builder'),
		"type"					=> "total_control",
		"preview"				=>true,
		"prefix"				=>'global_',
   		"group"					=>  __('Elements Style','visual-builder'),
		"side_full_width"		=>true,
 		"options"				=>  'global_style',						
 		"remove_options"		=>  array('global_style_start','global_style_end'),						
	];
     
	
	$global['global_style']['options']=$option;
     return $global;
} 
}
 

 
 /*************************************************************************************************************************************************************************
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
 																		Page Style
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
**************************************************************************************************************************************************************************/
if( ! function_exists( 'vb_globals_style_css' ) ) {
add_filter('vb_element_css_global_style', 'vb_globals_style_css'); 
function  vb_globals_style_css( $args=array() ) {
	extract(vb_extract($args));
	$css='';
	$background_css='';	
	$background_css.=vb_var_background('--vb-wrap-bg',$data,'wrapper_background',$responsive);
	$background_css.=vb_var_border('--vb-wrap',$data,'wrapper_border');
	$background_css.=vb_var_box_shadow('--vb-wrap',$data,'wrapper_shadow');
	$css.=vb_item_css($wrapper,$background_css);

	$global_css=vb_global_style_css('--vb-global',$data,'global',$responsive);
	$css.=vb_item_css($wrapper,$global_css);
  	return $css;
 
} 
} 

/*************************************************************************************************************************************************************************
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
 																		Section JS
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
**************************************************************************************************************************************************************************/
if( ! function_exists( 'vb_preview_global_style' ) ) {
add_action('vb_preview_main_element','vb_preview_global_style');
function vb_preview_global_style() {
	?>
	<script type="text/javascript" >
 	jQuery(document).ready(function($) {
		vb_preview_element_css['global_style'] =  function($object_args){
			var $args =Object.assign({}, $object_args);

			var $key =$args.key;
			var $wrapper =$args.wrapper;
			var $data =$args.data;
			var $responsive =$args.responsive;
   			var $css='';
			if(vb_isset($responsive) ===''){ 
			var $background_css='';				
 			$background_css+=vb_var_background('--vb-wrap-bg',$data,'wrapper_background');
			$background_css+=vb_var_border('--vb-wrap',$data,'wrapper_border');
			$background_css+=vb_var_box_shadow('--vb-wrap',$data,'wrapper_shadow');
   		 	$css+=vb_item_css($wrapper,$background_css);
			}

			var $global_css=vb_global_style_css('--vb-global',$data,'global',$responsive);
			$css+=vb_item_css($wrapper,$global_css);
   			return vb_isset($css);  
		};
	});
	</script>
	<?php
}
}
 
 