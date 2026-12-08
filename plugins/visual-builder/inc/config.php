<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit; // Exit if accessed directly.
}

/*************************************************************************************************************************************************************************
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
 																	Config List
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
**************************************************************************************************************************************************************************/  
if( ! function_exists( 'vb_config_list' ) ) {
function vb_config_list($element=array()){
 
 	if(!empty($element['element'])):
  	foreach($element['element'] as $key=> $value):
 	$args=array(
		'key'			=> $key,
 		'id'			=> vb_empty($value,'id'),
		'type'			=> vb_empty($value,'type'),
		'data'			=> vb_decode(vb_empty($value,'data'),'dt'),
		'element'		=> vb_empty($value,'element'),
		'wrapper'		=> !empty($element['wrapper'])?$element['wrapper']:'',
		'inline'		=> !empty($element['inline'])?$element['inline']:'',
		'custom_class'		=> !empty($element['custom_class'])?$element['custom_class']:'',
		'container_class'		=> !empty($element['container_class'])?$element['container_class']:'',
		'column_class'	=> !empty($element['column_class'])?$element['column_class']:'',
		'preview_editor'	=> !empty($element['preview_editor'])?$element['preview_editor']:'',
 		'post_id'		=> vb_empty($element,'post_id'),
 		'responsive'		=> vb_empty($element,'responsive'),
	);
	if($args['type']=='section' || $args['type']=='container' ||$args['type']=='element'){
		vb_config_item($args);
	}
	  
	endforeach;			
	endif;  
}
}

/*************************************************************************************************************************************************************************
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
 																	Global Config List
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
**************************************************************************************************************************************************************************/  
if( ! function_exists( 'vb_global_config_list' ) ) {
function vb_global_config_list($element=array()){
 
	if(!empty($element['desktop'])){
		 unset($element['desktop']);
	};	
	
	if(!empty($element['content'])){
		 unset($element['content']);
	};	
	
	if(!empty($element['mobile'])){
		 unset($element['mobile']);
	};	
  	if(!empty($element['element'])):
  	foreach($element['element'] as $key=> $value):
	 
      $args=array(
	  	'key'					=> $key,
		'id'					=> vb_empty($value,'id'),
		'type'					=> vb_empty($value,'type'),
		'data'					=> vb_decode(vb_empty($value,'data'),'dt'),
		'element'				=> vb_empty($value,'element'),
		'wrapper'				=> !empty($element['wrapper'])?$element['wrapper']:'',
		'inline'				=> !empty($element['inline'])?$element['inline']:'',
		'custom_class'			=> !empty($element['custom_class'])?$element['custom_class']:'',
		'container_class'		=> !empty($element['container_class'])?$element['container_class']:'',
		'column_class'			=> !empty($element['column_class'])?$element['column_class']:'',
		'preview_editor'			=> !empty($element['preview_editor'])?$element['preview_editor']:'',
 		'post_id'		=> vb_empty($element,'post_id'),
 		'responsive'		=> vb_empty($element,'responsive'),
		 
 	);
	
	if($args['type']=='options' ){
   		 vb_config_item($args);
	}
	 
	endforeach;			
	endif;  
}
}
/*************************************************************************************************************************************************************************
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
 																	  Config Item
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
**************************************************************************************************************************************************************************/  
if( ! function_exists( 'vb_config_item' ) ) {
function vb_config_item($args=array()){
	 
	 wp_reset_postdata();	
	extract(vb_extract($args));
	 
 	if( vb_element_responsive($data)=='show'){
  
		$class= has_filter('vb_element_class_'.$id)? apply_filters('vb_element_class_'.$id, $args):'';
		$element_class= has_filter('vb_element_class_element')? apply_filters('vb_element_class_element', $args):'';
  			
		$classes=array(
			'vb-el-'.$key,
			'vb-element-'.$id,
			is_array($class)?join( ' ',$class ):'',
			is_array($element_class)?join( ' ',$element_class ):'',
			$custom_class,
			vb_isset($data,'element_custom_class'),
 			vb_element_responsive($data,true),
		);
		$element_custom_id =vb_isset($data,'element_custom_id') ? ' id="'.esc_attr(vb_isset($data,'element_custom_id')).'"':'';
		
 		
 		echo wp_kses('<aside '.$element_custom_id.' class="'.esc_attr(join( ' ', $classes )).'"  '.vb_element_animation($data).'  >',vb_kses());
		 	
			vb_background_shape($data,'element');

			$preview='';
			$preview_post_type='';
			global $preview,$preview_post_type;
  			if(in_array( get_post_type($post_id), vb_page_builder_only_post_types())){
 			$preview_post_type=true; 
  			}
			if(vb_is_preview()){
 			$preview=true; 
			}
  			if(has_filter('vb_element_preview_'.$id) &&  in_array( get_post_type($post_id), vb_page_builder_only_post_types() )) {
   				apply_filters('vb_element_preview_'.$id,$args);
				
			}else if(has_filter('vb_element_'.$id)) {
				apply_filters('vb_element_'.$id, $args);
			}
			
			if(has_filter('vb_element_style_'.$id)) {
				$style= apply_filters('vb_element_style_'.$id, $args);
			}
			
				// --------------------------------------------- Element Css--------------------------------------------/
			if(!empty($inline)){
  				$css['css']='';
				$css['tablet_css']='';
				$css['mobile_css']='';
 				
 				if(has_filter('vb_element_css_'.$id)) {
					$args['responsive']='';
					$item_css= apply_filters('vb_element_css_'.$id, $args);
					if(!empty($item_css)){
						$css['css'].= $item_css;
					}
					
					$args['responsive']='_tablet';
					$tablet_item_css= apply_filters('vb_element_css_'.$id, $args);
					if(!empty( $tablet_item_css)){
						$css['tablet_css'].= $tablet_item_css;
					}
					
					
					$args['responsive']='_mobile';
					$mobile_item_css= apply_filters('vb_element_css_'.$id, $args);
					if(!empty( $mobile_item_css)){
						$css['mobile_css'].=$mobile_item_css;
					}	
				}
				
				// --------------------------------------------- Element Css--------------------------------------------/
							
				if(has_filter('vb_element_css_element')) {
					$args['responsive']='';
					$element_item_css= apply_filters('vb_element_css_element', $args);
					if(!empty($element_item_css)){
						$css['css'].= $element_item_css;
					}
					
					$args['responsive']='_tablet';
					$tablet_element_item_css= apply_filters('vb_element_css_element', $args);
					if(!empty( $tablet_element_item_css)){
						$css['tablet_css'].= $tablet_element_item_css;
					}
					
					
					$args['responsive']='_mobile';
					$mobile_element_item_css= apply_filters('vb_element_css_element', $args);
					if(!empty( $mobile_element_item_css)){
						$css['mobile_css'].=$mobile_element_item_css;
					}	
			 
				}
		 
				// --------------------------------------------- Perview Css--------------------------------------------/
				echo '<style class="vb_preview_css" type="text/css">';
 					if(!empty($css['css'])){
							echo wp_kses($css['css'],vb_kses());
					}
					
					if(!empty( $css['tablet_css'])){
						echo  '@media (max-width: 1024px)  {'.wp_kses($css['tablet_css'],vb_kses()).'}';
					}
					 if(!empty( $css['mobile_css'])){
						echo '@media (max-width: 750px)  {'.wp_kses($css['mobile_css'],vb_kses()).'}';
					}	 
				echo '</style>';
				
				echo '<div class="vb_preview_style"  >';
				if (!empty($style)) {
				foreach ($style as $id => $href) {
					$link='link';
			 		echo  '<'.esc_attr($link).' rel="stylesheet" id="vb_' . esc_attr($id) . '-css" href="' . esc_url($href) . '" '.esc_attr('media').'="all" />';
   
				}
				}
				echo '</div>';
			
		   
						 
 			}else{
				if(!empty($style)){
				foreach($style as $id => $href){
					wp_enqueue_style($id,$href,'',vb_developer());
				}
				}
  			}
	 		$preview='';
			$preview_post_type='';
			
		echo '</aside>';
			
	}
	
	wp_reset_postdata();		
}
}
 
/*************************************************************************************************************************************************************************
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
 																	Not Preview
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
**************************************************************************************************************************************************************************/ 
 if( ! function_exists( 'vb_not_preview' ) ) {
 function vb_not_preview(){
	
	wp_reset_postdata();
		 
	$post_id = get_the_ID(); 
	$post_type= get_post_type($post_id);
		 
	 if(is_single($post_id) && $post_type==='post'){
		 return true; 
	 }else{
		 return false; 
	 }
	 
	 
 }
 } 