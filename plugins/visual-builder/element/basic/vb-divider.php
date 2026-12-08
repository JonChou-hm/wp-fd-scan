<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit; // Exit if accessed directly.
}
/*************************************************************************************************************************************************************************
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
 																	Divider Options
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
**************************************************************************************************************************************************************************/  
if( ! function_exists( 'vb_divider_options' ) ) {
add_filter('vb_element_options', 'vb_divider_options');
function vb_divider_options($global) {
 	
 	$global['divider'] = 
	[
		'name'					=> 	__('Divider','visual-builder'),
 		'img'					=>  VISUALBUILDER_DIR.'framework/assets/image/element/divider.png',
 		'type'					=>  'element',
		'group'					=>__( 'Basic', 'visual-builder' ), 
   	]; 	
 	$option=[];
 
 
 	$option['divider_style']=
	[
		"name"					=> __('Style','visual-builder'),
   		"type"					=> "select",
   		"preview"				=> true,
		"options"				=> array(
										''			=> __('Solid','visual-builder'), 
										'dotted'	=>  __('Dotted','visual-builder'), 
										'dashed'	=>  __('Dashed','visual-builder'), 
										'double'	=>  __('Double','visual-builder'), 
										'groove'	=>  __('Groove','visual-builder'),  
								 	),
		
   	];
	
 	$option['divider_color']=[
		"name"					=> __('Color','visual-builder'),
   		"type"					=> "color",
   		"preview"				=> true,
		
   	];
	
	$option['divider_size']=[
		"name"					=> __('Size','visual-builder'),
   		"type"					=> "number",
		"unit"					=>'px',
		"range"					=> true,
		"max"					=> '100',
    	"preview"				=> true,
		
   	];
	
	foreach (vb_repsonsive_array() as $id =>$responsive) {
   	$option['divider_width'.$id]=
	[
		"name"					=> __('Width','visual-builder'),
   		"type"					=> "size",
		"unit"					=> array(''=>'%','px'=>'px'),
		"range"					=> true,
		"max"					=> '100',
		"range_px"					=> true,
		"max_px"					=> '1500',
  		"responsive"				=> $responsive,
  		"preview"				=> true,
   	];
	
 	$option['divider_max_width'.$id]=
	[
		"name"					=> __('Max Width','visual-builder'),
   		"type"					=> "size",
		"unit"					=> array(''=>'%','px'=>'px'),
		"range"					=> true,
		"max"					=> '100',
		"range_px"				=> true,
		"max_px"				=> '1500',
  		"responsive"			=> $responsive,
   		"preview"				=> true,
		
   	]; 
	
  	$option['divider_align'.$id]= array( 
		"name"					=> __('Alignment','visual-builder'),
   		"type"					=> "choose",
  		"preview"				=> true,
  		"responsive"			=> $responsive,
   		"options"				=>   'align',
  	);
 	} 
	

	$option['element']=
	[
  		"type"					=> "total_control",
		"preview"				=> 	true,
  		"options"				=> "element", 
  	];	 
	 
	$global['divider']['options']=$option;
     return $global;
} 
}
/***************************************************************************************************************************************************************
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
 																		Divider Config
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
**************************************************************************************************************************************************************************/
if( ! function_exists( 'vb_divider_config' ) ) {
add_filter('vb_element_divider', 'vb_divider_config');
function  vb_divider_config( $args=array() ) {
	extract(vb_extract($args));
	$data=is_array($data)?$data:array();
	
	?> 
 	<div class="vb-divider"></div>
	<?php
}
}
 
 
 
 /*************************************************************************************************************************************************************************
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
 																		Divider Css
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
**************************************************************************************************************************************************************************/
if( ! function_exists( 'vb_divider_css' ) ) {
add_filter('vb_element_css_divider', 'vb_divider_css');
function vb_divider_css( $args=array() ) {
	extract(vb_extract($args));
 	$wrapper=$wrapper.' .vb-el-'.$key.' +';
 	$css='';
	$item_css=''; 
   	$item_css.=vb_var('--vb-dv-ag',$data,'divider_align'.$responsive);
   	$item_css.=vb_var_size('--vb-dv-wt',$data,'divider_width'.$responsive,'%');
   	$item_css.=vb_var_size('--vb-dv-mx-wt',$data,'divider_max_width'.$responsive,'%');
	if(empty($responsive)){ 
  	$item_css.=vb_var('--vb-dv-st',$data,'divider_style');
  	$item_css.=vb_var_unit('--vb-dv-sz',$data,'divider_size','px');
  	$item_css.=vb_var('--vb-dv-cr',$data,'divider_color');
 	}
  	$css.=vb_item_css($wrapper,$item_css);
 	return $css;
}
} 
/*************************************************************************************************************************************************************************
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
 																		Preview Divider
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
**************************************************************************************************************************************************************************/
if( ! function_exists( 'vb_preview_divider' ) ) {
add_action('vb_preview_main_element','vb_preview_divider');
function  vb_preview_divider() {
	?>
	<script type="text/javascript" >
 	jQuery(document).ready(function($) {
		vb_preview_element['divider'] =function($object_args){
			var $args =Object.assign({}, $object_args);
  			return '<div class="vb-divider"></div>';
		}; 
		
		vb_preview_element_css['divider'] =function($object_args){
			
			var $args =Object.assign({}, $object_args);
			var $key =$args.key;
			var $wrapper =$args.wrapper+' .vb-el-'+$key+' *';
			var $data =$args.data;
			var $responsive =$args.responsive;
			
 			var $css='';
 			var $item_css=''; 
			$item_css+=vb_var('--vb-dv-ag',$data,'divider_align'+$responsive);
			$item_css+=vb_var_size('--vb-dv-wt',$data,'divider_width'+$responsive,'%');
			$item_css+=vb_var_size('--vb-dv-mx-wt',$data,'divider_max_width'+$responsive,'%');
			
			if(vb_isset($responsive) ===''){ 
				$item_css+=vb_var('--vb-dv-st',$data,'divider_style');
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
 