<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit; 
}
/* =====================================================================================================================================================
																Dropdown Style Options
 ===================================================================================================================================================== */ 
if( ! function_exists( 'vb_dropdown_style' ) ) {
add_filter('vb_element_global_vb_header', 'vb_dropdown_style_options');
function vb_dropdown_style_options($global) {
 	
 	$global['dropdown_style'] = [
		'name'					=> __('Dropdown Style', 'visual-builder'),
		'img'					=> VISUALBUILDER_DIR . 'framework/assets/image/dropdown_style.png',
		'type'					=> 'options',
	];
	
	$option = [];
  	
	$option['drop_box_style']=
	[
   		"name"					=>  __('Dropdown Box Style','visual-builder'),
  		"type"					=> "total_control",
  		'group'					=> __('Dropdown Box Style', 'visual-builder'),
  		"prefix"				=> "drop_", 
  		"options"				=> "menu_box_style", 
  		"remove_responsive"		=> true, 
  		"remove_options"		=> ['drop_box_style_start','drop_box_style_end'], 
		
   	]; 

 
	
	
	/* =====================================================================================================================================================
																	Dropdown Style Menu Style
	 ===================================================================================================================================================== */ 
 	$menu_style=vb_menu_style_options('drop_',__('Menu','visual-builder'),__('Menu Style','visual-builder'));		
   	unset($menu_style['drop_item_background_start']);
 	unset($menu_style['drop_item_background']);
 	unset($menu_style['drop_item_background_shape']);
 	unset($menu_style['drop_item_background_end']);
	unset($menu_style['drop_item_hover_background_start']);
 	unset($menu_style['drop_item_hover_background']);
 	unset($menu_style['drop_item_hover_background_end']);
 	
   	unset($menu_style['drop_icon_background_start']);
 	unset($menu_style['drop_icon_background']);
 	unset($menu_style['drop_icon_background_end']);
 	unset($menu_style['drop_icon_hover_background_start']);
 	unset($menu_style['drop_icon_hover_background']);
 	unset($menu_style['drop_icon_hover_background_end']);
	
   	unset($menu_style['drop_item_shadow_start']);
 	unset($menu_style['drop_item_shadow']);
 	unset($menu_style['drop_item_shadow_end']);
	
   	unset($menu_style['drop_item_hover_shadow_start']);
 	unset($menu_style['drop_item_hover_shadow']);
 	unset($menu_style['drop_item_hover_shadow_end']);

 	unset($menu_style['drop_item_radius']);
	$option=array_replace($option,$menu_style);	
	
	
	/* =====================================================================================================================================================
																	Section Style Menu Style
	 ===================================================================================================================================================== */ 
 	$section_style=vb_menu_style_options('section_',__('Section Menu','visual-builder'),__('Section Menu Style','visual-builder'));		
    
   
   	unset($section_style['section_between']);
	unset($section_style['section_between_border']);
   	unset($section_style['section_item_padding']);
   	unset($section_style['section_item_background_shape']);
   	unset($section_style['section_icon_color_start']);
   	unset($section_style['section_icon_color_end']);
   	unset($section_style['section_icon_hover_color_start']);
   	unset($section_style['section_icon_hover_color_end']);
	
	
   	unset($section_style['section_label_color_start']);
   	unset($section_style['section_label_color_end']);
   	unset($section_style['section_label_hover_color_start']);
   	unset($section_style['section_label_hover_color_end']);
	
   	unset($section_style['section_description_color_start']);
   	unset($section_style['section_description_color_end']);
   	unset($section_style['section_description_hover_color_start']);
   	unset($section_style['section_description_hover_color_end']);


   	unset($section_style['section_primary_color_start']);
   	unset($section_style['section_primary_background']);
   	unset($section_style['section_primary_hover_background']);
   	unset($section_style['section_primary_color']);
   	unset($section_style['section_primary_hover_color']);
	 
   	unset($section_style['section_primary_color_end']);
   	unset($section_style['section_primary_hover_color_start']);
   	unset($section_style['section_primary_hover_color_end']);
 
   	unset($section_style['section_pointer_color_start']);
   	unset($section_style['section_pointer_color_end']);
   	unset($section_style['section_pointer_color']);
   	unset($section_style['section_pointer_hover_color_start']);
   	unset($section_style['section_pointer_hover_color_end']);
   	unset($section_style['section_pointer_hover_color']);
   	unset($section_style['section_pointer_size']);
   	 $section_style['section_typography_heading']['type']='heading-mini';
   	 $section_style['section_typography_heading']['name_bold']=true;
   	 $section_style['section_typography_heading']['separator']='before';
 	  
 	  
   	unset($section_style['section_item_background_start']);
 	unset($section_style['section_item_background']);
 	unset($section_style['section_item_background_end']);
	unset($section_style['section_item_hover_background_start']);
 	unset($section_style['section_item_hover_background']);
 	unset($section_style['section_item_hover_background_end']);
 	
   	unset($section_style['section_icon_background_start']);
 	unset($section_style['section_icon_background']);
 	unset($section_style['section_icon_background_end']);
 	unset($section_style['section_icon_hover_background_start']);
 	unset($section_style['section_icon_hover_background']);
 	unset($section_style['section_icon_hover_background_end']);
	
   	unset($section_style['section_item_shadow_start']);
 	unset($section_style['section_item_shadow']);
 	unset($section_style['section_item_shadow_end']);
	
   	unset($section_style['section_item_hover_shadow_start']);
 	unset($section_style['section_item_hover_shadow']);
 	unset($section_style['section_item_hover_shadow_end']);
 	unset($section_style['section_item_radius']);
	$option=array_replace($option,$section_style);			



	/* =====================================================================================================================================================
																	Section Style Menu Style
	 ===================================================================================================================================================== */ 
 	$section_sub_style=vb_menu_style_options('section_sub_',__('Section Sub Menu','visual-builder'),__('Section Menu Style','visual-builder'));		
 	unset($section_sub_style['section_sub_between_border']);
   	unset($section_sub_style['section_sub_item_padding']);
   	unset($section_sub_style['section_sub_item_background_shape']);
	
   	unset($section_sub_style['section_sub_icon_color_start']);
   	unset($section_sub_style['section_sub_icon_color_end']);
   	unset($section_sub_style['section_sub_icon_hover_color_start']);
   	unset($section_sub_style['section_sub_icon_hover_color_end']);
	
	
   	unset($section_sub_style['section_sub_label_color_start']);
   	unset($section_sub_style['section_sub_label_color_end']);
   	unset($section_sub_style['section_sub_label_hover_color_start']);
   	unset($section_sub_style['section_sub_label_hover_color_end']);
	
   	unset($section_sub_style['section_sub_description_color_start']);
   	unset($section_sub_style['section_sub_description_color_end']);
   	unset($section_sub_style['section_sub_description_hover_color_start']);
   	unset($section_sub_style['section_sub_description_hover_color_end']);


   	unset($section_sub_style['section_sub_primary_color_start']);
   	unset($section_sub_style['section_sub_primary_color_end']);
   	unset($section_sub_style['section_sub_primary_hover_color_start']);
   	unset($section_sub_style['section_sub_primary_hover_color_end']);

   	unset($section_sub_style['section_sub_primary_color_start']);
   	unset($section_sub_style['section_sub_primary_background']);
   	unset($section_sub_style['section_sub_primary_hover_background']);
   	unset($section_sub_style['section_sub_primary_color']);
   	unset($section_sub_style['section_sub_primary_hover_color']);
	  
 
 
 
   	unset($section_sub_style['section_sub_pointer_color_start']);
   	unset($section_sub_style['section_sub_pointer_color_end']);
   	unset($section_sub_style['section_sub_pointer_color']);
   	unset($section_sub_style['section_sub_pointer_hover_color_start']);
   	unset($section_sub_style['section_sub_pointer_hover_color_end']);
   	unset($section_sub_style['section_sub_pointer_hover_color']);
   	unset($section_sub_style['section_sub_pointer_size']);
   	 $section_sub_style['section_sub_typography_heading']['type']='heading-mini';
   	 $section_sub_style['section_sub_typography_heading']['name_bold']=true;
   	 $section_sub_style['section_sub_typography_heading']['separator']='before';
 	  
 	  
   	unset($section_sub_style['section_sub_item_background_start']);
 	unset($section_sub_style['section_sub_item_background']);
 	unset($section_sub_style['section_sub_item_background_end']);
	unset($section_sub_style['section_sub_item_hover_background_start']);
 	unset($section_sub_style['section_sub_item_hover_background']);
 	unset($section_sub_style['section_sub_item_hover_background_end']);
 	
   	unset($section_sub_style['section_sub_icon_background_start']);
 	unset($section_sub_style['section_sub_icon_background']);
 	unset($section_sub_style['section_sub_icon_background_end']);
 	unset($section_sub_style['section_sub_icon_hover_background_start']);
 	unset($section_sub_style['section_sub_icon_hover_background']);
 	unset($section_sub_style['section_sub_icon_hover_background_end']);
	
   	unset($section_sub_style['section_sub_item_shadow_start']);
 	unset($section_sub_style['section_sub_item_shadow']);
 	unset($section_sub_style['section_sub_item_shadow_end']);
	
   	unset($section_sub_style['section_sub_item_hover_shadow_start']);
 	unset($section_sub_style['section_sub_item_hover_shadow']);
 	unset($section_sub_style['section_sub_item_hover_shadow_end']);
 	unset($section_sub_style['section_sub_item_radius']);
 	unset($section_sub_style['section_sub_item_radius']);
	$option=array_replace($option,$section_sub_style);			

	$global['dropdown_style']['options'] = $option;
 	return $global;

} 
}
 
	/* =====================================================================================================================================================
																	Dropdown Style Css
	 ===================================================================================================================================================== */ 
if( ! function_exists( 'vb_dropdown_style_css' ) ) {
add_filter('vb_element_css_dropdown_style', 'vb_dropdown_style_css');

function vb_dropdown_style_css($args = array()) {
    extract(vb_extract($args));  
	$css='';
	if(empty($responsive)){ 
  		$css=vb_item_css("body .vb-drop-box",vb_menu_style_css('--vb-drop',$data,'drop','','','','px'));
   		$css.=vb_item_css("body .vb-menu-section-list.vb-menu",vb_menu_style_css('--vb-section',$data,'section','','','','px'));
   		$css.=vb_item_css("body .vb-menu-section-list.vb-menu .vb-menu-section-list.vb-menu",vb_menu_style_css('--vb-section',$data,'section_sub','','','','px'));
		 
  	}
	return $css;
 	
}
}  
 
/*************************************************************************************************************************************************************************
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
 																		Preview Dropdown Style
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
**************************************************************************************************************************************************************************/
if( ! function_exists( 'vb_preview_dropdown_style' ) ) {
add_action('vb_preview_main_element','vb_preview_dropdown_style');
function vb_preview_dropdown_style() {
	?>
	<script type="text/javascript" >
 	jQuery(document).ready(function($) {
		vb_preview_element_css['dropdown_style'] =  function($object_args){
			var $args =Object.assign({}, $object_args);

			var $key =$args.key;
			var $wrapper =$args.wrapper;
			var $data =$args.data;
			var $responsive =$args.responsive;
   			var $css='';
			var $item_css='';	
			if(vb_isset($responsive) ===''){ 
 				$css =vb_item_css('body .vb-drop-box',vb_menu_style_css('--vb-drop-box',$data,'drop','','','','px'));
   				$css+=vb_item_css("body .vb-menu-section-list.vb-menu",vb_menu_style_css('--vb-section',$data,'section','','','','px'));
   				$css+=vb_item_css("body .vb-menu-section-list.vb-menu .vb-menu-section-list.vb-menu",vb_menu_style_css('--vb-section',$data,'section_sub','','','','px'));
 			}
  			return vb_isset($css);  
		};

		vb_preview_element_style['dropdown_style'] =  function($object_args){
			var $args =Object.assign({}, $object_args);
			var $key =$args.key;
 			var $data =$args.data;
  			var $style = {};
  			$style=vb_fontfamily_style($style,$data);
			return vb_isset($style);
		};
				
	});
	</script>
	<?php
}
}
 