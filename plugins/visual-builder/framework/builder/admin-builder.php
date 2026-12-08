<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit; // Exit if accessed directly.
}
/*************************************************************************************************************************************************************************
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
 																			Admin
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
**************************************************************************************************************************************************************************/ 
if( ! function_exists( 'vb_admin' ) ) {
function vb_admin(){
	 
 	$page = wp_unslash(filter_input( INPUT_GET, 'page', FILTER_SANITIZE_FULL_SPECIAL_CHARS ));
  	$options_id = $page;
	
	$options_id=$options_id==='visualbuilder'?'vb_admin_general':$options_id;
	$options_id=$options_id==='hexwp_theme'?'hexwp_theme_options':$options_id;
	$options_id=$options_id==='nekto_theme'?'nekto_theme_options':$options_id;
	$admin_id=$options_id;
	$admin=apply_filters('vb_admin',array());
	if(!empty($admin[$options_id]['id'])){
		$admin_id=$admin[$options_id]['id'];
	}
 	if(has_action('vb_library_'.$admin_id)){
		$library=true;
	}else{
		$library='';
	}
	
	$classes='';
  	if($options_id=='hexwp_theme_options' || $options_id=='nekto_theme_options'){
		$classes='vb_admin_js';
  	}
	
	echo '<div id="vb_panel" class="vb_admin  '.esc_attr($classes).' vb_panel" admin-id="'.esc_attr($admin_id).'"  options-id="'.esc_attr($options_id).'" vb-library="'.esc_attr($library).'">';
 	 	vb_admin_builder();  
  	echo '</div>';  
 }
} 

 
 
/*************************************************************************************************************************************************************************
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
 																			Total Control
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
**************************************************************************************************************************************************************************/
if( ! function_exists( 'vb_total_control' ) ) {
function vb_total_control($object_element_options = []) {
    $element_options = $object_element_options;
    $new_options = [];

    if (!empty($element_options) && is_array($element_options)) {
        foreach ($element_options as $control_id => $option) {
            if (isset($option['type']) && $option['type'] === 'total_control' && isset($option['options'])) {
				
				
                $new_control_options = [];

                if (is_array($option['options'])) {
                    $new_control_options = $option['options'];
                } else {
                    $new_control_options = vb_control_options(vb_empty($option,'options')); 
                }
				
				if(isset($option['prefix'])){
                $new_control_options = vb_prefix_id_control($new_control_options, vb_empty($option,'prefix'));
				}
				if(isset($option['name'])){
                 $new_control_options = vb_prefix_name_control($new_control_options, vb_empty($option,'name'));
				}
				
				if(isset($option['label'])){
                 $new_control_options = vb_prefix_label_control($new_control_options, vb_empty($option,'label'));
				}
				if(isset($option['css'])){
                $new_control_options = vb_prefix_css_control($new_control_options, vb_empty($option,'css'));
				}
				if(vb_empty($option,'remove_options')){
                $new_control_options = vb_remove_control($new_control_options, vb_empty($option,'remove_options'));
				}
				if(vb_empty($option,'add_options')){
                $new_control_options = vb_add_control($new_control_options, vb_empty($option,'add_options'));
				}
				if(vb_empty($option,'change_options')){
                $new_control_options = vb_change_control($new_control_options, vb_empty($option,'change_options'));
				}
                if (!empty($option['remove_responsive'])) {
                    $new_control_options = vb_remove_responsive($new_control_options);
                } 

                foreach ($new_control_options as $total_control_id => $total_control_options) {
                    if (isset($option['group'])) {
                        $total_control_options['group'] = $option['group'];
                    }
                    $new_options[$total_control_id] = $total_control_options;
                }

            } else {
                $new_options[$control_id] = $option;
            }
        }
    }

    return $new_options;
}
}
/*************************************************************************************************************************************************************************
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
 																			Admin Builder
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
**************************************************************************************************************************************************************************/ 
if( ! function_exists( 'vb_admin_builder' ) ) {
function vb_admin_builder() {
 	if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( 'Access denied', 403 );
			return;
	}
	echo '<div class="vb_builder">';
		echo '<ul class="vb_builder_heading">'; 
			echo '<h3>'.esc_html(get_admin_page_title()).'</h3>';
			
			vb_builder_template();
			vb_builder_import();
			vb_builder_export();
 			 vb_builder_desktop();
			 vb_builder_tablet();
			 vb_builder_mobile();
 			vb_builder_save(true);
			vb_builder_reset();

 		echo '</ul>'; 
		echo '<div class="vb_builder_wrap">';
  		$page =  wp_unslash(filter_input( INPUT_GET, 'page', FILTER_SANITIZE_FULL_SPECIAL_CHARS ));
		if($page!=='hexwp_theme_options' && $page!=='nekto_theme_options'){
 		vb_admin_builder_options(true);
 		}
 
		echo '</div>';
	echo '</div>';
}
}
/*************************************************************************************************************************************************************************
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
 																			Admin Builder Tabs
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
**************************************************************************************************************************************************************************/ 
if( ! function_exists( 'vb_admin_builder_tabs' ) ) {
function vb_admin_builder_tabs( $settings=array()) {
 	$html = '';
    $array_tab = vb_admin_builder_has_tabs($settings);
	$count_tab = 0;
     echo '<div class="vb_title_tabs">';
     foreach ($array_tab as $key => $tabs) {
        $count_tab++;
        $tab_active = $count_tab === 1 ? 'vb_layout_active' : '';
        echo '<a class="vb_tab_' .esc_attr($key) . ' ' .esc_attr($tab_active) . '" data-id="' .esc_attr($key) . '">'.esc_html($tabs).'</a>';
    }
	echo '</div>'; 

}
}

/*************************************************************************************************************************************************************************
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
 																			Admin Builder Has Tabs
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
**************************************************************************************************************************************************************************/ 
if( ! function_exists( 'vb_admin_builder_has_tabs' ) ) {
function vb_admin_builder_has_tabs($settings=array()){
  	
	$tab = array();
	foreach ($settings as $id=> $option) {
 		$name = '';
		$key = '';
		if (!empty($option['group'])) {
			$name = $option['group'];
            $key = sanitize_title($option['group']);
            $tab[$key] = $name;
        } else {
            $name = __('General','visual-builder'); 
            $tab['general'] = $name;
        }
    }
    return $tab; 

}
} 
/*************************************************************************************************************************************************************************
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
 																			Admin Builder Options
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
**************************************************************************************************************************************************************************/ 
if( ! function_exists( 'vb_admin_builder_options' ) ) {
add_action('wp_ajax_vb_admin_builder_options', 'vb_admin_builder_options');
function vb_admin_builder_options($none_ajax='') {
  	if(empty($none_ajax)){
		if ( ! isset( $_POST['_wpnonce'] ) ||
		! wp_verify_nonce(sanitize_text_field(wp_unslash( $_POST['_wpnonce'])), 'vb_builder_nonce' ) )
		return;
		if (!current_user_can('manage_options')) return;
	}
 	$options_id = wp_unslash(filter_input( INPUT_GET, 'page', FILTER_SANITIZE_FULL_SPECIAL_CHARS  ));
	
	$post_options_id = wp_unslash(filter_input(INPUT_POST, 'options_id', FILTER_SANITIZE_FULL_SPECIAL_CHARS ));  
  	if(!empty($post_options_id)){
		$options_id = $post_options_id;
	} 
	$options_id=$options_id==='visualbuilder'?'vb_admin_general':$options_id;
	$options_id=$options_id==='hexwp_theme'?'hexwp_theme_options':$options_id;
	
	$admin=apply_filters('vb_admin',array());
	$admin_id='';
	if(!empty($admin[$options_id]['id'])){
		$admin_id=$admin[$options_id]['id'];
		
	}
  	 
 	$settings = !empty($admin[$options_id]['options'])?$admin[$options_id]['options']:'';
 
 	$data = get_option('visualbuilder_'.$admin_id);
 	$data = vb_empty(vb_decode($data,'dt'));
	
	$post_data = wp_unslash(filter_input(INPUT_POST, 'data', FILTER_UNSAFE_RAW ));  

 	if(!empty($post_data)){
		$data = vb_validate_decode_code($post_data);
  		if($post_data=='reset'){
 		 	  $data =vb_admin_default($admin_id);
			  
 		}
 	}
 	echo '<form id="vb_options_'.esc_attr($admin_id).'" class="vb_options vb_options_full_width vb_options_static" >';
 		echo '<div class="vb_options_middle" >';
 			echo '<div class="vb_options_title" >';
				vb_admin_builder_tabs($settings);
			echo '</div>';
 			
			echo '<ul class="vb_options_scroll">';
			echo '<div class="vb_options_content">';
					vb_admin_builder_content($data, $settings);
			echo '</div>';
			echo '</ul>';
		
		echo '</div>';
			
	echo '</form>';
  	if(empty($none_ajax)){
 		die('');
	}
}
}
/*************************************************************************************************************************************************************************
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
 																			Admin Builder Content
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
**************************************************************************************************************************************************************************/ 
if( ! function_exists( 'vb_admin_builder_content' ) ) {
function vb_admin_builder_content($data='', $settings=array()) {
    $data_value = '';
    $value = ''; 
	$html = '';
     $array_tab = vb_admin_builder_has_tabs($settings);
    $count_container = 0;

    foreach ($array_tab as $key => $tabs) {
        $count_container++;
         $group_active = $count_container === 1 ? 'vb_layout_group_active' : '';
        echo '<header class="vb_options_wrap ' . esc_attr($group_active) . '" data-tab="' .esc_attr($key) . '">';

        foreach ($settings as $id => $option) {
            $general = isset($option['group']) ? sanitize_title($option['group']) : 'general';
            if ($key === $general && isset($id) && isset($option['type'])) {
            	   vb_control(vb_isset($data,$id),$id,  $option);
            }
        }

        echo '</header>';
    }

}
}
/*************************************************************************************************************************************************************************
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
 																			Admin Save Ajax
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
**************************************************************************************************************************************************************************/ 
if( ! function_exists( 'vb_admin_save_ajax' ) ) {
add_action('wp_ajax_vb_admin_save_ajax', 'vb_admin_save_ajax');
function vb_admin_save_ajax() {
 
 	if ( ! isset( $_POST['_wpnonce'] ) ||
	! wp_verify_nonce(sanitize_text_field(wp_unslash( $_POST['_wpnonce'])), 'vb_builder_nonce' ) )
	return;
	 
    if (!current_user_can('manage_options')) return;
	

	$id =isset($_POST['admin_id']) ? sanitize_text_field(wp_unslash(filter_input( INPUT_POST, 'admin_id', FILTER_SANITIZE_FULL_SPECIAL_CHARS ))):'';
 	$data = isset($_POST['data'])?vb_validate_decode_code(wp_unslash(filter_input(INPUT_POST, 'data', FILTER_UNSAFE_RAW))):'';
  	if(isset($data)){
  		update_option( 'visualbuilder_'.$id,$data );
	}else{
 		update_option( 'visualbuilder_'.$id, '' );
	}
	die(0);
}
}

 
