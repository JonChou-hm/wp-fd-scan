<?php
/*
Plugin Name: Show preview for revision
Description: It allows you to see a preview of every revision, not just the source content comparison.
Author: Jose Mortellaro
Author URI: https://josemortellaro.com/
Text Domain: eos-rp
Domain Path: /languages/
Version: 1.0.1
*/
/*  This program is free software; you can redistribute it and/or modify
it under the terms of the GNU General Public License as published by
the Free Software Foundation; either version 2 of the License, or
(at your option) any later version.
This program is distributed in the hope that it will be useful,
but WITHOUT ANY WARRANTY; without even the implied warranty of
MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
GNU General Public License for more details.
*/
if ( ! defined( 'ABSPATH' ) ) {
	exit; // Exit if accessed directly
}

if( is_admin() ){
	define( 'EOS_RP_PLUGIN_URL', untrailingslashit( plugins_url( '', __FILE__ ) ) );
	define( 'EOS_RP_PLUGIN_DIR',untrailingslashit( dirname( __FILE__ ) ) );
	define( 'EOS_RP_PLUGIN_BASE_NAME',untrailingslashit( plugin_basename( __FILE__ ) ) );
	require EOS_RP_PLUGIN_DIR.'/admin/rp-admin.php';
}
else{
	add_action( 'template_redirect','eos_rp_post_content_replacement' );
}

//It replaces the post content with the mobile version
function eos_rp_post_content_replacement(){
	if( !isset( $_GET['rp'] ) || !isset( $_GET['eos_rp_nonce'] ) ) return;
	global $post;
	if( !is_object( $post ) ) return;
	if( !wp_verify_nonce( esc_attr( $_GET['eos_rp_nonce'] ),'eos_rp_nonce' ) ){
		esc_html_e( 'Sorry, you are not allowed to see this preview.','eos-rp' );
		exit;
	}
	if( absint( $_GET['rp'] ) > 0 ){	
		$revision = get_post( absint( $_GET['rp'] ) );
		$post->post_content = $revision->post_content;
	}
}