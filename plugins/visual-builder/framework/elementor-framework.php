<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit; // Exit if accessed directly.
}


/*****************************************************************************************************************************************************
******************************************************************************************************************************************************
 
																 Post Stats Row Link
 
*/////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////
add_action( 'elementor/editor/after_enqueue_styles', function() {
	$var= vb_developer()?wp_rand(1000000,99999999):vb_version();
$all_css=array(
		'coloris',
		'icon',
		'misc',
		'icon_picker',
  		'control',
 		'options',
 		'module',
 		'misc',
		'header',
		'builder', 
		'elementor-control', 
 	);
  	foreach($all_css as $css){
		wp_enqueue_style('vb_'.$css, VISUALBUILDER_DIR .'framework/assets/css/'.$css.'.css','',$var  );
	}
    wp_enqueue_style('vb_elementor_editor_style',  VISUALBUILDER_DIR .'framework/assets/css/elementor-editor-style.css','', $var,false);
	wp_enqueue_style('vb_icon', VISUALBUILDER_DIR .'framework/assets/css/icon.css','',$var,false );
	
} );

add_action('elementor/editor/after_enqueue_scripts', function () {
    $var= vb_developer()?wp_rand(1000000,99999999):vb_version();
	$all_script=array(
 		'elementor',
		'misc', 
 		'iconpicker', 
 		'options', 
		
		
	);
	
 	wp_enqueue_script('vb_isset', VISUALBUILDER_DIR .'framework/assets/js/isset.js',$var,true);
	foreach($all_script as $script){
 	wp_enqueue_script('vb_'.$script, VISUALBUILDER_DIR .'framework/assets/js/'.$script.'.js',['jquery', 'elementor-editor'],$var,true);
	}
		
 	$builder_js = array( 

		'ajaxurl'			=> admin_url( 'admin-ajax.php'),
		'admin_url'			=> admin_url(),


		'rtl' 				=> is_rtl()?true:'',
		'developer'			=> vb_developer()?true:'',				 
		'nonce'				=> wp_create_nonce( 'vb_builder_nonce' )  
 	); 
 
  
 	wp_localize_script( 'vb_elementor', 'vb', $builder_js  );	
 	wp_localize_script('vb_elementor', 'visualbuilder_dir',array('dir'=>VISUALBUILDER_DIR)) ;
 	wp_localize_script('vb_elementor', 'vb_text',vb_text_translate()) ;
	wp_localize_script('vb_elementor', 'vb_icon_fonts',vb_icon_fonts());
 
});

add_action('elementor/preview/enqueue_styles', function() {
	wp_add_inline_style('admin-bar', '#wpadminbar { display: block !important; }');
});
/*
add_filter('show_admin_bar', function($show) {
	if (current_user_can('manage_options')) {
		return true;
	}

	return $show;
}, 999);*/