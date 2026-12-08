<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit; // Exit if accessed directly.
}
/*************************************************************************************************************************************************************************
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
 																		Frontend
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
**************************************************************************************************************************************************************************/
if( ! function_exists( 'vb_frontend' ) ) {
add_action('wp_ajax_vb_frontend', 'vb_frontend');
function vb_frontend() {
	$post_id = !empty($_POST['post_id'])?sanitize_text_field(wp_unslash($_POST['post_id'])):'';

  	if ( ! isset( $_POST['_wpnonce'] ) ||
	! wp_verify_nonce(sanitize_text_field(wp_unslash( $_POST['_wpnonce'])), 'vb_builder_nonce' ) )
	return;
     if (!current_user_can('edit_post', $post_id)) return;
	 
	 global $post,$pagenow;
 	$post_type = !empty($_POST['post_type'])?sanitize_text_field(wp_unslash($_POST['post_type'])):'';
  	$builder = get_post_meta($post_id , 'vb_builder', true);

	if($post_type==='vb_header'){    
      	echo '<div id="vb_panel" class="vb_page_builder vb_header_builder  vb_frontend vb_panel">';
		vb_header_builder($builder);
		echo '</div>';
	}else{
		echo '<div id="vb_panel" class="vb_page_builder vb_frontend vb_panel">';
		vb_builder($builder);
		echo '</div>';
	}
 	die(); 
 }
}
  
  /*************************************************************************************************************************************************************************
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
 																		Page Builder Save Ajax
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
**************************************************************************************************************************************************************************/ 
if( ! function_exists( 'vb_frontend_save_ajax' ) ) {
 add_action('wp_ajax_vb_frontend_save_ajax', 'vb_frontend_save_ajax');
function vb_frontend_save_ajax() {

 
   	if ( ! isset( $_POST['_wpnonce'] ) ||
	! wp_verify_nonce(sanitize_text_field(wp_unslash( $_POST['_wpnonce'])), 'vb_builder_nonce' ) )
	return;
	
	$post_id =!empty($_POST['post_id'])? absint(wp_unslash(filter_input( INPUT_POST, 'post_id',  FILTER_SANITIZE_NUMBER_INT ))):'';
     if (!current_user_can('edit_post', $post_id)) return;
	 
	$element='';
	 
	if(!empty($_POST['element'])){
 		$element =vb_validate_decode_code(wp_unslash(filter_input(INPUT_POST, 'element', FILTER_UNSAFE_RAW)));
	}
 		
 	$post_data = array(
		'ID'            => $post_id,
		'post_status'   => 'publish',
		'meta_input'  	=> array(
			'visualbuilder'			=> true,
			'vb_builder'			=> $element,
			'_elementor_edit_mode'	=> '',
  		  ) 
	);	
	$post_update= wp_update_post($post_data); 
	if($post_update){
		vb_create_css($post_id,$element);
	} 
}
}
  /*************************************************************************************************************************************************************************
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
 																		Frontend Post New Ajax
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
**************************************************************************************************************************************************************************/ 
if( ! function_exists( 'vb_frontend_post_new_ajax' ) ) {
 add_action('wp_ajax_vb_frontend_post_new_ajax', 'vb_frontend_post_new_ajax');
function vb_frontend_post_new_ajax() {
   	if ( ! isset( $_POST['_wpnonce'] ) ||
	! wp_verify_nonce(sanitize_text_field(wp_unslash( $_POST['_wpnonce'])), 'vb_builder_nonce' ) )
	return;
	
	$post_id =!empty($_POST['post_id'])? absint(wp_unslash(filter_input( INPUT_POST, 'post_id',  FILTER_SANITIZE_NUMBER_INT ))):'';
  	 if (!current_user_can('edit_post', $post_id)) return;
	 
	 
  	$post_type =  !empty($_POST['post_type'])?wp_unslash(filter_input( INPUT_POST, 'post_type',FILTER_SANITIZE_FULL_SPECIAL_CHARS ) ):'';
  	$post_type_name =  !empty($_POST['post_type_name'])?wp_unslash(filter_input( INPUT_POST, 'post_type_name',FILTER_SANITIZE_FULL_SPECIAL_CHARS ) ):'';
  	$post_title =  !empty($_POST['post_title'])?wp_unslash(filter_input( INPUT_POST, 'post_title',FILTER_SANITIZE_FULL_SPECIAL_CHARS ) ):$post_type_name.' #'.($post_id+1);;
  	$element = '';
	
 	if(!empty($_POST['element'])){
 		$element =vb_validate_decode_code(wp_unslash(filter_input(INPUT_POST, 'element', FILTER_UNSAFE_RAW)));
	}
	$post='post';
	if($post_type==='page'){
		$post='page_id';
	}
	
	if(!empty(get_post_status($post_id))){
		$post_data = array(
				'post_title'    =>  wp_strip_all_tags( $post_title ),
                'ID'            => $post_id,
                'post_status'   => 'publish',
       			'meta_input'  	=> array(
					'visualbuilder'			=> true,
					'vb_builder'			=> $element,
					'_elementor_edit_mode'	=> '',
					'_wpb_vc_js_status'	=> '',
					 
				) 
		);	
		
       $post_update=  wp_update_post($post_data);  

	   	if($post_update){
		//	vb_create_css($post_create,$element);
 			 wp_send_json_success(admin_url('admin.php?page=vb_frontend&post_id='.$post_update));
		}
	}else{
		
	 
		$post_data = array(
			'post_title'    =>  wp_strip_all_tags( $post_title ),
			'post_author'   => get_current_user_id(),
			'post_type'  	=>  $post_type,
			'post_status' 	=> 'publish',
			 'meta_input'	=>array(
				'visualbuilder'			=> true,
				'vb_builder'			=> $element,
				'_elementor_edit_mode'	=> '',
				'_wpb_vc_js_status'	=> '',
				)
		 );	
		 
		$post_create =  wp_insert_post( $post_data ); 
		if($post_create){
			//vb_create_css($post_create,$element);
			wp_send_json_success(admin_url('admin.php?page=vb_frontend&post_id=' . $post_create));
		 }
	}
    die(); 

}
}




 