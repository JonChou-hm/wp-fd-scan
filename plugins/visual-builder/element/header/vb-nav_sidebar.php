<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit; // Exit if accessed directly.
}
/*************************************************************************************************************************************************************************
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
 																	nav_widgets Options
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
**************************************************************************************************************************************************************************/ 
if( ! function_exists( 'vb_nav_sidebar_options' ) ) {
add_filter('vb_element_options_vb_header', 'vb_nav_sidebar_options');
function vb_nav_sidebar_options($global) {
 	 
	$global['nav_sidebar'] = 
	[
		'name'					=> 	esc_html__('Nav Sidebar','visual-builder'),
 		'img'					=>  VISUALBUILDER_DIR.'framework/assets/image/element/header/nav_sidebar.png',
 		'type'					=>  'element',
		'group'					=>__( 'Header', 'visual-builder' ), 
   	]; 
 	
	$option=[];
    $option['sidebar']=
	[
		"name"					=> __('Sidebar','visual-builder'),
   		"type"					=> "select",
 		"options"				=>'sidebar',
  	];
   							
	 /*************************************************************************************************************************************************************************
	--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
																			Layout
	--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
	**************************************************************************************************************************************************************************/
 
	$option['nav_margin']=
		[
			"name"					=> __('Margin','visual-builder'),
			"type"					=> "multi_options" ,
			"side_full_width"		=> true,
			"name_bottom"		 	=> true,
			"flex"		 			=> true,
			"preview"				=> true,
 			"options"				=> 'padding' ,
			"number_set"				=> true,
			
  			"group"					=>  __('Layout','visual-builder'),
 					  
	]; 	  
	 	
 	$option['nav_height_element']= 
	[
		"name"					=> __('Element Height','visual-builder'),
		"type"					=> "number",
		"unit"					=> 'px',
		"range"					=> true,
		"max"					=> '500',
   		"group"					=>  __('Layout','visual-builder'),
		"preview"				=> true,
 	];  
	
	$option['nav_sticky_height_element']= 
	[
		"name"					=> __('Sticky Element Height','visual-builder'),
		"type"					=> "number",
		"unit"					=> 'px',
		"range"					=> true,
		"max"					=> '500',
   		"group"					=>  __('Layout','visual-builder'),
		"preview"				=> true,
 	]; 
	
	$global['nav_sidebar']['options']=$option;
     return $global;
} 
}
 /*************************************************************************************************************************************************************************
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
 																		nav_widgets Config
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
**************************************************************************************************************************************************************************/
if( ! function_exists( 'vb_nav_sidebar_config' ) ) {
add_filter('vb_element_nav_sidebar', 'vb_nav_sidebar_config');
function  vb_nav_sidebar_config( $args=array() ) {
 	extract(vb_extract($args)); 
	$sidebar = vb_empty($data,'sidebar');
	?> 
 	 <div class="vb-nav-sidebar vb-nav-list" >
	<?php if ( is_active_sidebar( $sidebar ) ) { ?>
  	 <section class="vb-custom-widget vb-txt-text vb-sidebar" >
		<?php dynamic_sidebar( sanitize_title($sidebar) ); ?>
	</section>
      <?php
	}?>
	</div>
<?php
}
}

  