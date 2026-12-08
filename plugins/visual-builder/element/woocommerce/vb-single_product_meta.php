<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit; // Exit if accessed directly.
}
/*************************************************************************************************************************************************************************
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
																Single Product Meta Options
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
**************************************************************************************************************************************************************************/  
if( ! function_exists( 'vb_single_product_meta_options' ) ) {
add_filter('vb_element_options_vb_single_product', 'vb_single_product_meta_options');
function vb_single_product_meta_options($global) {
 	 
	$global['single_product_meta'] = 
	[
		'name'					=> 	__('Product Meta','visual-builder'),
 		'img'					=>  VISUALBUILDER_DIR.'framework/assets/image/element/product/single_product_meta.png',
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
	
	$default=array(
		'l'.wp_rand(100000000, 999999999)	=>  array( 
 			'type' =>  'product_sku',
		),
		'l'.wp_rand(100000000, 999999999)	=> array( 
		  			'type' =>  'product_cat',
		),
		'l'.wp_rand(100000000, 999999999)	=> array( 
		  			'type' =>  'product_tag',
		), 	
		'l'.wp_rand(100000000, 999999999)	=> array( 
		  			'type' =>  'product_brand',
		), 	
	 	
			 
	);	 
	
	
  	$product_meta['type']=
	[
		"name"					=> __('Type','visual-builder'),
   		"type"					=> "radio",
   		"default"				=> "product_cat",
		"options"				=> array(
 										'product_cat'		=>__('Category','visual-builder'),
										'product_tag'		=>__('Tag','visual-builder'),
  										'product_brand'		=>__('Brand','visual-builder'),
  										'product_sku'		=>__('SKU','visual-builder'),
 									),
 	];
 
	
	/*************************************************************************************************************************************************************************
																	Category Meta Options
	**************************************************************************************************************************************************************************/ 

	
	$product_meta['product_cat_label_type']=
	[
		"name"					=> __('Label','visual-builder'),
   		"type"					=> "radio",
   		"child_or_fold"			=> array("product_cat"=>"type"),
  		"default"				=>  vb_element_default('product_cat_label_type'),
      	"options"				=> array(
 										"hide" 			=> __('Hide','visual-builder'),
 										"text" 				=> __('Show','visual-builder'),
  									),
  	];
 
 	$product_meta['product_cat_label_text']=
	[
		"name"					=> __('Singular Label Text','visual-builder'),
   		"child_or_fold"				=>  array("text"  => "product_cat_label_type"),
    	"type"					=> "text",
   		"input_width"			=> "100%",
  		"placeholder"			=>  vb_translate_default('category'),
   	];
	
 	$product_meta['product_cat_plural_label_text']=
	[
		"name"					=> __('Plural Label Text','visual-builder'),
   		"child_or_fold"				=>  array("text"  => "product_cat_label_type"),
    	"type"					=> "text",
   		"input_width"			=> "100%",
  		"placeholder"			=>  vb_translate_default('categories'),
   	];
	
	/*************************************************************************************************************************************************************************
																	Tags Meta Options
	**************************************************************************************************************************************************************************/ 
	$product_meta['product_tag_label_type']=
	[
		"name"					=> __('Label','visual-builder'),
   		"type"					=> "radio",
   		"child_or_fold"			=> array("product_tag"=>"type"),
  		"default"				=>  vb_element_default('product_tag_label_type'),
      	"options"				=> array(
 										"hide" 			=> __('Hide','visual-builder'),
 										"text" 				=> __('Show','visual-builder'),
  									),
  	];
 	$product_meta['product_tag_label_text']=
	[
		"name"					=> __('Singular Label Text','visual-builder'),
   		"child_or_fold"				=>  array("text"  => "product_tag_label_type"),
    	"type"					=> "text",
   		"input_width"			=> "100%",
  		"placeholder"			=>  vb_translate_default('tag'),
   	];
	
 	$product_meta['product_tag_plural_label_text']=
	[
		"name"					=> __('Plural Label Text','visual-builder'),
   		"child_or_fold"				=>  array("text"  => "product_tag_label_type"),
    	"type"					=> "text",
   		"input_width"			=> "100%",
  		"placeholder"			=>  vb_translate_default('tags'),
   	];
		
	/*************************************************************************************************************************************************************************
																	Brands Meta Options
	**************************************************************************************************************************************************************************/ 

	$product_meta['product_brand_label_type']=
	[
		"name"					=> __('Label','visual-builder'),
   		"type"					=> "radio",
   		"child_or_fold"			=> array("product_brand"=>"type"),
  		"default"				=>  vb_element_default('product_brand_label_type'),
      	"options"				=> array(
 										"hide" 			=> __('Hide','visual-builder'),
 										"text" 				=> __('Show','visual-builder'),
  									),
  	];

 	$product_meta['product_brand_label_text']=
	[
		"name"					=> __('Singular Label Text','visual-builder'),
   		"child_or_fold"			=>  array("text"  => "product_brand_label_type"),
    	"type"					=> "text",
   		"input_width"			=> "100%",
  		"placeholder"			=>  vb_translate_default('brand'),
   	];
	
 	$product_meta['product_brand_plural_label_text']=
	[
		"name"					=> __('Plural Label Text','visual-builder'),
   		"child_or_fold"			=>  array("text"  => "product_brand_label_type"),
    	"type"					=> "text",
   		"input_width"			=> "100%",
  		"placeholder"			=>  vb_translate_default('brands'),
   	];
	/*************************************************************************************************************************************************************************
																	SKU Meta Options
	**************************************************************************************************************************************************************************/ 


	$product_meta['product_sku_label_type']=
	[
		"name"					=> __('Label','visual-builder'),
   		"type"					=> "radio",
   		"child_or_fold"			=> array("product_sku"=>"type"),
  		"default"				=>  vb_element_default('product_sku_label_type'),
      	"options"				=> array(
 										"hide" 			=> __('Hide','visual-builder'),
 										"text" 				=> __('Show','visual-builder'),
  									),
  	];
 	$product_meta['product_sku_label_text']=
	[
		"name"					=> __('Label Text','visual-builder'),
   		"child_or_fold"			=>  array("text"  => "product_sku_label_type"),
    	"type"					=> "text",
   		"input_width"			=> "100%",
  		"placeholder"			=>  vb_translate_default('sku'),
   	];
	
 	$product_meta['sku_missing_text']=
	[
		"name"					=> __('SkMissing Text','visual-builder'),
   		"child_or_fold"			=>  array("product_sku"  => "type"),
    	"type"					=> "text",
   		"input_width"			=> "100%",
  		"placeholder"			=>  __( 'N/A', 'woocommerce' ),
   	]; 
	
	$product_meta['icon_type']=
	[
		"name"					=> __('Icon Type','visual-builder'),
   		"type"					=> "radio",
  		"default"				=> 'none',
    	"options"				 => array(
 											"none"	=>	__('None','visual-builder'),
											"icon"	=>	__('Icon','visual-builder'),
										 ),
  	];
	

	$product_meta['icon']=
	[
		"name"					=> __('Icon','visual-builder'),
   		"type"					=> "icon",
   		"child_or_fold"			=> array("icon"=>"icon_type"),
  	]; 
 
 
   	$product_meta['taxonomy_separator']= [
		"name"					=> __('Separator Between','visual-builder'),
   		"type"					=> "radio",
   		"child_or_unfold"		=> array("product_sku"=>"type" ),
		"options"				=>  vb_separator_options([],true),	
  
  	]; 

   
 
 	$option['meta']=
	[
		"name"					=> __('Meta Data','visual-builder'),
   		"type"					=> "list",
   		"full_width"			=> true,
   		"preview_title"			=> 'type',
   		"or_unfold"				=> "template",
   		"options"				=> $product_meta,
   		"default"				=> $default,
		 
 	];	 
	/*************************************************************************************************************************************************************************
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
 																	Layout
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
**************************************************************************************************************************************************************************/
		$option['tab_group'][__('Meta Style','visual-builder')]=
		[
				"or_unfold"		=> 'template',
	
		];			
		
		$option['taxonomy_display']=
		[
			"name"					=> __('View','visual-builder'),
			"type"					=> "radio",
 			"group"					=>  __('Meta Style','visual-builder'),
 			"default"					=>  'stacked',
			"options"				=>   array(
 											'stacked'	=>__('Stacked','visual-builder'),
											'table'		=>__('Table','visual-builder'),
										),
		];
    

		$option['taxonomy_align']=
		[
			"name"					=> __('Alignment','visual-builder'),
			"type"					=> "choose",
			"preview"				=> true,
			"group"					=>  __('Meta Style','visual-builder'),
			"options"				=>   'align_between',
			"or_unfold"				=>   array('table'=>'taxonomy_display'),
		];
	foreach (vb_repsonsive_array() as $id =>$responsive) {
		$option['meta_between'.$id]=
		[
				"name"					=> __('Space Between','visual-builder'),
				"type"					=> "number",
				"preview"				=> true,
				"unit"					=> 'px',
				"responsive"			=> $responsive,
				"group"					=>  __('Meta Style','visual-builder'),
				"range"					=> true,
				"max"					=> '100',
			"size_picker"		 	=>  'space_size',
	
		];	
		$option['meta_between_border']=
		[
			"name"					=>  __('Between Border','visual-builder'),
			"type"					=> "popover",
			"preview"				=> 	true,
			"side_full_width"		=> 	true,
			"group"					=>  __('Meta Style','visual-builder'),
			
			"options"				=> "border_mini", 
	 
		];		
			 
	 }
	/*************************************************************************************************************************************************************************
																	Label
	**************************************************************************************************************************************************************************/ 
	$option['tab_group'][__('Label Style','visual-builder')]=
	[
		"or_unfold"		=> 'template',
	
	];			
	$option['label_style_heading']= 
	[
		"name"					=> __('Label Style','visual-builder'),
		"type"					=> "heading",
		"group"					=> __('Label Style','visual-builder'),
	]; 	
	foreach (vb_repsonsive_array() as $id =>$responsive) {	
	$option['label_width'.$id]= 
	[
		"name"					=> __('Label Width','visual-builder'),
		"type"					=> "size",
		"unit"					=> [''=>'px','em'=>'em','%'=>'%' ],
		"range"					=>  true,
		"max"					=>  '500',
		"range_em"				=>  true,
		"max_em"				=>  '10',
		"step_em"				=>  '0.1',
		"range_%"				=>  true,
		"max_%"					=>  '100',
		"step_%"				=>  '1',
		"or_fold"				=>   array('table'=>'taxonomy_display'),

		"group"					=> __('Label Style','visual-builder'),
		"responsive"			=> $responsive,
		"preview"				=>true,
	]; 
	}
	
	$option['label_style']=
	[
			"name"					=> __('Label Style','visual-builder'),
			"type"					=> "total_control",
			"group"					=> __('Label Style','visual-builder'),
			"prefix"				=> 'label_',
			"options"				=> 'button_normal_style',
			"remove_options"		=> array(
									
											'label_align',
											'label_between',
											'label_style_end',
  											'label_icon_position', 
  											'label_typography_second', 
										),
	 
										
 	];
	$option['tab_group'][__('Value Style','visual-builder')]=
	[
		"or_unfold"		=> 'template',
	
	];	
	$option['taxonomy_style']=
	[
			"name"					=> __('Value Style','visual-builder'),
			"type"					=> "total_control",
			"group"					=> __('Value Style','visual-builder'),
			"prefix"				=> 'taxonomy_',
			"options"				=> 'button_style',
			"remove_options"		=> array(
									
											'taxonomy_space',
											'taxonomy_align',
   											'taxonomy_icon_color', 
 											'taxonomy_icon_hover_color', 
 											'taxonomy_icon_position', 
 											'taxonomy_icon_size', 
 											'taxonomy_icon_space', 
  											'taxonomy_typography_second', 
										),
										
  	]; 
	   		
	
	$option['element']=
	[
  		"type"					=> "total_control",
		"preview"				=> 	true,
  		"options"				=> "element", 
  	];	
	 
	$global['single_product_meta']['options']=$option;
     return $global;
} 
}
 
 /*************************************************************************************************************************************************************************
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
 																		Single product rating Preview
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
**************************************************************************************************************************************************************************/
if( ! function_exists( 'vb_single_product_meta_preview' ) ) {
add_filter('vb_element_preview_single_product_meta', 'vb_single_product_meta_preview');
 function vb_single_product_meta_preview( $args=array() ) {
	extract(vb_extract($args)); 
 	$data=is_array($data)?$data:array(); 
	
	wp_reset_postdata();
   	 if(vb_empty($data,'template')==='default'){
		$product =vb_get_first_product();
 		 if(function_exists( 'woocommerce_template_single_meta' )  && !empty($product)) {
 			 woocommerce_template_single_meta();
		 }
	 }else{
		 vb_woocommerce_template_single_meta_preview($data);
 	 }
	
	wp_reset_postdata();	
 
}
}
  
   /*************************************************************************************************************************************************************************
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
 																		Single product rating Config
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
**************************************************************************************************************************************************************************/
if( ! function_exists( 'vb_single_product_meta_config' ) ) {
add_filter('vb_element_single_product_meta', 'vb_single_product_meta_config');
 function vb_single_product_meta_config( $args=array() ) {
	extract(vb_extract($args)); 	
	$data=is_array($data)?$data:array();
 	
	wp_reset_postdata();	
	 if(vb_empty($data,'template')==='default'){		 
		 if(function_exists( 'woocommerce_template_single_meta' )) {
 			 woocommerce_template_single_meta();
		 }
	 }else{
		 vb_woocommerce_template_single_meta($data);
 	 }	
  	
	wp_reset_postdata();	
}
}
  
/*************************************************************************************************************************************************************************
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
 																		Single product rating Css
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
**************************************************************************************************************************************************************************/
if( ! function_exists( 'vb_single_product_meta_css' ) ) {
add_filter('vb_element_css_single_product_meta', 'vb_single_product_meta_css');
 function  vb_single_product_meta_css( $args=array() ) {
	extract(vb_extract($args));
	$css='';
 	 
	$wrapper=$wrapper.' .vb-el-'.$key.' *';

	$css='';
	$item_css=''; 
	$item_css.=vb_var_unit('--vb-meta-gap',$data,'meta_between'.$responsive,'px');
	$item_css.=vb_var_between_border('--vb-meta-bw',$data,'meta_between_border');
	$item_css.=vb_style_css('--vb-label',$data,'label',$responsive,'','px','px'); 
	$item_css.=vb_style_css('--vb-taxonomy',$data,'taxonomy',$responsive); 
	$item_css.=vb_var('--vb-taxonomy-ag',$data,'taxonomy_align'.$responsive); 
	$item_css.=vb_var_align_display('--vb-taxonomy',$data,'taxonomy_align'.$responsive);  
	
   	$css.=vb_item_css($wrapper,$item_css);
    
	return $css;
 
} 
}
 /*************************************************************************************************************************************************************************
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
 																		Single product rating Style
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
**************************************************************************************************************************************************************************/
if( ! function_exists( 'vb_single_product_meta_style' ) ) {
add_filter('vb_element_style_single_product_meta', 'vb_single_product_meta_style');
function  vb_single_product_meta_style( $args=array() ) {
	extract(vb_extract($args));
  	$style=array();
	if(!empty($data['meta'])){
 	foreach($data['meta'] as $value){
   		$style=vb_icon_fontfamily($style,$value,'icon');
 	}
	}	
	$style=vb_style_fontfamily($style,$data,'taxonomy_typography','font_family');
	$style=vb_style_fontfamily($style,$data,'label_typography','font_family');
  	return $style;
} 
}
/*************************************************************************************************************************************************************************
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
 																		Perview Single product rating
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
**************************************************************************************************************************************************************************/
 if( ! function_exists( 'vb_preview_single_product_meta' ) ) {
add_action('vb_preview_main_element','vb_preview_single_product_meta');
function  vb_preview_single_product_meta() {
	?>
	<script type="text/javascript" >
	
 	jQuery(document).ready(function($) {
		vb_preview_element_css['single_product_meta'] = function($object_args){
			var $args =Object.assign({}, $object_args);
 			var $key =$args.key;
			var $wrapper =$args.wrapper+' .vb-el-'+$key+' *';
			var $data =$args.data;
			var $responsive =$args.responsive;
 			var $css='';
			var $item_css='';
							 
			$item_css+=vb_var_unit('--vb-meta-gap',$data,'meta_between'+$responsive,'px');
	 		$item_css+=vb_var_between_border('--vb-meta-bw',$data,'meta_between_border');
 			$item_css+=vb_style_css('--vb-label',$data,'label',$responsive,'','px','px');
			$item_css+=vb_style_css('--vb-taxonomy',$data,'taxonomy',$responsive); 
			$item_css+=vb_var('--vb-taxonomy-ag',$data,'taxonomy_align'+$responsive); 
			$item_css+=vb_var_align_display('--vb-taxonomy',$data,'taxonomy_align'+$responsive);  
		 
  			$css+=vb_item_css($wrapper,$item_css);
			if(vb_empty($data,'template')!=='default'){
   				return $css;
			}else{
				return '';
			}
  		};
		 
		vb_preview_element_style['single_product_meta'] = function($object_args){
			var $args =Object.assign({}, $object_args);
			var $key =$args.key;
 			var $data =$args.data;
 			var $style = {};
			if(vb_empty($data,'meta')){			
			jQuery.each($data.tabs, function ($id, $data) {
				$style=vb_icon_fontfamily($style,$data,'icon');
			});	
			}
			$style=vb_style_fontfamily($style,$data,'taxonomy_typography','font_family');
			$style=vb_style_fontfamily($style,$data,'label_typography','font_family');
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