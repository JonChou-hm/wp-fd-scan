<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit; // Exit if accessed directly.
}
/*************************************************************************************************************************************************************************
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
 																			Style Css
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
**************************************************************************************************************************************************************************/ 
if( ! function_exists( 'vb_style_css' ) ) {

function vb_style_css($name='',$data=array(),$id='',$responsive='',$block='',$unit_space='px',$unit_width='%',$unit_icon='px') {
	
   	$css='';
	if(isset($data[$id.'_space']) && is_array($data[$id.'_space'])){
		$css.=vb_var_size($name.'-sp',$data,$id.'_space'.$responsive,$unit_space);
	}else{
		$css.=vb_var($name.'-sp',$data,$id.'_space'.$responsive);
	}	
	
	if(isset($data[$id.'_size']) && is_array($data[$id.'_size'])){
		$css.=vb_var_size($name.'-sz',$data,$id.'_size'.$responsive,'px');
	}else{
		$css.=vb_var($name.'-sz',$data,$id.'_size'.$responsive);
	}		
   	$css.=vb_var_size($name.'-wt',$data,$id.'_width'.$responsive,$unit_width);
   	$css.=vb_var_size($name.'-mx-wt',$data,$id.'_max_width'.$responsive,$unit_width); 
	$css.=vb_var_size($name.'-ht',$data,$id.'_height'.$responsive,'px');
	
	$css.=vb_var_flex_direction($name,$data,$id,$responsive); 
	$css.=vb_var($name.'-flex-wrap',$data,$id.'_flex_wrap'.$responsive); 	
	$css.=vb_var($name.'-ag',$data,$id.'_align'.$responsive);
	$css.=vb_var_unit($name.'-gap',$data,$id.'_between'.$responsive,'px');
  	$css.=vb_var_typography($name,$data,$id.'_typography',$responsive);
	if(empty($responsive)){ 
	 	$css.=vb_var_between_border($name.'-bw',$data,$id.'_between_border');
	
  		$css.=vb_var_text_gradient($name,$data,$id.'_color');
 		$css.=vb_var_text_gradient($name.'-hv',$data,$id.'_hover_color');
 
 		$css.=vb_var_text_gradient($name.'-icn',$data,$id.'_icon_color');
 		$css.=vb_var_text_gradient($name.'-icn-hv',$data,$id.'_icon_hover_color');
 		 

 		$css.=vb_var_text_stroke($name,$data,$id.'_text_stroke');
   		$css.=vb_var_text_stroke($name.'-hv',$data,$id.'_hover_text_stroke');
		
 		$css.=vb_var_text_shadow($name,$data,$id.'_text_shadow');
		$css.=vb_var_text_shadow($name.'-hv',$data,$id.'_hover_text_shadow');	
			
		$css.=vb_var($name.'-op',$data,$id.'_opacity');
		$css.=vb_var($name.'-hv-op',$data,$id.'_hover_opacity');


  		$css.=vb_var_background_color($name,$data,$id.'_background');
		$css.=vb_var_background_color($name.'-hv',$data,$id.'_hover_background');
		
  		$css.=vb_var_color($name.'-ol',$data,$id.'_overlay');
		$css.=vb_var_color($name.'-hv-ol',$data,$id.'_hover_overlay');
 		
 
   		$css.=vb_var_border_mini($name.'-mid',$data,$id.'_border_middle');
 		$css.=vb_var_border($name,$data,$id.'_border');
   		$css.=vb_var_border($name.'-hv',$data,$id.'_hover_border');
 
		$css.=vb_var_box_shadow($name,$data,$id.'_shadow');
  		$css.=vb_var_box_shadow($name.'-hv',$data,$id.'_hover_shadow'); 
		
		$css.=vb_var_border_radius($name,$data,$id.'_radius'); 
		
  		$css.=vb_var_unit($name.'-ti',$data,$id.'_transition','ms'); 
  		$css.=vb_var_unit($name.'-box-ti',$data,$id.'_box_transition','ms');
		$css.=vb_var($name.'-icn-st',$data,$id.'_icon_weight');
   	}
  	if(!empty($block)){
		$css.=vb_var_padding_block($name.'-pd',$data,$id.'_padding'.$responsive);
	}else{
		$css.=vb_var_padding($name.'-pd',$data,$id.'_padding'.$responsive);
	}
	$css.=vb_var_padding_space($name.'-pd',$data,$id.'_padding_space'.$responsive);
	$css.=vb_var_size($name.'-icn-pd',$data,$id.'_icon_padding'.$responsive);
   
	$css.=vb_var_size($name.'-icn-sp',$data,$id.'_icon_space'.$responsive,'px');
	$css.=vb_var_size($name.'-icn-sz',$data,$id.'_icon_size'.$responsive,$unit_icon);
	$css.=vb_background_shape_style_css($name,$data,$id,$responsive);
 	 
 	return !empty($css)?$css:'';
	
}
}
/*************************************************************************************************************************************************************************
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
 															 			Blog Css
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
**************************************************************************************************************************************************************************/ 
if( ! function_exists( 'vb_fontfamily_style' ) ) {
function vb_fontfamily_style( $style=array(),$data=array()) {
		
 	$style=vb_icon_fontfamily($style,$data,'tbox_icon');
	$style=vb_icon_fontfamily($style,$data,'tab_all_icon');
	if(!empty($data['tabs'])){
 	foreach($data['tabs'] as $value){
   		$style=vb_icon_fontfamily($style,$value,'tab_icon');
 	}
	}	 
	$style=vb_icon_fontfamily($style,$data,'view_all_icon');
  	$style=vb_style_fontfamily($style,$data,'tbox_typography','font_family');
	$style=vb_style_fontfamily($style,$data,'tab_typography','font_family');
	$style=vb_style_fontfamily($style,$data,'view_all_typography','font_family');
	
	
	$style=vb_icon_fontfamily($style,$data,'load_more_icon');
	
 	$style=vb_icon_fontfamily($style,$data,'icon');
 	$style=vb_icon_fontfamily($style,$data,'account_icon');
 	$style=vb_icon_fontfamily($style,$data,'addcart_icon');
 	$style=vb_icon_fontfamily($style,$data,'addedcart_icon');

 
	
	$style=vb_style_fontfamily($style,$data,'caption_typography','font_family');
	$style=vb_style_fontfamily($style,$data,'title_typography','font_family');
	$style=vb_style_fontfamily($style,$data,'text_typography','font_family');
  	$style=vb_style_fontfamily($style,$data,'excerpt_typography','font_family');
  	$style=vb_style_fontfamily($style,$data,'meta_typography','font_family');
  	$style=vb_style_fontfamily($style,$data,'more_typography','font_family');
	$style=vb_style_fontfamily($style,$data,'button_typography','font_family');
	$style=vb_icon_fontfamily($style,$data,'button_icon');
 	$style=vb_style_fontfamily($style,$data,'read_more_typography','font_family');
	$style=vb_style_fontfamily($style,$data,'category_typography','font_family');
	$style=vb_style_fontfamily($style,$data,'pagination_typography','font_family');
 
 	$style=vb_style_fontfamily($style,$data,'nav_label_typography','font_family');
 	$style=vb_style_fontfamily($style,$data,'nav_description_typography','font_family');
	
	$style=vb_style_fontfamily($style,$data,'menu_label_typography','font_family');
	$style=vb_style_fontfamily($style,$data,'menu_description_typography','font_family');
	
	
  	$style=vb_style_fontfamily($style,$data,'drop_label_typography','font_family');
  	$style=vb_style_fontfamily($style,$data,'drop_description_typography','font_family');  
	
	
   	$style=vb_style_fontfamily($style,$data,'side_heading_typography','font_family');
	$style=vb_icon_fontfamily($style,$data,'side_heading_icon');
  	$style=vb_style_fontfamily($style,$data,'side_label_typography','font_family');
  	$style=vb_style_fontfamily($style,$data,'side_description_typography','font_family');    
	
  	$style=vb_style_fontfamily($style,$data,'price_typography','font_family'); 	  
  	$style=vb_style_fontfamily($style,$data,'price_sale_typography','font_family'); 	  
  	$style=vb_style_fontfamily($style,$data,'price_regular_typography','font_family'); 	  
  	$style=vb_style_fontfamily($style,$data,'countdown_typography','font_family'); 	  
  	$style=vb_style_fontfamily($style,$data,'countdown_text_typography','font_family'); 	  
  	$style=vb_style_fontfamily($style,$data,'progress_text_typography','font_family'); 	  
 	
	 
   	$style=vb_style_fontfamily($style,$data,'badge_typography','font_family'); 	  
  	$style=vb_style_fontfamily($style,$data,'product_button_typography','font_family'); 	  
  	$style=vb_style_fontfamily($style,$data,'addcart_typography','font_family'); 	  
  	$style=vb_style_fontfamily($style,$data,'stock_typography','font_family'); 		 

 	  
	if(!empty($data['meta'])){
 	foreach($data['meta'] as $value){
   		$style=vb_icon_fontfamily($style,$value,'icon');
 	}
	}	   
	  
	return $style;
	
}
}
 
/*************************************************************************************************************************************************************************
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
 																			Global Style
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
**************************************************************************************************************************************************************************/ 
if( ! function_exists( 'vb_global_style_css' ) ) {
function vb_global_style_css($name='--vb-global',$data='',$id='',$responsive='') {
	$css='';
	$css.=vb_var_unit($name.'-body-wt',$data,$id.'_width'.$responsive,'px');
	$css.=vb_var_padding_block($name.'-mg',$data,$id.'_element_margin'.$responsive);
	$css.=vb_var_padding_block($name.'-pd',$data,$id.'_element_padding'.$responsive);
 	if(empty($responsive)){ 
	$css.=vb_var_background_color($name.'-primary',$data,$id.'_primary_background');
	$css.=vb_var_background_color($name.'-primary-hv',$data,$id.'_primary_hover_background');
 	$css.=vb_var($name.'-primary-cr',$data,$id.'_primary_color');
	$css.=vb_var($name.'-primary-hv-cr',$data,$id.'_primary_hover_color');
	
 	$css.=vb_var($name.'-primary-bg-cr',vb_empty($data,$id.'_primary_background'),'first');
	$css.=vb_var($name.'-primary-hv-bg-cr',vb_empty($data,$id.'_primary_hover_background'),'first');
	
	$css.=vb_var($name.'-lk-cr',$data,$id.'_link_color');
	$css.=vb_var($name.'-lk-hv-cr',$data,$id.'_link_hover_color');
	$css.=vb_var_unit($name.'-ti-duration',$data,$id.'_transition','ms');
	$css.=vb_var($name.'-tl-cr',$data,$id.'_title_color');
	$css.=vb_var($name.'-cr',$data,$id.'_color');
	$css.=vb_var($name.'-ex-cr',$data,$id.'_excerpt_color');
	$css.=vb_var($name.'-hl-cr',$data,$id.'_highlight_color');
	$css.=vb_var($name.'-gry-cr',$data,$id.'_grey_color');
	$css.=vb_var($name.'-gry-bg',$data,$id.'_grey_background');
	$css.=vb_var($name.'-br-cr',$data,$id.'_border_color');
	$css.=vb_var_border_radius($name,$data,$id.'_radius');
	$css.=vb_var_border_radius($name.'-btn',$data,$id.'_button_radius');
		
		
	$css.=vb_var_background_color($name.'-box',$data,$id.'_box_background');
	$css.=vb_var_background_color($name.'-box-hv',$data,$id.'_box_hover_background');
	$css.=vb_var_border($name.'-box',$data,$id.'_box_border');
	$css.=vb_var_border($name.'-box-hv',$data,$id.'_box_hover_border');
	$css.=vb_var_box_shadow($name.'-box',$data,$id.'_box_shadow');
	$css.=vb_var_box_shadow($name.'-box-hv',$data,$id.'_box_hover_shadow');
	$css.=vb_var_border_radius($name.'-box',$data,$id.'_box_radius');
	  
	}
	return $css;
	
}
}
/*************************************************************************************************************************************************************************
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
 																			Typography
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
**************************************************************************************************************************************************************************/ 
if( ! function_exists( 'vb_var_typography' ) ) {
function vb_var_typography($name='',$data='',$id='',$responsive='' ) {
   	  $css='';
 	if(!empty($data[$id])){
  		 $typography =  $data[$id];
		if(empty($responsive)){ 
			$css.=vb_var($name.'-fn-fm',$typography,'font_family');
			$css.=vb_var($name.'-fn-wt',$typography,'font_weight');
			$css.=vb_var($name.'-txt-tf',$typography,'text_transform');
			$css.=vb_var($name.'-fn-st',$typography,'font_style');
			$css.=vb_var($name.'-txt-dec',$typography,'text_decoration'); 
		} 
  		$css.=vb_var_size($name.'-fn-sz',$typography,'font_size'.$responsive,'px');
  		$css.=vb_var_size($name.'-li-ht',$typography,'line_height'.$responsive,'em','',true);
  		$css.=vb_var_size($name.'-lt-sp',$typography,'letter_spacing'.$responsive,'px');
  		$css.=vb_var_size($name.'-wd-sp',$typography,'word_spacing'.$responsive,'px');
		 
	}
 
	return $css;
	
}
}
/*************************************************************************************************************************************************************************
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
 																			Typography
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
**************************************************************************************************************************************************************************/ 
if( ! function_exists( 'vb_var_typo' ) ) {
function vb_var_typo($name='',$data='',$id='',$responsive='' ) {
   	  $css='';
 	if(!empty($data[$id])){
  		 $typography =  $data[$id];
		if(empty($responsive)){ 
 			$css.=vb_var($name.'-fn-wt',$typography,'font_weight');
			$css.=vb_var($name.'-txt-tf',$typography,'text_transform');
			$css.=vb_var($name.'-fn-st',$typography,'font_style');
			$css.=vb_var($name.'-txt-dec',$typography,'text_decoration'); 
		} 
   		$css.=vb_var_size($name.'-fn-sz',$typography,'font_size'.$responsive);
   		$css.=vb_var_size($name.'-li-ht',$typography,'line_height'.$responsive,'em','',true);
 		 
	}
 
	return $css;
	
}
}
/*************************************************************************************************************************************************************************
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
 																			Items
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
**************************************************************************************************************************************************************************/ 
if( ! function_exists( 'vb_var_items' ) ) {
function vb_var_items($data='',$responsive='' ) {
	$css='';
	$css.=vb_var('--vb-flex-dir',$data,'flex_direction'.$responsive);
	$css.=vb_var('--vb-ju-cn',$data,'justify_content'.$responsive);
	$css.=vb_var('--vb-ag-cn',$data,'align_content'.$responsive);
	$css.=vb_var('--vb-flex-wrap',$data,'flex_wrap'.$responsive);
	
	  
	$css.=vb_var_gap('--vb',$data,'gap'.$responsive);
 

	return $css;
	
}
}
/*************************************************************************************************************************************************************************
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
 																	 Boxed Style Css
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
**************************************************************************************************************************************************************************/ 
if( ! function_exists( 'vb_box_style_css' ) ) {
function vb_box_style_css($data='',$responsive='' ) {
	$css=''; 
	$box= vb_empty($data,'box');
	$css.=vb_style_css('--vb-box',$data,'box',$responsive);
	if($box=='boxed-item'){
  		$css.=vb_style_css('--vb-item',$data,'box',$responsive);
	}
  	$css.=vb_style_css('--vb-item',$data,'item',$responsive);
	if(empty($responsive)){
   		if($box !=='boxed-item'){
 	 	$css.=vb_var_between_border('--vb-bw',$data,'between_border');
		}
  	}
 	return $css;
}
}
/*************************************************************************************************************************************************************************
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
 																	module Style css
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
**************************************************************************************************************************************************************************/ 
if( ! function_exists( 'vb_module_style_css' ) ) {
function vb_module_style_css($data='',$responsive='' ) {
	$css=''; 
  	$css.='';
	$css.=vb_var('--vb-ag-cn',$data,'align_content'.$responsive);
	$css.=vb_var('--vb-ag',$data,'align'.$responsive);

	if(vb_empty($data,'layout')!=='center' && vb_empty($data,'layout')!=='glider_center'){
		$css.=vb_var('--vb-layout-ag',$data,'layout_align'.$responsive);
	}
	
	$css.=vb_var_unit('--vb-gap',$data,'between'.$responsive,'px');
  
 	return $css;
}
}
/*************************************************************************************************************************************************************************
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
 																	Image Style css
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
**************************************************************************************************************************************************************************/ 
if( ! function_exists( 'vb_image_style_css' ) ) {
function vb_image_style_css($data='',$responsive='' ) {
	$css='';
	$css.=vb_var('--vb-img-ratio',$data,'image_ratio'.$responsive);
	$css.=vb_style_css('--vb-img-thumb',$data,'image_thumbnail',$responsive);

	if(empty($responsive)){ 
		$css.=vb_var('--vb-img-aw-cr',$data,'image_arrow_color');
		$css.=vb_var('--vb-img-aw-hv-cr',$data,'image_arrow_hover_color');
		$css.=vb_var('--vb-img-pg-cr',$data,'image_pager_color');
		$css.=vb_var('--vb-img-pg-hv-cr',$data,'image_pager_hover_color');
 		
		$css.=vb_var_unit('--vb-zoomove-sz',$data,'zoomove_size','');
		$css.=vb_var('--vb-zoomove-bg',$data,'zoomove_background');
  		if(!empty($data['object_fit'])){
			$css.=vb_var('--vb-img-ob-fit',$data,'object_fit');
 			$css.=vb_var('--vb-img-ob-pos',$data,'object_position');
		} 
  		if(!empty($data['featured_image_object_fit'])){
 			$css.=vb_var('--vb-img-ob-fit',$data,'featured_image_object_fit');
			$css.=vb_var('--vb-img-ob-pos',$data,'featured_image_object_position');
		}
 	}
	
 	$css.=vb_style_css('--vb-img',$data,'image',$responsive);
	$css.=vb_style_css('--vb-featured-img',$data,'featured_image'.$responsive); 	 
 	$css.=vb_style_css('--vb-cap',$data,'caption',$responsive);
	
 	return $css;
	
}
}

 

/*************************************************************************************************************************************************************************
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
 																	Image Style css
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
**************************************************************************************************************************************************************************/ 
if( ! function_exists( 'vb_thumbnail_style_css' ) ) {
function vb_thumbnail_style_css($data='',$responsive='' ) {
	$css='';
	$css.=vb_var('--vb-tm-ratio',$data,'thumbnail_ratio'.$responsive);
 
  	if(empty($responsive)){ 
  		if(!empty($data['thumbnail_object_fit'])){
			$css.=vb_var('--vb-tm-ob-fit',$data,'thumbnail_object_fit');
 			$css.=vb_var('--vb-tm-ob-pos',$data,'thumbnail_object_position');
		} 
 	}
	
 	$css.=vb_style_css('--vb-tm',$data,'thumbnail',$responsive,'','','px');
  	
 	return $css;
	
}
}
/*************************************************************************************************************************************************************************
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
 																	Image Style css
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
**************************************************************************************************************************************************************************/ 
if( ! function_exists( 'vb_avatar_style_css' ) ) {
function vb_avatar_style_css($data='',$responsive='' ) {
	$css='';
 	
 	$css.=vb_var_size('--vb-dt-sp',$data,'avatar_space'.$responsive);
	$css.=vb_var_size('--vb-avatar-sz',$data,'avatar_size'.$responsive,'px');
   	if(empty($responsive)){ 
 
 		$css.=vb_var_border('--vb-avatar',$data,'avatar_border');
		$css.=vb_var_box_shadow('--vb-avatar',$data,'avatar_shadow');
		$css.=vb_var_border_radius('--vb-avatar',$data,'avatar_radius');
 		$css.=vb_var_border('--vb-avatar-hv',$data,'avatar_hover_border');
		$css.=vb_var_box_shadow('--vb-avatar-hv',$data,'avatar_hover_shadow');
   		$css.=vb_var_unit('--vb-avatar-ti',$data,'avatar_transition','ms');
 	}
 	return $css;
	
}
}
 
/*************************************************************************************************************************************************************************
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
																	Meta Style Css
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
**************************************************************************************************************************************************************************/ 
if( ! function_exists( 'vb_meta_style_css' ) ) {
function vb_meta_style_css($data='',$responsive='' ) {
	$css='';
 	if(empty($responsive)){ 
		$css.=vb_var('--vb-meta-separator',$data,'meta_separator');
		$css.=vb_var('--vb-meta-author-cr',$data,'meta_author_color');
		$css.=vb_var('--vb-meta-author-fn-wt',$data,'meta_author_font_weight');
		$css.=vb_var_unit('--vb-meta-avatar-sz',$data,'meta_avatar_size','em');
 	}
   	$css.=vb_style_css('--vb-meta',$data,'meta',$responsive,'','px','%','em');
 	return $css;
}
} 
/*************************************************************************************************************************************************************************
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
																	Scoial Style Css
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
**************************************************************************************************************************************************************************/ 
 
if( ! function_exists( 'vb_social_style_css' ) ) {
function vb_social_style_css($data='',$responsive='' ) {
	$css=''; 
 	$css.=vb_var_unit('--vb-scl-gap',$data,'social_between'.$responsive,'px');
	$css.=vb_var_size('--vb-scl-sz',$data,'social_size'.$responsive);
	$css.=vb_var_size('--vb-scl-pd',$data,'social_padding'.$responsive);
	if(empty($responsive)){ 
 
		$css.=vb_var('--vb-scl-bg',$data,'social_background');
		$css.=vb_var('--vb-scl-cr',$data,'social_color');
		$css.=vb_var_border('--vb-scl',$data,'social_border');
		$css.=vb_var_box_shadow('--vb-scl',$data,'social_shadow');
		$css.=vb_var_border_radius('--vb-scl',$data,'social_radius');
		$css.=vb_var('--vb-scl-hv-bg',$data,'social_hover_background');
		$css.=vb_var('--vb-scl-hv-cr',$data,'social_hover_color'); 
		$css.=vb_var_border('--vb-scl-hv',$data,'social_hover_border');
		$css.=vb_var_box_shadow('--vb-scl-hv',$data,'social_hover_shadow');
 	}
  
  	return $css;
}
}
 
 
 
 
 
/*************************************************************************************************************************************************************************
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
 																			Slider Style
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
**************************************************************************************************************************************************************************/ 
if( ! function_exists( 'vb_slider_style_css' ) ) {
function vb_slider_style_css($data='',$responsive='' ) {
	$css='';
 	if(!empty($data['pager'])){
		$css.=vb_style_css('--vb-pg',$data,'pager',$responsive);
 	}
	if(!empty($data['arrows'])){ 
		$css.=vb_style_css('--vb-aw',$data,'arrows',$responsive,'','%');
  	}
  	return $css;
}
}
/*************************************************************************************************************************************************************************
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
 																			Search Style
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
**************************************************************************************************************************************************************************/ 
if( ! function_exists( 'vb_search_style_css' ) ) {
function vb_search_style_css($data='',$responsive='',$unit='px') {
	$css='';
	
 	$css.=vb_var('--vb-srh-wt',$data,'search_width'.$responsive,$unit);	
   	$css.=vb_var_unit('--vb-srh-ht',$data,'search_height'.$responsive,'px');	
	$css.=vb_var_size('--vb-srh-pd',$data,'search_padding'.$responsive);
	if(empty($responsive)){ 
  	$css.=vb_var('--vb-srh-cr',$data,'search_color');
   	$css.=vb_var_background_color('--vb-srh',$data,'search_background');
 	$css.=vb_var_border_block('--vb-srh',$data,'search_border');
	$css.=vb_var_box_shadow('--vb-srh',$data,'search_shadow');
	$css.=vb_var_border_radius('--vb-srh',$data,'search_radius');
  	$css.=vb_global_style_css('--vb-srh-global',$data,'global');
 
 	}
	$css.=vb_var_typography('--vb-srh',$data,'search_typography',$responsive);
 	$css.=vb_style_css('--vb-srh-cat',$data,'search_category',$responsive); 
	$css.=vb_style_css('--vb-srh-btn',$data,'search_button',$responsive); 
 	 
 	return $css;
}
} 
/*************************************************************************************************************************************************************************
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
 																 Menu Style Css
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
**************************************************************************************************************************************************************************/ 
if( ! function_exists( 'vb_menu_style_css' ) ) {
function vb_menu_style_css($name='',$data=array(),$id='',$responsive='' ) {
	$css='';
	 
   	$css.=vb_style_css($name.'-box',$data,$id.'_box',$responsive,'','','px');
 	
	if(empty($responsive)){ 
  		$css.=vb_var_unit($name.'-head-ht',$data,$id.'_heading_height'.$responsive,'px');
		$css.=vb_var_background_color($name.'-head',$data,$id.'_heading_background');
		$css.=vb_var_border($name.'-head',$data,$id.'_heading_border');
		$css.=vb_var($name.'-head-cr',$data,$id.'_heading_color');
 		$css.=vb_var_typography($name.'-head',$data,$id.'_heading_typography'.$responsive);
  		$css.=vb_var($name.'-head-icn-cr',$data,$id.'_heading_icon_color');
		$css.=vb_var_size($name.'-head-icn-sz',$data,$id.'_heading_icon_size','em');
 		$css.=vb_var($name.'-close-cr',$data,$id.'_close_color');	
		$css.=vb_var_size($name.'-close-sz',$data,$id.'_close_size','em');	 
 

 		$css.=vb_var_padding_block($name.'-mg',$data,$id.'_margin');		 
		$css.=vb_var_unit($name.'-ht',$data,$id.'_height_element','px');
		$css.=vb_var_unit($name.'-sticky-ht',$data,$id.'_sticky_height_element','px');		  
		$css.=vb_var_between_border($name.'-bw',$data,$id.'_between_border');	
	}
  	$css.=vb_var_unit($name.'-gap',$data,$id.'_between'.$responsive,'px');
   	$css.=vb_style_css($name.'-item',$data,$id.'_item',$responsive,true); 
	
	if(empty($responsive)){ 
		$css.=vb_var($name.'-icn-cr',$data,$id.'_icon_color');
		$css.=vb_var($name.'-icn-hv-cr',$data,$id.'_icon_hover_color');
		$css.=vb_var($name.'-icn-st',$data,$id.'_icon_weight');
		
		$css.=vb_var_background_color($name.'-icn',$data,$id.'_icon_background');
		$css.=vb_var_background_color($name.'-icn-hv',$data,$id.'_icon_hover_background');
	}
	$css.=vb_var_size($name.'-icn-sz',$data,$id.'_icon_size'.$responsive,'em','','',true);
  	$css.=vb_style_css($name.'-lab',$data,$id.'_label',$responsive);
 	$css.=vb_style_css($name.'-des',$data,$id.'_description',$responsive);
	
	if(empty($responsive)){ 
		$css.=vb_var($name.'-pot-cr',$data,$id.'_pointer_color');
		$css.=vb_var($name.'-pot-hv-cr',$data,$id.'_pointer_hover_color');
	}
	$css.=vb_var_size($name.'-pot-sz',$data,$id.'_pointer_size'.$responsive,'px');
	
	if(empty($responsive)){ 
		$css.=vb_var_background_color($name.'-primary',$data,$id.'_primary_background');
		$css.=vb_var($name.'-primary-bg-cr',vb_empty($data,$id.'_primary_background'),'first');
		$css.=vb_var($name.'-primary-cr',$data,$id.'_primary_color');
	
		$css.=vb_var_background_color($name.'-primary-hv',$data,$id.'_primary_hover_background');
		$css.=vb_var($name.'-primary-hv-bg-cr',vb_empty($data,$id.'_primary_hover_background'),'first');
		$css.=vb_var($name.'-primary-hv-cr',$data,$id.'_primary_hover_color');
 		
	}


 	return $css;

}	
}
 
 
/*************************************************************************************************************************************************************************
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
 																Title Box 
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
**************************************************************************************************************************************************************************/
if( ! function_exists( 'vb_tbox_style_css' ) ) {
function vb_tbox_style_css($data=array(),$responsive='') {
	$css='';

	$css.=vb_var_title_align('--vb-tbox-wrap',$data,'tbox_wrap_align'.$responsive);
  	$css.=vb_style_css('--vb-tbox-wrap',$data,'tbox_wrap',$responsive);
  	$css.=vb_style_css('--vb-tbox-side',$data,'tbox_side',$responsive,'','','px');
    	$css.=vb_style_css('--vb-tbox',$data,'tbox',$responsive,'','px','%','em');
	$css.=vb_style_css('--vb-tab',$data,'tab',$responsive,'','px','%','em');
	$css.=vb_style_css('--vb-view',$data,'view_all',$responsive,'','px','%','em');
 	return $css;

}
}  

 
/*************************************************************************************************************************************************************************
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
 															 			form Style Css
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
**************************************************************************************************************************************************************************/
if( ! function_exists( 'vb_form_style_css' ) ) {
function vb_form_style_css( $data=array(),$responsive='' ) {
   	$css='';
	
	$css.=vb_var_size('--vb-form-sp',$data,'form_space'.$responsive,'px');
 	$css.=vb_var_unit('--vb-form-gap',$data,'form_between'.$responsive,'px');

	if(empty($responsive)){ 
	   	$css.=vb_var('--vb-form-lk-cr',$data,'form_link_color');
	   	$css.=vb_var('--vb-form-lk-hv-cr',$data,'form_link_hover_color');
	   	$css.=vb_var('--vb-form-label-cr',$data,'form_label_color');
	   	$css.=vb_var('--vb-form-cr',$data,'form_color');
	   	$css.=vb_var('--vb-form-hl-cr',$data,'form_highlight_color');
		$css.=vb_var_border_radius('--vb-form-fld-textarea',$data,'form_field_textarea_radius'); 
 	}
	
    $css.=vb_var_typography('--vb-form-label',$data,'form_label_typography');
   	$css.=vb_var_typography('--vb-form',$data,'form_typography');
  	
   	$css.=vb_style_css('--vb-form-fld',$data,'form_field',$responsive);
	$css.=vb_var_size('--vb-form-fld-textarea-ht',$data,'form_field_textarea_height'.$responsive,'px');
	
	$css.=vb_style_css('--vb-form-btn',$data,'form_button',$responsive);
 	 
   
	return $css;
	
}
}


/*************************************************************************************************************************************************************************
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
 															 			Blog Css
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
************************************************************************************************************************************************************************** /
*/
if( ! function_exists( 'vb_blog_style_css' ) ) {
function vb_blog_style_css( $data=array(),$responsive='' ) {
   	$css='';
 
	$css.=vb_tbox_style_css($data,$responsive); 
   	$css.=vb_module_style_css($data,$responsive); 
	$css.=vb_slider_style_css($data,$responsive ); 
 	$css.=vb_box_style_css($data,$responsive); 
  	$css.=vb_image_style_css($data,$responsive); 
   	$css.=vb_style_css('--vb-tl',$data,'title',$responsive);
 	$css.=vb_style_css('--vb-ex',$data,'excerpt',$responsive);	
	$css.=vb_meta_style_css($data,$responsive); 
	$css.=vb_style_css('--vb-read',$data,'read_more',$responsive);
	$css.=vb_style_css('--vb-category',$data,'category',$responsive);
  	$css.=vb_style_css('--vb-pagination',$data,'pagination',$responsive); 
	$css.=vb_var_size('--vb-featured-img-wt',$data,'featured_image_width'.$responsive,'%'); 	 
	$css.=vb_var('--vb-featured-img-ob-fit',$data,'object_fit'.$responsive);
 	$css.=vb_var('--vb-featured-img-ob-pos',$data,'object_position'.$responsive);
	return $css;
	
}
}
/*************************************************************************************************************************************************************************
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
 															 			Blog Second
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
**************************************************************************************************************************************************************************/
if( ! function_exists( 'vb_blog_second_style_css' ) ) {
function vb_post_second_style_css($wrapper='',$data=array(),$responsive='' ) {
   	$css='';
	$layout =vb_empty($data,'layout');
	if($layout !== 'start' && $layout !== 'top'&& $layout !== 'end' && $layout !== 'center' ){
		
		$font_size_css =vb_var_typography('--vb-tl',$data,'title_typography_second',$responsive);
		$font_size_css.=vb_var_typography('--vb-ex',$data,'excerpt_typography_second',$responsive);
		$font_size_css.=vb_var_typography('--vb-meta',$data,'meta_typography_second',$responsive);
		$font_size_css.=vb_var_typography('--vb-read',$data,'read_more_typograph_second',$responsive); 
		$font_size_css.=vb_var_typography('--vb-read',$data,'read_more_typograph_second',$responsive);
		
		$font_size_css.=vb_var_typography('--vb-price',$data,'price_typography_second',$responsive);
		$font_size_css.=vb_var_typography('--vb-price-cur',$data,'price_currency_typography_second',$responsive);
		$font_size_css.=vb_var_typography('--vb-price-sale',$data,'price_sale_typography_second',$responsive);
		$font_size_css.=vb_var_typography('--vb-price-sale-cur',$data,'price_sale_currency_typography_second',$responsive);		
		$font_size_css.=vb_var_typography('--vb-price-regular',$data,'price_regular_typography_second',$responsive);
		$font_size_css.=vb_var_typography('--vb-price-regular-cur',$data,'price_regular_currency_typography_second',$responsive);
					  
 		$font_size_css.=vb_var_typography('--vb-cd-num',$data,'countdown_number_second',$responsive);
		$font_size_css.=vb_var_typography('--vb-cd-txt',$data,'countdown_text_typography_second',$responsive);				
		$font_size_css.=vb_var_unit('--vb-cd-icn-sz',$data,'countdown_icon_size_second'.$responsive,'em');				
 		$font_size_css.=vb_var_size('--vb-rating-star-sz',$data,'rating_star_size_second'.$responsive,'px');	
 		$font_size_css.=vb_var_typography('--vb-rating',$data,'rating_typography_second',$responsive);	
		$font_size_css.=vb_var_typography('--vb-product-btn',$data,'button_typography_second',$responsive);	
		$font_size_css.=vb_var_typography('--vb-addcart',$data,'addcart_typography_second',$responsive);	
		$font_size_css.=vb_var_typography('--vb-stock',$data,'stock_typography_second',$responsive);
		$font_size_css.=vb_var_typography('--vb-tl-count',$data,'title_count_typography_second',$responsive);
		 
		$css.=vb_item_css($wrapper.' *:is(.vb-second-font-size'.$responsive.',.vb-second) *',$font_size_css); 
		
		
		if(empty($responsive)){ 
			$layout_align_css =vb_var('--vb-layout-ag',$data,'layout_align_second');
			$css.=vb_item_css($wrapper.' .vb-second *',$layout_align_css); 
		}	
		if($layout !== 'glider_start' && $layout !== 'glider_end'&& $layout !== 'glider_center' && $layout !== 'glider_top' ){	

		$align_css=vb_var('--vb-ag',$data,'align_second'.$responsive);
		$css.=vb_item_css($wrapper.' .vb-second *',$align_css);
		}
		$padding_css=vb_var('--vb-item-pd',$data,'item_padding_second'.$responsive);
		$css.=vb_item_css($wrapper.' .vb-second *',$padding_css); 
	
	
		$width_css =vb_var_size('--vb-img-wt',$data, 'image_width_second'.$responsive,'%');
		$width_css.=vb_var_size('--vb-img-mx-wt',$data, 'image_max_width_second'.$responsive,'%'); 
		$css.=vb_item_css($wrapper.' *:is(.vb-second-width'.$responsive.',.vb-second) *',$width_css); 
		
		$stretch_css='';
		$stretch_css.=vb_var('--vb-img-ratio',$data,'image_ratio_second'.$responsive);
 		$stretch_css.=vb_var_unit('--vb-img-ht',$data,'image_height_second'.$responsive,'px');
		
		$css.=vb_item_css($wrapper.' *:is(.vb-second-stretch'.$responsive.',.vb-second) *',$stretch_css); 
 	}
 	return $css;
}
}

 
/*************************************************************************************************************************************************************************
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
 															 			Product Style Css
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
**************************************************************************************************************************************************************************/
if( ! function_exists( 'vb_product_style_css' ) ) {
function vb_product_style_css( $data=array(),$responsive='' ) {
   	$css='';
 
 	$css.=vb_tbox_style_css($data,$responsive); 
   	$css.=vb_module_style_css($data,$responsive); 
	$css.=vb_slider_style_css($data,$responsive ); 
 	$css.=vb_box_style_css($data,$responsive); 
  	$css.=vb_image_style_css($data,$responsive);
  	$css.=vb_countdown_style_css($data,$responsive);
  	$css.=vb_product_progress_style_css($data,$responsive);
	$css.=vb_style_css('--vb-tl',$data,'title',$responsive);
   	$css.=vb_style_css('--vb-tl-count',$data,'title_count',$responsive);
 	$css.=vb_style_css('--vb-ex',$data,'excerpt',$responsive);	
 	$css.=vb_price_style_css($data,$responsive); 
  	$css.=vb_rating_style_css($data,$responsive); 
	$css.=vb_meta_style_css($data,$responsive); 
	$css.=vb_product_badge_css($data,$responsive);
	$css.=vb_stock_style_css($data,$responsive);
 	$css.=vb_style_css('--vb-dt-bt',$data,'details_bottom',$responsive);
 	$css.=vb_style_css('--vb-wrap-hv',$data,'wrap_hover',$responsive);
 	$css.=vb_style_css('--vb-product-btn',$data,'button',$responsive,'','px','%','em');
	$css.=vb_style_css('--vb-addcart',$data,'addcart',$responsive,'','px','%','em');
 	$css.=vb_style_css('--vb-pagination',$data,'pagination',$responsive); 	 
	$css.=vb_style_css('--vb-featured-img',$data,'featured_image_width'.$responsive,'','%'); 	 
	$css.=vb_var('--vb-featured-img-ob-fit',$data,'object_fit'.$responsive);
 	$css.=vb_var('--vb-featured-img-ob-pos',$data,'object_position'.$responsive);
	return $css;
	
}
}
 
/*************************************************************************************************************************************************************************
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
 															 			Price Style Css
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
**************************************************************************************************************************************************************************/
if( ! function_exists( 'vb_price_style_css' ) ) {
function vb_price_style_css( $data=array(),$responsive='' ) {
   	$css='';

 
	$css.=vb_var_size('--vb-price-sp',$data,'price_space'.$responsive);
 	$css.=vb_var_unit('--vb-price-gap',$data,'price_between'.$responsive,'px');
 	if(empty($responsive)){ 
		$css.=vb_var_direction_align('--vb-price','var(--vb-price-ag,var(--dt-ag))','var(--vb-price-ag-ver,center)',$data,'price');
		$css.=vb_var('--vb-price-ag',$data,'price_align');
		$css.=vb_var('--vb-price-ag-ver',$data,'price_align_vertical');
	   	$css.=vb_var('--vb-price-cr',$data,'price_color');
	   	$css.=vb_var('--vb-price-cur-cr',$data,'price_currency_color');
	   	$css.=vb_var('--vb-price-sale-cr',$data,'price_sale_color');
	   	$css.=vb_var('--vb-price-sale-cur-cr',$data,'price_sale_currency_color');
		
	   	$css.=vb_var('--vb-price-regular-cr',$data,'price_regular_color');
	   	$css.=vb_var('--vb-price-regular-cur-cr',$data,'price_regular_currency_color');	
	   	$css.=vb_var('--vb-price-regular-line-cr',$data,'price_regular_line_color');	
	   	$css.=vb_var_unit('--vb-price-regular-line-rotate',$data,'price_regular_line_rotate','deg');	
  	}
 	$css.=vb_var_typography('--vb-price',$data,'price_typography',$responsive);
	$css.=vb_var_typography('--vb-price-cur',$data,'price_currency_typography',$responsive);

	$css.=vb_var_typography('--vb-price-sale',$data,'price_sale_typography',$responsive);
	$css.=vb_var_typography('--vb-price-sale-cur',$data,'price_sale_currency_typography',$responsive);
	
	$css.=vb_var_typography('--vb-price-regular',$data,'price_regular_typography',$responsive);
	$css.=vb_var_typography('--vb-price-regular-cur',$data,'price_regular_currency_typography',$responsive);	
 	return $css;
	
}
} 
/*************************************************************************************************************************************************************************
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
 															 			Rating Style Css
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
***************************************************************************************************************************************************************************/
if( ! function_exists( 'vb_rating_style_css' ) ) {
function vb_rating_style_css( $data=array(),$responsive='' ) {
   	$css='';
	$css.=vb_var_size('--vb-rating-sp',$data,'rating_space'.$responsive,'px');
	$css.=vb_var('--vb-rating-ag',$data,'rating_align'.$responsive);
	$css.=vb_var_unit('--vb-rating-gap',$data,'rating_between'.$responsive,'px');
  	$css.=vb_style_css('--vb-rating',$data,'rating_text',$responsive);
  	$css.=vb_var_size('--vb-rating-star-sz',$data,'rating_star_size'.$responsive);
   	if(empty($responsive)){ 
	   	$css.=vb_var('--vb-rating-star-cr',$data,'rating_star_color');
	   	$css.=vb_var('--vb-rating-star-empty-cr',$data,'rating_star_empty_color');
		$css.=vb_var_text_stroke('--vb-rating-star',$data,'rating_star_text_stroke');
		$css.=vb_var('--vb-rating-num-cr',$data,'rating_number_color');
		$css.=vb_var('--vb-rating-num-fn-wt',$data,'rating_number_font_weight');
	
    } 
	return $css;
	
}
}
/*************************************************************************************************************************************************************************
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
 															 			Countdown Style Css
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
***************************************************************************************************************************************************************************/
if( ! function_exists( 'vb_countdown_style_css' ) ) {
function vb_countdown_style_css( $data=array(),$responsive='' ) {
   	$css='';
   	if(empty($responsive)){ 
	$css.=vb_var_align_between('--vb-cd',$data,'countdown_align');
	$css.=vb_var('--vb-cd-dv-cr',$data,'countdown_divider_color');
	}
	if(!empty($data['countdown_align'])){
	unset($data['countdown_align']);
	}
  	$css.=vb_style_css('--vb-cd',$data,'countdown',$responsive,'','px','%','em');
	$css.=vb_style_css('--vb-cd-num',$data,'countdown_number',$responsive);
	$css.=vb_style_css('--vb-cd-txt',$data,'countdown_text',$responsive);
  
	return $css;
	
}
}
/*************************************************************************************************************************************************************************
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
 															 			Product Progress Style Css
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
***************************************************************************************************************************************************************************/
if( ! function_exists( 'vb_product_progress_style_css' ) ) {
function vb_product_progress_style_css( $data=array(),$responsive='' ) {
   	$css='';
 	$css.=vb_var_size('--vb-product-progress-sp',$data,'progress_space'.$responsive,'px');
 	$css.=vb_var_size('--vb-product-progress-bar-sp',$data,'progress_bar_space'.$responsive,'px');
	$css.=vb_var_typography('--vb-product-progress-txt',$data,'progress_text_typography',$responsive);
	
   	if(empty($responsive)){ 
	$css.=vb_var('--vb-product-progress-txt-cr',$data,'progress_text_color');
	$css.=vb_var('--vb-product-progress-num-cr',$data,'progress_number_color');
	$css.=vb_var('--vb-product-progress-num-fn-wt',$data,'progress_number_font_weight');

	$css.=vb_var_unit('--vb-product-progress-bar-ht',$data,'progress_bar_height','px');
	$css.=vb_var('--vb-product-progress-bar-bg',$data,'progress_bar_background');
	$css.=vb_var_background_color('--vb-product-progress-bar-fill',$data,'progress_bar_fill_background');
	$css.=vb_var_border_radius('--vb-product-progress-bar',$data,'progress_bar_radius'); 
	}
  	return $css;
	
}
} 
/*************************************************************************************************************************************************************************
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
 															 			Stock Style Css
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
***************************************************************************************************************************************************************************/
if( ! function_exists( 'vb_stock_style_css' ) ) {
function vb_stock_style_css( $data=array(),$responsive='' ) {
   	$css='';
   	if(empty($responsive)){ 
 	$css.=vb_var('--vb-instock-cr',$data,'instock_color');
 	$css.=vb_var('--vb-outofstock-cr',$data,'outofstock_color');
 	$css.=vb_var('--vb-backorder-cr',$data,'backorder_color');
 	$css.=vb_var('--vb-stock-cr',$data,'stock_color');
	} 
	$css.=vb_style_css('--vb-stock',$data,'stock',$responsive,'','px','%','em');
	return $css;
	
}
} 
/*************************************************************************************************************************************************************************
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
 															 			Stock Style Css
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
***************************************************************************************************************************************************************************/
if( ! function_exists( 'vb_product_badge_css' ) ) {
function vb_product_badge_css( $data=array(),$responsive='' ) {
   	$css='';
 	$css.=vb_style_css('--vb-product-badge',$data,'badge',$responsive);

	$css.=vb_style_css('--vb-sale',$data,'sale',$responsive);
  	$css.=vb_style_css('--vb-featured',$data,'featured',$responsive);
	$css.=vb_style_css('--vb-comingsoon',$data,'comingsoon',$responsive);
	$css.=vb_style_css('--vb-custom-badge',$data,'custom_badge',$responsive);
	
	return $css;
	
}
} 
 /*************************************************************************************************************************************************************************
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
 															 			Table Style Css
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
***************************************************************************************************************************************************************************/
if( ! function_exists( 'vb_table_style_css' ) ) {
function vb_table_style_css( $data=array(),$responsive='' ) {
   	$css='';
	$css.=vb_var_padding('--vb-table-cell-pd',$data,'table_cell_padding'.$responsive);
	$css.=vb_var_size('--vb-table-label-wt',$data,'table_label_width'.$responsive,'px');
   	if(empty($responsive)){ 
		$css.=vb_var('--vb-table-bg',$data,'table_background');
 		$css.=vb_var('--vb-table-second-bg',$data,'table_second_background'); 
		$css.=vb_var_border('--vb-table',$data,'table_border'); 
 		$css.=vb_var('--vb-table-br-col',$data,'table_border_collapse'); 
 		$css.=vb_var_border('--vb-table-cell',$data,'table_cell_border'); 
 

 		$css.=vb_var('--vb-table-label-cr',$data,'table_label_color');
		$css.=vb_var('--vb-table-value-cr',$data,'table_value_color');
	} 
	$css.=vb_var_typography('--vb-table-label',$data,'table_label_typography',$responsive);
	$css.=vb_var_typography('--vb-table-value',$data,'table_value_typography',$responsive);
	return $css;
	
}
} 

 /*************************************************************************************************************************************************************************
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
 															 			Shape Style Css
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
***************************************************************************************************************************************************************************/
if( ! function_exists( 'vb_background_shape_style_css' ) ) {
function vb_background_shape_style_css( $name='', $data='',$id='',$responsive='' ) {
 	if(empty($data[$id.'_background_shape']['shape'])){
		return '';
	}
 	$background_shape =  $data[$id.'_background_shape'];
	
   	$css='';
	$css.=vb_var_padding_block($name.'-bg-shape-offset',$background_shape,'offset'.$responsive);		 

  
	$left='left';
	$right='right';
	if(is_rtl()){
		 $left='right';
		 $right='left'; 
	}
	$css.=vb_var_size($name.'-bg-shape-rt',$background_shape,$right.$responsive,'px');
	$css.=vb_var_size($name.'-bg-shape-lt',$background_shape,$left.$responsive,'px');
  	$css.=vb_var_border_radius_block($name.'-bg-shape',$background_shape,'radius');
	 
	
	return $css;
}
}  
	 