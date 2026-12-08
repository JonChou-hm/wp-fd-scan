<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit; // Exit if accessed directly.
}
/*************************************************************************************************************************************************************************
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
 														Single Product Data Tabs Options
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
**************************************************************************************************************************************************************************/  
if( ! function_exists( 'vb_product_data_tabs_options' ) ) {
add_filter('vb_element_options_vb_single_product', 'vb_single_product_data_tabs_options');
function vb_single_product_data_tabs_options($global) {
 	 
	$global['single_product_data_tabs'] = 
	[
		'name'					=> 	__('Product Data Tabs','visual-builder'),
 		'img'					=>  VISUALBUILDER_DIR.'framework/assets/image/element/product/single_product_data_tabs.png',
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
	
  
	$option['html_tag']=
	[ 
		"name"					=> __('Title HTML Tag','visual-builder'),
   		"type"					=> "select",
   		"options"				=> 'html_tag',
										 
 		  
	];
	$option['description_template']=
	[
 		"name"					=>  __('Product Content Template','visual-builder'),
  		"type"					=> "radio",
  		"name_bold"				=> true,
  		"separator"				=> "before",
		"options"				=> array(
										""   	=>  __('Visual Builder','visual-builder'),
										"default"   	=>  __('Default','visual-builder'),
 									)
	];	
	
	$option['additional_information_template']=
	[
 		"name"					=>  __('Additional Information Template','visual-builder'),
  		"type"					=> "radio",
  		"separator"				=> "before",
  		"name_bold"				=> true,
		"options"				=> array(
										""   	=>  __('Visual Builder','visual-builder'),
										"default"   	=>  __('Default','visual-builder'),
 									)
	];	
	 

/*************************************************************************************************************************************************************************
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
 														Review Template
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
**************************************************************************************************************************************************************************/
	$option['reviews_template']=
	[
 		"name"					=>  __('Reviews Template','visual-builder'),
  		"type"					=> "radio",
  		"name_bold"				=> true,
  		"separator"				=> "before",
 		"options"				=> array(
										""   	=>  __('Visual Builder','visual-builder'),
										"default"   	=>  __('Default','visual-builder'),
 									)
	];	
	$option['review_start']=
	[
		"type"					=> "start",
   		"or_unfold"				=> 'reviews_template'
 	  
  	];
	
	$option['reviews_title_html_tag']=
	[ 
		"name"					=> __('Reviews Title HTML Tag','visual-builder'),
   		"type"					=> "select",
   		"options"				=> 'html_tag',
										 
 		  
	];
	
	
	$option['reviews_format']=
	[
		"name"					=> __('Reviews Format','visual-builder'),
   		"type"					=> "switcher"
 	  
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
   		"or_fold"			=> 'reviews_format'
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

	
	
	$option['review_end']=
	[
		"type"					=> "end",
   		"or_unfold"				=> 'reviews_template',
 	  
  	];

	
	$option['template_end']=
	[
		"type"					=> "end",
   		"or_unfold"				=> 'template',
	];
	
	
	
	 /*************************************************************************************************************************************************************************
	--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
																			Tabs Style
	--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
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
 
    ];	 
	$option['box_style']["change_options"]['box']['options']=['boxed-content'=>__('Boxed Content','visual-builder')];
 	if(function_exists( 'nc_single_product_content_box' ) ) {
		if(nc_single_product_content_box('','default')=='boxed'&& nc_single_product_content_box('','default')=='boxed-content'){
 			$option['box_style']["change_options"]['box_style']['or_fold']=[''=>'box'];
		}
		  
	}
	$option['box_style']["change_options"]['box']['options']=['boxed-content'=>__('Boxed Content','visual-builder')];
 
	 /*************************************************************************************************************************************************************************
	--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
																			Tab Title Style
	--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
	**************************************************************************************************************************************************************************/
 
	$option['tab_group'][__('Tabs Style','visual-builder')]=
	[
	 		"or_unfold"		=> 'template',

	];
	  
	$option['tab_title_style']=
	[
 		"name"					=> __('Tab Title Style','visual-builder'),		
  		"type"					=> "according",
		"preview"				=> 	true,
 		"prefix"				=> 	'tab_title_',
		"group"					=>  __('Tabs Style','visual-builder'),
  		"options"				=> "button_style", 
	 	"remove_options"		=>  array(	 
    									'tab_title_style_heading', 
     									'tab_title_icon_color', 
										'tab_title_icon_hover_color', 
 										'tab_title_icon_position', 
										'tab_title_icon_space', 
										'tab_title_icon_size', 
										'tab_title_align'=>['responsive'],
										'tab_title_align_tablet',
										'tab_title_align_mobile',
										'tab_title_typography_second', 
 									),
  	];	 
	$option['tab_title_style']['change_options']['tab_title_align']['options']='align_between';
	
	$option['tab_title_style']['add_options'][13]['tab_title_wrap_style']=
	[
 		"name"					=> __('Tabs Wrap Box Style','visual-builder'),		
  		"type"					=> "toggle",
		"preview"				=> 	true,
 		"prefix"				=> 	'tab_title_wrap_',
 		"icon"					=> 	'vb_icn_style',
		"group"					=>  __('Tabs Style','visual-builder'),
  		"options"				=> "box_normal_mini_style", 
 
  	];	
	$option['tab_title_style']['change_options']['tab_title_hover']['options']['hover']=__('Hover & Active','visual-builder');	
	$option['tab_title_style']['change_options']['tab_title_style']['name']=__('Tabs Box Style','visual-builder');	
	$option['tab_title_style']['change_options']['tab_title_style']['change_options']['tab_title_hover']['options']['hover']=__('Hover & Active','visual-builder');	
	 /*************************************************************************************************************************************************************************
	--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
																			Content Style
	--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
	**************************************************************************************************************************************************************************/
	$option['content_style_start']= 
	[
 		"name"					=> __('Content Style','visual-builder'),		
		"type"					=> "according_start",
		"group"					=>  __('Tabs Style','visual-builder'),
  	];	
	 
  
 	foreach (vb_repsonsive_array() as $id =>$responsive) {
 
		$option['text_space'.$id]=
		[ 
			"name"					=> __('Outer Spacing','visual-builder'),
			"type"					=> "number",
			"unit"					=> "px",
			"range"					=> true,
			"preview"				=> true,
			"max"					=> '100',
			"responsive"			=> $responsive,
			"group"					=>  __('Tabs Style','visual-builder'),
		]; 
		$option['text_align'.$id]=	
		[
			"name"					=> __('Alignment','visual-builder'),
			"type"					=> "choose",
			"preview"				=> true,
			"responsive"			=> $responsive,
			"group"					=>  __('Tabs Style','visual-builder'),
			"options"				=>   'text_align',
		];
		 
		$option['text_padding'.$id]=
		[
			"name"				=> __('Padding','visual-builder'),
			"type"				=> "multi_options" ,
			"name_bottom"		=>true,
			"side_full_width"	=>true,
			"flex"			 	=>true,
			"number_set"			=>true,
			
			"responsive"		=>	$responsive,
			"options"			=> 'padding' ,
			"group"					=>  __('Tabs Style','visual-builder'),
						  
		]; 	 	
 	}
				
	$option['text_style']=
	[
 		"name"					=> __('Content Style','visual-builder'),		
  		"type"					=> "total_control",
		"preview"				=> 	true,
 		"prefix"				=> 	'text_',
		"group"					=>  __('Tabs Style','visual-builder'),
  		"options"				=> "prefix_normal_style", 
	 	"remove_options"		=>  array(	
 										'text_text_stroke',
  										'text_text_icon_color' ,
   										'text_text_shadow' ,
									),
  	];	 

	$option['text_typography']=
	[
		"name"				=> __('Typography','visual-builder'),
   		"type"				=> "popover",
  		"preview"			=> true,
  		"side_full_width"			=> true,
		"group"					=>  __('Tabs Style','visual-builder'),
  		"options"			=> 'typography',
  	];	
	$option['content_style_end']= 
	[
 		"name"					=> __('Content Style','visual-builder'),		
		"type"					=> "according_end",
		"group"					=>  __('Tabs Style','visual-builder'),
  	];	
	 
/*************************************************************************************************************************************************************************
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
 																	Tablet Style
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
**************************************************************************************************************************************************************************/
 
 	$option['table_style']=
	[
		"name"					=> __('Table Style','visual-builder'),
		"type"					=> "according",
		"group"					=>  __('Tabs Style','visual-builder'),
		"options"				=> 'table_style',
   		"remove_options"		=> array("table_style_heading" )
  	];
	


	/*************************************************************************************************************************************************************************
															Single Blog Comments Style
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
    
	$global['single_product_data_tabs']['options']=$option;
     return $global;
	 
} 
}
 
  /*************************************************************************************************************************************************************************
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
 																		Single product data_tabs Preview
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
**************************************************************************************************************************************************************************/
if( ! function_exists( 'vb_single_product_data_tabs_preview' ) ) {
add_filter('vb_element_preview_single_product_data_tabs', 'vb_single_product_data_tabs_preview');
 function vb_single_product_data_tabs_preview( $args=array() ) {
	extract(vb_extract($args)); 
	$data=is_array($data)?$data:array();
	
	
	wp_reset_postdata();
  if(vb_empty($data,'template')==='default'){
		  $product =vb_get_first_product();
		  add_filter( 'woocommerce_product_tabs', function( $tabs ) {
				$tabs = array();
				$tabs['description'] = array(
					'title'     => __( 'Description', 'woocommerce' ),
					'priority'  => 10,
					'callback'  => 'woocommerce_product_description_tab',
				);
				$tabs['reviews'] = array(
					'title'     => __( 'Reviews', 'woocommerce' ),
					'priority'  => 20,
					'callback'  => 'woocommerce_product_reviews_tab',
				);
				return $tabs;
			}, 9999999 );
    		 if(function_exists( 'woocommerce_output_product_data_tabs' )) {
 			 woocommerce_output_product_data_tabs();
		 }
	 }else{
		 vb_woocommerce_output_product_data_tabs_preview($data);
 	 }
	
	
	wp_reset_postdata();
}
}
 /*************************************************************************************************************************************************************************
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
 																		Single product data_tabs Config
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
**************************************************************************************************************************************************************************/
if( ! function_exists( 'vb_single_product_data_tabs_config' ) ) {
add_filter('vb_element_single_product_data_tabs', 'vb_single_product_data_tabs_config');
 function vb_single_product_data_tabs_config( $args=array() ) {
	extract(vb_extract($args)); 
	$data=is_array($data)?$data:array();
	
	wp_reset_postdata();
	if(vb_empty($data,'template')==='default'){
 		 if(function_exists( 'woocommerce_output_product_data_tabs' ) ) {
 			  woocommerce_output_product_data_tabs();
		 }
	 }else{
		 vb_woocommerce_output_product_data_tabs($data);
 	}
	
	wp_reset_postdata();	
 
}
}
 
/*************************************************************************************************************************************************************************
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
 																		Single product data_tabs Css
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
**************************************************************************************************************************************************************************/
if( ! function_exists( 'vb_single_product_data_tabs_css' ) ) {
add_filter('vb_element_css_single_product_data_tabs', 'vb_single_product_data_tabs_css');
 function  vb_single_product_data_tabs_css( $args=array() ) {
	extract(vb_extract($args));
	$wrapper=$wrapper.' .vb-el-'.$key.' *';
 	$css='';
	$item_css=''; 
 	$item_css.=vb_box_style_css($data,$responsive); 	
   	$item_css.=vb_style_css('--vb-tab-tl',$data,'tab_title',$responsive );	
   	$item_css.=vb_style_css('--vb-tab-tl-wrap',$data,'tab_title_wrap',$responsive );	
	$item_css.=vb_style_css('--vb-txt',$data,'text',$responsive );	
	
	if(vb_empty($data,'additional_information_template')!=='default'){
		$item_css.=vb_table_style_css($data,$responsive); 
	}
	if(vb_empty($data,'reviews_template')!=='default'){
		$item_css.=vb_style_css('--vb-comments-tl',$data,'comments_title',$responsive);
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
 	}
	
	
	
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
 																		Single product data_tabs Style
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
**************************************************************************************************************************************************************************/
if( ! function_exists( 'vb_single_product_data_tabs_style' ) ) {
add_filter('vb_element_style_single_product_data_tabs', 'vb_single_product_data_tabs_style');
function  vb_single_product_data_tabs_style( $args=array() ) {
	extract(vb_extract($args));
  	$style=array();
  	$style=vb_style_fontfamily($style,$data,'tab_title_typography','font_family');
   	$style=vb_style_fontfamily($style,$data,'text_typography','font_family');
	
	if(vb_empty($data,'additional_information_template')!=='default'){
  		$style=vb_style_fontfamily($style,$data,'table_label_typography','font_family');
		$style=vb_style_fontfamily($style,$data,'table_value_typography','font_family');
	}
	if(vb_empty($data,'reviews_template')!=='default'){
		$style=vb_style_fontfamily($style,$data,'comments_title','font_family');
		$style=vb_style_fontfamily($style,$data,'author_typography','font_family');
		$style=vb_style_fontfamily($style,$data,'date_typography','font_family');
		$style=vb_style_fontfamily($style,$data,'commnent_typography','font_family');
		$style=vb_style_fontfamily($style,$data,'reply_typography','font_family');
		$style=vb_style_fontfamily($style,$data,'pagination_typography','font_family');
		$style=vb_style_fontfamily($style,$data,'form_label_typography','font_family');
		$style=vb_style_fontfamily($style,$data,'form_typography','font_family');
		$style=vb_style_fontfamily($style,$data,'form_button_typography','font_family');
	}
  	return $style;
} 
}
/*************************************************************************************************************************************************************************
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
 																		Preview Single product data_tabs  
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
**************************************************************************************************************************************************************************/
 if( ! function_exists( 'vb_preview_single_product_data_tabs' ) ) {
add_action('vb_preview_main_element','vb_preview_single_product_data_tabs');
function  vb_preview_single_product_data_tabs() {
	?>
	<script type="text/javascript" >
 	jQuery(document).ready(function($) {
		vb_preview_element_css['single_product_data_tabs'] = function($object_args){
			var $args =Object.assign({}, $object_args);
 			var $key =$args.key;
 			var $wrapper =$args.wrapper+' .vb-el-'+$key+' *';
			var $data =$args.data;
			var $responsive =$args.responsive;
  
			var $css='';
			var $item_css='';
			$item_css+=vb_box_style_css($data,$responsive); 	
 			$item_css+=vb_style_css('--vb-tab-tl',$data,'tab_title',$responsive );	
   			$item_css+=vb_style_css('--vb-tab-tl-wrap',$data,'tab_title_wrap',$responsive );	
			$item_css+=vb_style_css('--vb-txt',$data,'text',$responsive );	
	
			if(vb_empty($data,'additional_information_template')!=='default'){
				$item_css+=vb_table_style_css($data,$responsive); 
			}
			if(vb_empty($data,'reviews_template')!=='default'){
				$item_css+=vb_style_css('--vb-comments-tl',$data,'comments_title',$responsive);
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
			}
			
   			$css+=vb_item_css($wrapper,$item_css);
 			if(vb_empty($data,'template')!=='default'){
				return vb_isset($css);
			}else{
				return '';
			} 	 	
		
		};
		 
		vb_preview_element_style['single_product_data_tabs'] = function($object_args){
			var $args =Object.assign({}, $object_args);

			var $key =$args.key;
 			var $data =$args.data;
 			var $style = {};
  			$style=vb_style_fontfamily($style,$data,'tab_title_typography','font_family');
  			$style=vb_style_fontfamily($style,$data,'text_typography','font_family');
			
 
 			if(vb_empty($data,'additional_information_template')!=='default'){
				$style=vb_style_fontfamily($style,$data,'table_label_typography','font_family');
				$style=vb_style_fontfamily($style,$data,'table_value_typography','font_family');
			}
			if(vb_empty($data,'reviews_template')!=='default'){
				$style=vb_style_fontfamily($style,$data,'comments_title','font_family');
				$style=vb_style_fontfamily($style,$data,'author_typography','font_family');
				$style=vb_style_fontfamily($style,$data,'date_typography','font_family');
				$style=vb_style_fontfamily($style,$data,'commnent_typography','font_family');
				$style=vb_style_fontfamily($style,$data,'reply_typography','font_family');
				$style=vb_style_fontfamily($style,$data,'pagination_typography','font_family');
				$style=vb_style_fontfamily($style,$data,'form_label_typography','font_family');
				$style=vb_style_fontfamily($style,$data,'form_typography','font_family');
				$style=vb_style_fontfamily($style,$data,'form_button_typography','font_family');
			}
			if(vb_empty($data,'template')!=='default'){
				return vb_isset($style);
			}else{
				return {};
			} 	
			
  		};
	     

 		vb_preview_element_js['single_product_data_tabs'] = function($object_args){
			var $args =Object.assign({}, $object_args);
			var $key =$args.key;
			var $wrapper=$args.wrapper.find('.vb-el-'+$key+' .vb-tabs-wrap');
  			var $data =$args.data;
 
 			$wrapper.vb_box_class_js($data,'single_product_content');
 			  
 		 
 	  };
	      

	});
	</script>
	<?php
}
}