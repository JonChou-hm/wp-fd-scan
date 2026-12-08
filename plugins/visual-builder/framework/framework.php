<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit; // Exit if accessed directly.
}
include_once VISUALBUILDER_PATH . 'framework/elementor-framework.php';
include_once VISUALBUILDER_PATH . 'framework/frontend.php';
include_once VISUALBUILDER_PATH . 'framework/includes/switch-mode.php';
include_once VISUALBUILDER_PATH . 'framework/includes/text-translate.php';
include_once VISUALBUILDER_PATH . 'framework/includes/code.php';
include_once VISUALBUILDER_PATH . 'framework/includes/create-css.php'; 
include_once VISUALBUILDER_PATH . 'framework/includes/element.php';
include_once VISUALBUILDER_PATH . 'framework/includes/column.php';
include_once VISUALBUILDER_PATH . 'framework/includes/header-button.php';
include_once VISUALBUILDER_PATH . 'framework/includes/template.php';
include_once VISUALBUILDER_PATH . 'framework/includes/library.php';
include_once VISUALBUILDER_PATH . 'framework/includes/widget.php';
include_once VISUALBUILDER_PATH . 'framework/includes/control.php';
include_once VISUALBUILDER_PATH . 'framework/includes/control-preview.php';
include_once VISUALBUILDER_PATH . 'framework/includes/control-builder.php';
include_once VISUALBUILDER_PATH . 'framework/includes/icon-picker.php';
include_once VISUALBUILDER_PATH . 'framework/includes/elementer-control.php';


include_once VISUALBUILDER_PATH . 'framework/builder/builder.php';
include_once VISUALBUILDER_PATH . 'framework/builder/page-builder.php';
include_once VISUALBUILDER_PATH . 'framework/builder/header-builder.php';
include_once VISUALBUILDER_PATH . 'framework/builder/frontend-builder.php';
include_once VISUALBUILDER_PATH . 'framework/builder/admin-builder.php';
include_once VISUALBUILDER_PATH . 'framework/builder/menu-builder.php';
include_once VISUALBUILDER_PATH . 'framework/builder/metabox-builder.php';

include_once VISUALBUILDER_PATH . 'framework/post-type/post-type.php';

 
include_once VISUALBUILDER_PATH . 'framework/fonts/icon-category.php'; 


include_once VISUALBUILDER_PATH . 'framework/fonts/bootstrap.php'; 
include_once VISUALBUILDER_PATH . 'framework/fonts/flaticon.php'; 
include_once VISUALBUILDER_PATH . 'framework/fonts/fontawesome.php'; 
include_once VISUALBUILDER_PATH . 'framework/fonts/lucide.php'; 
include_once VISUALBUILDER_PATH . 'framework/fonts/metrizeicon.php'; 
include_once VISUALBUILDER_PATH . 'framework/fonts/phosphor.php'; 
include_once VISUALBUILDER_PATH . 'framework/fonts/remixicon.php'; 
include_once VISUALBUILDER_PATH . 'framework/fonts/tabler.php';  
include_once VISUALBUILDER_PATH . 'framework/fonts/typcn.php'; 
include_once VISUALBUILDER_PATH . 'framework/fonts/vbicon.php'; 
   
   
  
 
 
 include_once VISUALBUILDER_PATH . 'framework/fonts/googlefont.php';
include_once VISUALBUILDER_PATH . 'framework/like.php';
 

/*****************************************************************************************************************************************************
******************************************************************************************************************************************************
 
																 Builder Load
 
*/////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////

if( ! function_exists( 'vb_builder_load' ) ) {
 function vb_builder_load($hook) {
	 $return='';
	$page = sanitize_key(wp_unslash(filter_input( INPUT_GET, 'page', FILTER_SANITIZE_FULL_SPECIAL_CHARS )));
 	 if ( $page === 'vb_frontend'||  $page === 'hexwp_theme_options' || $page === 'nekto_theme_options' || strpos($page, 'vb_admin_') === 0 ||  strpos($page, 'visualbuilder') === 0 ) {
		$return=true;
	 }
	 if ( $hook === 'post.php' || $hook  === 'post-new.php' || $hook  === 'widgets.php' || $hook  === 'nav-menus.php'  ) {
		$return=true;
	 } 
	 return $return;
}
}
/*****************************************************************************************************************************************************
******************************************************************************************************************************************************
 
																 Builder Admin Load
 
*/////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////
if( ! function_exists( 'vb_builder_admin_load' ) ) {
 function vb_builder_admin_load($hook) {
	 $return='';
 	$page = sanitize_key(wp_unslash(filter_input( INPUT_GET, 'page', FILTER_SANITIZE_FULL_SPECIAL_CHARS )));
 	 if (  strpos($page, 'vb_admin_') === 0 || strpos($page, 'visualbuilder') === 0 ) {
		$return=true;
	 }
	 
	 return $return;
}
}
/*****************************************************************************************************************************************************
******************************************************************************************************************************************************
 
																 Admin Enqueue 
 
*/////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////
if( ! function_exists( 'vb_builder_enqueue' ) ) {
add_action('admin_enqueue_scripts', 'vb_builder_enqueue',99999);
function vb_builder_enqueue($hook) {
	if (current_user_can('edit_post', get_the_ID()) || current_user_can('manage_options')){
    $var= vb_developer()?wp_rand(1000000,99999999):vb_version();
	if (empty(vb_builder_load($hook)) ) {
 			wp_enqueue_style('vb_builder', VISUALBUILDER_DIR .'framework/assets/css/builder.css','',$var,false );
 			wp_enqueue_style('vb_admin', VISUALBUILDER_DIR .'framework/assets/css/admin.css','',$var,false );
 			wp_enqueue_style('vb_icon', VISUALBUILDER_DIR .'framework/assets/css/icon.css','',$var,false );
		
		return;
	}
	global $pagenow,$post; 
 
	$min ='';
	wp_enqueue_media();
   	//---------------------------------------------------- Css----------------------------------------------------/
	$all_css=array(
		'coloris',
		'icon',
		'misc',
		'icon_picker',
		'fontpicker', 
 		'control',
		'control-custom',
		'options',
		'element',
		'module',
		'template',
		'misc',
		'header',
		'builder',
		'admin',
		'menu',
		'metabox',
 	);
  	foreach($all_css as $css){
		wp_enqueue_style('vb_'.$css, VISUALBUILDER_DIR .'framework/assets/css/'.$css.'.css','',$var  );
	}
	wp_enqueue_style('vb_vbicon', VISUALBUILDER_DIR .'assets/css/vbicon.css','',$var  );
	
	if(vb_has_frontend()){
		wp_enqueue_style('vb_frontend', VISUALBUILDER_DIR .'framework/assets/css/frontend.css','',$var  );
	}
  	//---------------------------------------------------- Javascript----------------------------------------------------/
	$all_script=array(
		'isset',
		'hooks',
		'serializejson',
		'code',
		'misc',
		'fontpicker',
		'iconpicker',
		'control',
		'control_actions',
		'control_functions',
		'options',
		'element',
		'module',
		'transmission',
		'template',
		'control_preview',
		'contextmenu',
		'header-button',
		'builder',
		'page-builder',
		'header-builder',
		'admin',
		'widget',
		'menu',
		'metabox',
	);
  	wp_enqueue_script('rang_coloris', VISUALBUILDER_DIR .'framework/assets/js/coloris.js' ,'',$var,false);
 	$all_frontend=array(
 		'frontend_misc',
		'frontend_element',
		'frontend_element_script',
		'frontend_module',
		'frontend_options',
		'frontend_control_preview',
		'frontend',
 	);
	 
	foreach($all_script as $script){
 	wp_enqueue_script('vb_'.$script, VISUALBUILDER_DIR .'framework/assets/js/'.$script.'.js',array('jquery','jquery-ui-resizable', 'jquery-ui-sortable'),$var ,false );
	}
	if(vb_has_frontend()){ 
	   	if(!vb_developer()){
		add_action('wp_print_scripts', 'vb_deregister_plugin_scripts', 100);
		add_action('wp_print_styles', 'vb_deregister_plugin_styles', 100);
		}
		foreach($all_frontend as $script){
			wp_enqueue_script('vb_'.$script, VISUALBUILDER_DIR .'framework/assets/js/'.$script.'.js',array('jquery','jquery-ui-resizable','jquery-ui-draggable', 'jquery-ui-sortable'),$var ,false );
		}
		 
		foreach(vb_preview_scripts_array() as $key => $value){
			wp_enqueue_script( 'vb_'.str_replace('/','_',$key), VISUALBUILDER_DIR.'assets/js/'.$key.'.js',array('jquery'),$var,false);
 		}
 
  	wp_enqueue_script('vb_preview_code', VISUALBUILDER_DIR .'assets/js/lib/code.js',array('jquery'),$var,false );

 	wp_enqueue_script('vb_preview_var_css', VISUALBUILDER_DIR .'assets/js/preview-var-css.js' ,array('jquery'),$var,false);
	wp_enqueue_script('vb_preview_var_preset_css', VISUALBUILDER_DIR .'assets/js/preview-var-preset-css.js' ,array('jquery'),$var,false);
	
	wp_enqueue_script('vb_preview_var_multi_css', VISUALBUILDER_DIR .'assets/js/preview-var-multi-css.js' ,array('jquery'),$var,false);
	wp_enqueue_script('vb_preview_js', VISUALBUILDER_DIR .'assets/js/preview-js.js' ,array('jquery'),$var,false);
 	wp_enqueue_script('vb_preview_config', VISUALBUILDER_DIR .'assets/js/preview-config.js',array('jquery'),$var,false );
		if(!vb_developer()){
			wp_enqueue_script('vb_preview_element', VISUALBUILDER_DIR .'assets/js/preview-element.js',array('jquery'),$var,true );
 		}
	}  
	  if ( function_exists( 'wp_enqueue_editor' ) ) {
        wp_enqueue_editor();  
    }
 	
}
}
}
/*****************************************************************************************************************************************************
******************************************************************************************************************************************************
 
																vb Dergister Plugin Scripts
 
*/////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////
if( ! function_exists( 'vb_deregister_plugin_scripts' ) ) {

 function vb_deregister_plugin_scripts() {
    global $wp_scripts;
    foreach ($wp_scripts->queue as $handle) {
        $src = isset($wp_scripts->registered[$handle]->src) ? $wp_scripts->registered[$handle]->src : '';
		if(  strpos($src, '/wp-content/plugins/visual-builder') == true ||  strpos($src, 'coloris.js') == true){
		}elseif (strpos($src, '/wp-content/plugins/') !== false || strpos($src, '/wp-content/themes/') !== false) {
            wp_deregister_script($handle);  
        }
    }
}
}
if( ! function_exists( 'vb_deregister_plugin_styles' ) ) {
function vb_deregister_plugin_styles() {
    global $wp_styles;
    foreach ($wp_styles->queue as $handle) {
        $src = isset($wp_styles->registered[$handle]->src) ? $wp_styles->registered[$handle]->src : '';
         if(  strpos($src, '/wp-content/plugins/visual-builder') == true ||  strpos($src, 'coloris.css') == true ){
		}elseif (strpos($src, '/wp-content/plugins/') !== false || strpos($src, '/wp-content/themes/') !== false)   {
			
            wp_deregister_style($handle); 
        }
    }
}
}
/*****************************************************************************************************************************************************
******************************************************************************************************************************************************
 
																 Admin Localize  enqueue
 
*/////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////
if( ! function_exists( 'vb_builder_localize_enqueue' ) ) {
add_action('admin_enqueue_scripts', 'vb_builder_localize_enqueue',99999);
function vb_builder_localize_enqueue($hook) {
 
	if (current_user_can('edit_post', get_the_ID()) || current_user_can('manage_options')){

	 if (empty(vb_builder_load($hook)) ) {
		//return;
     }
	global $pagenow,$post; 
 
	$post_id='';
	$post_title='';
	$post_type='';
	$post_type_name='';
	 
	if(!empty( get_the_ID())){
		$post_id = get_the_ID();	
	}
	if(!empty(get_post_type())){
		$post_type =get_post_type();	
	}
	if(vb_has_frontend()){
		$post_id = absint(filter_input( INPUT_GET, 'post_id', FILTER_VALIDATE_INT ));
  		$post_type =get_post_type($post_id);	
  		$post_title =get_the_title($post_id);	
	}
	
	 
	if(!empty(get_post_type_object( $post_type )->labels->singular_name)){
		$post_type_name =get_post_type_object($post_type )->labels->singular_name;	
	}
 
 
 	
 	$builder_js = array( 
		'home_url'			=> home_url( '/'),
		'ajaxurl'			=> admin_url( 'admin-ajax.php'),
		'admin_url'			=> admin_url(),
		'frontend_url'		=> vb_frontend_url($post_id),
		'post_id'			=>$post_id,
		'post_type'			=> $post_type,
		'post_title'		=> $post_title,
		'post_type_name'	=> $post_type_name,
		'rtl' 				=> is_rtl()?true:'',
		'developer'			=> vb_developer()?true:'',
		'post_new'			=> $pagenow == 'post-new.php'?true:'',
		'nonce'				=> wp_create_nonce( 'vb_builder_nonce' )  
				 

 	); 
 
  
 	wp_localize_script( 'vb_builder', 'vb', $builder_js  );	
   
 	wp_localize_script('vb_builder', 'vb_text',vb_text_translate()) ;
 	wp_localize_script('vb_preview_js', 'visualbuilder_dir',array('dir'=>VISUALBUILDER_DIR)) ;
	wp_localize_script('vb_preview_js', 'vb_header_default',vb_header_default());
	wp_localize_script('vb_preview_js', 'vb_translate_default',vb_translate_default());
 	wp_localize_script('vb_preview_js', 'vb_element_default',vb_element_default());
	wp_localize_script('vb_preview_js', 'vb_recommended_share',vb_recommended_share(''));
 	
	
	if(has_filter('vb_social_default')){
		$social = apply_filters('vb_social_default', array());
		if (!is_array($social)) {
			$social = array();  
		}
		wp_localize_script('vb_preview_js', 'vb_social_default', $social);
 	} 
	
	
 	wp_localize_script('vb_builder', 'visualbuilder_dir',array('dir'=>VISUALBUILDER_DIR)) ;
	wp_localize_script('vb_builder', 'vb_control_options',vb_control_options());
	if($hook  === 'nav-menus.php'){
  	 	wp_localize_script('vb_builder', 'vb_menu_options',vb_menu_element_options());
	}else{
  		wp_localize_script('vb_builder', 'vb_element_options',vb_element_options('',$post_type));
 		wp_localize_script('vb_builder', 'vb_module_template',vb_module_template());
	}
	
 	wp_localize_script('vb_builder', 'vb_metabox_options',vb_metabox_options($post_type));
	wp_localize_script('vb_builder', 'vb_icon_fonts',vb_icon_fonts());
	wp_localize_script('vb_builder', 'vb_icon_old_fonts',vb_icon_old_fonts());
 
   
 	$page = filter_input( INPUT_GET, 'page', FILTER_SANITIZE_FULL_SPECIAL_CHARS );
	if($page==='hexwp_theme_options'){
		/*
   	  	wp_localize_script('vb_builder', 'vb_admin_data',['data'=>get_option('visualbuilder_'.vb_theme_slug())]) ;
		$admin_options = apply_filters('vb_admin',[]);
	 	$theme_options = !empty($admin_options['hexwp_theme_options'])?$admin_options['hexwp_theme_options']:'';
  		wp_localize_script('vb_builder', 'vb_admin_options',$theme_options) ;
		wp_localize_script('vb_builder', 'vb_admin_default',vb_admin_default(vb_theme_slug()));
		*/
	}elseif($page==='nekto_theme_options'){
		if(function_exists('nc_slug')){
  		wp_localize_script('vb_builder', 'vb_admin_data',['data'=>get_option('visualbuilder_'.nc_slug())]) ;
		$admin_options = apply_filters('vb_admin',[]);
	 	$theme_options = !empty($admin_options['nekto_theme_options'])?$admin_options['nekto_theme_options']:'';
  		wp_localize_script('vb_builder', 'vb_admin_options',$theme_options) ;
		wp_localize_script('vb_builder', 'vb_admin_reset',vb_admin_reset(nc_slug()));
		wp_localize_script('vb_builder', 'vb_admin_default',vb_admin_default(nc_slug()));
		}
		
  	}else{
		
	 	wp_localize_script('vb_builder', 'vb_builder', ['elements'=>get_post_meta($post_id, 'vb_builder', true)]) ;
	
	}
	 
 	wp_localize_script('rang_coloris', 'rang_coloris',array('rtl'=>is_rtl()?'true':''));
	}
}
} 
/*****************************************************************************************************************************************************
******************************************************************************************************************************************************
 
																Admin Body Class
 
*/////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////
if( ! function_exists( 'vb_frontend_loading' ) ) {

add_filter('admin_body_class', 'vb_frontend_loading');
function vb_frontend_loading($classes) {
    
	if (!empty(sanitize_key(wp_unslash(filter_input(INPUT_GET, 'vb_frontend',FILTER_SANITIZE_FULL_SPECIAL_CHARS))))) {
 		$classes .= ' vb_frontend_active';
	}
	return $classes;  
	 
}
}

/*****************************************************************************************************************************************************
******************************************************************************************************************************************************
 
																Frontend Post Row Link
 
*/////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////
if( ! function_exists( 'vb_frontend_post_link' ) ) {
 add_filter( 'page_row_actions', 'vb_frontend_post_link', 10, 2 );
 add_filter( 'post_row_actions', 'vb_frontend_post_link', 10, 2 );
 function vb_frontend_post_link( $actions,$post ) {
 	$post_id=!empty($post->ID)?$post->ID:'';
 	$post_type=get_post_type($post_id)?get_post_type($post_id):'';
   	$visualbuilder = get_post_meta($post_id, 'visualbuilder', true);
	
 	if (in_array($post_type, vb_page_builder_post_types()) &&   !empty($visualbuilder) && current_user_can('edit_post', $post_id ) ) {
		
		$actions['vb_edit'] =  '<a class="vb_switch_mode_frontend" href="'.vb_frontend_url($post_id).'">'.esc_html__('Edit with Visual Builder','visual-builder').'</a>' ;
	}
	 
	
  	return $actions;
} 
}
/*****************************************************************************************************************************************************
******************************************************************************************************************************************************
 
																Edit Post Link To Admin Bar
 
*/////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////
if( ! function_exists( 'vb_edit_post_link_to_admin_bar' ) ) {
function vb_edit_post_link_to_admin_bar($admin_bar) {
	global $post;
    if (is_admin()  ) {
        return;
    }
  	$post_id=!empty($post->ID)?$post->ID:'';
	$post_type=get_post_type($post_id)?get_post_type($post_id):'';
   	$visualbuilder = get_post_meta($post_id, 'visualbuilder', true);
	
  	if ( in_array($post_type, vb_page_builder_post_types()) && !empty($visualbuilder) && current_user_can('edit_post', $post_id ) ) {
		
     $admin_bar->add_node([
        'id'    => 'vb_edit',
        'title' => __('Edit with Visual Builder','visual-builder'),
        'href'  => vb_frontend_url($post_id),
        'meta'  => [
            'title' =>  __('Edit with Visual Builder','visual-builder'),
        ]
    ]);
	}
	 
}
add_action('admin_bar_menu', 'vb_edit_post_link_to_admin_bar', 1002);
}
/*****************************************************************************************************************************************************
******************************************************************************************************************************************************
 
																 Post Stats Row Link
 
*/////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////
if ( !function_exists ( "vb_display_post_states" )){
add_filter( 'display_post_states', 'vb_display_post_states', 10, 2 ); 
function vb_display_post_states( $post_states, $post ) {
   	$post_id=!empty($post->ID)?$post->ID:'';
	$post_type=get_post_type($post_id)?get_post_type($post_id):'';
   	$visualbuilder = get_post_meta($post_id, 'visualbuilder', true);
	
  	if ( in_array($post_type, vb_page_builder_post_types()) && !empty($visualbuilder) && current_user_can('edit_post', $post_id ) ) {
		$post_states['visualbuilder'] =__('Visual Builder','visual-builder');
	 }
	 
	return $post_states;
}
} 