<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit; // Exit if accessed directly.
}
/*************************************************************************************************************************************************************************
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
 																	Sidebar Options
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
**************************************************************************************************************************************************************************/ 
if( ! function_exists( 'vb_sidebar_options' ) ) {
add_filter('vb_element_options', 'vb_sidebar_options');
function vb_sidebar_options($global) {
 	 
	$global['sidebar'] = 
	[
		'name'					=> 	esc_html__('Sidebar','visual-builder'),
 		'img'					=>  VISUALBUILDER_DIR.'framework/assets/image/element/sidebar.png',
 		'type'					=>  'element',
		'group'					=>__( 'General', 'visual-builder' ), 
   	]; 
 	
	$option=[];
    $option['sidebar']=
	[
		"name"					=> __('Sidebar','visual-builder'),
   		"type"					=> "select",
 		"options"				=>'sidebar',
  	];
      
	$option['element']=
	[
  		"type"					=> "total_control",
		"preview"				=> 	true,
  		"options"				=> "element", 
  	];	  			 
 												
    
	$global['sidebar']['options']=$option;
     return $global;
} 
}
 /*************************************************************************************************************************************************************************
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
 																		sidebar Config
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
**************************************************************************************************************************************************************************/
if( ! function_exists( 'vb_sidebar_config' ) ) {
add_filter('vb_element_sidebar', 'vb_sidebar_config');
function  vb_sidebar_config( $args=array() ) {
 	extract(vb_extract($args)); 
	$sidebar = vb_empty($data,'sidebar');
	?> 
	<?php if ( is_active_sidebar( $sidebar ) ) { ?>
 	 <section class="vb-custom-widget vb-txt-text" >
		<?php dynamic_sidebar( sanitize_title($sidebar) ); ?>
	</section>
     <?php
	}
}
}

 