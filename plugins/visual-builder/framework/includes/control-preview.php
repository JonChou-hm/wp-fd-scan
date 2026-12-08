<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit; // Exit if accessed directly.
}
/*************************************************************************************************************************************************************************
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
 																	Control Css Preview
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
**************************************************************************************************************************************************************************/  
if( ! function_exists( 'vb_builder_css_preview' ) ) {
function vb_builder_css_preview($element_options_id=false,$element_data=false) {
	$style='';
	if(!empty($element_options_id['options'])) :
	foreach ($element_options_id['options'] as $id=>$option ):
 		$value=  vb_empty($element_data,$id);
		if( !empty($id)){	
		if(!empty($option['css_preview'])){
			if(!empty($value)){
 			$style.= $option['css_preview'].':'.$value.'; ';
			}
 		}}
					
	endforeach;
	endif;
	return !empty($style)? 'style="'.$style.'"':'';
	
}
}
/*************************************************************************************************************************************************************************
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
 																	Control Html Preview
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
**************************************************************************************************************************************************************************/  
if( ! function_exists( 'vb_builder_html_preview' ) ) {

function vb_builder_html_preview($element_options_id=false,$element_data=false) {
	$html='';
	if(!empty($element_options_id['options'])) :
	foreach ($element_options_id['options'] as $id=>$option ):
 		$value=  vb_empty($element_data,$id);
		if( !empty($id)){		
		if(!empty($option['html_preview'])&& !empty($value)){
 				
			$value = strtr($option['html_preview'], ['{{VALUE}}' => $value]);
 			$html.=$value;
  		}}
					
	endforeach;
	endif;
 	return !empty($html)? $html:'';
}
}
