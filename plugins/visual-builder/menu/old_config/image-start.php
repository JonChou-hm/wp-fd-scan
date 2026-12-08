<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit; // Exit if accessed directly.
}
/*****************************************************************************************************************************************************
******************************************************************************************************************************************************
 
																	Image Start
 
*/////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////

  $image = vb_menu_data($item,'hexwp_menu_image' );
  $image_url = vb_menu_data($item,'hexwp_menu_image_url' );
 $img='img';
 $full_width= ! empty(  vb_menu_data($item,'hexwp_menu_full_width' )) ?  'vb-menu-image-full-width' : '';
 $full_height = ! empty(  vb_menu_data($item,'hexwp_menu_full_height' )) ?  'vb-menu-image-full-height' : '';
 
//Main Class
 
		ob_start(); 
  
if(!empty($image) && $depth!==0){
	echo '<li class="vb-menu-image '.esc_attr($full_width).' '.esc_attr($full_height).'">';
 		echo '<a herf="'.wp_kses($image_url,vb_kses()).'">';
 	$src_image= wp_get_attachment_image_src($image,'full');
	if(!empty($src_image[0])){
		 echo wp_kses("<{$img} src='{$src_image[0]}' width='{$src_image[1]}' height='{$src_image[2]}'   >",vb_kses());
 	}
 		echo '</a>';
 echo '</li>';
 } 
 $output .=  ob_get_clean();
