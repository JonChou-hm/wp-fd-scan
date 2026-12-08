<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit; // Exit if accessed directly.
}
/*************************************************************************************************************************************************************************
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
 																		navbar Options
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
**************************************************************************************************************************************************************************/
if( ! function_exists( 'vb_navbar_options' ) ) {
add_filter('vb_element_options_vb_header', 'vb_navbar_options');
function vb_navbar_options($global) {
 	 
	$global['navbar'] = 
	[
		'name'					=> 	esc_html__('Navbar 3 Columns','visual-builder'),
		'img'					=>  VISUALBUILDER_DIR.'framework/assets/image/element/header/navbar.png',
 		'column'				=>  array('start' =>'33.331%','center'=>'33.331%','end'=>'33.331%'),
		'type'					=>  'section',
 		'group'				=>__( 'Header', 'visual-builder' ), 
   	]; 
	
 	$option=[]; 
	 /*************************************************************************************************************************************************************************
	--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
																			Layout
	--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
	**************************************************************************************************************************************************************************/	
 
	$option['layout'] =
	[
		"name"					=> __( 'Flex Layout', 'visual-builder' ),
		"type"					=> "radio",
		"preview"				=> true,
   		"group" 				=> __( 'Layout', 'visual-builder' ),
   
 		"options" 				=> array(
									'' 				=>__( 'Normal', 'visual-builder' ),
									'flex' 			=>__( 'Flex', 'visual-builder' ),
									'flex-center' 	=>__( 'Flex Center', 'visual-builder' ),
								),
	 ];	 	
	$option['layout_width'] =
	[
		"name"					=> __( 'Layout Width', 'visual-builder' ),
		"type"					=> "radio",
		"preview"				=> true,
  		"group" 				=> __( 'Layout', 'visual-builder' ),
 		"options" 				=> array(
										""			=> __( 'Content Boxed', 'visual-builder' ),
										"full"			=> __( 'Content Full Width', 'visual-builder' ),
										"fit"					=> __( 'Fit Content', 'visual-builder' ),
								),
	 ];	 
 	

   	$option['width']=
	[
 		"name"					=> __('Content Width','visual-builder'),
		"type"					=> "number",
		"range"					=> true,
		"unit"					=> 'px',
		"max"					=> '1920',
		"group"					=>  __('Layout','visual-builder'),
		"preview"				=> true,
		"or_unfold"				=> array(
										"full"				=> 'layout_width',
								),
    ];  

 			
  	$option['height']= 
	[
		"name"					=> __('Height','visual-builder'),
		"type"					=> "number",
		"unit"					=> 'px',
		"range"					=> true,
		"max"					=> '500',
   		"group"					=>  __('Layout','visual-builder'),
		"preview"				=> true,
 	]; 

 
	$option['sticky'] =
	[
		"name" 					=> esc_html__( 'Make it Sticky', 'visual-builder' ),
 		"type" 					=> "radio",
   		"group"					=>  __('Layout','visual-builder'),
		"preview"					=> true,
 		"options"				=>	array(   
										"" 			=>esc_html__( 'Disable', 'visual-builder' ),
										"top" 		=>esc_html__( 'Top', 'visual-builder' ),
										"bottom" 		=>esc_html__( 'Bottom', 'visual-builder' ),
 									),
  	];	 
	   
	   
 			
  	$option['sticky_height']= 
	[
		"name"					=> __('Sticky Height','visual-builder'),
		"type"					=> "number",
		"unit"					=> 'px',
		"range"					=> true,
		"or_fold"				=> 'sticky',
		
		"max"					=> '500',
   		"group"					=>  __('Layout','visual-builder'),
		"preview"				=> true,
 	]; 
 
	$option["gap"]= 
		[
			"name"					=>  __('Gap Element','visual-builder'),
			"type"					=> "multi_options",
			"default"				=> "",
			"group"					=>  __('Layout','visual-builder'),
  			"preview"				=> true,
 			"number_set"		 	=> true,
			"options"				=> 'gap',
		];	
	 /*************************************************************************************************************************************************************************
	--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
																			Navbar Style
	--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
	**************************************************************************************************************************************************************************/	
	$option['element_background_heading']= 
	[
		"name"					=>  __('Background','visual-builder'),
		"type"					=> "heading",
   		"group"					=>  __('Navbar Style','visual-builder'),
   	];	
		
 
 
	$option['element_background']=[
		"name"					=> __('Background','visual-builder'),
		"type"					=> "multi_control",
		"preview"				=>true,
		"color_picker"			=> true,
   		"group"					=>  __('Navbar Style','visual-builder'),
		"full_width"			=>true,
 		"options"				=>  'background_mini',						
	];
	 
    


 	
	$option['element_border']= [
			"name"					=> __('Border','visual-builder'),
			"type"					=> "popover",
			"preview"				=>true,
			"full_width" 	 		=>true,
			"number_set"			=> true,
 			"options"				=>  'border',	
   			"group"					=>  __('Navbar Style','visual-builder'),
	]; 	
	   
	$option['element_shadow']=[
			"name"					=> __('Box Shadow','visual-builder'),
			"type"					=> "popover",
			"preview"				=> true,
			"full_width" 		 	=> true,
			"options"				=>  'shadow',	
			"number_set"				=> true,
			
   			"group"					=>  __('Navbar Style','visual-builder'),
	]; 	
	
	
 
 
    
  	$option['element_radius']=
	[
		"name"					=> __('Border Radius','visual-builder'),
  		"type"					=> "multi_options",
		"preview"		 		=> true,
		"side_full_width"		=> true,
		"name_bottom"			=> true,
		"flex"			 		=> true,
 		"options"				=> 'radius',
		"number_set"				=> true,
   		"group"					=>  __('Navbar Style','visual-builder'),
	]; 	 
	 /*************************************************************************************************************************************************************************
	--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
																			 Over
	--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
	**************************************************************************************************************************************************************************/	
	$option['overlay_heading']= 
	[
		"name"					=>  __('Overlay','visual-builder'),
		"type"					=> "heading",
   		"group"					=>  __('Navbar Style','visual-builder'),
   	];	
		
	$option['overlay_position'] = [
		"name"					=> __('Overlay Position', 'visual-builder'),
		"type"					=> "select",
		"preview"				=> true,
 		"group"					=> __('Navbar Style', 'visual-builder'),
		"options"	=> array(
			''								=> __('None', 'visual-builder'),
			'content'						=> __('Content', 'visual-builder'),
 			'column-start'					=> __('Start Column', 'visual-builder'),
			'column-start-expand'			=> __('Start Column Expand', 'visual-builder'),
			'column-start-center'			=> __('Start + Center Columns', 'visual-builder'),
			'column-start-center-expand'	=> __('Start + Center Columns Expand', 'visual-builder'),
 			'column-center'					=> __('Center Column', 'visual-builder'), 
			'column-end'					=> __('End Column', 'visual-builder'),
			'column-end-expand'				=> __('End Column Expand', 'visual-builder'),
			'column-end-center'				=> __('Center + End Columns', 'visual-builder'),
			'column-end-center-expand'		=> __('Center + End Columns Expand', 'visual-builder'),
		),
	];		
	$option['overlay_start'] = [
 		"type"					=> "start",
 		"or_fold"				=> "overlay_position",
		"group"					=> __('Navbar Style', 'visual-builder'),
	];
	$option["overlay_background"]= 
	[
		"name"					=> __('Background Color','visual-builder'),
		"type"					=> "gradient_color" ,
		"number_set"			=> true,
		"preview"					=> true,
		"color_picker"			=> true,
		"group"					=>  __('Navbar Style','visual-builder'),
  	 
	];	
		 
	$option["overlay_background_shape"] =
	[
		'name'					=> __('Background Shape', 'visual-builder'),
		"type"					=> "popover",
		'options'     			=> 'background_shape',
		"preview"				=> true,
		"side_full_width"		=> true,
		"remove_responsive"		=> true,
		"group"					=>  __('Navbar Style','visual-builder'),
			"or_unfold"				=> 'overlay_background_shape',
	];	
	
	$option['overlay_border']= [
			"name"					=> __('Border','visual-builder'),
			"type"					=> "popover",
			"preview"				=>true,
			"full_width" 	 		=>true,
			"number_set"				=> true,
			
			"options"				=>  'border',	
   			"group"					=>  __('Navbar Style','visual-builder'),
			"or_unfold"				=> 'overlay_background_shape',
	]; 	
	   
	$option['overlay_shadow']=[
			"name"					=> __('Box Shadow','visual-builder'),
			"type"					=> "popover",
			"preview"				=> true,
			"full_width" 		 	=> true,
			"options"				=>  'shadow',	
			"number_set"				=> true,
			"group"					=>  __('Navbar Style','visual-builder'),
			"or_unfold"				=> 'overlay_background_shape',
	]; 	
	
	
 
 
    
  	$option['overlay_radius']=
	[
		"name"					=> __('Border Radius','visual-builder'),
  		"type"					=> "multi_options",
		"preview"		 		=> true,
		"side_full_width"		=> true,
		"name_bottom"			=> true,
		"flex"			 		=> true,
 		"options"				=> 'radius',
		"number_set"				=> true,
   		"group"					=>  __('Navbar Style','visual-builder'),
		"or_unfold"				=> 'overlay_background_shape',
	]; 	 
	$option['overlay_end'] = [
 		"type"					=> "end",
 		"or_fold"				=> "overlay_position",
		"group"					=> __('Navbar Style', 'visual-builder'),
	];  
	 /*************************************************************************************************************************************************************************
	--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
																			  Elements Style
	--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
	**************************************************************************************************************************************************************************/	
  	$option['height_element']= 
	[
		"name"					=> __('Elements Height','visual-builder'),
		"type"					=> "number",
		"unit"					=> 'px',
		"range"					=> true,
		"max"					=> '500',
   		"group"					=>  __('Elements Style','visual-builder'),
		"preview"				=> true,
 	];  
 	    			 
 	$option['sticky_height_element']= 
	[
		"name"					=> __('Sticky Elements Height','visual-builder'),
		"type"					=> "number",
		"unit"					=> 'px',
		"range"					=> true,
		"max"					=> '500',
		"or_fold"			=> 'sticky',
		
   		"group"					=>  __('Elements Style','visual-builder'),
		"preview"				=> true,
 	];  
 	    
		
 	$elements_style=vb_menu_style_options('nav_',__('Elements Style','visual-builder'),__('Elements Style','visual-builder'));
	unset($elements_style['nav_style_heading']);
	unset($elements_style['nav_between_border']);
	unset($elements_style['nav_item_background_shape']);
	$elements_style['nav_primary_background']['name']= __('Primary Background Color','visual-builder');
	$elements_style['nav_primary_color']['name']= __('Primary Text Color','visual-builder');
	$elements_style['nav_primary_hover_background']['name']= __('Primary Background Color','visual-builder');
	$elements_style['nav_primary_hover_color']['name']= __('Primary Text Color','visual-builder');
	 
	$option=array_replace($option,$elements_style);	
	  					
 	$global['navbar']['options']=$option;
     return $global;
} 
}
/*************************************************************************************************************************************************************************
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
 																		navbar Config
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
**************************************************************************************************************************************************************************/
if( ! function_exists( 'vb_navbar_config' ) ) {
add_filter('vb_element_navbar', 'vb_navbar_config');
function  vb_navbar_config( $args=array() ) {
	extract(vb_extract($args));
	
 
	$args_start= $args;
	$args_start['element']=!empty($args['element']['start']['element']) ?$args['element']['start']['element']:'';
  	
	
	$args_center= $args;
	$args_center['element']=!empty($args['element']['center']['element']) ?$args['element']['center']['element']:'';
	
	$args_end= $args;
	$args_end['element']=!empty($args['element']['end']['element']) ?$args['element']['end']['element']:'';
	

	?>
	<div class="vb-middle-navbar">
		<?php vb_background_shape($data,'overlay','content');?>
        <div class="vb-container vb-column-start <?php echo esc_attr($container_class.' '.$column_class);?>">
                
            <?php 
			vb_background_shape($data,'overlay',['column-start','column-start-expand','column-start-center','column-start-center-expand']);
             vb_config_list($args_start);
            ?>
                
        </div>
        
        <div class="vb-container  vb-column-center <?php echo esc_attr($container_class.' '.$column_class);?> ">
            <?php 
			vb_background_shape($data,'overlay',['column-center','column-center']);
			vb_config_list($args_center); 
            ?>
      
        </div>
        
        <div class="vb-container vb-column-end <?php echo esc_attr($container_class.' '.$column_class);?>">
            <?php 
			vb_background_shape($data,'overlay',['column-end','column-end-expand','column-end-center','column-end-center-expand']);
             vb_config_list($args_end);
			?>
      
        </div>
 	</div>
   
 <?php
	
}
}
/*************************************************************************************************************************************************************************
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
 																		navbar Class
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
**************************************************************************************************************************************************************************/
if( ! function_exists( 'vb_navbar_class' ) ) {
add_filter('vb_element_class_navbar', 'vb_navbar_class');
function  vb_navbar_class( $args=array() ) {
	extract(vb_extract($args));
  	$layout=vb_empty($data,'layout')?' vb-navbar-'.$data['layout']:'';	
  	$content_width_calss=vb_empty($data,'layout_width')?' vb-navbar-width-'.$data['layout_width']:'';	
  	$content_height_calss=vb_empty($data,'layout_height')?' vb-navbar-height-custom':'';	
	
	
  	$sticky=vb_empty($data,'sticky')?' vb-sticky-'.$data['sticky']:'';
 
  	$overlay_position_class=vb_empty($data,'overlay_position')?' vb-overlay-'.$data['overlay_position']:'';	
		
  	$class = array(
	
		$sticky,
  		$layout,
  		$content_width_calss,
 		$content_height_calss,
		$overlay_position_class,
		vb_element_items_class($data),
	); 
	return $class;
}
}
 
 /*************************************************************************************************************************************************************************
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
 																		navbar Css
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
**************************************************************************************************************************************************************************/
if( ! function_exists( 'vb_navbar_css' ) ) {
add_filter('vb_element_css_navbar', 'vb_navbar_css');
add_filter('vb_element_css_navbar_single', 'vb_navbar_css');
function  vb_navbar_css( $args=array() ) {
	extract(vb_extract($args));
	$css='';
	$item_css='';
	$tablet_item_css='';
	$mobile_item_css='';
	$wrapper=$wrapper.' .vb-el-'.$key;
	if(empty($responsive)){
		$item_css.=vb_var_unit('--vb-navbar-wt',$data,'width','px');
		$item_css.=vb_var_unit('--vb-navbar-ht',$data,'height','px');
		$item_css.=vb_var_gap('--vb-navbar',$data,'gap');
	 	$item_css.=vb_var_unit('--vb-nav-ht',$data,'height_element','px');
		 
 	 	$item_css.=vb_style_css('--vb-navbar-ol',$data,'overlay');
		if(vb_empty($data,'sticky')){
			$item_css.=vb_var_unit('--vb-navbar-sticky-ht',$data,'sticky_height','px');
			 $item_css.=vb_var_unit('--vb-nav-sticky-ht',$data,'sticky_height_element','px');		
		}
		$css.=vb_item_css($wrapper,$item_css);
 		$css.=vb_item_css($wrapper.' [class*="vb-element-nav"]',vb_menu_style_css('--vb-nav',$data,'nav'));		
	}
	return $css;
}
}
/*************************************************************************************************************************************************************************
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
 																		navbar JS
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
**************************************************************************************************************************************************************************/
if( ! function_exists( 'vb_navbar_style' ) ) {
 add_filter('vb_element_style_navbar_style', 'vb_navbar_style');
 add_filter('vb_element_style_navbar_single_style', 'vb_navbar_style');
 add_filter('vb_element_style_dropdown_style', 'vb_navbar_style');
 add_filter('vb_element_style_sidebar_style', 'vb_navbar_style');
 add_filter('vb_element_style_nav_menu', 'vb_navbar_style');
 add_filter('vb_element_style_nav_category_menu', 'vb_navbar_style');
  add_filter('vb_element_style_nav_account', 'vb_navbar_style');
 add_filter('vb_element_style_nav_wish', 'vb_navbar_style');
 add_filter('vb_element_style_nav_contact_us', 'vb_navbar_style');
 add_filter('vb_element_style_nav_call', 'vb_navbar_style');
 add_filter('vb_element_style_nav_text', 'vb_navbar_style');

 function  vb_navbar_style( $args=array() ) {
	extract(vb_extract($args));
	return vb_fontfamily_style(array(),$data);
} 
}
 
/*************************************************************************************************************************************************************************
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
 																		navbar JS
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
**************************************************************************************************************************************************************************/
if( ! function_exists( 'vb_preview_navbar' ) ) {
add_action('vb_preview_main_element','vb_preview_navbar');
function vb_preview_navbar() {
	?>
	<script type="text/javascript" >
 	jQuery(document).ready(function($) {
	
		vb_preview_element['navbar'] =  function($object_args){
			var $args =Object.assign({}, $object_args);
 			var $args_start= $args;
			$args_start.element=$args.element && $args.element.start && $args.element.start.element ? $args.element.start.element:{};
  	
 			 html+='<div class="vb-middle-navbar">';
 			html +='<div class="vb-container vb-column-start  vb_container_preview  vb_column_preview">';
    		html+=jQuery().vb_config_list($args_start);
			html+='</div>';
		 	html +='<div class="vb-container vb-column-center  vb_container_preview  vb_column_preview">';
   			html+='</div>';
		 	html +='<div class="vb-container vb-column-end  vb_container_preview  vb_column_preview">';
  			html+='</div>';
  			html+='</div>';
 			
			return html; 
		}; 
		
 		function vb_preview_element_css_navbar($object_args) {
			var $args =Object.assign({}, $object_args);
 			var $key =$args.key;
			var $wrapper =$args.wrapper;
			var $data =$args.data;
			var $responsive =$args.responsive;
  			$wrapper=$wrapper+' .vb-el-'+$key;
 			var $css='';
 			var $item_css='';
			if($responsive===''){
				$item_css+=vb_var_unit('--vb-navbar-wt',$data,'width','px');
				$item_css+=vb_var_unit('--vb-navbar-ht',$data,'height','px');
				$item_css+=vb_var_gap('--vb-navbar',$data,'gap');
			 	$item_css+=vb_var_unit('--vb-nav-ht',$data,'height_element','px');
 	 			$item_css+=vb_style_css('--vb-navbar-ol',$data,'overlay');

				if(vb_empty($data,'sticky')){
					$item_css+=vb_var_unit('--vb-navbar-sticky-ht',$data,'sticky_height','px');
					$item_css+=vb_var_unit('--vb-nav-sticky-ht',$data,'sticky_height_element','px');		
				}
				$css+=vb_item_css($wrapper,$item_css);
 				$css+=vb_item_css($wrapper+' [class*="vb-element-nav"]',vb_menu_style_css('--vb-nav',$data,'nav'));		
				 
			}
			   
			return vb_isset($css);  
		};
		
 
 		function vb_preview_element_style_navbar($object_args) {
			var $args =Object.assign({}, $object_args);
			var $key =$args.key;
 			var $data =$args.data;
  			var $style = {};
  			$style=vb_fontfamily_style($style,$data);
			return vb_isset($style);
  		
		};
 		function vb_preview_element_js_navbar($object_args) {
			var $args =Object.assign({}, $object_args);
 			var $key =$args.key;
			var $wrapper=$args.wrapper.find('.vb-el-'+$key+'');
  			var $data =$args.data;
 			$wrapper.vb_add_class(
 				$data,
				'layout_width',
				'vb-navbar-width-{{VALUE}}',
				'vb-navbar-width-full vb-navbar-width-fit'
  			);
			var $shape= $().vb_element_background_shape($data,'overlay');

			$wrapper.find('> .vb-middle-navbar').vb_element_html($data,'overlay_position','content','[class*="vb-background-shape-"]',$shape );
			$wrapper.find('> .vb-middle-navbar > .vb-column-start').vb_element_html($data,'overlay_position',['column-start','column-start-expand','column-start-center','column-start-center-expand'],'[class*="vb-background-shape-"]',$shape );
			$wrapper.find('> .vb-middle-navbar > .vb-column-center').vb_element_html($data,'overlay_position',['column-center','column-center'],'[class*="vb-background-shape-"]',$shape );
			$wrapper.find('> .vb-middle-navbar > .vb-column-end').vb_element_html($data,'overlay_position',['column-end','column-end-expand','column-end-center','column-end-center-expand'],'[class*="vb-background-shape-"]',$shape );

	 
			$wrapper.vb_add_class(
				$data,
				'layout',
				'vb-navbar-{{VALUE}}',
				'vb-navbar-flex vb-navbar-flex-center'
  			);
			$wrapper.vb_add_class(
				$data,
				'sticky',
				'vb-sticky-{{VALUE}}',
				' vb-sticky-top vb-sticky-bottom'
  			);
			$position_class='vb-overlay-content ';
		 	$position_class+='vb-overlay-column-start ';
		 	$position_class+='vb-overlay-column-start-expand ';
		 	$position_class+='vb-overlay-column-start-center ';
		 	$position_class+='vb-overlay-column-start-center-expand ';
						
		 	$position_class+='vb-overlay-column-center ';
		 	$position_class+='vb-overlay-column-end ';
		 	$position_class+='vb-overlay-column-end-expand ';
		 	$position_class+='vb-overlay-column-end-center ';
		 	$position_class+='vb-overlay-column-end-center-expand ';
 			
 			
 			$wrapper.vb_add_class(
 				$data,
				'overlay_position',
				'vb-overlay-{{VALUE}}',
				$position_class
  			);
     	};
		
 		
		vb_preview_element_css['navbar']= vb_preview_element_css_navbar;  
		vb_preview_element_css['navbar_single']= vb_preview_element_css_navbar;  

		vb_preview_element_style['navbar']= vb_preview_element_style_navbar;  
		vb_preview_element_style['navbar_single']= vb_preview_element_style_navbar;  
		vb_preview_element_style['navbar_dropdown_style']= vb_preview_element_style_navbar;  
		vb_preview_element_style['navbar_sidebar_style']= vb_preview_element_style_navbar;  
		vb_preview_element_style['nav_menu']= vb_preview_element_style_navbar;  
		vb_preview_element_style['nav_account']= vb_preview_element_style_navbar;  
		vb_preview_element_style['nav_wish']= vb_preview_element_style_navbar;  
		vb_preview_element_style['nav_contact_us']= vb_preview_element_style_navbar;  		
		vb_preview_element_style['nav_call']= vb_preview_element_style_navbar;  
 		vb_preview_element_style['nav_text']= vb_preview_element_style_navbar;  
 
 		vb_preview_element_js['navbar']= vb_preview_element_js_navbar;  
		vb_preview_element_js['navbar_single']=vb_preview_element_js_navbar;  		
		
	});
	</script>
	<?php
}
}
 
 
 