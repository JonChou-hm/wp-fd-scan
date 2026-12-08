<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit; // Exit if accessed directly.
}
/*************************************************************************************************************************************************************************
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
 																	Single Add To Cart Options
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
**************************************************************************************************************************************************************************/  
if( ! function_exists( 'vb_product_add_to_cart_options' ) ) {
add_filter('vb_element_options_vb_single_product', 'vb_single_product_add_to_cart_options');
function vb_single_product_add_to_cart_options($global) {
 	 
	$global['single_product_add_to_cart'] = 
	[
		'name'					=> 	__('Add To Cart','visual-builder'),
 		'img'					=>  VISUALBUILDER_DIR.'framework/assets/image/element/product/single_product_add_to_cart.png',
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
	


	$option['template_start']=
	[
   		"type"					=> "start",
    		"or_unfold"				=> 'template',
 
	];	  
	$option['preview']=
	[
 		"name"					=>  __('Preview to Show','visual-builder'),
  		"type"					=> "radio",
  		"default"				=> "simple",
  		"options"				=> array(
										"simple"   	=>  __('Simple','visual-builder'),
										"grouped"   	=>  __('Grouped','visual-builder'),
										"variable"   	=>  __('Variable','visual-builder'),
										"external"   	=>  __('External','visual-builder'),
 									)
	];	  
	
  	$option['icon_type']=
	[
		"name"					=> __('Icon Type','visual-builder'),
   		"type"					=> "radio",
   		"or_unfold"				=> 'template',
      	"options"				=> array(
		
 										"" 			=> __('Default','visual-builder'),
 										"none" 			=> __('None','visual-builder'),
 										"icon"			=> __('Icon','visual-builder'),
  									),
   	];
  
 
 	$option['icon']=
	[
		"name"					=> __('Icon','visual-builder'),
   		"type"					=> "icon",
 		"or_fold"				=>  array("icon"  => "icon_type"),
	];	
	if(vb_element_default('single_product_addcart_icon')=='icon'){
		$option['icon']['or_fold']['']="icon_type";
	}

	$option['template_end']=
	[
   		"type"					=> "end",
  
	];	
	/*************************************************************************************************************************************************************************
  																	Main Color
	 **************************************************************************************************************************************************************************/ 
	$option['tab_group'][__('Add To Cart Layout','visual-builder')]=
	[
	 		"or_unfold"		=> 'template',

	];
	foreach (vb_repsonsive_array() as $id =>$responsive) {
 	$option['add_to_cart_flex_direction'.$id] = [
		"name"					=>  __('Flex Direction','visual-builder'),
		"type"					=> "choose",
		"default"				=> "",
		"responsive"			=> $responsive,
 		"group"					=> __('Add To Cart Layout','visual-builder'),		
  		"preview"				=> true,
		"options"				=>  array( 
										''					=> 'none',		
										'row'				=> 'arrow-right',		
										'column'			=> 'arrow-bottom',
 									),	 		 
	];
	
	$option['add_to_cart_align'.$id]=
	[
		"name"					=> __('Alignment','visual-builder'),
		"type"					=> "choose",
		"preview"				=> true,
		"responsive"			=> $responsive,
		"options"				=>   'align',
 		"group"					=> __('Add To Cart Layout','visual-builder'),		
		
	];

 	$option['add_to_cart_between'.$id]=
	[
		"name"					=> __('Space Between','visual-builder'),
		"type"					=> "number",
		"preview"				=> true,
		"unit"					=> 'px',
		"responsive"			=> $responsive,
		"range"					=> true,
 		"group"					=> __('Add To Cart Layout','visual-builder'),		
 		"max"					=> '100',
		"size_picker"		 	=>  'space_size',

	];	
	
  	}
	
/*************************************************************************************************************************************************************************
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
 																	Button Style
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
**************************************************************************************************************************************************************************/	
	
	$option['tab_group'][__('Add to Cart Style','visual-builder')]=
	[
	 		"or_unfold"		=> 'template',

	];
	$option['addcart_heading']= 
	[
		"name"					=>  __('Add to Cart Style','visual-builder'),
		"type"					=> "heading",
		"group"					=>  __('Add to Cart Style','visual-builder'),
 	];	
 
	
	$option['addcart_style']=
	[
 		"name"					=> __('Add to Cart Button Style','visual-builder'),		
  		"type"					=> "total_control",
		"preview"				=> 	true,
 		"prefix"				=> 	'addcart_',
		"group"					=>  __('Add to Cart Style','visual-builder'),
  		"options"				=> "button_height_style", 
	 	"remove_options"		=>  array(	
										'addcart_style_start',
										'addcart_style_end',
										'addcart_style_heading',
										'addcart_align',
										'addcart_space', 
 										'addcart_between',
										'addcart_icon_position',
										'addcart_typography_second',
									),
  	];	 
	$option['addcart_style']['add_options'][0]['addcart_width']=
	[
		"name"					=> __('Width','visual-builder'),
		"type"					=> "radio",
		"options"				=> array(
									"" 							=> __('Default','visual-builder'),
									"auto"					=> __('auto','visual-builder'),
 									"full"					=> __('Full','visual-builder'), 
 									),
	];	
	 
/*************************************************************************************************************************************************************************
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
 																	Quantity Style
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
**************************************************************************************************************************************************************************/	
	$option['tab_group'][__('Quantity Style','visual-builder')]=
	[
	 		"or_unfold"		=> 'template',

	];
	
	$option['quantity_heading']= 
	[
		"name"					=>  __('Quantity Style','visual-builder'),
		"type"					=> "heading",
 		"group"					=> __('Quantity Style','visual-builder'),		
 	];	
	foreach (vb_repsonsive_array() as $id =>$responsive) {
	$option['quantity_width'.$id]= 
	[
		"name"					=> __('Width','visual-builder'),
		"type"					=> "size",
		"unit"					=> [''=>'px','em'=>'em','%'=>'%' ],
		"range"					=>  true,
		"max"					=>  '500',
		"range_em"				=>  true,
		"max_em"				=>  '10',
		"step_em"				=>  '0.1',
		"range_%"				=>  true,
		"max_%"					=>  '400',
		"step_%"				=>  '1',
 		"group"					=> __('Quantity Style','visual-builder'),		
		"responsive"			=> $responsive,
		"preview"				=>true,
	]; 	
	}
	$option['quantity']=
	[
 		"name"					=> __('Quantity Style','visual-builder'),		
  		"type"					=> "total_control",
		"preview"				=> 	true,
 		"prefix"				=> 	'quantity_',
 		"group"					=> __('Quantity Style','visual-builder'),		
  		"options"				=> "button_height_normal_style", 
	 	"remove_options"		=>  array(	
										'quantity_style_start',
										'quantity_style_end',
										'quantity_align',
										'quantity_style_heading',
										'quantity_space', 
										'quantity_icon_color', 
  										'quantity_between' ,
  										'quantity_padding' ,
  										'quantity_icon_color' ,
  										'quantity_icon_position' ,
  										'quantity_icon_size' ,
   										'quantity_icon_space' ,
   										'quantity_typography_second' ,
										 
									),
 		"change_options"		=>  array(	
										'quantity_background'=>array('type'=>'color'),
										 
									),	
  	];	 	
	
	
/*************************************************************************************************************************************************************************
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
 																	Single product add_to_cart Options
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
**************************************************************************************************************************************************************************/  
	$option['tab_group'][__('Variable Style','visual-builder')]=
	[
	 		"or_unfold"		=> 'template',

	];
	
	$option['variable_style_heading']= 
	[
		"name"					=> __('Variable Style','visual-builder'),
		"type"					=> "heading",
		"group"					=>  __('Variable Style','visual-builder'),
	];	

	foreach (vb_repsonsive_array() as $id =>$responsive) {

		$option['variable_space'.$id]= 
		[
			"name"					=> __('Outer Spacing','visual-builder'),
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
			
			"group"					=>  __('Variable Style','visual-builder'),
			"responsive"			=> $responsive,
			"preview"				=>true,
			"size_picker"		 	=>  'space_size',
		];	
	}
	$option['variable_width']=
	[
		"name"					=> __('Width','visual-builder'),
		"type"					=> "radio",
		"options"				=> array(
									"" 							=> __('Default','visual-builder'),
									"auto"					=> __('auto','visual-builder'),
 									"full"					=> __('Full','visual-builder'), 
 									),
	];	
	foreach (vb_repsonsive_array() as $id =>$responsive) {
	  
		$option['variable_between'.$id]=
		[
			"name"					=> __('Space Between','visual-builder'),
			"type"					=> "number",
			"preview"				=> true,
			"unit"					=> 'px',
			"responsive"			=> $responsive,
			"range"					=> true,
			"group"					=>  __('Variable Style','visual-builder'),
			"max"					=> '100',
			"size_picker"		 	=>  'space_size',
		];	
 
		$option['variable_label_width'.$id]= 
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
			"max_%"					=>  '400',
			"step_%"				=>  '1',
			"group"					=>  __('Variable Style','visual-builder'),
			"responsive"			=> $responsive,
			"preview"				=>true,
		]; 	
 	}
	
	$option['variable_hover']=
	[
 		"type"					=> "hover",
		"preview"				=> true,
		"group"					=> __('Variable Style','visual-builder') ,
		
  		"options"				=> array( 
										'normal'					=> __('Normal','visual-builder'),		
										'hover'					=> __('Hover','visual-builder'),		
  									),	
	];	
	foreach (vb_hover_array() as $id =>$hover) {
		$option['variable_link_'.$id.'color']= 
		[
			"name"					=> __('Link Color','visual-builder'),
			"type"					=> "color",
			"preview"				=> true,
			"group"					=> __('Variable Style','visual-builder') ,
 			"or_fold"				=> array($hover => 'variable_hover') ,
			"color_picker"		 	=>  true,
		]; 
	 
	
	}	
	$option['variable_color']= 
	[
		"name"					=> __('Text Color','visual-builder'),
		"type"					=> "color",
		"group"					=> __('Variable Style','visual-builder') ,
		"color_picker"		 	=>  true,
		"preview"				=> true,
  	];  
	$option['variable_label_color']=
	[
			"name"					=> __('Label Color','visual-builder'),
			"type"					=> "color",
			"preview"				=> true,
			"group"					=> __('Variable Style','visual-builder') ,
			"color_picker"		 	=>  true,
 	];  
	
	$option['variable_highlight_color']=
	[
		"name"					=> __('Highlight Color','visual-builder'),
		"type"					=> "color",
		"preview"				=> true,
		"group"					=> __('Variable Style','visual-builder') ,
			"color_picker"		 	=>  true,
	
 	];
	$option['variable_typography']=
	[
		"name"					=> __('Typography','visual-builder'),
   		"type"					=> "popover",
  		"preview"				=> true,
  		"side_full_width"			=> true,
		"group"					=> __('Variable Style','visual-builder') ,
  		"options"				=> 'typography',
 
  	];	 
	$option['variable_label_typography']=
	[
		"name"					=> __('Label Typography','visual-builder'),
   		"type"					=> "popover",
  		"preview"				=> true,
  		"side_full_width"			=> true,
		"group"					=> __('Variable Style','visual-builder') ,
  		"options"				=> 'typography',
 
  	];	 
  /*************************************************************************************************************************************************************************
	--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
																			variable Field Style
	--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
	**************************************************************************************************************************************************************************/
 
	$option['variable_field_style_heading']= 
	[
		"name"					=> __('Variable Field Style','visual-builder'),
		"type"					=> "heading",
		"group"					=>  __('Variable Style','visual-builder'),
	];	
 
	foreach (vb_repsonsive_array() as $id =>$responsive) {
	$option['variable_field_space'.$id]= 
		[
			"name"					=> __('Outer Spacing','visual-builder'),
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
			"size_picker"		 	=>  'space_size',
  			"responsive"			=> $responsive,
			"preview"				=>true,
			"group"					=>  __('Variable Style','visual-builder'),
		];	
  
		$option['variable_field_width'.$id]= 
		[
			"name"					=> __('Width','visual-builder'),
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
			"group"					=>  __('Variable Style','visual-builder'),
			"responsive"			=> $responsive,
			"preview"				=>true,
		]; 	
	}
	 
	
	$option['variable_field_style']=
	[
 		"name"					=> __('Variable Select Style','visual-builder'),		
  		"type"					=> "total_control",
		"preview"				=> 	true,
 		"prefix"				=> 	'variable_field_',
		"group"					=>  __('Variable Style','visual-builder'),
  		"options"				=> "button_height_normal_style", 
	 	"remove_options"		=>  array(	
										'variable_field_style_start',
										'variable_field_style_end',
										'variable_field_align',
										'variable_field_style_heading',
										'variable_field_space', 
										'variable_field_icon_color', 
  										'variable_field_between' ,
   										'variable_field_icon_color' ,
  										'variable_field_icon_position' ,
  										'variable_field_icon_size' ,
   										'variable_field_icon_space' ,
										 'variable_field_typography_second' ,

									),
 		"change_options"		=>  array(	
										'variable_field_background' => array('type'=>'color'),
 									),	
  	];	
	$option['tab_group'][__('Price Style','visual-builder')]=
	[
	 		"or_unfold"		=> 'template',

	];
	$option['price_style']=
	[
		"type"					=> "total_control",
		"preview"				=> 	true,
		"group"					=>  __('Price Style','visual-builder'),
		"options"				=> "price_style", 
		"remove_options"		=> array(
										"price_style_start",
 										"price_style_space",
										"price_style_end",
										'price_style_second',	
										'price_typography_second',	
										'price_currency_typography_second',
										'price_sale_typography_second',
										'price_sale_currency_typography_second',
										'price_regular_typography_second',	
										'price_regular_currency_typography_second',	
									), 
	];	 
  		
	
	$option['element']=
	[
  		"type"					=> "total_control",
		"preview"				=> 	true,
  		"options"				=> "element", 
  	];	  			
    
	$global['single_product_add_to_cart']['options']=$option;
     return $global;
} 
}
  /*************************************************************************************************************************************************************************
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
 																		Single Porduct Add To Cart Preview
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
**************************************************************************************************************************************************************************/
if( ! function_exists( 'vb_single_product_add_to_cart_preview' ) ) {
add_filter('vb_element_preview_single_product_add_to_cart', 'vb_single_product_add_to_cart_preview');
 function vb_single_product_add_to_cart_preview( $args=array() ) {
	extract(vb_extract($args)); 
	
	$data=is_array($data)?$data:array();
	
	wp_reset_postdata();
	$data=is_array($data)?$data:array();
  	 if(vb_empty($data,'template')==='default'){
		$product =vb_get_first_product();
 		 if(function_exists( 'woocommerce_template_single_add_to_cart' )  && !empty($product)) {
 			 woocommerce_template_single_add_to_cart();
		 }
	}else{
		 vb_woocommerce_template_single_add_to_cart_preview($data);
	}
	
	wp_reset_postdata();
 
}
}
 /*************************************************************************************************************************************************************************
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
 																		Single Product Add To Cart Config
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
**************************************************************************************************************************************************************************/
if( ! function_exists( 'vb_single_product_add_to_cart_config' ) ) {
add_filter('vb_element_single_product_add_to_cart', 'vb_single_product_add_to_cart_config');
 function vb_single_product_add_to_cart_config( $args=array() ) {
	extract(vb_extract($args)); 
  	$data=is_array($data)?$data:array();

	
	wp_reset_postdata();
	 if(vb_empty($data,'template')==='default'){
		 if(function_exists( 'woocommerce_template_single_add_to_cart' )  ) {
 			 woocommerce_template_single_add_to_cart();
		 }
	 }else{
		 vb_woocommerce_template_single_add_to_cart($data);
 	 }
	
	wp_reset_postdata();
  
}
}
 
/*************************************************************************************************************************************************************************
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
 																		Single product add_to_cart Css
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
**************************************************************************************************************************************************************************/
if( ! function_exists( 'vb_product_add_to_cart_css' ) ) {
add_filter('vb_element_css_single_product_add_to_cart', 'vb_single_product_add_to_cart_css');
 function  vb_single_product_add_to_cart_css( $args=array() ) {
	extract(vb_extract($args));
	
  	$wrapper=$wrapper.' .vb-el-'.$key.' *';

	$css=''; 
	$item_css=''; 
	
 	$item_css.=vb_var_direction_align('--vb-atc','var(--vb-atc-ag,start)','center',$data,'add_to_cart',$responsive);
	$item_css.=vb_var('--vb-atc-ag',$data,'add_to_cart_align'.$responsive);
  	$item_css.=vb_var_unit('--vb-atc-gap',$data,'add_to_cart_between'.$responsive,'px'); 
 	$item_css.=vb_style_css('--vb-atc-btn',$data,'addcart',$responsive,'','','px','em'); 
 	$item_css.=vb_style_css('--vb-atc-qty',$data,'quantity',$responsive,'','','px'); 
	if(!empty($responsive)){ 
		$item_css.=vb_var('--vb-form-lk-cr',$data,'variable_link_color');
		$item_css.=vb_var('--vb-form-lk-hv-cr',$data,'variable_link_hover_color');
		$item_css.=vb_var('--vb-form-hl-cr',$data,'form_highlight_color');
	}
 	$item_css.=vb_style_css('--vb-form',$data,'variable',$responsive); 
	$item_css.=vb_style_css('--vb-form-label',$data,'variable_label',$responsive,'','','px'); 
	$item_css.=vb_style_css('--vb-form-fld',$data,'variable_field',$responsive,'','px','px'); 
	$item_css.=vb_price_style_css($data,$responsive);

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
 																		Single product add_to_cart Style
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
**************************************************************************************************************************************************************************/
if( ! function_exists( 'vb_product_add_to_cart_style' ) ) {
add_filter('vb_element_style_single_product_add_to_cart', 'vb_single_product_add_to_cart_style');
function  vb_single_product_add_to_cart_style( $args=array() ) {
	extract(vb_extract($args));
  	$style=array();
 	$style=vb_icon_fontfamily($style,$data,'icon');
 	$style=vb_style_fontfamily($style,$data,'addcart_typography','font_family');
	$style=vb_style_fontfamily($style,$data,'quantity_typography','font_family');
	$style=vb_style_fontfamily($style,$data,'variable_typography','font_family');
	$style=vb_style_fontfamily($style,$data,'variable_label_typography','font_family');
	$style=vb_style_fontfamily($style,$data,'variable_field_typography','font_family');
	
	
	if(vb_empty($data,'template')!=='default'){
		return $style;
	}else{
		return array();
	}
} 
}
/*************************************************************************************************************************************************************************
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
 																		Preview Single product add_to_cart  
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
**************************************************************************************************************************************************************************/
 if( ! function_exists( 'vb_preview_single_product_add_to_cart' ) ) {
add_action('vb_preview_main_element','vb_preview_single_product_add_to_cart');
function  vb_preview_single_product_add_to_cart() {
	?>
	<script type="text/javascript" >
 	jQuery(document).ready(function($) {
 
		vb_preview_element_css['single_product_add_to_cart'] = function($object_args){
			var $args =Object.assign({}, $object_args);
			var $key =$args.key;
			var $wrapper =$args.wrapper+' .vb-el-'+$key+' *';
			var $data =$args.data;
			var $responsive =$args.responsive;
			var $item_css=''; 
			$item_css+=vb_var_direction_align('--vb-atc','var(--vb-atc-ag,start)','center',$data,'add_to_cart',$responsive);
			$item_css+=vb_var('--vb-atc-ag',$data,'add_to_cart_align'+$responsive);
			$item_css+=vb_var_unit('--vb-atc-gap',$data,'add_to_cart_between'+$responsive,'px'); 
 			$item_css+=vb_style_css('--vb-atc-btn',$data,'addcart',$responsive,'','','px','em'); 
			$item_css+=vb_style_css('--vb-atc-qty',$data,'quantity',$responsive,'','','px'); 
			
			if(vb_isset($responsive) ===''){ 
				$item_css+=vb_var('--vb-form-lk-cr',$data,'variable_link_color');
				$item_css+=vb_var('--vb-form-lk-hv-cr',$data,'variable_link_hover_color');
  				$item_css+=vb_var('--vb-form-hl-cr',$data,'form_highlight_color');
			}
			
 			$item_css+=vb_style_css('--vb-form',$data,'variable',$responsive); 
			$item_css+=vb_style_css('--vb-form-label',$data,'variable_label',$responsive,'','','px'); 
			$item_css+=vb_style_css('--vb-form-fld',$data,'variable_field',$responsive,'','px','px'); 
			$item_css+=vb_price_style_css($data,$responsive);
			
			if(vb_empty($data,'template')!=='default'){
   				return vb_item_css($wrapper,$item_css);
			}else{
				return '';
			}
   		};
		 
		vb_preview_element_style['single_product_add_to_cart'] = function($object_args){
			var $args =Object.assign({}, $object_args);
			var $key =$args.key;
 			var $data =$args.data;
 			var $style = {};
		 	$style=vb_icon_fontfamily($style,$data,'icon');
  			$style=vb_style_fontfamily($style,$data,'addcart_typography','font_family');
  			$style=vb_style_fontfamily($style,$data,'quantity_typography','font_family');
  			$style=vb_style_fontfamily($style,$data,'variable_typography','font_family');
  			$style=vb_style_fontfamily($style,$data,'variable_label_typography','font_family');
  			$style=vb_style_fontfamily($style,$data,'variable_field_typography','font_family');
   		  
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