<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit; // Exit if accessed directly.
}
/*************************************************************************************************************************************************************************
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
 																		Builder
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
**************************************************************************************************************************************************************************
if( ! function_exists( 'vb_builder' ) ) {
add_action('wp_ajax_vb_builder', 'vb_builder');
function vb_builder($builder=false) {  
	
	if ( isset($_POST['vb_nonce_field']) ) {
 	if ( wp_verify_nonce(sanitize_text_field(wp_unslash($_POST['vb_nonce_field'])), 'vb_custom_action') ) {
		return;  
	}
	}
	$elements = vb_empty(vb_decode($builder,'el'));
  	echo '<div class="vb_builder"  >';
 	
  		echo '<ul class="vb_builder_heading">'; 
 		
 			vb_builder_add_element();
			vb_builder_frontend_editor();
			vb_builder_backend_editor();
  			vb_builder_element_global($elements);
			vb_builder_template();
  			vb_builder_import();
			vb_builder_export();
  			vb_builder_desktop();
			vb_builder_tablet();
			vb_builder_mobile();
  			vb_builder_save();
 			vb_builder_back();
			vb_builder_view();
 		echo '</ul>';
		
		
		echo '<div class="vb_builder_wrap">';
		
		echo '<div class="vb_builder_content_wrap">';
		echo '<div class="vb_builder_content">';
 
 			echo '<div class="vb_content" data-key="content" >'; 
 			echo '<ul class="vb_element_list vb_sortable_list" >'; 
			
			if(!empty($elements['content']['element'])){
				vb_builder_element_list( $elements['content']['element']); 
			}
			echo '</ul>'; 
			echo '<div class="vb_element_additives">'; 
				echo '<a class="vb_element_add vb_icn_add" title="'.esc_attr__('Add Element','visual-builder').'"></a>';
				echo '<a class="vb_column_add   vb_icn_column" title="'.esc_attr__('Column','visual-builder').'" library-id="column" library-type="container"></a>';
				echo '<a class="vb_element_contextmenu vb_icn_contextmenu" title="'.esc_attr__('Settings','visual-builder').'"></a>';

  			echo '</div>'; 
  			echo '</div>'; 
  	 	echo '</div>';
  	 	echo '</div>';
		
		$frontend =sanitize_text_field(!empty($_POST['frontend']))?esc_html(sanitize_text_field(wp_unslash($_POST['frontend']))):'';
		
   		 if(!empty($frontend)){
			$post_id=sanitize_text_field(!empty($_POST['post_id']))?esc_html(sanitize_text_field(wp_unslash($_POST['post_id']))):'';
			$post_type=sanitize_text_field(!empty($_POST['post_type']))?esc_html(sanitize_text_field(wp_unslash($_POST['post_type']))):'';
			 $post='p';
			if($post_type==='page'){
				$post='page_id';
			}
   		 	echo '<div class="vb_preview_wrap">';
  		 	echo '<div class="vb_preview_resizable">';
  		 	echo '<div class="vb_preview_content">';
   		 	echo '<iframe class="vb_preview" src="'.esc_url(home_url( '/').'?'.$post.'='.$post_id.'&post_type='.$post_type.'&vb_preview=true').'"></iframe>';
  		 	echo '</div>';
  		 	echo '</div>';
  		 	echo '</div>';
		}
		if(empty($frontend)){
  		$builder_textarea = !empty( $builder ) ? $builder : '';
		echo '<textarea name="vb_builder" id="vb_builder_data">'.wp_kses($builder_textarea,vb_kses()).'</textarea>';
		}
 	 
 	echo '</div>';
 	echo '</div>';

}
}
 /*************************************************************************************************************************************************************************
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
 																		Builder Element Ajax
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
************************************************************************************************************************************************************************** 
if( ! function_exists( 'vb_builder_element_ajax' ) ) {
add_action('wp_ajax_vb_builder_element_ajax', 'vb_builder_element_ajax');
function vb_builder_element_ajax() {
	
	if ( isset($_POST['vb_nonce_field']) ) {
 	if ( wp_verify_nonce(sanitize_text_field(wp_unslash($_POST['vb_nonce_field'])), 'vb_custom_action') ) {
		return;  
	}
	}	
	if(!empty($_REQUEST['data'])){
 		$builder =  !empty($_REQUEST['data'])?stripslashes(wp_kses(wp_unslash($_REQUEST['data']),vb_kese())):'';
 		$post_type =  !empty($_REQUEST['post_type'])?stripslashes(sanitize_text_field(wp_unslash($_REQUEST['post_type']))):'';
	}else{
 		$post_type =  !empty($_REQUEST['post_type'])?stripslashes(sanitize_text_field(wp_unslash($_REQUEST['post_type']))):'';
		$template =	get_option( 'vb_template_'.$post_type);
		$key=!empty($_POST['key'])?sanitize_key(wp_unslash($_POST['key'])):'';
		$builder =  !empty($template[$key]['data'])?stripslashes(wp_kses(wp_unslash($template[$key]['data']),vb_kese())):'';
		 
	} 
 	echo wp_kses($builder,vb_kses());
	die(''); 
}
}
 
 */