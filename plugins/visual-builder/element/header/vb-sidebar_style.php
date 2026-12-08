<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit; 
}
/*************************************************************************************************************************************************************************
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
 																		Sidebar Style
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
**************************************************************************************************************************************************************************/
if( ! function_exists( 'vb_sidebar_style' ) ) {
add_filter('vb_element_global_vb_header', 'vb_sidebar_style_options');
function vb_sidebar_style_options($global) {
 	
 	$global['sidebar_style'] = [
		'name'					=> __('Sidebar Style', 'visual-builder'),
		'img'					=> VISUALBUILDER_DIR . 'framework/assets/image/sidebar_style.png',
		'type'					=> 'options',
	];
	
	$option = [];
	/*************************************************************************************************************************************************************************
	--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
																			Sidebar Box Style
	--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
	**************************************************************************************************************************************************************************/
	$option['side_box_style']=
	[
   		"name"					=>  __('Sidebar Box Style','visual-builder'),
  		"type"					=> "total_control",
  		'group'					=> __('Sidebar Box Style', 'visual-builder'),
  		"prefix"				=> "side_", 
  		"options"				=> "menu_box_style", 
  		"remove_responsive"		=> true, 
  		"remove_options"		=> ['side_box_style_start','side_box_style_end','side_box_radius'], 
    	]; 
	 
 
	/*************************************************************************************************************************************************************************
	--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
																			Sidebar Heading
	--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
	**************************************************************************************************************************************************************************/
	$option['side_heading']= 
	[
		"name"					=> __('Heading Style','visual-builder'),
		"type"					=> "heading" ,
   		'group'					=> __('Heading Style', 'visual-builder'),
	];	
 	  	
	
	$option['side_heading_height']=
	[
		"name"					=> __('Height','visual-builder'),
		"type"					=> "number",
 		"unit"					=>  'px',
 		"range"					=>  true,
 		"max"					=> '200',
  		"preview"				=> true,
  		'group'					=> __('Heading Style', 'visual-builder'),
 		"preview"				=> true,
   	];	
 		
	$option['side_heading_background']= 
	[
		"name"					=> __('Background Color','visual-builder'),
		"type"					=> "gradient_color" ,
		"preview"				=>true,
  		'group'					=> __('Heading Style', 'visual-builder'),
	];	
 	  
	$option['side_heading_color']=
	[
		"name"					=> __('Text Color','visual-builder'),
		"type"					=> "color",
		"preview"				=> true,
  		'group'					=> __('Heading Style', 'visual-builder'),
	]; 
		
	$option['side_heading_icon_color']=
	[
		"name"					=> __('Icon Color','visual-builder'),
		"type"					=> "color",
		"preview"				=> true,
  		'group'					=> __('Heading Style', 'visual-builder'),
	]; 	
		
	$option['side_close_color']=
	[
		"name"					=> __('Close Color','visual-builder'),
		"type"					=> "color",
		"preview"				=> true,
  		'group'					=> __('Heading Style', 'visual-builder'),
	]; 				
	$option['side_heading_border']= 
	[
		"name"					=> __('Border','visual-builder'),
		"type"					=> "popover",
		"preview"				=>true,
		"side_full_width" 	 		=>true,		
		"options"				=>  'border',
  		'group'					=> __('Heading Style', 'visual-builder'),
	]; 	
	   
	
	$option['side_heading_typography']=
	[
		"name"					=> __('Typography','visual-builder'),
   		"type"					=> "popover",
  		"preview"				=> true,
  		"side_full_width"		=> true,
		"options"				=>  'typography',
  		'group'					=> __('Heading Style', 'visual-builder'),
  	];	
 
	$option['side_heading_icon_size']=
	[
		"name"					=> __('Icon Size','visual-builder'),
		"type"					=> "size",
		"unit"					=> [''=>'em','px'=>'px' ],
		"range"					=>  true,
		"step"					=>  '0.1',
		"max"					=> '10',
		"range_px"				=> true,
		"max_px"				=> '100',
		"step_px"				=> '1',
		"preview"					=> true,
  		'group'					=> __('Heading Style', 'visual-builder'),
 		"preview"				=> true,
   	];	
 
	$option['side_close_size']=
	[
		"name"					=> __('Close Size','visual-builder'),
		"type"					=> "size",
		"unit"					=> [''=>'em','px'=>'px' ],
		"range"					=>  true,
		"step"					=>  '0.1',
		"max"					=> '10',
		"range_px"				=> true,
		"max_px"				=> '100',
		"step_px"				=> '1',
		"preview"					=> true,
  		'group'					=> __('Heading Style', 'visual-builder'),
 		"preview"				=> true,
   	];	
 	
	 
 	
	/* =====================================================================================================================================================
																	sidebar Style Menu Style
	 ===================================================================================================================================================== */ 
 	$menu_style=vb_menu_style_options('side_',__('Menu','visual-builder'),__('Menu Style','visual-builder'));		
   	unset($menu_style['side_item_background_start']);
 	unset($menu_style['side_item_background']);
 	unset($menu_style['side_item_background_shape']);
 	unset($menu_style['side_item_background_end']);
	unset($menu_style['side_item_hover_background_start']);
 	unset($menu_style['side_item_hover_background']);
 	unset($menu_style['side_item_hover_background_end']);
 	
   	unset($menu_style['side_icon_background_start']);
 	unset($menu_style['side_icon_background']);
 	unset($menu_style['side_icon_background_end']);
 	unset($menu_style['side_icon_hover_background_start']);
 	unset($menu_style['side_icon_hover_background']);
 	unset($menu_style['side_icon_hover_background_end']);
	
   	unset($menu_style['side_item_shadow_start']);
 	unset($menu_style['side_item_shadow']);
 	unset($menu_style['side_item_shadow_end']);
	
   	unset($menu_style['side_item_hover_shadow_start']);
 	unset($menu_style['side_item_hover_shadow']);
 	unset($menu_style['side_item_hover_shadow_end']);

 	unset($menu_style['side_item_radius']);
	$option=array_replace($option,$menu_style);					

	$global['sidebar_style']['options'] = $option;
 	return $global;

} 
}
 
	/* =====================================================================================================================================================
																	sidebar Style Css
	 ===================================================================================================================================================== */ 
if( ! function_exists( 'vb_sidebar_style_css' ) ) {
add_filter('vb_element_css_sidebar_style', 'vb_sidebar_style_css');

function vb_sidebar_style_css($args = array()) {
    extract(vb_extract($args));  
	$css='';
 	 if(empty($responsive)){ 
  		$css.=vb_item_css("body .vb-side-box",vb_menu_style_css('--vb-side',$data,'side'));
	}
	return $css;
 	
}
}  
 /*************************************************************************************************************************************************************************
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
 																		Nav Menu Style
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
**************************************************************************************************************************************************************************/
if( ! function_exists( 'vb_sidebar_style' ) ) {
 add_filter('vb_element_style_sidebar_style', 'vb_sidebar_style');
 function  vb_sidebar_style( $args=array() ) {
	extract(vb_extract($args));
	$css='';
 
	return vb_fontfamily_style(array(),$data);
} 
}
/*************************************************************************************************************************************************************************
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
 																		Preview sidebar Style
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
**************************************************************************************************************************************************************************/
if( ! function_exists( 'vb_preview_sidebar_style' ) ) {
add_action('vb_preview_main_element','vb_preview_sidebar_style');
function vb_preview_sidebar_style() {
	?>
	<script type="text/javascript" >
 	jQuery(document).ready(function($) {
		vb_preview_element_css['sidebar_style'] =  function($object_args){
			var $args =Object.assign({}, $object_args);

			var $key =$args.key;
			var $wrapper =$args.wrapper;
			var $data =$args.data;
			var $responsive =$args.responsive;
   			var $css='';
			var $item_css='';	
			if(vb_isset($responsive) ===''){ 
     				$css+=vb_item_css('body .vb-side-box',vb_menu_style_css('--vb-side',$data,'side')); 
			}
  			return vb_isset($css);  
		};

		vb_preview_element_style['sidebar_style'] =  function($object_args){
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
 