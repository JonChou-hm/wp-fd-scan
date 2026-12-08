<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit; // Exit if accessed directly.
}
/******************************************************************************************************************************************************
******************************************************************************************************************************************************

																	 	 Page Bulder Confing
																		
////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////*/
 if( ! function_exists( 'vb_page_builder_config' ) ) {
 add_filter('the_content','vb_page_builder_config');
function vb_page_builder_config($content){
	$post_id = get_the_ID(); 
	$post_type = get_post_type($post_id);
	$visualbuilder = get_post_meta($post_id, 'visualbuilder',false);
 
  	if( vb_is_preview() && (is_single( $post_id  ) || is_page( $post_id  )) ){
		
 		ob_start(); 
  		 vb_page_preview($post_id);
		return ob_get_clean();  	 

	} elseif(!empty($visualbuilder[0])   ){
		ob_start(); 
		   vb_page_config($post_id);
		return ob_get_clean();  	 
	
	}else{
		return $content;
	}

}
}
 /*************************************************************************************************************************************************************************
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
 																	Get the Excerpt
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
**************************************************************************************************************************************************************************/ 
if( ! function_exists( 'vb_get_the_excerpt' ) ) {
add_filter('get_the_excerpt', 'vb_get_the_excerpt',1);
function vb_get_the_excerpt($excerpt) {
	$post_id = get_the_ID();  
 	if (get_post_meta($post_id, 'visualbuilder', true)) {
 		if (!empty(get_post($post_id)->post_excerpt)) {
			return get_post($post_id)->post_excerpt;
		} else {
			return ' '; 
		}
	} else {
		return $excerpt; 
	}
} 
}
 /*************************************************************************************************************************************************************************
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
 																	Config
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
**************************************************************************************************************************************************************************/  
if( ! function_exists( 'vb_page_config' ) ) {
function vb_page_config($post_id='',$class='page'){
	
 	$visualbuilder =  get_post_meta($post_id, 'visualbuilder',false);
 	$elementor =  get_post_meta($post_id, '_elementor_edit_mode',false);	
	
	$post_type= get_post_type($post_id);
	$builder = get_post_meta($post_id, 'vb_builder',false);  
	$element = vb_empty(vb_decode(vb_isset($builder,0),'el'));
	$elements= !empty($element['content']['element'])?$element['content']['element']:''; 
  	 if(!empty($visualbuilder[0])){	
		echo '<section id="vb-wrapper-'.esc_attr($post_id).'" class="'.esc_attr($class).'">';
		echo '<div class="vb-container" >';
			vb_config_list(array('element'=>$elements));
		echo '</div>';
		echo '</section>';
		
	}elseif(vb_isset($elementor,'0')=='builder'){
		 
 		$args = array(
			'p' => $post_id, 
			'post_type' => $post_type,
			'number' => 1,
			'posts_per_page' => 1,
		);
		$query = new WP_Query($args);
		if( $query->have_posts() ) : 
		while ( $query->have_posts() ) : $query->the_post(); 
			echo '<section id="vb-wrapper-'.esc_attr($post_id).'" class="'.esc_attr($class).'">';
 					the_content();
 			echo '</section>';
				 
		endwhile;
		endif;
	 }
	  
  } 
  }
  
  /*************************************************************************************************************************************************************************
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
 																	Config
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
**************************************************************************************************************************************************************************/  
if( ! function_exists( 'vb_page_content_config' ) ) {
function vb_page_single_config($class='vb-page-wrapper'){
	
	wp_reset_postdata();
	$post_id = get_the_ID(); 
 	$builder = get_post_meta($post_id, 'vb_builder',false);  
	$element = vb_empty(vb_decode(vb_isset($builder,0),'el'));
	$elements= !empty($element['content']['element'])?$element['content']['element']:''; 
 	 
	if(!empty($visualbuilder[0])){	
		echo '<section id="vb-wrapper-'.esc_attr($post_id).'" class="'.esc_attr($class).'">';
		echo '<div class="vb-container" >';
			vb_config_list(array('element'=>$elements));
		echo '</div>';
		echo '</section>';
		
	}else{
		echo '<section id="vb-wrapper-'.esc_attr($post_id).'" class="'.esc_attr($class).'">';
 				the_content();
 		echo '</section>';
 
	}
	 
	  
  } 
  } 
  /******************************************************************************************************************************************************
******************************************************************************************************************************************************

																	 	Pge Preview
																		
////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////*/
 if( ! function_exists( 'vb_page_preview' ) ) {
function vb_page_preview($post_id='',$type='vb-page-wrapper'){
 
	 if(!empty($_POST['element'])){
		if ( ! isset( $_POST['_wpnonce'] ) ||
		! wp_verify_nonce(sanitize_text_field(wp_unslash( $_POST['_wpnonce'])), 'vb_builder_nonce' ) )
		return;
      	$post_id = !empty($_POST['post_id'])?sanitize_text_field(wp_unslash($_POST['post_id'])):'';
		 if (!current_user_can('edit_post', $post_id)) return;
		 
   		$element=stripslashes(wp_kses(wp_unslash($_POST['element']),vb_kses()));
   
 	} else{
   		$builder = get_post_meta($post_id, 'vb_builder',false);
 		$element = !empty( $builder[0] ) ?$builder[0] :'';
	}
 
 	$element = vb_empty(vb_decode($element,'el'));
	$elements= !empty($element['content']['element'])?$element['content']['element']:'';
	$args= array(
		'element'=>$elements,
		'inline'=>true,
		'wrapper'=> 'body #vb-wrapper-'.$post_id,
		'custom_class'=> 'vb_element_preview',
		'container_class'=> 'vb_container_preview',
		'column_class'=> 'vb_column_preview',
		'post_id'=> $post_id,
	);
		 
	echo '<section id="vb-wrapper-'.esc_attr($post_id).'" class="vb_wrapper_preview '.esc_attr($type).'"  >';
	
	
 		$global_args=$args;
		$global_args['element']=!empty($element)?$element:'';
  		vb_global_config_list($global_args);
		
 		echo '<div class="vb-container vb_container_preview" >';
			vb_config_list($args);
  		echo '</div>';
 
 
		echo '<div class="vb_element_additives">'; 
			echo '<a class="vb_element_add vb_icn_add" title="'.esc_html__('Add Element','visual-builder').'"></a>';
			echo '<a class="vb_column_add   vb_icn_column" title="'.esc_html__('Column','visual-builder').'"   library-id="column" library-type="container"></a>';
			echo '<a class="vb_element_contextmenu vb_icn_contextmenu" title="'.esc_html__('Settings','visual-builder').'"></a>';
		echo '</div>'; 	
	 
 	echo '</section>';
	
	if(!empty($_POST['element'])){
 	die('');
	}
   	 
}  
 }
 
  /*************************************************************************************************************************************************************************
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
 																	 Template
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
**************************************************************************************************************************************************************************/
if( ! function_exists( 'vb_page_template' ) ) {
 add_filter( 'page_template', 'vb_page_template' );
function vb_page_template( $page_template ){

    if ( get_page_template_slug() == 'visual-builder' ) {
        $page_template = dirname( __FILE__ ) . '/template/visual-builder-template.php';
    }
    return $page_template;
}
}
  /*************************************************************************************************************************************************************************
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
 																	 Template Select
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
**************************************************************************************************************************************************************************/

 if( ! function_exists( 'vb_page_template_to_select' ) ) {
add_filter( 'theme_page_templates', 'vb_page_template_to_select', 10, 4 );
function vb_page_template_to_select( $post_templates, $wp_theme, $post, $post_type ) {

     $post_templates['visual-builder'] = __('Visual Builder Template','visual-builder');

    return $post_templates;
}
} 
