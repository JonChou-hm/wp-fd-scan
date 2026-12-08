<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit; // Exit if accessed directly.
}
/*****************************************************************************************************************************************************
******************************************************************************************************************************************************
 
																	Image Text Start
 
*/////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////
 $img='img';
$image =vb_menu_data($item,'hexwp_menu_image');
$image_url = vb_menu_data($item,'hexwp_menu_image_url');
$alignment = vb_menu_data($item,'hexwp_menu_alignment');
$title = apply_filters( 'the_title', $item->title, $item->ID );
 				
//Main Class

 
   
		ob_start(); 
  
if(!empty($image) && $depth!==0){
	
	$class= !empty($alignment)?'vb-menu-image-'.esc_attr($alignment ):'';
	echo '<li class="vb-menu-image-text  '.esc_attr($alignment ).'">';
 	if(!empty($image_url) ){ 
		echo '<a href="'.esc_attr($image_url).'">';
	}
	$src_image= wp_get_attachment_image_src($image,'full');
	if(!empty($src_image[0])){
		echo wp_kses("<{$img} src='{$src_image[0]}' width='{$src_image[1]}' height='{$src_image[2]}'   >",vb_kses());

 	}
		 echo '<span>'.esc_html($title).'</span>';

	if(!empty($image_url) ){ 
		echo '</a>';
	}
 
	 
	
echo '</li>';
 } 
 $output .=  ob_get_clean();
 