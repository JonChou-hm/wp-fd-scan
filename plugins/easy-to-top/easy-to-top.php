<?php
/**
* plugin name: Easy To Top
* Plugin URI: https://ashathemes.com/
* Description: This plugin will enable custom easy to top button in your wordpress site.
* Author: ashathemes
* Author URI: http://profiles.wordpress.org/ashathemes
* Version: 1.0.4
* License: GPL2
* Text Domain: easy-top
* Domain Path: /languages
*/
/*
Donot call the file directly
*/
if (! defined( 'ABSPATH' )) exit;

/*
Enqueue latest jQuery & required css files
*/
function asha_scroll_to_top_files(){
wp_enqueue_style('scrollup',plugins_url('/assets/css/scrollup.css',__FILE__), array(), '1.0.0', 'all');
wp_enqueue_style('font-awesome',plugins_url('/assets/css/font-awesome.min.css',__FILE__), array(), '4.7.0', 'all');
wp_enqueue_script('jquery');
wp_enqueue_script('scrollup',plugins_url('/assets/js/jquery.scrollUp.min.js',__FILE__), array('jquery'), '2.4.1',false);	
wp_enqueue_script('main-js',plugins_url('/assets/js/main.js',__FILE__), array('jquery'), '2.4.1',false);	
}
add_action('wp_enqueue_scripts' , 'asha_scroll_to_top_files');	

/*
Enqueue amdin latest jQuery & required css files
*/
function asha_admin_scroll_to_top_files (){
wp_enqueue_style('bootstrap.min.css',plugins_url('/assets/css/bootstrap.min.css',__FILE__), array(), '4.5.0', 'all');
wp_enqueue_script('jquery');
wp_enqueue_script('bootstrap',plugins_url('/assets/js/bootstrap.min.js',__FILE__), array('jquery'), '4.5.0',false);  

}
add_action('admin_enqueue_scripts' , 'asha_admin_scroll_to_top_files');


add_action( 'init', 'asha_scroll_to_top_textdomain' );
/**
 * Load plugin textdomain.
 */
function asha_scroll_to_top_textdomain() {
  load_plugin_textdomain( 'easy-top', false, dirname( plugin_basename( __FILE__ ) ) . '/languages' ); 
}


//Admin notice 
if( !function_exists('easy_to_top_admin_notice')):
  function easy_to_top_admin_notice() {

    $class = 'notice notice-success is-dismissible';
    $url1 = esc_url('https://ashathemes.com/index.php/product-category/premium/');
  
    $message = __( '<strong><span class="text-info">Elementor WordPress Blog Themes:</span>  <span> If you find a Elementor based Modern, Creative, Personal, Portfolio, Secure, Beautiful, Resume / CV, SEO friendly, Full functional Premium WordPress Blog Theme for your site.</span> </strong>', 'easy-top' );
  
    printf( '<div class="%1$s" style="padding:10px 15px 20px;"><p>%2$s <a href="%3$s" target="_blank">'.__('Click Here','easy-top' ).'</a>.</p><a target="_blank" href="%3$s" class="btn btn-info">'.__('View WordPress Blog Themes','easy-top').'</a></div>', esc_attr( $class ), wp_kses_post( $message ),$url1 ); 
  }
  add_action( 'admin_notices', 'easy_to_top_admin_notice' );
  endif;