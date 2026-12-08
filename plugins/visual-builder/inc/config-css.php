<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit; // Exit if accessed directly.
}
/*************************************************************************************************************************************************************************
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
 																	 Css
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
**************************************************************************************************************************************************************************/  
if( ! function_exists( 'vb_css' ) ) {
function vb_css($post_id='',$element=''){
  $css='';
  
  	if(empty($element)){
	$builder = get_post_meta($post_id, 'vb_builder',false);
	$element= !empty($builder[0])?$builder[0]:'';
	 } 
 	$elements = vb_empty(vb_decode($element,'el'));
 
	 $element_css = vb_css_list(array(
	 	'wrapper'=>	'body #vb-wrapper-'.$post_id,
	 	'element'=>	$elements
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
/*************************************************************************************************************************************************************************
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
 																	 Css List --------------------------------------------------------------------------------------------------------------------------------------------------------------------------
**************************************************************************************************************************************************************************/  
if( ! function_exists( 'vb_css_list' ) ) {
function vb_css_list($element=array()){
	$css['css']='';
	$css['tablet_css']='';
	$css['mobile_css']=''; 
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
  	
 	
	);
	
 	$css_item=vb_css_item($args);
	if(!empty($css_item['css'])){
		$css['css'].= $css_item['css'];
	}
	if(!empty( $css_item['tablet_css'])){
		$css['tablet_css'].= $css_item['tablet_css'];
	}
	if(!empty( $css_item['mobile_css'])){
			$css['mobile_css'].= $css_item['mobile_css'];
	}	 
	 
	endforeach;			
	endif; 
 
 	return $css;
	
	
}
}
/*************************************************************************************************************************************************************************
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
 																	 Css Item --------------------------------------------------------------------------------------------------------------------------------------------------------------------------
**************************************************************************************************************************************************************************/ 
if( ! function_exists( 'vb_css_item' ) ) {
function vb_css_item($args=array()){
	extract(vb_extract($args));
 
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
	
	
	if(!empty($element)){
 		$element_css=vb_css_list($args);
	 
		if(!empty($element_css['css'])){
	 		$css['css'].= $element_css['css'];
	 	}
 		 if(!empty( $element_css['tablet_css'])){
			$css['tablet_css'].= $element_css['tablet_css'];

  	 	}
	 	if(!empty( $element_css['mobile_css'])){
			$css['mobile_css'].= $element_css['mobile_css'];
 		 }		 
	 
	}
 	 
 
	return $css;
} 
}