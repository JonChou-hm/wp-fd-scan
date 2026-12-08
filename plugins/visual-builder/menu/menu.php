<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit; // Exit if accessed directly.
}
 include_once VISUALBUILDER_PATH . 'menu/walker-nav-menu.php';
 include_once VISUALBUILDER_PATH . 'menu/walker-nav-menu-mobile.php';
 include_once VISUALBUILDER_PATH . 'menu/menu-menu.php';
 include_once VISUALBUILDER_PATH . 'menu/menu-section.php';
 include_once VISUALBUILDER_PATH . 'menu/menu-elementor.php';
 include_once VISUALBUILDER_PATH . 'menu/menu-visualbuilder.php';

 
 /*****************************************************************************************************************************************************
******************************************************************************************************************************************************
 
																 Menu Data
 
*/////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////
if( ! function_exists( 'vb_menu_data' ) ) {
function vb_menu_data($item =false,$id=false,$default=false) {
	return isset( $item->$id ) ? $item->$id : $default;
}
}
 /*****************************************************************************************************************************************************
******************************************************************************************************************************************************
 
																Icon Enqueue
 
*/////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////
if( ! function_exists( 'vb_icon_enqueue' ) ) {
function vb_icon_enqueue($icon='') {
	$style =array();
 	$style=vb_icon_fontfamily(array(),$icon) ;
 		foreach($style as $id => $href){
			wp_enqueue_style($id,$href,'',1,false);
		
	}
  
}
}
 /*****************************************************************************************************************************************************
******************************************************************************************************************************************************
 
																Nav Menu Width
 
*/////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////
if( ! function_exists( 'vb_nav_menu_width' ) ) {
function vb_nav_menu_width($name='',$size=false) {
	if($size=='200'){
 		return $name.'-wt:200px;';
	}elseif($size=='300'){
 		return $name.'-wt:300px;';
	}elseif($size=='400'){
 		return $name.'-wt:400px;';
 	}elseif($size=='500'){
 		return $name.'-wt:500px;';
 	}elseif($size=='600'){
 		return $name.'-wt:600px;';
   	}elseif($size=='700'){
 		return $name.'-wt:700px;';
  	}elseif($size=='800'){
 		return $name.'-wt:800px;';
 	}elseif($size=='900'){
 		return $name.'-wt:900px;';
 	}elseif($size=='1000'){
 		return $name.'-wt:1000px;';
 
 	}elseif($size=='full-width'){
 		return  '';
 
 	}else{
 		return '';
	}
 	
} 
}