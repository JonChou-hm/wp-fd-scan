<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit; // Exit if accessed directly.
}
/*************************************************************************************************************************************************************************
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
																Single product attributes Options
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
**************************************************************************************************************************************************************************/
if( ! function_exists( 'vb_single_product_attributes_options' ) ) {
add_filter('vb_element_options_vb_single_product', 'vb_single_product_attributes_options');
function vb_single_product_attributes_options($global) {
 	 
	$global['single_product_attributes'] = 
	[
		'name'					=> 	__('Attributes','visual-builder'),
 		'img'					=>  VISUALBUILDER_DIR.'framework/assets/image/element/product/single_product_attributes.png',
 		'type'					=>  'element',
		'group'					=>__( 'Single Product', 'visual-builder' ), 
   	]; 
	
 	$option=[]; 
 
  	$option['label_type']=
	[
		"name"					=> __('Label','visual-builder'),
   		"type"					=> "radio",
		"options"				=> array(
 										"" 			=> __('Default','visual-builder'),
 										"hide" 			=> __('Hide','visual-builder'),
 										"text" 				=> __('Show','visual-builder'),
  									),
  	];
 
 	$option['label_text']=
	[
		"name"					=> __('Label Text','visual-builder'),
   		"or_fold"				=>  array("text"  => "label_type"),
    	"type"					=> "text",
		"input_width"			=> "100%",
  		"placeholder"				=>  vb_translate_default('attributes'),
   	];
	
	if(vb_element_default('single_product_attributes_label_type')=='text'){
		$option['label_text']['or_fold']['']='label_type';
	}
	$option['number']=
	[
		"name"					=> __('Max Attribute Count','visual-builder'),
		"type"					=> "number",
  		"placeholder"				=> '6',
 		  
	];	
	foreach (vb_repsonsive_array() as $id =>$responsive) {
	$option['column'.$id]=
	[
		"name"					=> __('Columns','visual-builder'),
		"type"					=> "select",
  		"responsive"			=> $responsive,
  		"options"				=> array(
										'' 				 => __('Default','visual-builder'),
										'1' 				 => '1',
										'2' 				 => '2',
										'3' 				 => '3',
										'4' 				 => '4',
										'5' 				 => '5',
										'6' 				 => '6',
										'7' 				 => '7',
										'8' 				 => '8',
									),	
	];	
	}
	
	
 	$option['tab_group'][__('Label Style','visual-builder')]=
	[
		"or_fold"			=> array(
										"text"=>'label_type',
 									),
 	];
	if(vb_element_default('single_product_attributes_label_type')=='text'){
		$option['tab_group'][__('Label Style','visual-builder')]['or_fold']['']='label_type';
	}
 	$option['label_style']=
	[
  		"name"					=>  __('Text Style','visual-builder'),
   		"prefix"				=> "label_", 
  		"type"					=> "total_control",
		"preview"				=> 	true,
  		"group"					=>  __('Label Style','visual-builder'),
   		"options"				=> "text_normal_style", 
   		"remove_options"		 => array(
										'label_style_start',
										'label_style_end',
 										'label_text_shadow',
										'label_text_stroke',
										'label_typography_second'
									), 
  	];	  


 
 
 	foreach (vb_repsonsive_array() as $id =>$responsive) {
 

		$option["attributes_between{$id}"]=
		[
			"name"					=> __('Space Between','visual-builder'),
			"type"					=> "number",
			"preview"				=> true,
			"unit"					=> 'px',
			"responsive"			=> $responsive,
			"range"					=> true,
			"max"					=> '100',
   			"group"					=>  __('Attributes Style','visual-builder'),
			"size_picker"			 => "space_size",
		];		
		 
	}
	$option["attributes_layout"]=
		[
		"name"					=> __('Layout','visual-builder'),
		"type"					=> "radio",
 		"options"				=>  array(
											''				=>__('Default','visual-builder'),
 											'none'		=>__('None','visual-builder'),
											'none_line'		=>__('None and Line','visual-builder'),
											'boxed'			=>__('Boxed','visual-builder'),
											
									), 
		"group"					=>  __('Attributes Style','visual-builder'),
	];
	$option["attributes_direction"] = [
		"name"					=>  __('Direction','visual-builder'),
		"type"					=> "choose",
		"default"				=> "",
		"preview"				=> true,
		"group"					=>  __('Attributes Style','visual-builder'),
		"options"				=>  array( 
										''			=> 'none',		
										'row'		=> 'arrow-right',		
										'column'	=> 'arrow-bottom',
									),	 		 
	]; 
 	 
	$option["attributes_align"]=
	[
		"name"					=> __('Alignment','visual-builder'),
		"type"					=> "choose",
		"preview"				=> true,
		"options"				=>  'align_between', 
		"group"					=>  __('Attributes Style','visual-builder'),
	];
 	 
 
	$option["attributes_name_color"]=
	[
		"name"					=> __('Name Color','visual-builder'),
		"type"					=> "color",
		"preview"				=> true,
		"group"					=>  __('Attributes Style','visual-builder'),
		"color_picker"			=>true,
	]; 
	 
	
	$option["attributes_value_color"]=
	[
		"name"					=> __('Value Color','visual-builder'),
		"type"					=> "color",
		"preview"				=> true,
		"group"					=>  __('Attributes Style','visual-builder'),
		"color_picker"			=>true,
	]; 
	$option['attributes_name_typography']= array( 
		"name"					=> __('Name Typography','visual-builder'),
   		"type"					=> "popover",
  		"preview"				=> true,
  		"side_full_width"		=> true,
   		"options"				=> 'typography',
		"group"					=>  __('Attributes Style','visual-builder'),
   	);	
	
	$option['attributes_value_typography']= array( 
		"name"					=> __('Value Typography','visual-builder'),
   		"type"					=> "popover",
  		"preview"				=> true,
  		"side_full_width"		=> true,
   		"options"				=> 'typography',
		"group"					=>  __('Attributes Style','visual-builder'),
   	);		
 	foreach (vb_repsonsive_array() as $id =>$responsive) {
 
 
		$option["single_product_attributes_value_space{$id}"]= 
		[
			"name"					=> __('Value Space','visual-builder'),
			"type"					=> "size",
			"unit"					=> [''=>'px','em'=>'em','%'=>'%' ],
			"range"					=>  true,
			"max"					=>  '100',
			"range_em"				=>  true,
			"max_em"				=>  '10',
			"step_em"				=>  '0.1',
			"range_%"				=>  true,
			"max_%"					=>  '200',
			"step_%"				=>  '1',
   			"group"					=>  __('Attributes Style','visual-builder'),
			"size_picker"			=> "space_size",
			"responsive"			=> $responsive,
			"preview"				=>true,
  		];	
			 			
		 
	}
     
	 
	$option['attributes_between_border']=
	[
 		"name"					=>  __('Between Border','visual-builder'),
  		"type"					=> "popover",
		"preview"				=> 	true,
		"side_full_width"		=> 	true,
  		"or_fold"				=>['none_line'=>'attributes_layout'],
 		"options"				=>  'border_mini',
  	];	
 	if(vb_element_default('single_product_attributes_layout')=='none_line'){
		$option["attributes_between_border"]['or_fold']['']=['attributes_layout'];
	}
	
	$option["attributes_box_style"]= 
	[
		"name"					=> __('Box Style','visual-builder'),
  		"type"					=> "toggle",
  		"icon"					=>'vb_icn_style',
  		"preview"				=>true,
  		"prefix"				=>'attributes_',
  		"or_fold"				=>['boxed'=>'attributes_layout'],
		"group"					=>  __('Attributes Style','visual-builder'),
  		"options"				=>'box_normal_mini_style',
 		
   	];	 
 	if(vb_element_default('single_product_attributes_layout')=='boxed'){
		$option["attributes_box_style"]['or_fold']['']=['attributes_layout'];
	}
 
	$option['element']=
	[
  		"type"					=> "total_control",
		"preview"				=> 	true,
  		"options"				=> "element", 
  	];	
	 
	$global['single_product_attributes']['options']=$option;
     return $global;
} 
}
 
 /*************************************************************************************************************************************************************************
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
 																		Single Product Additional Information Preview
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
**************************************************************************************************************************************************************************/
if( ! function_exists( 'vb_single_product_attributes_preview' ) ) {
add_filter('vb_element_preview_single_product_attributes', 'vb_single_product_attributes_preview');
 function vb_single_product_attributes_preview( $args=array() ) {
	extract(vb_extract($args)); 
 	$data=is_array($data)?$data:array(); 
	
	wp_reset_postdata();
	$data=is_array($data)?$data:array();
	 vb_woocommerce_template_single_attributes_preview($data);
	wp_reset_postdata();
	 
 
}
}
  
   /*************************************************************************************************************************************************************************
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
 																		Single Product Additional Information Config
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
**************************************************************************************************************************************************************************/
if( ! function_exists( 'vb_single_product_attributes_config' ) ) {
add_filter('vb_element_single_product_attributes', 'vb_single_product_attributes_config');
 function vb_single_product_attributes_config( $args=array() ) {
	extract(vb_extract($args)); 	
	$data=is_array($data)?$data:array();
	
	wp_reset_postdata();
	 vb_woocommerce_template_single_attributes($data);
	
	wp_reset_postdata();
}
}
  
/*************************************************************************************************************************************************************************
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
 																		Single Product Additional Information Css
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
**************************************************************************************************************************************************************************/
if( ! function_exists( 'vb_single_product_attributes_css' ) ) {
add_filter('vb_element_css_single_product_attributes', 'vb_single_product_attributes_css');
 function  vb_single_product_attributes_css( $args=array() ) {
	extract(vb_extract($args));
	$css='';
 	 
	$wrapper=$wrapper.' .vb-el-'.$key.' *';

	$css='';
	$item_css=''; 
	$item_css.=vb_var('--vb-attr-col',$data,'column'.$responsive); 
	$item_css.=vb_style_css('--vb-label',$data,'label',$responsive); 

	$item_css.=vb_var_direction_align('--vb-attr','var(--vb-attr-ag,var(--vb-attr-wrap-ag,start))','var(--vb-attr-ag-ver,center)',$data,'attributes');
	if(vb_empty($data,'attributes_direction')=='row'){
	$item_css.='--vb-attr-colon-display:inline-block;'; 
	}elseif(vb_empty($data,'attributes_direction')=='column'){
	$item_css.='--vb-attr-colon-display:none;'; 
	}
 	$item_css.=vb_style_css('--vb-attr',$data,'attributes',$responsive); 
 	$item_css.=vb_var('--vb-attr-name-cr',$data,'attributes_name_color'.$responsive); 
	$item_css.=vb_var('--vb-attr-value-cr',$data,'attributes_value_color'.$responsive); 
	$item_css.=vb_var_typography('--vb-attr-name',$data, 'attributes_name_typography',$responsive);
	$item_css.=vb_var_typography('--vb-attr-value',$data, 'attributes_value_typography',$responsive);
	$item_css.=vb_var_size('--vb-attr-value-sp',$data,'attributes_value_space'.$responsive,'px');
	$css.=vb_item_css($wrapper,$item_css);
	return $css;
 
} 
}
 /*************************************************************************************************************************************************************************
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
 																		Single Product Additional Information Style
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
**************************************************************************************************************************************************************************/
if( ! function_exists( 'vb_single_product_attributes_style' ) ) {
add_filter('vb_element_style_single_product_attributes', 'vb_single_product_attributes_style');
function  vb_single_product_attributes_style( $args=array() ) {
	extract(vb_extract($args));
  	$style=array();
 	$style=vb_style_fontfamily($style,$data,'label_typography','font_family');
	$style=vb_style_fontfamily($style,$data,'attributes_name_typography','font_family');
	$style=vb_style_fontfamily($style,$data,'attributes_value_typography','font_family');

 	return $style;

} 
}
/*************************************************************************************************************************************************************************
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
 																		Preview Single Product Additional Information Style js
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
**************************************************************************************************************************************************************************/
if( ! function_exists( 'vb_preview_single_product_attributes' ) ) {
add_action('vb_preview_main_element','vb_preview_single_product_attributes');
function  vb_preview_single_product_attributes() {
	?>
	<script type="text/javascript" >
	
 	jQuery(document).ready(function($) {
		vb_preview_element_css['single_product_attributes'] = function($object_args){
			var $args =Object.assign({}, $object_args);
 			var $key =$args.key;
			var $wrapper =$args.wrapper+' .vb-el-'+$key+' *';
			var $data =$args.data;
			var $responsive =$args.responsive;
			
 			var $css='';
			var $item_css='';
			$item_css+=vb_var('--vb-attr-col',$data,'column'+$responsive); 
			$item_css+=vb_style_css('--vb-label',$data,'label',$responsive); 
			$item_css+=vb_var_direction_align('--vb-attr','var(--vb-attr-ag,var(--dt-ag))','var(--vb-attr-ag-ver,center)',$data,'attributes');
			if(vb_empty($data,'attributes_direction')=='row'){
			$item_css+='--vb-attr-colon-display:inline-block;'; 
			}else if(vb_empty($data,'attributes_direction')=='column'){
			$item_css+='--vb-attr-colon-display:none;'; 
			}
 			$item_css+=vb_style_css('--vb-attr',$data,'attributes',$responsive); 
			$item_css+=vb_var('--vb-attr-name-cr',$data,'attributes_name_color'+$responsive); 
			$item_css+=vb_var('--vb-attr-value-cr',$data,'attributes_value_color'+$responsive); 
  			$item_css+=vb_var_typography('--vb-attr-name',$data, 'attributes_name_typography',$responsive);
  			$item_css+=vb_var_typography('--vb-attr-value',$data, 'attributes_value_typography',$responsive);
			$item_css+=vb_var_size('--vb-attr-value-sp',$data,'attributes_value_space'+$responsive,'px');
 			$css+=vb_item_css($wrapper,$item_css);
 			return vb_isset($css);
		 
  		};
		 
		vb_preview_element_style['single_product_attributes'] = function($object_args){
			var $args =Object.assign({}, $object_args);
			var $key =$args.key;
 			var $data =$args.data;
 			var $style = {};
			
		 	$style=vb_style_fontfamily($style,$data,'label_typography','font_family');
		
			$style=vb_style_fontfamily($style,$data,'attributes_name_typography','font_family');
			$style=vb_style_fontfamily($style,$data,'attributes_value_typography','font_family');
			return vb_isset($style);
		 
 		};
 	  
	});
	     
	   
	</script>
	<?php
}
}