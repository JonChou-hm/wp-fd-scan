<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit; // Exit if accessed directly.
}
/*************************************************************************************************************************************************************************
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
 																	Divider Vertical Options
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
**************************************************************************************************************************************************************************/  
if( ! function_exists( 'vb_divider_vertical_options' ) ) {
add_filter('vb_element_options', 'vb_divider_vertical_options');
function vb_divider_vertical_options($global) {
 	
	$global['divider_vertical'] = 
	[
		'name'					=> 	__('Divider Vertical','visual-builder'),
 		'img'					=>  VISUALBUILDER_DIR.'framework/assets/image/element/divider_vertical.png',
 		'type'					=>  'element',
		'group'					=>__( 'Basic', 'visual-builder' ), 
   	]; 
	
 	$option=[]; 
 	$option['divider_style']=
	[
		"name"					=> __('Style','visual-builder'),
   		"type"					=> "select",
   		"preview"				=> true,
		"options"				=>  array(
										''			=> __('Solid','visual-builder'), 
										'dotted'	=>  __('Dotted','visual-builder'), 
										'dashed'	=>  __('Dashed','visual-builder'), 
										'double'	=>  __('Double','visual-builder'), 
										'groove'	=>  __('Groove','visual-builder'),  
									),
   	];
 	$option['divider_color']=
	[
		"name"					=> __('Color','visual-builder'),
   		"type"					=> "color",
   		"preview"				=> true,
   	];
	$option['divider_size']=
	[
		"name"					=> __('Size','visual-builder'),
   		"type"					=> "number",
		"unit"					=>'px',
		"range"					=> true,
		"max"					=> '100',
   		"preview"				=> true,
   	];
	
	foreach (vb_repsonsive_array() as $id =>$responsive) {
  	$option['divider_height'.$id]=
	[
		"name"					=> __('Height','visual-builder'),
   		"type"					=> "size",
		"unit"					=> array(''=>'px','px'=>'%'),
		"range_%"				=> true,
		"max_%"					=> '100',
		"range"					=> true,
		"default"				=> array('size' => '100'),
		"max"					=> '1500',
  		"responsive"			=> $responsive,
  		"preview"				=> true,
   	];
	
 
 
  	$option['divider_align'.$id]= 
	[ 
		"name"					=> __('Alignment','visual-builder'),
   		"type"					=> "choose",
  		"preview"				=> true,
  		"responsive"			=> $responsive,
   		"options"				=>   'align',
  	];
 	} 
	

	$option['element']=
	[
  		"type"					=> "total_control",
		"preview"				=> 	true,
  		"options"				=> "element", 
  	];	 
	 
	$global['divider_vertical']['options']=$option;
     return $global;
} 
}
/*************************************************************************************************************************************************************************
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
 																		Divider Vertical Config
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
**************************************************************************************************************************************************************************/
if( ! function_exists( 'vb_divider_vertical_config' ) ) {
add_filter('vb_element_divider_vertical', 'vb_divider_vertical_config');
function vb_divider_vertical_config( $args=array() ) {
 	extract(vb_extract($args));
	$data=is_array($data)?$data:array();
	
 	?>
    <div class="vb-divider-vertical"></div>
   <?php
} 
}
/*************************************************************************************************************************************************************************
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
 																		Divider Vertical Css
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
**************************************************************************************************************************************************************************/
if( ! function_exists( 'vb_divider_vertical_css' ) ) {
add_filter('vb_element_css_divider_vertical', 'vb_divider_vertical_css');
function  vb_divider_vertical_css( $args=array() ) {
	extract(vb_extract($args));
	$wrapper=$wrapper.' .vb-el-'.$key.' +';

	$css='';
	$item_css=''; 
  	$item_css.=vb_var('--vb-dv-ag',$data,'divider_align'.$responsive);
   	$item_css.=vb_var_size('--vb-dv-ht',$data,'divider_height'.$responsive,'px');
	
 	if(empty($responsive)){ 
  	$item_css.=vb_var('--vb-dv-st',$data,'divider_syle');
  	$item_css.=vb_var_unit('--vb-dv-sz',$data,'divider_size','px');
  	$item_css.=vb_var('--vb-dv-cr',$data,'divider_color');
	}
	
  	$css.=vb_item_css($wrapper,$item_css);
 	return $css;
} 
}
 
/*************************************************************************************************************************************************************************
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
 																	 	Preview Divider Vertical
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
**************************************************************************************************************************************************************************/
if( ! function_exists( 'vb_preview_divider_vertical' ) ) {
add_action('vb_preview_main_element','vb_preview_divider_vertical');
function  vb_preview_divider_vertical() {
	?>
	<script type="text/javascript" >
 	jQuery(document).ready(function($) {
		
		vb_preview_element['divider_vertical'] =function($object_args){
			var $args =Object.assign({}, $object_args);
 			return '<div class="vb-divider-vertical"></div>';
		}; 
		
		vb_preview_element_css['divider_vertical'] = function($object_args){
			var $args =Object.assign({}, $object_args);
			var $key =$args.key;
			var $wrapper =$args.wrapper+' .vb-el-'+$key+' *';
			var $data =$args.data;
			var $responsive =$args.responsive;
			
  			var $css='';
 			var $item_css=''; 
			
			$item_css+=vb_var('--vb-dv-ag',$data,'divider_align'+$responsive);
			$item_css+=vb_var_size('--vb-dv-ht',$data,'divider_height'+$responsive,'px');
			
 			if(vb_isset($responsive) ===''){ 
				$item_css+=vb_var('--vb-dv-st',$data,'divider_syle');
				$item_css+=vb_var_unit('--vb-dv-sz',$data,'divider_size','px');
				$item_css+=vb_var('--vb-dv-cr',$data,'divider_color');
			}
			
 			$css+=vb_item_css($wrapper,$item_css);
   		    return vb_isset($css);
		};
	 }); 
	</script>
	<?php
}
}