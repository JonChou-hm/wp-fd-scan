<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit; // Exit if accessed directly.
}
/*****************************************************************************************************************************************************
******************************************************************************************************************************************************
 
																	Section Start
 
*/////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////
 
if($depth!==0){
 

$sub_column = ! empty( vb_menu_data($item,'hexwp_menu_sub_column')) ? 'vb_col_'.str_replace("-","_",vb_menu_data($item,'hexwp_menu_sub_column')) : '';
 
 
$padding = array();
 
 $padding['padding']['block_start'] = vb_menu_data($item,'hexwp_menu_padding_top');

 $padding['padding']['inline_start'] = vb_menu_data($item,'hexwp_menu_padding_right');

 $padding['padding']['block_end'] =  vb_menu_data($item,'hexwp_menu_padding_bottom');

 $padding['padding']['inline_end'] =  vb_menu_data($item,'hexwp_menu_padding_left');


$item_css=vb_var_padding('--vb-menu-sc-pd',$padding,'padding');
 
 
$gap['gap'] =  vb_menu_data($item,'hexwp_menu_gap');

 
$item_css.=vb_var_unit('--vb-menu-sc-gap',$gap,'gap','px');

$style_item_css=!empty($item_css)?'style="'.$item_css.'"':'';

$output.='<div class="vb-menu-section   '.$sub_column.' " '.$style_item_css.' >';

$output .= apply_filters( 'walker_nav_menu_start_el', '', $item, $depth, $args );
}
		