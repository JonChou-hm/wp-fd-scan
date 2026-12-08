<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit; // Exit if accessed directly.
}
/*************************************************************************************************************************************************************************
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
 																		Builder
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
************************************************************************************************************************************************************************** 
if( ! function_exists( 'vb_header_builder' ) ) {

  function vb_header_builder($builder=false) {  
	if ( isset($_POST['vb_nonce_field']) ) {
 	if ( wp_verify_nonce(sanitize_text_field(wp_unslash($_POST['vb_nonce_field'])), 'vb_custom_action') ) {
		return;  
	}
	}
	$elements = vb_empty(vb_decode($builder,'el'));
 	echo '<div class="vb_builder vb_header"  >';
 	
  		echo '<ul class="vb_builder_heading">'; 
 		
 			vb_builder_add_element();
			vb_builder_frontend_editor();
			vb_builder_backend_editor();
  			vb_builder_element_global($elements);
			vb_builder_template();
  			vb_builder_import();
			vb_builder_export();
  			vb_builder_desktop();
			vb_builder_mobile();
  			vb_builder_save();
 			vb_builder_back();
			vb_builder_view();
 		echo '</ul>';
		echo '<div class="vb_builder_wrap">';
		
		echo '<div class="vb_builder_content_wrap">';
		echo '<div class="vb_builder_content">';
 
			echo '<div class="vb_content" data-key="desktop" >'; 
 			echo '<ul class="vb_element_list vb_sortable_list" >'; 
  			if(!empty($elements['desktop']['element'])){
				vb_builder_element_list( $elements['desktop']['element']); 
			}
			echo '</ul>'; 
			echo '<div class="vb_element_additives">'; 
				echo '<a class="vb_element_add vb_icn_add" title="'.esc_attr__('Add Element','visual-builder').'"></a>';
				echo '<a class="vb_element_contextmenu vb_icn_contextmenu" title="'.esc_attr__('Settings','visual-builder').'"></a>';

  			echo '</div>'; 
  			echo '</div>'; 
			
			echo '<div class="vb_content" data-key="mobile" >'; 
 			echo '<ul class="vb_element_list vb_sortable_list" >'; 
			
			if(!empty($elements['mobile']['element'])){
				vb_builder_element_list( $elements['mobile']['element']); 
			}
			echo '</ul>'; 
			echo '<div class="vb_element_additives">'; 
				echo '<a class="vb_element_add vb_icn_add" title="'.esc_attr__('Add Element','visual-builder').'"></a>';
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
   		 	echo '<iframe class="vb_preview" src="'.esc_url(home_url( '/').'?'.$post.'='.$post_id.'&post_type='.$post_type.'&vb_preview=true').'"></iframe>';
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
 
 */