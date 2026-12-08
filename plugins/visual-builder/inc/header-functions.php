<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit; // Exit if accessed directly.
}
/*************************************************************************************************************************************************************************
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
 																	Nav Class
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
**************************************************************************************************************************************************************************/
if( ! function_exists( 'vb_nav_classes' ) ) {
function vb_nav_classes($data='',$id=false,$type=''){
  	$classes=array();
	$classes[]='vb-menu vb-nav-list';
	$pointer= vb_empty($data,$type.'pointer',vb_header_default($id.'_pointer')); 
	
	$layout= vb_empty($data,'nav_layout',vb_header_default($id.'_nav_layout'));
 	if($layout!=='start'){
		$classes[]=!empty($layout)?'vb-menu-layout-'.$layout:'';
	}
	$nav_layout_width= vb_empty($data,'nav_layout_width',vb_header_default($id.'_nav_layout_width'));
	if(in_array($nav_layout_width,['custom','full'])){
	$classes[]='vb-nav-width-'.$nav_layout_width;
	}
  	$item_box= vb_empty($data,'nav_item_box',vb_header_default($id.'_nav_item_box'));
	$classes[]=$item_box=='boxed'?'vb-nav-boxed':'';
	
 	$icon_box= vb_empty($data,'nav_icon_box',vb_header_default($id.'_nav_icon_box'));
	$classes[]=$icon_box=='boxed'?'vb-nav-icon-boxed':'';

 	$cat_icon_box= vb_empty($data,'cat_icon_box',vb_header_default($id.'_cat_icon_box'));
	$classes[]=$cat_icon_box=='boxed'?'vb-cat-icon-boxed':'';	

	
	
 	$sub_icon_box= vb_empty($data,'sub_icon_box',vb_header_default($id.'_sub_icon_box'));
	$classes[]=$sub_icon_box=='boxed'?'vb-sub-icon-boxed':'';	

	
	
 	 

	return  join( ' ', $classes );
	 
} 
}
/*************************************************************************************************************************************************************************
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
 																	Nav Icon
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
**************************************************************************************************************************************************************************/
  if( ! function_exists( 'vb_nav_icon' ) ) {
function vb_nav_icon($data='',$id='',$type=''){
	$icon_html='';
 	$icon_type=vb_empty($data,$type.'icon_type',vb_header_default($id.'_icon_type'));
 	
 	if($icon_type =='icon'){
		$icon = vb_empty($data,$type.'icon',vb_header_default($id.'_icon'));
   		$icon_html=' <i class="'.esc_attr(vb_icon_return($icon)).'"></i>';
 
		
	}elseif($icon_type =='image'){
		$image = vb_empty($data,$type.'image',vb_header_default($id.'_image'));
  		if(!empty($image)){
  		$icon_html=' <i class="vb-menu-image" style="--menu-img:'.vb_var_image($image).'"></i>';
	 	} 
	} 
 	return $icon_html;
} 
}
/*************************************************************************************************************************************************************************
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
 																	Nav Label
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
**************************************************************************************************************************************************************************/
if( ! function_exists( 'vb_nav_label' ) ) {
function vb_nav_label($data='',$id='',$type=''){
	
   	global $user_ID, $user_identity, $user_level;
	
	$label_html='';
 	$label_type=vb_empty($data,$type.'label_type',vb_header_default($id.'_label_type'));
	if($label_type =='text'){
		
		$label_text = vb_empty($data,$type.'label_text',vb_header_default($id.'_label_text'));
  		$label_html='<span>'.wp_kses($label_text,vb_kses()).'</span>';
  	 
	}elseif($label_type =='price' &&  function_exists ( "is_woocommerce" )){
		
   		$label_html='<span>'.WC()->cart->get_cart_subtotal().'</span>';
  	 
	}elseif($label_type =='user' && !empty($user_identity)){
		
 		$label_html='<span>'.esc_html($user_identity).'</span>';
		 
	}elseif($label_type =='shortcode'){
		$label_html='<span>'.do_shortcode(vb_empty($data,$type.'label_shortcode') ).'</span>';
	}  	
	return $label_html;
} 
}
/*************************************************************************************************************************************************************************
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
 																Nav Description
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
**************************************************************************************************************************************************************************/
if( ! function_exists( 'vb_nav_description' ) ) {
function vb_nav_description($data='',$id='',$type=''){
   	global $user_ID, $user_identity, $user_level;
	$description_html='';
 	$description_type=vb_empty($data,$type.'description_type',vb_header_default($id.'_description_type'));
	if($description_type =='text'){
			
		$description_text = vb_empty($data,$type.'description_text',vb_header_default($id.'_description_text'));
   		$description_html='<div class="vb-des">'.wp_kses($description_text,vb_kses()).'</div>';
		
	}elseif($description_type =='price' &&  function_exists ( "is_woocommerce" )){
		
   		$description_html='<div class="vb-des">'.wp_kses(WC()->cart->get_cart_subtotal(),vb_kses()).'</div>';
  	 
 	}elseif($description_type =='user' && !empty($user_identity)){
 		$description_html='<div class="vb-des">'.esc_html($user_identity).'</div>';
		 
	}elseif($description_type =='shortcode'){
		$description_html='<div class="vb-des">'.do_shortcode(wp_kses(vb_empty($data,$type.'description_shortcode'),vb_kses()) ).'</div>';
	}  	
	return $description_html;
}  
}
/*************************************************************************************************************************************************************************
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
 																Nav Pointer
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
**************************************************************************************************************************************************************************/
if( ! function_exists( 'vb_nav_pointer' ) ) {
function vb_nav_pointer($data='',$id='',$type=''){
 	$pointer_html='';
 	$pointer=vb_empty($data,$type.'pointer',vb_header_default($id.'_pointer'));
	if($pointer =='show'){
			
    		$pointer_html='<div class="vb-pointer"></div>';
		
	} 
	return $pointer_html;
}  
}
/*************************************************************************************************************************************************************************
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
 																	Sub Heading Icon
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
**************************************************************************************************************************************************************************/
if( ! function_exists( 'vb_side_heading_icon' ) ) {
function vb_side_heading_icon($data='',$id='',$type=''){
	$icon_html='';
 	$icon_type=vb_empty($data,$type.'icon_type',vb_header_default($id.'_icon_type'));
 	if($icon_type =='icon'){
		$icon = vb_empty($data,$type.'icon',vb_header_default($id.'_icon'));
  		$icon_html=' <i class="vb-side-heading-icon '.esc_attr(vb_icon_return($icon)).'"></i>';
	} 
 	return $icon_html;
}  
}
/*************************************************************************************************************************************************************************
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
 																	Sub Heading Text
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
**************************************************************************************************************************************************************************/
if( ! function_exists( 'vb_side_heading_text' ) ) {
function vb_side_heading_text($data='',$id='',$type=''){
	
 	$text_html='';
 	$text = vb_empty($data,'sub_heading_text',vb_empty($data,$type.'label_text',vb_header_default($id.'_label_text')));
 	if(!empty($text)){
		$text_html='<span class="vb-side-heading-text">'.$text.'</span>';
	}
	return $text_html;
} 
}
/*************************************************************************************************************************************************************************
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
 																	Sub Heading
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
**************************************************************************************************************************************************************************/
if( ! function_exists( 'vb_side_heading' ) ) {
function vb_side_heading($data='',$id='',$type=''){
	
 	$icon_html=vb_side_heading_icon($data,$id,$type);
 	$text_html=vb_side_heading_text($data,$id,$type);
 
 
 
	$sub_heading_html='<div class="vb-side-heading" >'.$icon_html.$text_html.'</div>';
 	return $sub_heading_html;
} 
}
/*************************************************************************************************************************************************************************
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
 																	Category Sub Front Page
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
**************************************************************************************************************************************************************************/
if( ! function_exists( 'vb_category_sub_front_page' ) ) {
function vb_category_sub_front_page() {
	wp_reset_postdata();

     global $post_id ;

 
	$post_id =absint(wp_unslash(filter_input( INPUT_POST, 'post_id',  FILTER_SANITIZE_NUMBER_INT )));
	$post_id = !empty($post_id)?$post_id:get_the_ID(); 
   	$post_type= get_post_type($post_id);
 	
   	 
 	if(!empty(wp_unslash(filter_input( INPUT_GET, 'vb_preview', FILTER_SANITIZE_FULL_SPECIAL_CHARS )))  ){
  		return 'enable';
 
	 }else if($post_type=='vb_header'){
 		return 'enable';
 	}  else if(get_query_var('post_type')=='vb_header'){
 		return 'enable';
 	}elseif(!empty(get_post_meta($post_id,'visualbuilder',true ))){
 		return 'enable';
	}else { 
		if(is_front_page()){
			return 'enable';
		}else{
			return 'disable';
		}
	}
}
}


 