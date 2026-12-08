<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit; // Exit if accessed directly.
}
/*************************************************************************************************************************************************************************
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
 																	Column List
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
**************************************************************************************************************************************************************************/  
if( ! function_exists( 'vb_builder_column_list' ) ) {
function vb_builder_column_list($columns=array(),$element=array()) {
 	if(!empty($columns)){ 
	foreach($columns  as $column_key => $column_width):
					
  			$column_element= vb_empty($element,$column_key);

 			vb_builder_column(vb_empty($column_key),vb_empty($column_width),vb_empty($column_element));
 		 
				
	endforeach;
	}
	 
}
}
/*************************************************************************************************************************************************************************
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
 																	Column
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
**************************************************************************************************************************************************************************/  
if( ! function_exists( 'vb_builder_column' ) ) {
function vb_builder_column($key=false,$width='100%',$value=false) {
	global $post;
   
	$element = vb_empty($value,'element');
 
	echo '<li  class="vb_column" data-column="'.esc_attr($key).'"  style="--vb-col-width:'.esc_attr($width).';" >';
		echo '<ul class="vb_element_list vb_sortable_list">'; 
 				
		if(!empty($element)){
			vb_builder_element_list($element);
		}
		echo '</ul>'; 
		echo '<div class="vb_element_additives">'; 
			echo '<a class="vb_element_add vb_icn_add" title="'.esc_attr__('Add Element','visual-builder').'"></a>';
			echo '<a class="vb_element_contextmenu vb_icn_contextmenu" title="'.esc_attr__('Menu','visual-builder').'"></a>';
		echo '</div>'; 
		 
 	echo '</li>';	
}
}