<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit; // Exit if accessed directly.
}

/*************************************************************************************************************************************************************************
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
    																		 Library Visualbuilder
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
**************************************************************************************************************************************************************************/
if ( !function_exists ( "vb_library_visualbuilder" )){
add_action('wp_ajax_vb_library_visualbuilder', 'vb_library_visualbuilder');
function vb_library_visualbuilder(){
	 if ( ! isset( $_POST['_wpnonce'] ) ||
	! wp_verify_nonce(sanitize_text_field(wp_unslash( $_POST['_wpnonce'])), 'vb_builder_nonce' ) )
	return;
	$post_id =!empty($_POST['post_id'])? absint(wp_unslash(filter_input( INPUT_POST, 'post_id',  FILTER_SANITIZE_NUMBER_INT ))): get_the_ID();
  	 if (!current_user_can('edit_post',$post_id) && !current_user_can('manage_options')){
 		 return;
	}  
	$template_id =!empty($_POST['template_id']) ? wp_unslash(filter_input( INPUT_POST, 'template_id', FILTER_SANITIZE_FULL_SPECIAL_CHARS )):'';
   	
 	$count=0;
   	$library_visualbuilder= vb_library_array($template_id);
 	if(!empty($library_visualbuilder)){
		 
	echo '<ul class="vb_library_wrap " >';
		foreach($library_visualbuilder as $id=> $value):
			
			$img =!empty($value['img'])?$value['img']:'';
 			echo '<li class="vb_library_item   vb_template_import  " data-id="'.esc_attr($id).'"  builder-type="visualbuilder"  >';
				if(!empty($value['img'])){ 
 					$img_tag='img';
					echo wp_kses("<{$img_tag}  src='{$img}' >",vb_kses());
 				}
 				if(!empty($value['name'])){ 
					echo '<span>'.esc_html($value['name']).'</span>';
				}
 			echo '</li>';
 		
		endforeach;
		echo '</ul>';
	} 
 	die();
}

} 

/*************************************************************************************************************************************************************************
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
    																		 Library Elementor
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
**************************************************************************************************************************************************************************/
if ( !function_exists ( "vb_library_elementor" )){
add_action('wp_ajax_vb_library_elementor', 'vb_library_elementor');
function vb_library_elementor(){
	 if ( ! isset( $_POST['_wpnonce'] ) ||
	! wp_verify_nonce(sanitize_text_field(wp_unslash( $_POST['_wpnonce'])), 'vb_builder_nonce' ) )
	return;
	$post_id =!empty($_POST['post_id'])? absint(wp_unslash(filter_input( INPUT_POST, 'post_id',  FILTER_SANITIZE_NUMBER_INT ))): get_the_ID();
  	 if (!current_user_can('edit_post',$post_id) && !current_user_can('manage_options')){
 		 return;
	}  
	
 	$type =!empty($_POST['template_id']) ? wp_unslash(filter_input( INPUT_POST, 'template_id', FILTER_SANITIZE_FULL_SPECIAL_CHARS )):'';
 	$count=0;
 	//*********************************** Visual Builder**************************************************************/
   
 	//*********************************** Visual Builder**************************************************************/
 	$library_elementor= vb_library_array($type,'_elementor');
 	if(!empty($library_elementor)){
		 
	echo '<ul class="vb_library_wrap " >';
		foreach($library_elementor as $id=> $value):
			
  			echo '<li class="vb_library_item vb_template_import  " library-id="'.esc_attr($id).'" post-type="'.esc_attr($type).'" builder-type="elementor"  >';
 				if(!empty($value['img'])){ 
 					$img_tag='img';
					echo wp_kses("<{$img_tag}  src='{$value['img']}' >",vb_kses());

				}
 				if(!empty($value['name'])){ 
					echo '<span>'.esc_html($value['name']).'</span>';
				}
 			echo '</li>';
		
		endforeach;
	echo '</ul>';
	} 
		
        
 	die();
}
} 
 
/*************************************************************************************************************************************************************************
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
 														Library Array
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
**************************************************************************************************************************************************************************/ 
if ( !function_exists ( "vb_library_array" )){
function vb_library_array($template_id='',$builder_type='') { 
 
	global $vb_library;
 	$id=array();
	$builder_type =$builder_type=='visualbuilder'?'':$builder_type;
	if(has_filter('vb_library_'.$template_id.$builder_type)) {
		$vb_library = apply_filters('vb_library_'.$template_id.$builder_type, $id);
	}
 	return 	$vb_library;		 
 
}
}
  