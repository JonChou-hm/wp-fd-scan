<?php
/*
Plugin Name: Vk Comments Moderation
Plugin URI: none
Description: Moderation vk comments in your admin panel.
Version: 2.0
Author: Somonator
Author URI: none
*/
/*  Copyright 2016  Alexsandr  (email: somonator@gmail.com)

    This program is free software; you can redistribute it and/or modify
    it under the terms of the GNU General Public License as published by
    the Free Software Foundation; either version 2 of the License, or
    (at your option) any later version.

    This program is distributed in the hope that it will be useful,
    but WITHOUT ANY WARRANTY; without even the implied warranty of
    MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
    GNU General Public License for more details.

    You should have received a copy of the GNU General Public License
    along with this program; if not, write to the Free Software
    Foundation, Inc., 51 Franklin St, Fifth Floor, Boston, MA  02110-1301  USA
*/


function register_vk_comments_moderation_page(){
	add_menu_page( 
		'Vk Comments Moderation', 'VCM', 'manage_options', 'vk-comments-moderation/vcm-admin.php', '', plugins_url( 'vk-comments-moderation/images/icon.png' ), 6 
	);
} 
add_action( 'admin_menu', 'register_vk_comments_moderation_page' );

function add_vk_api_scripts() { 
wp_enqueue_script( 'vk_script', '//vk.com/js/api/openapi.js?125', array( 'jquery' )); 
wp_enqueue_style( 'VCM-style', plugins_url('css/style.css', __FILE__) );
}  
add_action( 'admin_enqueue_scripts', 'add_vk_api_scripts', 11 );

function register_vcm_id_setting() {
	register_setting( 'my_options_group', 'my_option_name', 'intval' ); 
} 
add_action( 'admin_init', 'register_vcm_id_setting' );

function general_admin_page_vk_app_id_vcm(){
	$option_name = 'app_id';

	register_setting( 'general', $option_name );

	add_settings_field( 
		'myprefix_setting-id', 
		'VK App ID', 
		'prefix_vk_app_id', 
		'general', 
		'default', 
		array( 
			'id' => 'myprefix_setting-id', 
			'option_name' => 'app_id' 
		)
	);
}
add_action('admin_menu', 'general_admin_page_vk_app_id_vcm');

function prefix_vk_app_id( $val ){
	$id = $val['id'];
	$option_name = $val['option_name'];
	?>
	<input 
		type="text" 
		name="<? echo $option_name ?>" 
		id="<? echo $id ?>" 
		value="<? echo esc_attr( get_option($option_name) ) ?>" 
	/> 
	<?
}



function vcm_app_id_notice_error() { 
$option = get_option('app_id'); 
if( empty($option) ) { 
$type = 'error'; 
$class = 'notice notice-error is-dismissible'; 
$message = __( 'VP App ID not entered. Enter it in the  <a href="../wp-admin/options-general.php">general settings WordPress</a>, that would VCM worked.','vk-comments-moderation'); 
printf( '<div class="%1$s"><p>%2$s</p></div>', $class, $message ); 
} 
}
add_action( 'admin_notices', 'vcm_app_id_notice_error' );

add_action( 'plugins_loaded', 'lang_load_plugin_vcm' ); 

function lang_load_plugin_vcm() { 
load_plugin_textdomain( 'vk-comments-moderation', false, dirname( plugin_basename( __FILE__ ) ) . '/languages/' ); 
}

?>