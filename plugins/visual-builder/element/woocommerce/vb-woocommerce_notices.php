<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit; // Exit if accessed directly.
}
/*************************************************************************************************************************************************************************
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
																Single product rating Options
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
**************************************************************************************************************************************************************************/  
if( ! function_exists( 'vb_woocommerce_notices_options' ) ) {
add_filter('vb_element_options_vb_single_product', 'vb_woocommerce_notices_options');
function vb_woocommerce_notices_options($global) {
 	 
	$global['woocommerce_notices'] = 
	[
		'name'					=> 	__('Woocommerce Notices','visual-builder'),
 		'img'					=>  VISUALBUILDER_DIR.'framework/assets/image/element/product/woocommerce_notices.png',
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
	$option['preview_notic']=
	[
 		"name"					=>  __('Preview Notices','visual-builder'),
  		"type"					=> "radio",
  		"default"				=> "info",
 		"options"				=> array(
										"info"   	=>  __('Info','visual-builder'),
										"success"	=>  __('Success','visual-builder'),
										"error"   	=>  __('Error','visual-builder'),
  									)
									
	];	
	
 
 	 	 
/*************************************************************************************************************************************************************************
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
																Notices Style
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
**************************************************************************************************************************************************************************/
	$option['tab_group'][__('Notices Style','visual-builder')]=
	[
	 		"or_unfold"		=> 'template',

	];
	$option['notic_style_start']= 
	[
		"name"					=>   __('Notices Style','visual-builder'),
		"type"					=> "according_start",
		"group"					=>   __('Notices Style','visual-builder'),
  		
  	];		
	
  	$option['notic_padding']= 
	[
		"name"					=> __('Padding','visual-builder'),
		"type"					=> "multi_options",
		"side_full_width"		 =>true,
		"name_bottom"			 =>true,
		"flex"			 		=>true,
		"number_set"			=> true,
		"preview"				=>true,
		"options"				=> 'padding' ,
		"group"					=>   __('Notices Style','visual-builder'),
		 
	];
	
	
 	$option['notic_radius']=
	[
		"name"					=> __('Border Radius','visual-builder'),
  		"type"					=> "multi_options",
		"preview"		 		=> true,
		"side_full_width"		=> true,
		"name_bottom"			=> true,
		"flex"		 			=> true,
		"number_set"				=> true,
		"group"					=>   __('Notices Style','visual-builder'),
		"options"				=>  'radius',						
	]; 	
	 
	$option['notic_typography']= array( 
		"name"					=> __('Typography','visual-builder'),
   		"type"					=> "popover",
  		"preview"				=> true,
  		"side_full_width"			=> true,
		"group"					=>   __('Notices Style','visual-builder'),
  		"options"				=> 'typography',
  
  	);	
	
	foreach (vb_repsonsive_array() as $id =>$responsive) {
		
		$option['notic_icon_space'.$id]= array( 
			"name"					=> __('Icon Space','visual-builder'),
			"type"					=> "size",
			"preview"				=>true,
			"unit"					=> [''=>'px','em'=>'em','%'=>'%' ],
			"range"					=>  true,
			"max"					=>  '50',
			"range_em"				=>  true,
			"max_em"				=>  '3',
			"step_em"				=>  '0.1',
			"range_%"				=>  true,
			"max_%"					=>  '200',
			"step_%"				=>  '1',
			"responsive"			=> $responsive,
			"preview"				=>true,
		"group"					=>   __('Notices Style','visual-builder'),
  		 
		); 		
		$option['notic_icon_size'.$id]=
		[
			"name"					=>  __('Icon Size','visual-builder'),
			"type"					=> "size",
			"unit"					=> [''=>'px','em'=>'em' ],
			"range"					=> true,
			"max"					=> '200',
			"range_em"				=> true,
			"max_em"				=>  '10',
			"step_em"				=>  '0.1',
			"responsive"			=> $responsive,
			"preview"				=> true,
		"group"					=>   __('Notices Style','visual-builder'),
  		];	
		
	}  
	$option['notic_end']= 
	[
		"group"					=>   __('Notices Style','visual-builder'),
		"type"					=> "according_end",
   	];		
/*************************************************************************************************************************************************************************
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
																Info Style 
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
**************************************************************************************************************************************************************************/
	$option['info_style_start']= 
	[
		"name"					=>   __('Info Style','visual-builder'),
		"type"					=> "according_start",
		"group"					=>   __('Notices Style','visual-builder'),
  		
  	];		
	
	$option['info_style']=
	[
			"name"					=> __('Info Style','visual-builder'),
			"type"					=> "total_control",
			"group"					=>   __('Notices Style','visual-builder'),
			"prefix"				=> 'notic_',
			"options"				=> 'prefix_normal_style',
			"remove_options"		=> array(
 											'notic_text_stroke',
 											'notic_text_shadow', 
 											'notic_radius', 
										),
  	];
	$option['info_style_end']= 
	[
 		"type"					=> "according_end",
		"group"					=>   __('Notices Style','visual-builder'),
  		
  	];		
/*************************************************************************************************************************************************************************
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
																Success Style 
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
**************************************************************************************************************************************************************************/
  
	$option['success_style_start']= 
	[
		"name"					=>   __('Success Style','visual-builder'),
		"type"					=> "according_start",
		"group"					=>   __('Notices Style','visual-builder'),
  		
  	];		
	
	$option['success_style']=
	[
			"name"					=> __('Text Color','visual-builder'),
			"type"					=> "total_control",
			"group"					=>   __('Notices Style','visual-builder'),
			"prefix"				=> 'success_',
			"options"				=> 'prefix_normal_style',
			"remove_options"		=> array(
 											'success_text_stroke',
 											'success_text_shadow', 
 											'success_radius', 
										),
  	];
	$option['success_style_end']= 
	[
 		"type"					=> "according_end",
		"group"					=>   __('Notices Style','visual-builder'),
  		
  	];	
  
/*************************************************************************************************************************************************************************
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
																Error Style 
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
**************************************************************************************************************************************************************************/
	$option['error_style_start']= 
	[
		"name"					=>   __('Error Style','visual-builder'),
		"type"					=> "according_start",
		"group"					=>   __('Notices Style','visual-builder'),
  		
  	];		
	
	$option['error_style']=
	[
			"name"					=> __('Text Color','visual-builder'),
			"type"					=> "total_control",
			"group"					=>   __('Notices Style','visual-builder'),
			"prefix"				=> 'error_',
			"options"				=> 'prefix_normal_style',
			"remove_options"		=> array(
 											'error_text_stroke',
 											'error_text_shadow', 
 											'error_radius', 
										),
  	];
	$option['error_style_end']= 
	[
 		"type"					=> "according_end",
		"group"					=>   __('Notices Style','visual-builder'),
  		
  	];	
  
 
 
	$option['element']=
	[
  		"type"					=> "total_control",
		"preview"				=> 	true,
  		"options"				=> "element", 
  	];	
	 
	$global['woocommerce_notices']['options']=$option;
     return $global;
} 
}
 
 /*************************************************************************************************************************************************************************
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
 																		Single product rating Preview
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
**************************************************************************************************************************************************************************/
if( ! function_exists( 'vb_woocommerce_notices_preview' ) ) {
add_filter('vb_element_preview_woocommerce_notices', 'vb_woocommerce_notices_preview');
 function vb_woocommerce_notices_preview( $args=array() ) {
	extract(vb_extract($args)); 
 	$data=is_array($data)?$data:array();
	
	wp_reset_postdata();
	
	$preview_notic=vb_empty($data,'preview_notic','info');
	$button='<a href="%s" class="button wc-forward">%s</a>';
	if($preview_notic==='success'){		 
		wc_add_notice( sprintf(__(' This is what a WooCommerce message notice looks like', 'visual-builder').$button,'#',__('Button', 'visual-builder')), 'success');
	}else if($preview_notic==='error'){
		wc_add_notice(sprintf(__('This is how an error notice would look', 'visual-builder').$button,'#',__('Button', 'visual-builder')), 'error');
	}else{
		wc_add_notice(sprintf(__('This is how WooCommerce provides an info notice', 'visual-builder').$button,'#',__('Button', 'visual-builder')), 'notice');
			 
	}
	 if(vb_empty($data,'template')==='default'){
 
		 if(function_exists( 'woocommerce_output_all_notices' ) ) {
 			 woocommerce_output_all_notices();
		 }
	 }else{
		 vb_woocommerce_output_all_notices($data);
 	 }
	
	wp_reset_postdata();
}
}
  
   /*************************************************************************************************************************************************************************
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
 																		Single product rating Config
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
**************************************************************************************************************************************************************************/
if( ! function_exists( 'vb_woocommerce_notices_config' ) ) {
add_filter('vb_element_woocommerce_notices', 'vb_woocommerce_notices_config');
 function vb_woocommerce_notices_config( $args=array() ) {
	extract(vb_extract($args)); 
  	$data=is_array($data)?$data:array();
	
	wp_reset_postdata();
	 if(vb_empty($data,'template')==='default'){
		 if(function_exists( 'woocommerce_output_all_notices' ) ) {
 			 woocommerce_output_all_notices();
		 }
	 }else{
		 vb_woocommerce_output_all_notices($data);
 	 }
 
	
	wp_reset_postdata();
}
}
  
/*************************************************************************************************************************************************************************
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
 																		Single product rating Css
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
**************************************************************************************************************************************************************************/
if( ! function_exists( 'vb_woocommerce_notices_css' ) ) {
add_filter('vb_element_css_woocommerce_notices', 'vb_woocommerce_notices_css');
 function  vb_woocommerce_notices_css( $args=array() ) {
	extract(vb_extract($args));
	$css='';
 	 
	$wrapper=$wrapper.' .vb-el-'.$key.' *';

	$css='';
	$item_css=''; 
 	$item_css.=vb_style_css('--vb-notic',$data,'notic',$responsive,true);
 	$item_css.=vb_style_css('--vb-success',$data,'success',$responsive);
 	$item_css.=vb_style_css('--vb-error',$data,'error',$responsive);
   	$css.=vb_item_css($wrapper,$item_css);
 	if(vb_empty($data,'template')!=='default'){
		return $css;
	}else{
		return '';
	} 
 
} 
}
 /*************************************************************************************************************************************************************************
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
 																		Single product rating Style
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
**************************************************************************************************************************************************************************/
if( ! function_exists( 'vb_woocommerce_notices_style' ) ) {
add_filter('vb_element_style_woocommerce_notices', 'vb_woocommerce_notices_style');
function  vb_woocommerce_notices_style( $args=array() ) {
	extract(vb_extract($args));
  	$style=array();
	$style=vb_style_fontfamily($style,$data,'notic_typography','font_family');
	if(vb_empty($data,'template')!=='default'){
		return $style;
	}else{
		return '';
	} 
} 
}
/*************************************************************************************************************************************************************************
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
 																		Perview Single product rating
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
**************************************************************************************************************************************************************************/
if( ! function_exists( 'vb_preview_woocommerce_notices' ) ) {
add_action('vb_preview_main_element','vb_preview_woocommerce_notices');
function  vb_preview_woocommerce_notices() {
	?>
	<script type="text/javascript" >
	
 	jQuery(document).ready(function($) {
		vb_preview_element_css['woocommerce_notices'] = function($object_args){
			var $args =Object.assign({}, $object_args);
 			var $key =$args.key;
			var $wrapper =$args.wrapper+' .vb-el-'+$key+' *';
			var $data =$args.data;
			var $responsive =$args.responsive;
			
 			var $css='';
			var $item_css='';
 			$item_css+=vb_style_css('--vb-notic',$data,'notic',$responsive,true);
			$item_css+=vb_style_css('--vb-success',$data,'success',$responsive);
			$item_css+=vb_style_css('--vb-error',$data,'error',$responsive);
  		 	$css+=vb_item_css($wrapper,$item_css);
			if(vb_empty($data,'template')!=='default'){
				return vb_isset($css);
			}else{
				return '';
			} 
  		};
		 
		vb_preview_element_style['woocommerce_notices'] = function($object_args){
			var $args =Object.assign({}, $object_args);
			var $key =$args.key;
 			var $data =$args.data;
 			var $style = {};
  			$style=vb_style_fontfamily($style,$data,'notic_typography','font_family');
 			if(vb_empty($data,'template')!=='default'){
				return vb_isset($style);
			}else{
				return {};
			} 
			
 		};
 	  
	});
	     
	   
	</script>
	<?php
}
}