<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit; // Exit if accessed directly.
}
/*****************************************************************************************************************************************************
******************************************************************************************************************************************************
 
																 Switch Mode
 
*/////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////
if( ! function_exists( 'vb_switch_mode' ) ) {
 function vb_switch_mode($post){
	global $pagenow,$post,$wp_meta_boxes; 

	$visualbuilder = get_post_meta($post->ID, 'visualbuilder', true);
 	$post_type=get_post_type($post->ID);
	if (in_array($post_type, vb_page_builder_post_types())) {
 
 	if(in_array($post_type, vb_page_builder_only_post_types()) && !in_array($post_type, vb_elementor_only_post_types())){
 		echo '<input type="hidden"   name="visualbuilder" id="visualbuilder" value="1" >';
	}else{
	 
	echo '<div class="vb_switch_mode_wrap">';
		
	if(!empty($visualbuilder)){
		$switch_mode= 'vb_switch_active';
		$visualbuilder_value=1;
	}else{
		$switch_mode= '';
		$visualbuilder_value=0;
	} ;		
 
  	$post_id=!empty($post->ID)?$post->ID:'';
		
	echo '<div class="vb_switch_mode '.esc_attr($switch_mode).'">';
		echo '<span class="vb_switch_mode_title">'.esc_html__('Visual Builder','visual-builder').'</span>';
		echo '<a class="vb_switch_mode_default">'.esc_html__('Default Editor','visual-builder').'</a>';
		echo '<a class="vb_switch_mode_backend">'.esc_html__('Backend Editor','visual-builder').'</a>';
		if($pagenow ==='post-new.php'  ){
		echo '<a class="vb_switch_mode_frontend vb_frontend_post_new" >'.esc_html__('Frontend Editor','visual-builder').'</a>';
	}else{
		echo '<a class="vb_switch_mode_frontend" href="'.esc_url(vb_frontend_url($post_id)).'">'.esc_html__('Frontend Editor','visual-builder').'</a>';

		}
		
 		echo '<input type="hidden"   name="visualbuilder" id="visualbuilder" value="'.esc_attr($visualbuilder).'" >';
 	echo '</div>';
	echo '</div>';
	}
	}
 }
add_action( 'edit_form_after_title','vb_switch_mode' );
}


/*****************************************************************************************************************************************************
******************************************************************************************************************************************************
 
																Admin Body Class
 
*/////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////
if( ! function_exists( 'vb_admin_body_class' ) ) {

add_filter('admin_body_class', 'vb_admin_body_class');
function vb_admin_body_class($classes) {
	global $post;
	if(!empty($post->ID)){
		$visualbuilder = get_post_meta($post->ID, 'visualbuilder', true);
 		if(!empty($visualbuilder)){
		  return $classes .' visualbuilder_active';
		}else{
 		   return $classes;  
		}
	}else{	
    	return $classes;  
	}
}
}

 