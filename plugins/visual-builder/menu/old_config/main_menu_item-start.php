<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit; // Exit if accessed directly.
}
/*****************************************************************************************************************************************************
******************************************************************************************************************************************************
 
																	Menu Item Start
 
*/////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////
 	
	
$li_class="";
$li_style="";

$link_class="";
$link_style="";

$icon_html ="";
$label_html ="";
$description_html ="";
$pointer_html ="";
$link='';
$sub_menu_html=''; 

$classes = empty( $item->classes ) ? array() : (array) $item->classes;
$li_class=!empty($classes[0])?$classes[0]:null;
$args = apply_filters( 'nav_menu_item_args', $args, $item, $depth );
$current='current';
 
if(vb_menu_data($item,'url') !== home_url('#')){
  $li_class.= vb_menu_data($item,'current')  ?'vb-menu-current ':'';
}
$sub_width = vb_menu_data($item,'hexwp_menu_sub_width');
$li_style.= vb_nav_menu_width('--drop-custom',$sub_width);
if($sub_width =='full-width'){
	$li_class.= ' vb-menu-full-width';
}elseif(!empty($sub_width)){
	$li_class.=  ' vb-menu-custom-width';
	
}
 
if($depth == 0){
 
	
	$bacgkround=array();
	$bacgkround['type']= 'image'; 	
	$bacgkround['image']= vb_menu_data($item,'hexwp_menu_background_image'); 	
	$bacgkround['size'] = vb_menu_data($item,'hexwp_menu_background_size'); 	
	$bacgkround['position'] = vb_menu_data($item,'hexwp_menu_background_position'); 
	$bacgkround['opacity'] = vb_menu_data($item,'hexwp_menu_background_opacity'); 
	$li_style.=vb_var_background('--vb-drop-bg',$bacgkround);
 
 } 
 
$icon_type =vb_menu_data($item,'hexwp_menu_icon_type'); 		 
if($icon_type =='image' && vb_empty($fallback,'icon')==='icon'){
	$image=array();
	$image['image']= vb_menu_data($item,'hexwp_menu_image'); 	
	$icon_image= vb_var_image($image,'image');
	if(!empty($icon_image)){
	$icon_html=' <i class="vb-menu-icon-image" style="--menu-icn-img:'.vb_var_image($image,'image').'"></i>';
	if(function_exists('hexwp_nav_menu_icon_size')){
			$link_style.=hexwp_nav_menu_icon_size('--menu-icn-sz',vb_menu_data($item,'hexwp_menu_icon_size')); 
	}
	
	}

 	  
}else{
	$icon= vb_menu_data($item,'hexwp_menu_icon');
	if(!empty($icon) && vb_empty($fallback,'icon')==='icon'){
		$icon_html=' <i class="'.vb_icon_return($icon).'"></i>';
 		 
		if(function_exists('hexwp_nav_menu_icon_size')){
			$link_style.=hexwp_nav_menu_icon_size('--menu-icn-sz',vb_menu_data($item,'hexwp_menu_icon_size')); 
		}
		 
	 } 
}
$label= vb_menu_data($item,'title');
if( vb_empty($fallback,'label')==='text' || $depth !== 0){
	if(!empty($label)){
	$label_html='<span>'.wp_kses($label,vb_kses()).'</span>';
	}
}

$description= vb_menu_data($item,'description');
if(  vb_empty($fallback,'description')==='text' || $depth !== 0){
	if(!empty($description)){
	$description_html='<div class="vb-des">'.wp_kses($description,vb_kses()).'</div>';
	}
}


if(  vb_empty($fallback,'pointer')==='show' || $depth !== 0){
	if(!empty($args->walker->has_children)){
	$pointer_html='<div class="vb-pointer"></div>';
	}
}

$atts = apply_filters( 'nav_menu_link_attributes', $atts, $item, $args, $depth );
$attributes = '';
foreach ( $atts as $attr => $value ) {
	if ( ! empty( $value ) ) {
	$value = ( 'href' === $attr ) ? esc_url( $value ) : esc_attr( $value );
	$link .= ' ' . $attr . '="' . $value . '"';
	}
}



 
ob_start(); 
  
 //**********************************************************************************************
/*************************************** START List *************************************************
**********************************************************************************************************/
$attr_li_style=!empty($li_style) ? ' style="'.$li_style.'" ':'';
 
 	echo wp_kses('<li  class="'.esc_attr($li_class).'" '.$attr_li_style.' >',vb_kses());
 

		//**********************************************************************************************
		/*************************************** START A Herf *************************************************
		**********************************************************************************************************/
  	 	$attr_link_style=!empty($link_style) ? ' style="'.$link_style.'" ':'';
 	 
  		echo '<a  class="'.esc_attr($link_class).'"   '.wp_kses($link.' '.$attr_link_style,vb_kses()).' >';
		 	echo wp_kses($icon_html,vb_kses());
			if($label_html && $description_html) echo '<span class="vb-twoline">';
			echo wp_kses($label_html,vb_kses());
			echo wp_kses($description_html,vb_kses());
			if($label_html && $description_html) echo '</span>';
 			echo wp_kses($pointer_html,vb_kses());
			if(function_exists('hexwp_nav_menu_featured')){
  				hexwp_nav_menu_featured(vb_menu_data($item,'hexwp_menu_featured'));
			}
  		echo '</a>';

 


$output .= apply_filters( 'walker_nav_menu_start_el', ob_get_clean(), $item, $depth, $args );
 