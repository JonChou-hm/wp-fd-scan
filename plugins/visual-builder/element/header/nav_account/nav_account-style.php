<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit; // Exit if accessed directly.
}
	/*************************************************************************************************************************************************************************
	--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
																	Nav Account - Style
	--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
	**************************************************************************************************************************************************************************/	
 	$menu_style=vb_menu_style_options('nav_',__('Style','visual-builder'),__('Style','visual-builder'));
	 
	unset($menu_style['nav_between']);
	unset($menu_style['nav_between_border']); 
 
	$menu_style['nav_item_padding']['or_fold']=['boxed' => 'nav_item_box'];
	
	$menu_style['nav_item_background_start']['or_fold']=['boxed' => 'nav_item_box'];	
	$menu_style['nav_item_hover_background_start']['or_fold']=['boxed' => 'nav_item_box'];	
	

	$menu_style['nav_icon_background_start']['and_fold']=['boxed' => 'nav_icon_box'];
	$menu_style['nav_icon_hover_background_start']['and_fold']=['boxed' => 'nav_icon_box'];
	
	$menu_style['nav_icon_color_start']['or_unfold']=[['hide' => 'account_icon_type'],['hide' => 'login_icon_type']];
	$menu_style['nav_icon_hover_color_start']['or_unfold']=[['hide' => 'account_icon_type'],['hide' => 'login_icon_type']];
	$menu_style['nav_icon_size']['or_unfold']=[['hide' => 'account_icon_type'],['hide' => 'login_icon_type']];
	
	
	 
	$menu_style['nav_label_color_start']['or_unfold']=[['hide' => 'account_label_type'],['hide' => 'login_label_type']];
	$menu_style['nav_label_hover_color_start']['or_unfold']=[['hide' => 'account_label_type'],['hide' => 'login_label_type']];
	$menu_style['nav_label_typography']['or_unfold']=[['hide' => 'account_label_type'],['hide' => 'login_label_type']];
 	 
	$menu_style['nav_description_color_start']['or_unfold']=[['hide' => 'account_description_type'],['hide' => 'login_description_type']];
	$menu_style['nav_description_hover_color_start']['or_unfold']=[['hide' => 'account_description_type'],['hide' => 'login_description_type']];
	$menu_style['nav_description_typography']['or_unfold']=[['hide' => 'account_description_type'],['hide' => 'login_description_type']];
	
  	$menu_style['nav_pointer_color_start']['or_unfold']=[['hide' => 'account_pointer'],['hide' => 'login_pointer']];
	$menu_style['nav_pointer_hover_color_start']['or_unfold']=[['hide' => 'account_pointer'],['hide' => 'login_pointer']];
	$menu_style['nav_pointer_size']['or_unfold']=[['hide' => 'account_pointer'],['hide' => 'login_pointer']];
 
	
 	unset($menu_style['nav_primary_start']);
	unset($menu_style['nav_primary_background']);
	unset($menu_style['nav_primary_color']);
	unset($menu_style['nav_primary_end']);
	
	
	$menu_style['nav_item_shadow_start']['or_fold']=[['boxed' => 'nav_item_box'],['boxed' => 'nav_icon_box']];
 	$menu_style['nav_item_hover_shadow_start']['or_fold']=[['boxed' => 'nav_item_box'],['boxed' => 'nav_icon_box']];
  	$menu_style['nav_item_radius']['or_fold']=[['boxed' => 'nav_item_box'],['boxed' => 'nav_icon_box']];
  	
 	$option=array_replace($option,$menu_style);					

	
 