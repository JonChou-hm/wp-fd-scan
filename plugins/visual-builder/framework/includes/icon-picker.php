<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit; // Exit if accessed directly.
}

/*************************************************************************************************************************************************************************
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
    																			Icon Element
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
**************************************************************************************************************************************************************************/
if ( !function_exists ( "vb_icon_element" )){ 
add_action('init','vb_icon_element');
 function vb_icon_element() { 
 
	global $vb_icon_element;
 	$element=array();
 	if(has_filter('vb_icon_element')) {
		$vb_icon_element = apply_filters('vb_icon_element', $element);
	}
  				 
 
}
}
/*************************************************************************************************************************************************************************
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
    																			Icon Element
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
**************************************************************************************************************************************************************************/
if ( !function_exists ( "vb_icon_recommended" )){ 
function vb_icon_recommended($icon='') { 
 
  	$recommended=array();
 	if(has_filter('vb_icon_recommended')) {
		$recommended = apply_filters('vb_icon_recommended', $recommended);
	}
	if(!empty($icon)){
  	return !empty($recommended[$icon])?$recommended[$icon]:[];	 
	}else{
  	return $recommended;	 
	}
}
}

/*************************************************************************************************************************************************************************
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
    																			Icon Picker
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
**************************************************************************************************************************************************************************/
if ( !function_exists ( "vb_icon_picker" )){ 
add_action('wp_ajax_vb_icon_picker', 'vb_icon_picker');
function vb_icon_picker() {
   	if ( ! isset( $_POST['_wpnonce'] ) ||
	! wp_verify_nonce(sanitize_text_field(wp_unslash( $_POST['_wpnonce'])), 'vb_builder_nonce' ) )
	return;
	$post_id =!empty($_POST['post_id'])? absint(wp_unslash(filter_input( INPUT_POST, 'post_id',  FILTER_SANITIZE_NUMBER_INT ))): get_the_ID();
  	 if (!current_user_can('edit_post', $post_id) && !current_user_can('manage_options')){
 		 return;
	}
	
	global $vb_icon_element;

 	$vb_icons = array();
	 if(!empty($_POST['recommended'])){
		$recommended_array=array();
 			
		$recommended_key=sanitize_key(wp_unslash($_POST['recommended']));
 
		$recommended_data=vb_validate_decode_code(filter_input(INPUT_POST, 'recommended', FILTER_UNSAFE_RAW));
 		$recommended_decode=vb_decode($recommended_data ,'re');
		
		
		if(is_array($recommended_decode) ){
		 	$recommended_array=$recommended_decode;
 		
		} elseif (!empty($recommended_key)){
			
  		 	$recommended_array =vb_icon_recommended($recommended_key);
		}
 		
		
		
		$recommended =  array('recommended' => $recommended_array);
		
		
		$vb_icons =  $recommended + $vb_icon_element; 
	} else{
		$vb_icons =  $vb_icon_element; 
	}
  	$iconkey =!empty($_POST['key']) ? wp_unslash(filter_input( INPUT_POST, 'key', FILTER_SANITIZE_FULL_SPECIAL_CHARS )):'';
 	echo '<div class="vb_options vb_icon_picker    vb_active" icon-key="'.esc_attr($iconkey).'">';
	echo '<div class="vb_options_middle">';
			echo '<div id="vb_icons_data">' . wp_json_encode($vb_icons) . '</div>';

 			//***************************************************** Title ***************************************
			
			echo '<div class="vb_options_title">';
				echo '<h3>'.esc_html__('Choose Icon','visual-builder'). '</h3><i class="vb_options_close vb_icn_close"></i>';

				echo '<div class="vb_title_search vb_icn_search"><input id="search-input" class="search-icon-control" placeholder="'.esc_html__('Search By Name','visual-builder'). '" autocomplete="off" spellcheck="false" autocorrect="off" tabindex="1"></div>';
		echo '</div>'; 
		//***************************************************** Content ****************************************/
 	
		echo '<div class="vb_options_scroll_wrap  vb_options_full_width">';
		echo '<div class="vb_title_tabs_wrap">';
		echo '<div class="vb_title_width">';

			echo '<label for="vb_icon_weight">' . esc_html__( 'Weight:', 'visual-builder' ) . '</label>';
			$selected_weight=!empty($_POST['weight'])? sanitize_key(wp_unslash($_POST['weight'])):'';
 
			echo '<select name="vb_icon_weight" id="vb_icon_weight" class="vb_icon_weight">';
		
				$icon_weight = array(
					'' => __('Default','visual-builder'), 
					'vb-icon-01' => '0.01em', 
					'vb-icon-02' => '0.02em', 
					'vb-icon-03' => '0.03em', 
					'vb-icon-04' => '0.04em', 
					'vb-icon-05' => '0.05em', 
					'vb-icon-06' => '0.06em', 
					'vb-icon-07' => '0.07em', 
					'vb-icon-08' => '0.08em', 
					'vb-icon-09' => '0.09em', 
					'vb-icon-10' => '0.10em', 
					'vb-icon-12' => '0.12em', 
					'vb-icon-14' => '0.14em', 
					'vb-icon-16' => '0.16em', 
					'vb-icon-18' => '0.18em', 
					'vb-icon-20' => '0.20em', 
				);
		
				foreach ( $icon_weight as $weight => $label ) {
					echo '<option value="' . esc_attr( $weight ) . '" '.selected($selected_weight,$weight).' >' . esc_html( $label ) . '</option>';
				}
		
			echo '</select>';
		echo '</div>';
		echo '<div class="vb_title_tabs vb_title_fonts">';
				echo'<span class="vb_tab_heading">'.__('Fonts','visual-builder').'</span>';
					
					if(!empty( $recommended )){
						$font = ['recommended'=>__('Recommended','visual-builder')] + vb_icon_filter_font() ;
					}else{
						$font = vb_icon_filter_font() ;
					}
 					$font_count=0;
					foreach ($font as  $font_key => $font_name):
						$font_count++;
						if($font_count==1){
							$tab_active = 'vb_layout_active';
						}else{
							$tab_active = '';
						}
						 
 	
						echo'<a class="vb_tab_'.esc_attr($font_key).' '.esc_attr($tab_active).'" data-id="'.esc_attr($font_key).'" >'.esc_html($font_name).'</a>';
					endforeach;
					echo '</div>';
					
					echo '<div class="vb_title_tabs vb_title_category">';

					$category = vb_icon_filter_category();
					$cat_count=0;
					echo'<span class="vb_tab_heading">'.__('Categories','visual-builder').'</span>';
					foreach ($category as  $category_key => $category_name):
						$cat_count++;
						if($cat_count==1){
							$tab_active = 'vb_layout_active';
						}else{
								$tab_active = '';
						}
 
						echo'<a class="vb_tab_'.esc_attr($category_key).' '.esc_attr($tab_active).'" data-id="'.esc_attr($category_key).'" >'.esc_html($category_name).'</a>';
					endforeach;  
				 
			echo '</div>';		
			 		
			echo '</div>';				
 		echo '<ul class="vb_options_scroll">';
 
		echo '<div class="vb_options_content '.esc_attr($selected_weight).'" data-paged="1">';
  			$count_active=0;
			if(!empty($vb_icons)){
			foreach ($vb_icons as $font => $font_title) {
				$count_active++;
				if($count_active==1){
					$wrap_active = 'vb_layout_group_active';
				}else{
					$wrap_active = '';
				}
				 		

			}
			} 	
		echo '</div>';
		echo '<div class="vb_options_pager">';
		echo '</div>';
		
		echo '</ul>';
		echo '</div>';

		echo '<div class="vb_options_bottom">';
			echo '<a class="vb_btn vb_icon_insert">'.esc_html__('Insert','visual-builder'). '</a>';
 		echo '</div>';
  
	echo '</div>';
  	echo '</div>';

	die('');
}
} 