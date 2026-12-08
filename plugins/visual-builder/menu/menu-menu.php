<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit; // Exit if accessed directly.
}
/*************************************************************************************************************************************************************************
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
 																		Menu Element Options
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
**************************************************************************************************************************************************************************/
if( ! function_exists( 'vb_menu_menu_options' ) ) {
add_filter('vb_menu_options', 'vb_menu_menu_options');
function vb_menu_menu_options($global) {
 	 
	$global['menu'] = 
	[
		'name'					=> 	esc_html__('Menu','visual-builder'),
  		
   	]; 
	
 	$option=[]; 
  	$option['tag']= array( 
		"name"			=>  __('Tag','visual-builder'),
 		"type"			=> "text",
 		"input_width"			=> "100%",
		"placeholder"		=> __('New','visual-builder'),
 	);
 
 	$option['icon_type']=
	[
		"name"					=> __('Icon Type','visual-builder'),
   		"type"					=> "radio",
     	"options"				=> array(
 										"" 			=> __('None','visual-builder'),
 										"icon"			=> __('Icon','visual-builder'),
 										"image"			=> __('Image','visual-builder'),
  									),
   	];
  
 
 	$option['icon']=
	[
		"name"					=> __('Icon','visual-builder'),
   		"type"					=> "icon",
		"or_fold"				=>  array("icon"  => "icon_type"),
    ];
	
 	$option['image']=
	[
		"name"					=> __('Image','visual-builder'),
   		"type"					=> "image",
		"or_fold"				=>  array("image"  => "icon_type"),
    ];
	 /*
	$option["icon_size"]=
	[
		"name"					=>  __('Icon Size','visual-builder'),
		"type"					=> "size",
		"unit"					=> [''=>'em','px'=>'px' ],
		"range"					=>  true,
		"step"					=>  '0.1',
		"max"					=> '10',
		"range_px"				=> true,
		"max_px"				=> '100',
		"step_px"				=> '1',
		"or_fold"				=>  array('icon'  => "icon_type",'image'  => "icon_type"),
		"preview"					=> true,

		
 	];	*/
	
	$option['drop_box_width_layout'] =
	[
		"name"					=> __( 'Dropdown - Width Layout', 'visual-builder' ),
		"type"					=> "radio",
		"preview"				=> true,
  		"options" 				=> array(
										""			=> __( 'Default', 'visual-builder' ),
										"custom"	=> __( 'Custom Width', 'visual-builder' ),
										"content"		=> __( 'Content Width', 'visual-builder' ),
										"full"		=> __( 'Full Width', 'visual-builder' ),
								),
	 ];	
	 
	$option['drop_box_width'] =
	[
		"name"					=> __( 'Dropdown - Width', 'visual-builder' ),
		"type"					=> "number",
		"unit"					=> 'px',
		"max"					=> '1920',
		"range"					=> true,
		"or_fold"				=>  array("custom"  => "drop_box_width_layout"),
	 ];	 
	
	$option['drop_box_height_layout'] =
	[
		"name"					=> __( 'Dropdown - Height Layout', 'visual-builder' ),
		"type"					=> "radio",
		"preview"				=> true,
  		"options" 				=> array(
										""			=> __( 'Default', 'visual-builder' ),
  										"full"		=> __( 'Full Height', 'visual-builder' ),
  										"window"	=> __( 'Window Height', 'visual-builder' ),
								),
	 ];	
	  
/*************************************************************************************************************************************************************************/
	$menu_style=vb_menu_style_options('',__('Style','visual-builder'),__('Style','visual-builder'));
	
	unset($menu_style['between']);
	unset($menu_style['between_border']);
	unset($menu_style['item_padding']);
	unset($menu_style['item_background_start']);
	unset($menu_style['item_hover_background_start']);
	unset($menu_style['item_background_end']);
	unset($menu_style['item_background_shape']);
	unset($menu_style['item_hover_background_end']);	
	unset($menu_style['icon_color_start']);	
	unset($menu_style['icon_color_hover_start']);	
	unset($menu_style['icon_color_end']);	
	unset($menu_style['icon_color_hover_end']);	
   
	unset($menu_style['label_color_start']);	
	unset($menu_style['label_hover_color_start']);	
	unset($menu_style['label_color_end']);	
	unset($menu_style['label_hover_color_end']);	


	unset($menu_style['pointer_color_start']);	
	unset($menu_style['pointer_hover_color_start']);	
	unset($menu_style['pointer_color_end']);	
	unset($menu_style['pointer_hover_color_end']);	
	unset($menu_style['primary_start']);	
	unset($menu_style['primary_end']);	

	unset($menu_style['item_shadow_start']);	
	unset($menu_style['item_hover_shadow_start']);	
	unset($menu_style['item_shadow_end']);	
	unset($menu_style['item_hover_shadow_end']);	 
//	unset($menu_style['label_typography']['options']['font_family']);	 
	//unset($menu_style['description_typography']['options']['font_family']);	 
	  
 	$option=array_replace($option,$menu_style);		
  	$global['menu']['options']=$option;
     return $global;
} 
} 
/*************************************************************************************************************************************************************************
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
 																		Menu Element Options
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
**************************************************************************************************************************************************************************/
if( ! function_exists( 'vb_menu_start_config' ) ) {
add_filter('vb_menu_start_menu', 'vb_menu_start_config', 10, 5);
function vb_menu_start_config($item,$depth,$args,$id,$menu_type) {

	$atts = array();
	$atts['title']  = ! empty( $item->attr_title ) ? $item->attr_title : '';
	$atts['target'] = ! empty( $item->target )     ? $item->target     : '';
	$atts['rel']    = ! empty( $item->xfn )        ? $item->xfn        : '';
	$atts['href']   = ! empty( $item->url )        ? $item->url        : '';
  	$fallback= !empty($args->fallback_cb)?$args->fallback_cb:'';
	$data= vb_decode(vb_menu_data($item,'vb_data'),'dt');
 	$menu_location = !empty($fallback['menu_location'])?$fallback['menu_location']:'main';
			
	$li_class="vb-menu-".vb_menu_data($item,'ID');
 	
	$link_class="";
	$link_style="";
	
	$icon_html ="";
	$label_html ="";
	$description_html ="";
	$pointer_html ="";
	$link='';
	$sub_menu_html=''; 
 	$classes = empty( $item->classes ) ? array() : (array) $item->classes;
	$li_class.=!empty($classes[0])?$classes[0]:null;
	$args = apply_filters( 'nav_menu_item_args', $args, $item, $depth );
	$current='current';
	 
	 
	if(vb_menu_data($item,'url') !== home_url('#') || vb_menu_data($item,'url') !== home_url('/#')){
	  $li_class.= vb_menu_data($item,'current')  ?' vb-menu-current ':'';
	}
    $new_data=vb_menu_menu_data($item,$data);
	$drop_width = vb_empty($new_data,'drop_box_width_layout');
   	if($drop_width ==='custom'){
		$li_class.= '';
	}elseif($drop_width ==='content'){
		$li_class.=  ' vb-'.$menu_type.'-content-width';
		
	}elseif($drop_width ==='full'){
		$li_class.=  ' vb-'.$menu_type.'-full-width';
		
	}
	$drop_height = vb_empty($new_data,'drop_box_height_layout');
	 
	if($drop_height ==='custom'){
		$li_class.= '';
	 
	}elseif($drop_height ==='full'){
		$li_class.=  ' vb-'.$menu_type.'-full-height';
		
	}elseif($drop_height ==='window'){
		$li_class.=  ' vb-'.$menu_type.'-window-height';
		
	}
	
	 if(vb_empty($fallback,'icon')==='icon'){	
	$icon_type =vb_empty($data,'icon_type'); 	 
	if($icon_type =='image'&& vb_var_image($data,'image') ){
		$icon_html=' <i class="vb-menu-image"></i>';		
 	 
 	}elseif($icon_type =='icon' && vb_empty($data,'icon')){
		$icon =vb_icon_return($data['icon']);
			$icon_html=' <i class="'.esc_attr($icon).'"></i>';
 
	}
 	}
	if(!empty($fallback['suggestion'])){
		$icon_html='';
	}
	
	$label= vb_menu_data($item,'title');
	if(!empty($fallback['suggestion'])){
	$label= '';
	}
	if( vb_empty($fallback,'label')==='text' || $depth !== 0){
		if(!empty($label)){
		$label_html='<span>'.wp_kses($label,vb_kses()).'</span>';
		}
	}
	
	$description= vb_menu_data($item,'description');

	if(!empty($fallback['suggestion'])){
	$description= vb_menu_data($item,'title');
	}
	if(  vb_empty($fallback,'description')==='text' || $depth !== 0){
		if(!empty($description)){
		$description_html='<div class="vb-des">'.wp_kses($description,vb_kses()).'</div>';
		}
	}
 	 
	if(  vb_empty($fallback,'pointer')==='show' || $depth !== 0 ){
		if(!empty($args->walker->has_children)){
		$pointer_html='<div class="vb-pointer"></div>';
		}
	}
	
	$atts = apply_filters( 'nav_menu_link_attributes', $atts, $item, $args, $depth );
	$attributes = '';
	foreach ( $atts as $attr => $value ) {
		if ( ! empty( $value ) ) {
		$value = ( 'href' === $attr ) ? esc_url( $value ) : esc_attr( $value );
		$link .= ' ' . $attr . '="' . $value . '"';
		}
	}
	
	
  	echo '<li  class="'.esc_attr($li_class).'"   >';
 
		$attr_link_style=!empty($link_style) ? '':'';
 		echo '<a  class="'.esc_attr($link_class).'"   '.wp_kses($link.' '.$attr_link_style,vb_kses()).' >';
			
		echo wp_kses($icon_html,vb_kses());
				
		if($label_html && $description_html) echo '<span class="vb-twoline">';
		echo wp_kses($label_html.$description_html,vb_kses());
		if($label_html && $description_html) echo '</span>';
		if(!empty($data['tag']) && empty($fallback['suggestion'])){
 			echo '<div class="vb-menu-tag-wrap"><span class="vb-menu-tag">'.esc_html($data['tag']).'</div>';
		}
 

		if($menu_type!=='mobile' && $menu_type !== 'menu-section'){
			echo wp_kses($pointer_html,vb_kses());
		}
	
	
	echo '</a>';
	if($menu_type=='mobile'){
			echo wp_kses($pointer_html,vb_kses());
	}	
	vb_menu_item_style_css($item,$depth,$args,$data,$menu_type);
 
}
}
/*************************************************************************************************************************************************************************
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
 																		Menu Start Config
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
**************************************************************************************************************************************************************************/
if( ! function_exists( 'vb_menu_start_config' ) ) {
add_filter('vb_menu_end_menu', 'vb_menu_end_config',10, 4,$menu_type);
function vb_menu_end_config($item,$depth,$args) {
	echo "</li>";
}
}
/*************************************************************************************************************************************************************************
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
 																		Menu Item Style Config
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
**************************************************************************************************************************************************************************/
if( ! function_exists( 'vb_menu_item_style_css' ) ) {
function vb_menu_item_style_css($item,$depth,$args,$data,$menu_type) {
	$fallback= !empty($args->fallback_cb)?$args->fallback_cb:'';
 	$wrapper=vb_empty($fallback,'wrapper').' li.vb-menu-'.vb_menu_data($item,'ID');

	$css='';
	$item_css="";
	$drop_css="";
    $new_data=vb_menu_menu_data($item,$data);
	$drop_width = vb_empty($new_data,'drop_box_width_layout');
 	 if($drop_width ==='custom'){
		$drop_css.= vb_var_unit('--vb-drop-box-wt',$new_data,'drop_box_width','px');
		$css.=vb_item_css($wrapper.' > .vb-drop-box',$drop_css);
	 } 
	 
  	if(vb_empty($fallback,'icon')==='icon'){
		 if(vb_empty($data,'icon_type')==='image'){	
   			$item_css.=vb_var('--menu-img',vb_var_image($data,'image'));
		 }
 
	}
   	$item_css.=vb_style_css('--menu-item',$new_data,'item','',true); 
	$item_css.=vb_var('--menu-icn-cr',$new_data,'icon_color');
	$item_css.=vb_var('--menu-icn-hv-cr',$new_data,'icon_hover_color');
	$item_css.=vb_var_background_color('--menu-icn',$new_data,'icon_background');
	$item_css.=vb_var_background_color('--menu-icn-hv',$new_data,'icon_hover_background');
	$item_css.=vb_var_size('--menu-icn-sz',$new_data,'icon_size','em','','',true);
		
	$item_css.=vb_style_css('--menu-lab',$new_data,'label');
	$item_css.=vb_style_css('--menu-des',$new_data,'description'); 
	
	$item_css.=vb_var_background_color('--menu-primary',$new_data,'primary_background');
	$item_css.=vb_var('--menu-primary-bg-cr',vb_empty($new_data,'primary_background'),'first');
	$item_css.=vb_var('--menu-primary-cr',$new_data,'primary_color');
	
	$item_css.=vb_var_background_color('--menu-primary-hv',$new_data,'primary_hover_background');
	$item_css.=vb_var('--menu-primary-hv-bg-cr',vb_empty($new_data,'primary_hover_background'),'first');
	$item_css.=vb_var('--menu-primary-hv-cr',$data,'primary_hover_color');	
	$item_css.=vb_var('--menu-pot-cr',$new_data,'pointer_color');
	$item_css.=vb_var('--menu-pot-hv-cr',$new_data,'pointer_hover_color');
	$item_css.=vb_var_size('--menu-pot-sz',$new_data,'pointer_size','px');			
		  
  	$css.=vb_item_css($wrapper,$item_css);
 	
	 if(!empty($css)){
 		echo '<style>'.$css.'</style>';	
	 }
}
}


if( ! function_exists( 'vb_menu_menu_data' ) ) {
function vb_menu_menu_data($item,$data=[]) {

    if (!is_array($data)) {
        $data = [];
    }

    $new_data = $data;

    $sub_width = vb_menu_data($item,'hexwp_menu_sub_width');

    if($sub_width == 'full-width'){
        $new_data['drop_box_width_layout'] = 'content'; 
        $new_data['drop_box_width'] = '';

    }elseif(!empty($sub_width)){
        $new_data['drop_box_width_layout'] = 'custom'; 
        $new_data['drop_box_width'] = '800';
    }

    if(vb_empty($data,'drop_box_width_layout')){
        $new_data['drop_box_width_layout'] = $data['drop_box_width_layout'];
    }

    if(vb_empty($data,'drop_box_width')){
        $new_data['drop_box_width'] = $data['drop_box_width'];
    }

    return $new_data;
}
}