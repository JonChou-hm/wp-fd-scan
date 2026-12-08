<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit; // Exit if accessed directly.
}
/*****************************************************************************************************************************************************
******************************************************************************************************************************************************
 
																	Widget Start
 
*/////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////

  $widget=vb_menu_data($item,'hexwp_menu_widget');

ob_start(); 
    	$widgets = !empty( $widget ) ? $widget : '';
	
	if ( is_active_sidebar( $widgets ) ) : 
		echo '<li class="vb-menu-widget" >';
		dynamic_sidebar( sanitize_title($widgets) ); 
		echo '</li>';
	endif;
		
 			
		
   
$output .= ob_get_clean();  	
 