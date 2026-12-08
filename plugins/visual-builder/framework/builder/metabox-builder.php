<?php


 /*************************************************************************************************************************************************************************
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
 														Global Options Array
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
**************************************************************************************************************************************************************************/ 
if( ! function_exists( 'vb_metabox_options' ) ) {
function vb_metabox_options($only_post_type='') { 
  
 	if(!empty(get_post_type())){
		$post_type =get_post_type();	
	} 
	$metabox=array();
		 
	if(has_filter('vb_metabox')) {
		$metabox = apply_filters('vb_metabox', $metabox);
	}
	$metabox_array=[];
	if(!empty($only_post_type)){
		foreach($metabox as $id => $value){
		if(vb_empty($value,'post_type')===$only_post_type){
				$metabox_array[$id]= $value;
		}
		}
  		return $metabox_array;
	}else{
 		return $metabox;
	}
}
}
if( ! function_exists( 'vb_metabox' ) ) {
add_action( 'add_meta_boxes', 'vb_metabox' );
function vb_metabox($post){
 	foreach(vb_metabox_options() as $id => $value){
     	add_meta_box(
			$id.'_metabox',
			vb_empty($value,'name'), 
			function($post) use ($id,$value) {vb_metabox_panel($post,$id, $value);},
			vb_empty($value,'post_type'),
			'normal',
			'high');
	}
}
}
if( ! function_exists( 'vb_metabox_panel' ) ) {
function vb_metabox_panel($post,$id, $value){
 
 	
	wp_nonce_field( $id.'_nonce', $id.'_nonce' );
 	$class= vb_empty($value,'type')==='js'?'vb_metabox_js':'';
	
 	$settings =vb_empty($value,'options');
	
	echo '<div id="vb_panel"  class="vb_metabox '.esc_attr($class).' vb_panel" metabox-id="'.esc_attr($id).'">';
	
 		
		echo '<div class="vb_builder">';
		
		 echo '<div class="vb_builder_options"></div>';
	
			echo '<ul class="vb_builder_heading">'; 
 					vb_builder_template();
					vb_builder_import();
					vb_builder_export();
					 vb_builder_desktop();
					 vb_builder_tablet();
					 vb_builder_mobile();
					vb_builder_reset();
		
			echo '</ul>'; 
			echo '<div class="vb_builder_wrap">';
			
				if( vb_empty($value,'type')=='js'){
					$metabox_data = get_post_meta($post->ID, $id, true);

					$metabox_data= !is_array($metabox_data)?$metabox_data:'';
					
					echo '<textarea class="vb_metabox_data" name="'.esc_attr($id).'"   >'. wp_kses($metabox_data,vb_kses()).'</textarea>';
				}else{
					
					vb_metabox_builder_options(1,$id,$settings);
  		
				}
			
			echo '</div>';
	
		echo '</div>';
	echo '</div>';
	

}
}
if( ! function_exists( 'vb_metabox_builder_options' ) ) {
add_action('wp_ajax_vb_metabox_builder_options', 'vb_metabox_builder_options');
function vb_metabox_builder_options($none_ajax='',$id='',$settings=[]) {
	
	if(empty($none_ajax)){
		if ( ! isset( $_POST['_wpnonce'] ) ||
		! wp_verify_nonce(sanitize_text_field(wp_unslash( $_POST['_wpnonce'])), 'vb_builder_nonce' ) )
		return;
		if (!current_user_can('manage_options')) return;
		$metabox_options = vb_metabox_options();				


		$metabox_id=sanitize_key(wp_unslash(filter_input( INPUT_POST, 'metabox_id', FILTER_SANITIZE_FULL_SPECIAL_CHARS )));
 		if(!empty($metabox_id)){

			$settings=!empty($metabox_options[$metabox_id]['options'])?$metabox_options[$metabox_id]['options']:'';
		}
		$metabox_data=[];
		if(!empty(filter_input(INPUT_POST, 'data', FILTER_UNSAFE_RAW ))){
 			$data = filter_input(INPUT_POST, 'data', FILTER_UNSAFE_RAW ); 
			$metabox_data = vb_decode($data,'dt');
 
		}
  	}else{
		global $post;
		$metabox_data=[];
		
  		foreach($settings as $key => $option){
			$metabox_data[$key] = get_post_meta($post->ID, $key, true);
		}	
	}
	
 	
	 
	
	
 	echo '<div id="vb_options_'.esc_attr($id).'" class="vb_options vb_options_full_width vb_options_static" >';
 		echo '<div class="vb_options_middle" >';
 			echo '<div class="vb_options_title" >';
				vb_admin_builder_tabs($settings);
			echo '</div>';
 			echo '<ul class="vb_options_scroll">';
			echo '<div class="vb_options_content">';
					vb_admin_builder_content($metabox_data, $settings);
			echo '</div>';
			echo '</ul>';
		
		echo '</div>';
			
	echo '</div>';
	
	
	if(empty($none_ajax)){
 		die('');
	}
 
}
}

if( ! function_exists( 'vb_metabox_save' ) ) {
add_action('save_post', 'vb_metabox_save',999999); 
function vb_metabox_save($post_id) {
	foreach(vb_metabox_options() as $id => $value){
 	if ( ! isset( $_POST[$id.'_nonce'] ) ||
	! wp_verify_nonce(sanitize_text_field(wp_unslash( $_POST[$id.'_nonce'])), $id.'_nonce' ) )
	return;
	 
    if (!current_user_can('edit_post', $post_id)) return;

    if (defined('DOING_AUTOSAVE') && DOING_AUTOSAVE) return;
	
 		if(vb_empty($value,'type')==='js'){
			if(!empty($_POST[$id])) {		
				$data = vb_validate_decode_code(wp_unslash(filter_input(INPUT_POST,$id, FILTER_UNSAFE_RAW)));
				update_post_meta($post_id, $id, $data);
			} else {
				 delete_post_meta($post_id, $id);
			}
		}else{
			 foreach (vb_empty($value, 'options') as $key => $option) {

    if (!empty($_POST[$key])) {
		if(is_array($_POST[$key])){
			 $data = filter_input_array(INPUT_POST, [
				$key => [
					'filter' => FILTER_UNSAFE_RAW,
					'flags'  => FILTER_REQUIRE_ARRAY
				]
			]);
	
			 if ($data === null || !isset($data[$key])) {
				 $data = filter_input(INPUT_POST, $key, FILTER_UNSAFE_RAW);
			} else {
				 $data = $data[$key];
			}
		}else{
			 $data = filter_input(INPUT_POST,$key, FILTER_UNSAFE_RAW);
 		}

        update_post_meta($post_id, $key, $data);

    } else {
        delete_post_meta($post_id, $key);
    }
}
		}
	}
 
}
}