<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit; // Exit if accessed directly.
}
 /*****************************************************************************************************************************************************
******************************************************************************************************************************************************
 
																Admin Frontend
 
*/////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////
if( ! function_exists( 'vb_admin_menu_frontend' ) ) {
add_action( 'admin_menu', 'vb_admin_menu_frontend' );
function vb_admin_menu_frontend() {
 	add_menu_page( 
		esc_html__('Visual Builder Frontend','visual-builder'),
		esc_html__('Visual Builder Frontend','visual-builder'),
 		'read',
		'vb_frontend',
		'vb_frontend_admin','',60 );
 }
}
if( ! function_exists( 'vb_frontend_admin' ) ) {
function vb_frontend_admin() {
 
}
}
 /*****************************************************************************************************************************************************
******************************************************************************************************************************************************
 
																 Has Frontend
 
*/////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////
if( ! function_exists( 'vb_has_frontend' ) ) {
function vb_has_frontend() {
	$page='';
	$true='';
	 
	$page = filter_input( INPUT_GET, 'page', FILTER_SANITIZE_FULL_SPECIAL_CHARS );
	$post_id = absint(filter_input( INPUT_GET, 'post_id', FILTER_SANITIZE_FULL_SPECIAL_CHARS ));
 
 	if($page==='vb_frontend' && !empty($post_id)){
		
     $current_user_id = get_current_user_id();
     if (!$current_user_id) {
        return false;
    }
     $post = get_post($post_id);
     if (!$post) {
        return false;
    }
    if (current_user_can('edit_post', $post_id) || $post->post_author == $current_user_id) {
        return true;
    }
	}

    return false;
}
}
/*****************************************************************************************************************************************************
******************************************************************************************************************************************************
 
																 Frountend Url
 
*/////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////
if( ! function_exists( 'vb_frontend_url' ) ) {
function vb_frontend_url($post_id='') {
	return admin_url().'admin.php?page=vb_frontend&post_id='.$post_id;
}
}
/*****************************************************************************************************************************************************
******************************************************************************************************************************************************
 
																 Frontend Dequeue
 
*/////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////
if( ! function_exists( 'vb_frontend_wp_dequeue' ) ) {
add_action('admin_enqueue_scripts', 'vb_frontend_wp_dequeue',999999);
function vb_frontend_wp_dequeue() {
	wp_dequeue_script('vcl-options-field-input');
	wp_deregister_script('vcl-options-field-input');
}
}
 
/*****************************************************************************************************************************************************
******************************************************************************************************************************************************
 
																 preview Element
 
*/////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////
 
if( ! function_exists( 'vb_preview_element' ) ) {
function vb_preview_element() {
	if(vb_has_frontend() ){
     ?>
    <script type="text/javascript">
         var vb_preview_element = {};
        var vb_preview_element_class = {};
        var vb_preview_element_css = {};
        var vb_preview_element_style = {};
        var vb_preview_element_js = {};
        var vb_preview_element_action = {};
     </script>
    <?php
   do_action('vb_preview_element');
	  if(vb_developer()){
 		 do_action('vb_preview_main_element');
	  }
 	}
}
add_action('admin_head', 'vb_preview_element',1);
}
 