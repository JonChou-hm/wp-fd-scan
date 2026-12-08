<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit; // Exit if accessed directly.
}
/*************************************************************************************************************************************************************************
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
														Single product Comments Options
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
**************************************************************************************************************************************************************************/  
if( ! function_exists( 'vb_single_product_reviews_options' ) ) {
add_filter('vb_element_options_vb_single_product', 'vb_single_product_reviews_options');
function vb_single_product_reviews_options($global) {
 	 
	$global['single_product_reviews'] = 
	[
		'name'					=> 	__('Product Reviews','visual-builder'),
 		'img'					=>  VISUALBUILDER_DIR.'framework/assets/image/element/product/single_product_reviews.png',
 		'type'					=>  'element',
		'group'					=>__( 'Single Product', 'visual-builder' ), 
   	]; 
	 
 /*************************************************************************************************************************************************************************
 																	Product Commets General
**************************************************************************************************************************************************************************/ 
	$option['template']=
	[
 		"name"					=>  __('Template','visual-builder'),
  		"type"					=> "radio",
		"options"				=> array(
										""   	=>  __('Visual Builder','visual-builder'),
										"default"   	=>  __('Default','visual-builder'),
 									)
	];	 
	$option['comments_start']=
	[
		"type"					=> "start",
   		"or_unfold"				=> 'template',

	  
  	];
	
	
	$option['tbox_tag']= 
	[ 	
		"name"					=> __('Title Box HTML Tag','visual-builder'),
   		"type"					=> "select",
   		"options"				=> 'html_tag',		
		
   		"or_unfold"				=> 'template',
			
 	];
	
	
 	$option['tbox_icon_type']=
	[
		"name"					=> __('Title Box Icon Type','visual-builder'),
  		"default"				=> vb_element_default('comments_icon_type'),
  		"none"					=> 'none',
  		"type"					=> "radio",
     	"options"				=> array(
 										"none" 			=> __('None','visual-builder'),
 										"icon"			=> __('Icon','visual-builder'),
  									),
   	];
  
  
 	$option['tbox_icon']= 
 	[
		'name'			=> __( 'Title Box Icon', 'visual-builder' ),
		'type'			=> 'icon',
		'or_fold'		=> array('icon'=>'tbox_icon_type'),
	];  	
	 
	$option['reviews_format']=
	[
		"name"					=> __('Reviews Format','visual-builder'),
   		"type"					=> "switcher",
 	  
  	];
	
	 
  	$option['no_reviews']=
	[
		"name"					=> __('No Reviews','visual-builder'),
   		"type"					=> "text",
    	"placeholder"			=> __('No Reviews','visual-builder'),
   		"or_fold"			=> 'reviews_format',
   	];
	
  	$option['one_review']=
	[
		"name"					=> __('1 Reviews','visual-builder'),
   		"type"					=> "text",
    	"placeholder"			=> __('1 Reviews','visual-builder'),
   		"or_fold"			=> 'reviews_format',
   	];
  	$option['reviews']=
	[
		"name"					=> __('reviews','visual-builder'),
   		"type"					=> "text",
    	"placeholder"			=> __('% Reviews','visual-builder'),
   		"or_fold"			=> 'reviews_format',
   	];
	$option['reviews_off']=
	[
		"name"					=> __('Reviews Off','visual-builder'),
   		"type"					=> "text",
    	"placeholder"			=> __('Reviews Off','visual-builder'),
   		"or_fold"			=> 'reviews_format',
   	];
	 
	
	$option['time_position']=
	[
		"name"					=> __('Time Position','visual-builder'),
   		"type"					=> "radio",
  		"options"				=>  array(	
										""			=>__('Default','visual-builder'),
  										"none"	=>__( 'None','visual-builder'),
  										"under"	=>__( 'Under the  Author','visual-builder'),
										"after"	=>__('After Author','visual-builder'),
										"space-between"	=>__('Space Between Author','visual-builder'),
   		) 
  	];
	
	$option['time_format']=
	[
		"name"					=> __('Time Format','visual-builder'),
   		"type"					=> "radio",
  		"options"				=>  array(	
										""			=>__('Default','visual-builder'),
  										"time_format"	=>__( 'General Settings WordPress','visual-builder'),
										"time_ago"	=>__('Time ago','visual-builder'),
  		) 
  	];

	
	
	$option['comments_end']=
	[
		"type"					=> "end",
   		"or_unfold"				=> 'template',
 	  
  	];
	 	 
	 
	 
	 
	 
	 
	$option['box_style']=
	[
		"name"					=>  __('Box Style','visual-builder'),
   		"type"					=> "total_control",
		"preview"				=> 	true,
  		"group"					=>  __('Box Style','visual-builder'),
  		"prefix"				=> "", 
  		"default"				=> '', 
  		"options"				=> "box_normal_style", 
   		"remove_options"		 => array(
										'box_style_start',
										'box_style_end' 
										), 
    ];	


/*************************************************************************************************************************************************************************
  																	  	Single Blog  Comments Box
 	**************************************************************************************************************************************************************************/ 
 	$option['tab_group'][__('Box Style','visual-builder')]=
	[
		"or_unfold"		=> 'template',
 	];
 	 
	$option['box_style']=
	[
		"name"					=>  __('Box Style','visual-builder'),
   		"type"					=> "total_control",
		"preview"				=> 	true,
  		"group"					=>  __('Box Style','visual-builder'),
  		"prefix"				=> "", 
  		"default"				=> '', 
  		"options"				=> "box_normal_style", 
   		"remove_options"		 => array(
										'box_style_start',
										'box_style_end' 
										), 
    ];	
	if(vb_element_default('comments_box')!=='none' ){
		$option['box_style']["change_options"]['box_style']['or_fold']=[''=>'box'];
 	}

   /*************************************************************************************************************************************************************************
  																	  Product Reviews Title General
 **************************************************************************************************************************************************************************/ 
 	$option['tab_group'][__('Title Box Style','visual-builder')]=
		[
			"or_unfold"		=> 'template',
		];
		 
		$option['tbox_style']=
		[
			"type"					=> "total_control",
			"preview"				=> 	true,
			"options"				=> "tbox_style", 
			"group"					=> __('Title Box Style','visual-builder'),
			"remove_options"					=> array('tab_style','view_all_style')
			
	  
		];	 
		
		$option['tbox_style']['remove_options']['tbox_style']=['or_fold']; 
 	 
	/*************************************************************************************************************************************************************************
															Single Product Reviews Style
	 **************************************************************************************************************************************************************************/ 
 	$option['tab_group'][__('Reviews Style','visual-builder')]=
	[
		"or_unfold"		=> 'template',
 	];
 	 
 
 	$option['comments_style']=
	[
 		"name"					=> __('Reviews Style','visual-builder'),
		"type"					=> 'total_control',
   		'options'				=> 'comment_style',	
		"group"					=> __('Reviews Style','visual-builder') ,
		 
   	];
	/*************************************************************************************************************************************************************************
															Single Blog Form Style
	 **************************************************************************************************************************************************************************/ 
  	$option['tab_group'][__('Form Style','visual-builder')]=
	[
		"or_unfold"		=> 'template',
 	];
 	 
	$option['form_style']=
	[
		"name"					=> __('Form Style','visual-builder') ,
   		"type"					=> "total_control",
		"preview"				=> 	true,
  		"options"				=> "form_style", 
		"group"					=> __('Form Style','visual-builder') ,
  	];		
 
	
	 
  
	   
	$option['element']=
	[
  		"type"					=> "total_control",
		"preview"				=> 	true,
  		"options"				=> "element", 
  	];	  			
    
	$global['single_product_reviews']['options']=$option;
     return $global;
} 
} 
  /*************************************************************************************************************************************************************************
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
														Single product Comments Preview
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
**************************************************************************************************************************************************************************/
if( ! function_exists( 'vb_single_product_reviews_preview' ) ) {
add_filter('vb_element_preview_single_product_reviews', 'vb_single_product_reviews_preview');
 function vb_single_product_reviews_preview( $args=array() ) {
	extract(vb_extract($args)); 
	
	
	wp_reset_postdata();
	 if(vb_empty($data,'template')==='default'){
		$product =vb_get_first_product();
		 if(function_exists( 'comments_template' ) && !empty($product)) {
 			  comments_template();
		 }
	 }else{
		 vb_woocommerce_product_reviews_tab_preview($data);
 	 }
	
	wp_reset_postdata();	
	 
	
}
}
  /*************************************************************************************************************************************************************************
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
														Single product Comments Config
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
**************************************************************************************************************************************************************************/
if( ! function_exists( 'vb_single_product_reviews_config' ) ) {
add_filter('vb_element_single_product_reviews', 'vb_single_product_reviews_config');
 function vb_single_product_reviews_config( $args=array() ) {
	extract(vb_extract($args)); 
	
	
	wp_reset_postdata();
	 if(vb_empty($data,'template')==='default'){
 		 if(function_exists( 'comments_template' ) ) {
 			  comments_template();
		 }
	 }else{
		 vb_woocommerce_product_reviews_tab($data);
 	 }
	
	wp_reset_postdata();	
 
	 
	 
}
}
  /*************************************************************************************************************************************************************************
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
														Single product Comments Css
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
**************************************************************************************************************************************************************************/
if( ! function_exists( 'vb_single_product_reviews_css' ) ) {
add_filter('vb_element_css_single_product_reviews', 'vb_single_product_reviews_css');
function  vb_single_product_reviews_css( $args=array() ) {
	extract(vb_extract($args));
	$css='';
 	 
	$wrapper=$wrapper.' .vb-el-'.$key.' *';

	$css='';
	$item_css=''; 
	$item_css.=vb_box_style_css($data,$responsive); 
	$item_css.=vb_tbox_style_css($data,$responsive);
  	$item_css.=vb_style_css('--vb-avatar',$data,'avatar',$responsive);
   	$item_css.=vb_style_css('--vb-comment',$data,'comment',$responsive);
 	$item_css.=vb_var_size('--vb-date-sp',$data,'date_space'.$responsive);
	$item_css.=vb_var_size('--vb-reply-sp',$data,'reply_space'.$responsive);
 	if(empty($responsive)){ 
		$item_css.=vb_var('--vb-comment-reply-bg',$data,'comment_reply_background');
		$item_css.=vb_var('--vb-author-cr',$data,'author_color');
		$item_css.=vb_var('--vb-date-cr',$data,'date_color');
		$item_css.=vb_var('--vb-reply-cr',$data,'reply_color');
 	}
	$item_css.=vb_var_typography('--vb-author',$data,'author_typography',$responsive);	
	$item_css.=vb_var_typography('--vb-date',$data,'date_typography',$responsive);	
 	$item_css.=vb_var_typography('--vb-reply',$data,'reply_typography',$responsive);	
	
	$item_css.=vb_style_css('--vb-pagination',$data,'pagination',$responsive); 
	$item_css.=vb_form_style_css($data,$responsive); 
	$item_css.=vb_rating_style_css($data,$responsive); 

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
														Single product Comments Style
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
**************************************************************************************************************************************************************************/
if( ! function_exists( 'vb_single_product_reviews_style' ) ) {
add_filter('vb_element_style_single_product_reviews', 'vb_single_product_reviews_style');
function  vb_single_product_reviews_style( $args=array() ) {
	extract(vb_extract($args));
  	$style=array();
	$style=vb_icon_fontfamily($style,$data,'tbox_icon');
	$style=vb_style_fontfamily($style,$data,'tbox_typography','font_family');
	$style=vb_style_fontfamily($style,$data,'author_typography','font_family');
	$style=vb_style_fontfamily($style,$data,'date_typography','font_family');
	$style=vb_style_fontfamily($style,$data,'commnent_typography','font_family');
	$style=vb_style_fontfamily($style,$data,'reply_typography','font_family');
	$style=vb_style_fontfamily($style,$data,'pagination_typography','font_family');
	$style=vb_style_fontfamily($style,$data,'form_label_typography','font_family');
	$style=vb_style_fontfamily($style,$data,'form_typography','font_family');
	$style=vb_style_fontfamily($style,$data,'form_button_typography','font_family');
	 
if(vb_empty($data,'template')!=='default'){
		return $style;
	}else{
		return array();
	} 	 
} 
}
  /*************************************************************************************************************************************************************************
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
														Preview Single product Comments js
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
**************************************************************************************************************************************************************************/
 if( ! function_exists( 'vb_preview_single_product_reviews' ) ) {
add_action('vb_preview_main_element','vb_preview_single_product_reviews');
function  vb_preview_single_product_reviews() {
	?>
	<script type="text/javascript" >
	
 	jQuery(document).ready(function($) {
		vb_preview_element_css['single_product_reviews'] = function($object_args){
			var $args =Object.assign({}, $object_args);
			var $key =$args.key;
			var $wrapper =$args.wrapper+' .vb-el-'+$key+' *';
			var $data =$args.data;
			var $responsive =$args.responsive; 
			
			var $item_css=''; 
			var $css=''; 
 			$item_css+=vb_box_style_css($data,$responsive); 
  			$item_css+=vb_tbox_style_css($data,$responsive); 		
   			$item_css+=vb_style_css('--vb-avatar',$data,'avatar',$responsive);
  			$item_css+=vb_style_css('--vb-comment',$data,'comment',$responsive);
  			$item_css+=vb_var_size('--vb-date-sp',$data,'date_space'+$responsive);
			$item_css+=vb_var_size('--vb-reply-sp',$data,'reply_space'+$responsive);
			if(vb_isset($responsive)===''){ 
				$item_css+=vb_var('--vb-comment-reply-bg',$data,'comment_reply_background');
				$item_css+=vb_var('--vb-author-cr',$data,'author_color');
				$item_css+=vb_var('--vb-date-cr',$data,'date_color');
 				$item_css+=vb_var('--vb-reply-cr',$data,'reply_color');
				
				 
			}
			$item_css+=vb_var_typography('--vb-author',$data,'author_typography',$responsive);	
			$item_css+=vb_var_typography('--vb-date',$data,'date_typography',$responsive);	
 			$item_css+=vb_var_typography('--vb-reply',$data,'reply_typography',$responsive); 
 			$item_css+=vb_style_css('--vb-pagination',$data,'pagination',$responsive); 
 			  
			$item_css+=vb_form_style_css($data,$responsive); 
			$item_css+=vb_rating_style_css($data,$responsive); 
			
 			$css+=vb_item_css($wrapper,$item_css);
			
	 
			if(vb_empty($data,'template')!=='default'){
				return vb_isset($css);
			}else{
				return '';
			} 	 			
   		};
		 
 
		vb_preview_element_style['single_product_reviews'] = function($object_args){
			var $args =Object.assign({}, $object_args);
			var $key =$args.key;
 			var $data =$args.data;
 			var $style = {};
			$style=vb_icon_fontfamily($style,$data,'tbox_icon');
    		$style=vb_style_fontfamily($style,$data,'tbox_typography','font_family');
 			$style=vb_style_fontfamily($style,$data,'author_typography','font_family');
			$style=vb_style_fontfamily($style,$data,'date_typography','font_family');
			$style=vb_style_fontfamily($style,$data,'commnent_typography','font_family');
			$style=vb_style_fontfamily($style,$data,'reply_typography','font_family');
 			$style=vb_style_fontfamily($style,$data,'pagination_typography','font_family');
			$style=vb_style_fontfamily($style,$data,'form_label_typography','font_family');
 			$style=vb_style_fontfamily($style,$data,'form_typography','font_family');
			$style=vb_style_fontfamily($style,$data,'form_button_typography','font_family');
			if(vb_empty($data,'template')!=='default'){
				return vb_isset($style);
			}else{
				return {};
			} 	
  		};
 	  
		vb_preview_element_js['single_product_reviews'] = function($object_args){
			var $args =Object.assign({}, $object_args);
			var $key =$args.key;
 			var $wrapper=$args.wrapper.find('.vb-el-'+$key+'   .vb-comments-box');
  			var $data =$args.data;
			if(vb_empty($data,'template')!=='default'){
    		$wrapper.vb_box_class_js($data,'comments');
			}
		};
	    
	});
	</script>
	<?php
}
 }
 