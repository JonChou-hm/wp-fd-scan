<?php
/**
 * Plugin Name: Visual Builder
 * Description:You To Live Build Any Page Layout You Exactly Need. Intuitive And Easy To Use Drag & Drop Builder.
 * Version: 2.3.5
 * Author:visual-builder
 * Text Domain: visual-builder
 * Domain Path: /languages/ 
 * License:GPLv2 or later
 * Requires at least: 6.0
 * Requires PHP: 7.4.0
 * License URI:https://www.gnu.org/licenses/gpl-2.0.html
/* Plugin Framework Version Check */
if ( ! defined( 'ABSPATH' ) ) {
	exit; // Exit if accessed directly.
}

/*************************************************************************************************************************************************************************
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
 															 VISUALBUILDER_PATH
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
**************************************************************************************************************************************************************************/ 
if( !defined('VISUALBUILDER_PATH') ){
	define( 'VISUALBUILDER_PATH', plugin_dir_path(__FILE__) );
}
if( !defined('VISUALBUILDER_DIR') ){
	define( 'VISUALBUILDER_DIR', plugin_dir_url(__FILE__) );
}
if( !defined('VISUALBUILDER_FILE') ){
	define( 'VISUALBUILDER_FILE', dirname( __FILE__ ) );
}
if( ! function_exists( 'visualbuilder_constructor' ) ) {
function visualbuilder_constructor() {

        if ( version_compare( $GLOBALS['wp_version'], '6.7', '<' ) ) {
            load_plugin_textdomain( 'visual-builder' );
        } else {
            load_textdomain( 'visual-builder', plugin_dir_path(__FILE__) . 'languages/visual-builder-' . determine_locale() . '.mo' );
        }
}
add_action( 'visualbuilder_init', 'visualbuilder_constructor' );
}
/*************************************************************************************************************************************************************************
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
 																	Developer Mode
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
**************************************************************************************************************************************************************************/  
if( ! function_exists( 'vb_developer' ) ) {
function vb_developer() {
	 return '';
}
}
/*************************************************************************************************************************************************************************
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
 																	Developer Mode
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
**************************************************************************************************************************************************************************/  
if( ! function_exists( 'vb_minify' ) ) {
function vb_minify() {
	 return '';
}
}
/*************************************************************************************************************************************************************************
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
 																	Developer Version
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
**************************************************************************************************************************************************************************/  
if( ! function_exists( 'vb_version' ) ) {
function vb_version() {
	 return '2.3.5';
}
}
/*************************************************************************************************************************************************************************
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
 																	Isset
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
**************************************************************************************************************************************************************************/ 
if( ! function_exists( 'vb_isset' ) ) {
function vb_isset($option='',$id='',$default = ''){
   	return isset( $option[$id] ) ? $option[$id] : $default;
}   
}
if( ! function_exists( 'vb_isset_2' ) ) {
 function vb_isset_2($option='',$id='',$id_2='',$default = ''){
   return isset( $option[$id][$id_2] ) ? $option[$id][$id_2] : $default;
 
}
}
/*************************************************************************************************************************************************************************
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
 																	Empty
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
**************************************************************************************************************************************************************************/
if( ! function_exists( 'vb_empty' ) ) {
function vb_empty($option='',$id='',$default = ''){
	if(empty($id)){
   		return !empty( $option) ? $option : $default;
	}else{
  	 	return !empty( $option[$id] ) ? $option[$id] : $default;
	}
}
}
/*************************************************************************************************************************************************************************
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
 																	Empty 2
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
**************************************************************************************************************************************************************************/
if( ! function_exists( 'vb_empty_2' ) ) {
function vb_empty_2($option='',$id='',$id_2='',$default = ''){
   return !empty( $option[$id][$id_2] ) ? $option[$id][$id_2] : $default;
 
}
}
/*************************************************************************************************************************************************************************
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
 																	Option
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
**************************************************************************************************************************************************************************/
if( ! function_exists( 'vb_option' ) ) {
function vb_option($panel='',$id=''){
	$option=isset($panel)? get_option('visualbuilder_'.$panel):'';
	$data=array();
	if(isset($option)){
	$data = vb_decode($option,'dt');
	}
 	return vb_isset($data,$id,vb_admin_default($panel,$id));
}
}
 
 
if( ! function_exists( 'vb_class_option' ) ) {
function vb_class_option($data='',$id='',$class=''){
	
	if(!empty($data) && !is_array($data)){
   		return 'vb-'.$class;
	}elseif( !empty($data[$id]) && is_array($data)){
   		return 'vb-'.$class;
	}elseif(!empty($GLOBALS['developer_global_options'][$id])){
 		return 'vb-t-'.$class;
	
	} else if(!empty($GLOBALS['nc_global_theme'][$id])){
 		return 'vb-t-'.$class;
  	}else{
		return '';
	}
}
}
/*************************************************************************************************************************************************************************
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
 																	Option
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
**************************************************************************************************************************************************************************/
if( ! function_exists( 'vb_update_option' ) ) {
function vb_update_option($panel='',$id='',$value=''){
	$option=!empty($panel)? get_option('visualbuilder_'.$panel):'';
	$data=array();
 	if(!empty($option)){
		$data = vb_decode($option,'dt');
	}
	if(!empty($id)){
		$data[$id]=$value;
	}
 	update_option('visualbuilder_'.$panel,vb_encode($data,'dt'));
}
}

/*************************************************************************************************************************************************************************
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
 																	Meta
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
**************************************************************************************************************************************************************************/
if( ! function_exists( 'vb_meta' ) ) {
function vb_meta($id,$default=''){
	 global $post;
	 if(!empty($post->ID)){
 		$data= get_post_meta( $post->ID,$id,true);
	 }
	return !empty($data)?$data:$default;
 	
}
}
 
 /*************************************************************************************************************************************************************************
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
 																	Meta
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
**************************************************************************************************************************************************************************/
if( ! function_exists( 'vb_meta_empty' ) ) {
function vb_meta_empty($id,$default=''){
	 global $post;
	 if(!empty($post->ID)){
 		$data= get_post_meta( $post->ID,$id,true);
	 }
	return !empty($data)?$data:$default;
 	
}
}
 
/*************************************************************************************************************************************************************************
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
 																	Option
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
**************************************************************************************************************************************************************************/
if( ! function_exists( 'vb_post_slug_by_id' ) ) {
function vb_post_slug_by_id($post_id='') {
   if(!empty($post_id)){
    $post = get_post($post_id);
    if (!empty($post)) {
        return $post->post_name;
    }
	}
    return '';  
}
}
/*************************************************************************************************************************************************************************
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
 																	Vb_post_id
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
**************************************************************************************************************************************************************************/
if( ! function_exists( 'vb_post_id_by_slug' ) ) {
function vb_post_id_by_slug($slug='',$post_type='page') {
   if(!empty($slug)){
    $post = get_page_by_path($slug, OBJECT, $post_type);
    if (!empty($post)) {
        return $post->ID;
    }
	}
    return ''; 
}
}
if ( ! function_exists( 'vb_should_use_farsi_numbers' ) ) {
function vb_should_use_farsi_numbers() {
        if ( ! is_rtl() ) {
            return false;
        }

        $locale = get_locale();
        $farsi_number_locales = [
            'fa_IR', 
            'fa_AF', 
            'ps_AF',
            'ur_PK',
            'ar_SA',
            'ar_EG',
            'ar_IQ',
            'ar_SY',
            'ar_JO',
            'ar_LB',
            'ar_AE', 
            'ar_KW', 
            'ar_OM', 
            'ar_YE',
            'ar_BH', 
            'ar_QA',
        ];

        return in_array( $locale, $farsi_number_locales, true );
    }
}
add_filter('wp_title', 'vb_number_replace', 111, 3);
add_filter('wp_list_categories', 'vb_number_replace');
/*****************************************************************************************************************************************************
******************************************************************************************************************************************************

																Number Replace
																		
*//////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////
if ( ! function_exists( 'vb_number_replace' ) ) {

function vb_number_replace( $English_Number = '' ) {

         if ( !isset( $English_Number ) || ! is_rtl() ) {
            return $English_Number;
        }
 

         if ( empty(vb_should_use_farsi_numbers())) {
            return $English_Number;
        }

         $English_Number = html_entity_decode( $English_Number, ENT_QUOTES, 'UTF-8' );

         return preg_replace_callback(
            '/(?:&#\d{2,4};)|(\d+[\.\d]*)|(?:[a-z](?:[\x20-\x3B\x3D-\x7F]|<\s*[^>]+>)*)|<\s*[^>]+>/i',
            function( $matches ) {
                if ( isset($matches[1]) && $matches[1] !== '' ) {

                    return str_replace(
                        ['0','1','2','3','4','5','6','7','8','9','&#۳۶;'],
                        ['۰','۱','۲','۳','۴','۵','۶','۷','۸','۹','$'],
                        $matches[1]
                    );
                }

                return $matches[0];
            },
            $English_Number
        );
}
}
if ( ! function_exists( 'vb_number_replace_simple' ) ) {
function vb_number_replace_simple( $English_Number = '' ) {
 
         return str_replace(
			array('&#۳۶;','0','1','2','3','4','5','6','7','8','9'),
			array('$','۰','۱','۲','۳','۴','۵','۶','۷','۸','۹'),   
            $English_Number
        );
}
}
/*************************************************************************************************************************************************************************
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
 																	Option
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
**************************************************************************************************************************************************************************/
if ( ! function_exists( 'vb_kses' ) ) {
function vb_kses() {
    $safe_attrs = [
        'id', 'class', 'style', 'title', 'lang', 'dir', 'tabindex', 'hidden',
        'draggable', 'contenteditable',
        'data-*', 'aos-*',
        'href', 'target', 'rel', 'src', 'alt', 'srcset', 'sizes', 'poster', 'preload', 'loading',
        'width', 'height', 'controls', 'autoplay', 'loop', 'muted', 'playsinline',
        'type', 'frameborder', 'allow', 'allowfullscreen', 'referrerpolicy','checkbox',
        'role', 'aria-*',
    ];

    $safe_tags = [
        'span', 'strong', 'b', 'em', 'i', 'u', 's', 'small', 'sub', 'sup', 'mark', 'del', 'ins', 'code',
        'abbr', 'cite', 'q', 'var', 'dfn', 'br', 'p', 'div', 'section', 'article', 'aside', 'header',
        'footer', 'h1', 'h2', 'h3', 'h4', 'h5', 'h6', 'ul', 'ol', 'li',
        'table', 'thead', 'tbody', 'tfoot', 'tr', 'th', 'td', 'caption',
        'img', 'picture', 'source',
        'a', 'details', 'summary',
        'video', 'audio', 'iframe','style',
    ];

    $result = [];

    foreach ( $safe_tags as $tag ) {
        $result[ $tag ] = [];
        foreach ( $safe_attrs as $attr ) {
            $result[ $tag ][ $attr ] = true;
        }
    }

    return $result;
}
}
/*************************************************************************************************************************************************************************
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
 																	Visual Builder
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
**************************************************************************************************************************************************************************/
if( ! function_exists( 'vb_visual_builder_class' ) ) {
add_filter('body_class', 'vb_visual_builder_class');
function vb_visual_builder_class($classes) {
 	$classes[] = 'visual-builder';
  	$classes[] = 'vb-aw';
     return $classes;
}
}
/*************************************************************************************************************************************************************************
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
 														Page Builder only Post Types
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
**************************************************************************************************************************************************************************/ 
if( ! function_exists( 'vb_page_builder_only_post_types' ) ) {
function vb_page_builder_only_post_types() {
	$post_type=array(
		'vb_header',
		'vb_footer',
 	//	 'vb_single_blog',
 	//	 'vb_single_product',
	);
	 
 	return $post_type;
}
}
/*************************************************************************************************************************************************************************
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
 														Page Builder only Post Types
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
**************************************************************************************************************************************************************************/ 
if( ! function_exists( 'vb_elementor_only_post_types' ) ) {
function vb_elementor_only_post_types() {
	$post_type=array(
 		'vb_footer',
	);
	 
 	return $post_type;
}
}
/*************************************************************************************************************************************************************************
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
 																	 Extract
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
**************************************************************************************************************************************************************************/
if( ! function_exists( 'vb_extract' ) ) {
function vb_extract($value=array()){
 

	return array(
 
		'data'				=> is_array(vb_isset($value,'data',array()))?vb_isset($value,'data',array()):array(),
		'id'				=> vb_isset($value,'id'),
		'key'				=> vb_isset($value,'key'),
		'type'				=> vb_isset($value,'type'),
		'child' 			=> vb_isset($value,'child'),
		'element' 			=> vb_isset($value,'element'),
		'value' 			=> vb_isset($value,'value'),
 		'post_id'			=> vb_isset($value,'post_id'), 
 		'wrapper'			=> vb_isset($value,'wrapper'), 
 		'inline'			=> vb_isset($value,'inline'), 
 		'class'				=> vb_isset($value,'class'), 
 		'custom_class'		=> vb_isset($value,'custom_class'), 
 		'container_class'	=> vb_isset($value,'container_class'), 
 		'column_class'		=> vb_isset($value,'column_class'), 
 		'preview'			=> vb_isset($value,'preview'), 
 		'preview_editor'			=> vb_isset($value,'preview_editor'), 
 		'responsive'		=> vb_isset($value,'responsive'), 
 
 	);
}
}
if( ! function_exists( 'vb_page_template' ) ) {
add_filter( 'page_template', 'vb_page_template',99);
function vb_page_template( $page_template ) {

          $vb_template = VISUALBUILDER_PATH.'template/visual-builder-template.php';

        if ( get_page_template_slug() === 'visual-builder' ) {
            $page_template = $vb_template;
        }

        return $page_template;
}
}
/*************************************************************************************************************************************************************************
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
 																	 Visual Builder
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
**************************************************************************************************************************************************************************/
if( ! function_exists( 'vb_page_template_to_select' ) ) {
add_filter( 'theme_page_templates', 'vb_page_template_to_select', 10, 4 );
function vb_page_template_to_select( $post_templates, $wp_theme, $post, $post_type ) {

     $post_templates['visual-builder'] = __('Visual Builder Full Width','visual-builder');
 
    return $post_templates;
}
}
if( ! function_exists( 'vb_str' ) ) {
function vb_str($string, $value) {
	if (is_array($value)) {
		foreach ($value as $item) {
			if (strpos($string, $item) !== false) {
				return true;
			}
		}

		return false;
	}

	return strpos($string, $value) !== false;
}
}

if( ! function_exists( 'vb_array_insert' ) ) {
 function vb_array_insert($array, $position, $value) {
	$new_array = [];
	$i = 0;

	foreach ($array as $key => $item) {
		if ($i === $position) {
			foreach ($value as $new_key => $new_value) {
				$new_array[$new_key] = $new_value;
			}
		}

		$new_array[$key] = $item;
		$i++;
	}

	if ($i === $position) {
		foreach ($value as $new_key => $new_value) {
			$new_array[$new_key] = $new_value;
		}
	}

	return $new_array;
}
}
/*************************************************************************************************************************************************************************
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
 																	 Secret Key
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
**************************************************************************************************************************************************************************/
if( ! function_exists( 'vb_generate_secret_key' ) ) {
register_activation_hook(__FILE__, 'vb_generate_secret_key');
function vb_generate_secret_key() {
    if (!get_option('visualbuilder_secret_key')) {
        $secret = wp_generate_password(64, true, true);
        add_option('visualbuilder_secret_key', $secret, '', 'no');  
    }
}
}
if( ! function_exists( 'vb_get_secret_key' ) ) {
function vb_get_secret_key() {
    $key = get_option('visualbuilder_secret_key');
    
     if (!$key) {
        $key = wp_generate_password(64, true, true);
        update_option('visualbuilder_secret_key', $key);
    }
    
    return $key;
}
}


/*************************************************************************************************************************************************************************
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
 																	 include
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
**************************************************************************************************************************************************************************/
include_once VISUALBUILDER_PATH . 'framework/framework.php';
include_once VISUALBUILDER_PATH . 'admin/admin.php';
include_once VISUALBUILDER_PATH . 'inc/config.php';
include_once VISUALBUILDER_PATH . 'inc/config-css.php';
include_once VISUALBUILDER_PATH . 'inc/page.php';
include_once VISUALBUILDER_PATH . 'inc/header.php';
include_once VISUALBUILDER_PATH . 'inc/footer.php';
include_once VISUALBUILDER_PATH . 'inc/element-functions.php';
include_once VISUALBUILDER_PATH . 'inc/elementor-functions.php';
include_once VISUALBUILDER_PATH . 'inc/post-functions.php';
include_once VISUALBUILDER_PATH . 'inc/header-functions.php';
include_once VISUALBUILDER_PATH . 'inc/blog/blog-functions.php';
include_once VISUALBUILDER_PATH . 'inc/woocommerce/woocommerce-functions.php';
include_once VISUALBUILDER_PATH . 'inc/story-functions.php';
include_once VISUALBUILDER_PATH . 'inc/image-box-functions.php';

include_once VISUALBUILDER_PATH . 'inc/search.php';
include_once VISUALBUILDER_PATH . 'inc/pagenavi.php';
include_once VISUALBUILDER_PATH . 'options/options.php'; 
include_once VISUALBUILDER_PATH . 'enqueue/custom-css.php';
include_once VISUALBUILDER_PATH . 'enqueue/element-config.php';
include_once VISUALBUILDER_PATH . 'enqueue/enqueue.php';
include_once VISUALBUILDER_PATH . 'enqueue/var-multi-css.php';
include_once VISUALBUILDER_PATH . 'enqueue/vb-icon-css.php';
include_once VISUALBUILDER_PATH . 'enqueue/var-preset-css.php';
include_once VISUALBUILDER_PATH . 'enqueue/var-css.php';
include_once VISUALBUILDER_PATH . 'enqueue/minify.php';
include_once VISUALBUILDER_PATH . 'inc/grid.php';
include_once VISUALBUILDER_PATH . 'inc/preview.php';
include_once VISUALBUILDER_PATH . 'inc/breadcrumbs.php'; 
include_once VISUALBUILDER_PATH . 'inc/comments-template.php';
include_once VISUALBUILDER_PATH . 'inc/featured-image.php';
include_once VISUALBUILDER_PATH . 'metabox/metabox.php';
include_once VISUALBUILDER_PATH . 'menu/menu.php';
include_once VISUALBUILDER_PATH . 'widgets/widgets.php';
include_once VISUALBUILDER_PATH . 'element/element.php';
include_once VISUALBUILDER_PATH . 'elementor/elementor.php';
include_once VISUALBUILDER_PATH . 'library/library.php';
include_once VISUALBUILDER_PATH . 'default/default.php'; 
include_once VISUALBUILDER_PATH . 'themes/default/default-funtions.php';

/******************************************************************************************************************************************************
******************************************************************************************************************************************************

																	 	footer Template
																		
////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////*/
if ( !function_exists ( "vb_single_template" )){
function vb_single_template($template) {
    global $post;
	
	$post_type=!empty($post->post_type)?$post->post_type:'';
   	if (in_array($post_type, vb_page_builder_only_post_types())) {
		 
	 
 
         $plugin_path = plugin_dir_path( __FILE__ );

         $template_name = 'single-'.$post_type.'.php';
         if($template === get_stylesheet_directory() . '/' . $template_name  ) {
             return $template;
        }else{
			
          return VISUALBUILDER_PATH. 'template/'.$post_type.'-template.php';
		}

    }
      return $template;
}
add_filter('single_template', 'vb_single_template',9999999999);
}