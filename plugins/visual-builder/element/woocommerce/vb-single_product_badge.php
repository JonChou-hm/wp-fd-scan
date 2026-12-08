<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit; // Exit if accessed directly.
}
/*************************************************************************************************************************************************************************
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
 																	Image Slider Options
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
**************************************************************************************************************************************************************************/  
if( ! function_exists( 'vb_single_product_badge_options' ) ) {
add_filter('vb_element_options_vb_single_product', 'vb_single_product_badge_options');
function vb_single_product_badge_options($global) {
 	
	
	$global['single_product_badge'] = 
	[
		'name'					=> 	esc_html__('Product Badges','visual-builder'),
 		'img'					=>  VISUALBUILDER_DIR.'framework/assets/image/element/single_product_badge.png',
 		'type'					=>  'element',
		'group'					=>__( 'Single Product', 'visual-builder' ), 
   	]; 
 	$option=[];
	 
 
 
	/*****************************************************************************************************************************************************	
																	 Sade Badge
	*///////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////
  	$option['sale_type']=
	[
		'name'					=> __('Sale Badge','visual-builder'),
		'type'					=> 'radio',
		'default'				=> '',
		'none'					=> 'hide',
		'options'				=> array(
										''				=> __('Default','visual-builder'),
										'percentage'	=> __('Percentage','visual-builder'),
										'text'			=> __('Sale / Custom Text','visual-builder'),
										'hide'			=> __('Hide','visual-builder'),
									),
				
	];	
	 
 	$option['sale_text']=
	[
		"name"					=> __('Custom "Sale" Text','visual-builder'),
		"type"					=> "text",
		"or_fold"				 => ['text'=>'sale_type'],
		'input_width'			=> '100%',
		"placeholder"			=> vb_translate_default('sale'),
	];
 
	/*****************************************************************************************************************************************************	
																	 Featured
	*///////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////
	$option['featured_type']=
	[
		'name'					=> __('Featured Badge','visual-builder'),
		'type'					=> 'radio',
		'default'				=>  '',
		'none'					=> 'hide',
		'options'				=> array(
										''	=> __('Default','visual-builder'),
										'text'=> __('Show / Custom Text','visual-builder'),
										'hide'=> __('Hide','visual-builder'),
									),
								
	];	
 
	$option['featured_text']=
	[
		"name"					=> __('Custom "Featured" Text','visual-builder'),
		"type"					=> "text",
		"or_fold"				=> array('text'=>'featured_type'),
		'input_width'			=> '100%',
		"placeholder"			=> vb_translate_default('featured'),
	];		
 		
	/*****************************************************************************************************************************************************	
																	 Coming Soon
	*///////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////
 
	$option['comingsoon_type']=
	[
		'name'					=> __('Coming Soon Badge','visual-builder'),
		'type'					=> 'radio',
		'default'				=>  '',
		'none'					=> 'hide',
		'options'				=> array(
										''	=> __('Default','visual-builder'),
										'text'=> __('Show / Custom Text','visual-builder'),
										'hide'=> __('Hide','visual-builder'),
									),
								
	];	
 
	$option['comingsoon_text']=
	[
		"name"					=> __('Custom "Coming Soon" Text','visual-builder'),
		"type"					=> "text",
		"or_fold"				=> array('text'=>'comingsoon_type'),
		'input_width'			=> '100%',
		"placeholder"			=> vb_translate_default('comingsoon'),
	];		
 		
	/*****************************************************************************************************************************************************	
																	 Coming Soon
	*///////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////

 
	$option['custom_badge']=
	[
		'name'					=> __('Custom Badge','visual-builder'),
		'type'					=> 'radio',
		'default'				=>  '',
		'none'					=> 'hide',
		'options'				=> array(
										''	=> __('Default','visual-builder'),
										'show'=> __('Show','visual-builder'),
										'hide'=> __('Hide','visual-builder'),
									),
								
	];	
    
	/*****************************************************************************************************************************************************
	******************************************************************************************************************************************************
	
																		Badge Style
																			
	*////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////// 
	$option['badge_style']=
	[
		"name"					=>  __('Badges Style','visual-builder'),	
		"type"					=> "total_control",
		"preview"				=> 	true,
		"group"					=>  __('Content Style','visual-builder'),
		"options"				=> "product_badge_style", 
		"remove_options"				=> ['badge_style_heading'], 
	];	

 	$option['badge_style']['or_fold']=[
																				['percentage'=>'sale_type','text'=>'sale_type'],
																				['text'=>'featured_type'],
																				['text'=>'comingsoon_type'],
 																				['show'=>'custom_badge']
																			];
		
			
   	$option['badge_style']['change_options']['sale_style']['or_fold']= ['percentage'=>'sale_type','text'=>'sale_type'];
   	$option['badge_style']['change_options']['sale_style']['remove_options']= ['sale_position'];
		
	if(vb_element_default('single_product_sale_type','product_sale_type')!=='hide'){
	
		$option['badge_style']['or_fold'][0]= ['hide!'=>'sale_type'];	
   		$option['badge_style']['change_options']['sale_style']['or_fold']=['hide!'=>'sale_type'];	
  	}  
   	$option['badge_style']['change_options']['featured_style']['remove_options']= ['featured_position'];
  	$option['badge_style']['change_options']['featured_style']['or_fold']= ['text'=>'featured_type'];	
	
  	if(vb_element_default('single_product_featured_type','product_featured_type')!=='hide'){
		$option['badge_style']['change_options']['featured_style']['or_fold'][1]= ['hide!'=>'featured_type'];	
   		$option['badge_style']['change_options']['featured_style']['or_fold']=['hide!'=>'featured_type'];	
 	}
	
   	$option['badge_style']['change_options']['comingsoon_style']['remove_options']= ['comingsoon_position'];
 	$option['badge_style']['change_options']['comingsoon_style']['or_fold']= ['text'=>'comingsoon_type'];	
 	if(vb_element_default('single_product_comingsoon_type','product_comingsoon_type')!=='hide'){
		$option['badge_style']['or_fold'][2]= ['hide!'=>'comingsoon_type'];	
   		$option['badge_style']['change_options']['comingsoon_style']['or_fold']=['hide!'=>'comingsoon_type'];	
 	}
   	$option['badge_style']['change_options']['custom_badge_style']['remove_options']= ['custom_badge_position'];
 	$option['badge_style']['change_options']['custom_badge_style']['or_fold']= ['show'=>'custom_badge'];	
 	if(vb_element_default('single_product_custom_badge','product_custom_badge')!=='hide'){
 		$option['badge_style']['or_fold'][4]= ['hide!'=>'custom_badge'];	
 		$option['badge_style']['change_options']['custom_badge_style']['or_fold']['hide!']='custom_badge';
 	}  
 	
 	/********************************************* Element ***********************************************/
	$option['element']=
	[
  		"type"					=> "total_control",
		"preview"				=> 	true,
  		"options"				=> "element", 
  	];
	$global['single_product_badge']['options']=$option;
     return $global;
} 
}
 /*************************************************************************************************************************************************************************
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
 																	Single product Excerpt Preview
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
**************************************************************************************************************************************************************************/  
if( ! function_exists( 'vb_single_product_badge_preview' ) ) {
add_filter('vb_element_preview_single_product_badge', 'vb_single_product_badge_preview');
 function vb_single_product_badge_preview( $args=array() ) {
	extract(vb_extract($args)); 
 	$data=is_array($data)?$data:array();
	
 
 	vb_product_details_badge('details','single_',true);
 	
	wp_reset_postdata();	
}
}

 /*************************************************************************************************************************************************************************
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
 																		Image Slider Config
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
**************************************************************************************************************************************************************************/
 
if( ! function_exists( 'vb_single_product_badge_config' ) ) {
add_filter('vb_element_single_product_badge', 'vb_single_product_badge_config');
function  vb_single_product_badge_config( $args=array() ) {
 
	extract(vb_extract($args));
  	$data=is_array($data)?$data:array();
	
 	vb_product_details_badge('details','single_');
 
	wp_reset_postdata();
     
}
}

 

 /*************************************************************************************************************************************************************************
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
 																		Image Slider Css
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
**************************************************************************************************************************************************************************/
if( ! function_exists( 'vb_single_product_badge_css' ) ) {
add_filter('vb_element_css_single_product_badge', 'vb_single_product_badge_css');
function  vb_single_product_badge_css( $args=array() ) {
	extract(vb_extract($args));
 
	$wrapper=$wrapper.' .vb-el-'.$key.' *';
 
	$css='';
  	$item_css =vb_product_badge_css($data,$responsive); 
 	$css.=vb_item_css($wrapper,$item_css);
	return $css;
 
} 
}
 /*************************************************************************************************************************************************************************
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
 																		Single product add_to_cart Style
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
**************************************************************************************************************************************************************************/
if( ! function_exists( 'vb_single_product_badge_style' ) ) {
add_filter('vb_element_style_single_product_badge', 'vb_single_product_badge_style');
function  vb_single_product_badge_style( $args=array() ) {
	extract(vb_extract($args));
  	$style=array();
  	$style=vb_style_fontfamily($style,$data,'badge_typography','font_family'); 
		 
		 
	return $style;
	 
	
} 
}
  /*************************************************************************************************************************************************************************
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
 																		Preview Image Slider
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
**************************************************************************************************************************************************************************/
if( ! function_exists( 'vb_preview_single_product_badge' ) ) {
add_action('vb_preview_main_element','vb_preview_single_product_badge');
function  vb_preview_single_product_badge() {
	?>
	<script type="text/javascript" > 
 	jQuery(document).ready(function($) {
		vb_preview_element_css['single_product_badge'] = function($object_args){
			var $args =Object.assign({}, $object_args);

			var $key =$args.key;
			var $wrapper =$args.wrapper+' .vb-el-'+$key+' *';
			var $data =$args.data;
			var $responsive =$args.responsive;
			
 			var $css='';
			var $item_css='';
		  	$item_css+=vb_product_badge_css($data,$responsive); 
 			$css+=vb_item_css($wrapper,$item_css);
 		 
			return vb_isset($css);
			 
		
		};
		 
			 
		vb_preview_element_style['single_product_badge'] = function($object_args){
			var $args =Object.assign({}, $object_args);
			var $key =$args.key;
 			var $data =$args.data;
 			var $style = {};
 			$style=vb_style_fontfamily($style,$data,'badge_typography','font_family'); 
			
 				return vb_isset($style);
			 
  		};
 	   
	 }); 
 
	</script>
	<?php
 
}
 
}