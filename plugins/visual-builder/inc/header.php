<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit; // Exit if accessed directly.
}
/*****************************************************************************************************************************************************
******************************************************************************************************************************************************
																		
																 Header Builder Config
																 																 
*//////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////
 if( ! function_exists( 'vb_header_builder_config' ) ) {
 function vb_header_builder_config(){
	
	wp_reset_postdata();
		 
	$post_id = get_the_ID(); 
   	$post_type= get_post_type($post_id);
	 
  	$default_header_slug = vb_option('vb_admin_header','header');
	global $post;
	if(!empty($post->ID)){
		$developer_theme_data =  get_post_meta($post->ID,'developer_theme_options',true);
		$developer_theme = ! empty( $developer_theme_data ) ? vb_decode( $developer_theme_data, 'dt' ) : array();
		if(!empty($developer_theme['header'])){
 		$default_header_slug= $developer_theme['header'];
		}
 	} 
	
	
   	$default_header_id= vb_post_id_by_slug($default_header_slug, 'vb_header');
 	$default_header = !empty($default_header_id)?get_post_meta($default_header_id, 'visualbuilder',false):'';
	
	 
	
   	if( vb_is_preview() && $post_type =='vb_header' ){
   		 vb_header_preview($post_id);
 
	} else if( !empty($default_header[0]) && $post_type!=='vb_header' ){
  		
		 vb_header_config($default_header_id);
		
 	}else if(!empty($post_id) && $post_type=='vb_header') {
 		 vb_header_config($post_id);
	
	}
  
}
} 
/*************************************************************************************************************************************************************************
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
 																	Has Header Config
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
**************************************************************************************************************************************************************************/  
 if( ! function_exists( 'vb_has_header_builder' ) ) {
 function vb_has_header_builder(){
	
	wp_reset_postdata();
		 
	$post_id = get_the_ID(); 
   	$post_type= get_post_type($post_id);
	 
  	$main_header_slug = vb_option('vb_admin_header','header');
   	$main_header_id= vb_post_id_by_slug($main_header_slug, 'vb_header');
 	$main_header = !empty($main_header_id)?get_post_meta($main_header_id, 'visualbuilder',false):'';
	
   	if( vb_is_preview() && $post_type =='vb_header' ){
  		return true;
	} else if( !empty($main_header[0]) && $post_type!=='vb_header' ){
  		return true;
		
 	}else if(!empty($post_id) && $post_type=='vb_header') {
  		return true;
 	}else{
		return false;	
	}
	
  
}
} 
/*************************************************************************************************************************************************************************
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
 																	Header Config
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
**************************************************************************************************************************************************************************/  
 if( ! function_exists( 'vb_header_config' ) ) {
function vb_header_config($post_id=''){	 
	  $builder = get_post_meta($post_id, 'vb_builder',false);
	  $element = vb_empty(vb_decode(vb_isset($builder,0),'el'));
	  $desktop= !empty($element['desktop']['element'])?$element['desktop']['element']:'';
	  $mobile= !empty($element['mobile']['element'])?$element['mobile']['element']:'';
  
	echo '<header id="vb-wrapper-'.esc_attr($post_id).'" class="vb-wrapper-'.esc_attr($post_id).' vb-header-wrapper">';
	  
		echo '<div class="vb-content-desktop" >';
			echo '<div class="vb-container" >';
				vb_config_list(array('element'=> $desktop,'responsive'=>'desktop','wrapper'=>'body #vb-wrapper-'.$post_id));
			echo '</div>';
		echo '</div>';
		  
		echo '<div class="vb-content-mobile" >';
			echo '<div class="vb-container" >';
				vb_config_list(array('element'=>$mobile,'responsive'=>'mobile','wrapper'=>'body #vb-wrapper-'.$post_id));
			echo '</div>';
		echo '</div>';
	  
	echo '</header>';
	  
} 
}
/*************************************************************************************************************************************************************************
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
 																	Header Css
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
**************************************************************************************************************************************************************************/
if( ! function_exists( 'vb_css' ) ) {
function vb_header_css($post_id='',$element=''){
  	$css='';
  
  	if(empty($element)){
		$builder = get_post_meta($post_id, 'vb_builder',false);
		$element= !empty($builder[0])?$builder[0]:'';
	} 
 	$element = vb_empty(vb_decode($element,'el'));
 	$desktop= !empty($element['desktop']['element'])?$element['desktop']['element']:'';
	$mobile= !empty($element['mobile']['element'])?$element['mobile']['element']:'';
 	 
 
	 $desktop_element_css = vb_css_list(array(
	 	'wrapper'=>'body #vb-wrapper-'.$post_id,
	 	'element'=>$desktop
		)
	); 
	
	if(!empty($element_css['css'])){
		$css.= $element_css['css'];
	}
	if(!empty( $element_css['tablet_css'])){
			$css.= '@media (max-width: 1024px)  {'.$element_css['tablet_css'].'}';

	}
	if(!empty( $element_css['mobile_css'])){
		$css.= '@media (max-width: 750px)  {'.$element_css['mobile_css'].'}';
	}	
 
	return $css; 
	
}
}
  /******************************************************************************************************************************************************
******************************************************************************************************************************************************

																	 	Header Preview
																		
////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////*/
if( ! function_exists( 'vb_header_preview' ) ) {
function vb_header_preview($post_id=''){
 
	 if(!empty($_POST['element'])){
		 
		if ( ! isset( $_POST['_wpnonce'] ) ||
		! wp_verify_nonce(sanitize_text_field(wp_unslash( $_POST['_wpnonce'])), 'vb_builder_nonce' ) )
		return;
		$post_id=!empty($_POST['post_id'])?absint($_POST['post_id']):'';
		 if (!current_user_can('edit_post', $post_id)) return;
		
		$element=stripslashes(wp_kses(wp_unslash($_POST['element']),vb_kses()));

	
 	} else{
   		$builder = get_post_meta($post_id, 'vb_builder',false);
 		$element = !empty( $builder[0] ) ?$builder[0] :'';
	}
	$element = vb_empty(vb_decode($element,'el'));
	$elements= !empty($element['content']['element'])?$element['content']['element']:'';	
	$desktop= !empty($element['desktop']['element'])?$element['desktop']['element']:'';
	$mobile= !empty($element['mobile']['element'])?$element['mobile']['element']:'';
  
	$args= array(
		'element'=>$elements,
		'inline'=>true,
		'wrapper'=> 'body #vb-wrapper-'.$post_id.'.vb_wrapper_preview',
		'custom_class'=> 'vb_element_preview',
		'container_class'=> 'vb_container_preview',
		'column_class'=> 'vb_column_preview',
	);
	$args_desktop= array(
		'element'=>$desktop,
		'inline'=>true,
		'wrapper'=> 'body #vb-wrapper-'.$post_id.'.vb_wrapper_preview',
		'custom_class'=> 'vb_element_preview',
		'container_class'=> 'vb_container_preview',
		'column_class'=> 'vb_column_preview',
		'responsive'=>'desktop',
		'post_id'=>$post_id,
	);
	$args_mobile= array(
		'element'=>$mobile,
		'inline'=>true,
		'wrapper'=> 'body #vb-wrapper-'.$post_id.'.vb_wrapper_preview',
		'custom_class'=> 'vb_element_preview',
		'container_class'=> 'vb_container_preview',
		'column_class'=> 'vb_column_preview',
		'responsive'=>'mobile',
		'post_id'=>$post_id,
	);
	
		 
	echo '<header id="vb-wrapper-'.esc_attr($post_id).'" class="vb-header-wrapper vb_wrapper_preview"  >';
 		
		$global_args=$args;
 		$global_args['element']=!empty($element)?$element:'';
   		vb_global_config_list($global_args);
		
		echo '<div class="vb-content-desktop vb_content_preview" >';
			echo '<div class="vb-container vb_container_preview" >';
			vb_config_list($args_desktop);
			echo '</div>';
			echo '<div class="vb_element_additives">'; 
				echo '<a class="vb_element_add vb_icn_add" title="'.esc_attr__('Add Element','visual-builder').'"></a>';
				echo '<a class="vb_element_contextmenu vb_icn_contextmenu" title="'.esc_attr__('Settings','visual-builder').'"></a>';
			echo '</div>'; 	
			
			
		echo '</div>';
		  
		echo '<div class="vb-content-mobile vb_content_preview" >';
			echo '<div class="vb-container vb_container_preview" >';
			vb_config_list($args_mobile);
			echo '</div>';
			echo '<div class="vb_element_additives">'; 
				echo '<a class="vb_element_add vb_icn_add" title="'.esc_attr__('Add Element','visual-builder').'"></a>';
				echo '<a class="vb_element_contextmenu vb_icn_contextmenu" title="'.esc_attr__('Settings','visual-builder').'"></a>';
			echo '</div>'; 	
			
			
		echo '</div>';
	 
	 
 	echo '</header>';
	
	if(!empty($_POST['element'])){
 	die('');
	}
   	 
}  
}

 