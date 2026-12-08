<?php
/*
Plugin Name: Basic Sharer
Description: Very simple plugin to add share links
Author: Angel Aparicio
Author URI: https://angelaparicio.dev
Version: 0.7
Text Domain: basic_sharer
Domain Path: /languages
License: GPLv2 or later
License URI: http://www.gnu.org/licenses/gpl-2.0.html
*/

function basic_sharer_load_plugin_textdomain() {
	load_plugin_textdomain( 'basic_sharer', false, dirname( plugin_basename( __FILE__ ) ) . '/languages' );
}
add_action( 'plugins_loaded', 'basic_sharer_load_plugin_textdomain' ); 


add_filter( 'the_content', function($content){
	
	$permalink = get_permalink();
	$title = urlencode(get_the_title());
	
	$links = array(
		'Facebook' => array(
			'link' => 'https://www.facebook.com/sharer.php?u='.$permalink.'&t='.$title,
			'logo' => plugin_dir_url(__FILE__).'images/fb-24.png',
			'visible' => get_option('basic_sharer_facebook', true)
		),	
		'X' => array(
			'link' => 'https://x.com/share?text='.$title.'&url='.$permalink,
			'logo' => plugin_dir_url(__FILE__).'images/x-24.png',
			'visible' => get_option('basic_sharer_twitter', true)			
		),
		'Linkedin' => array(
			'link' => 'https://www.linkedin.com/shareArticle?mini=true&title='.$title.'&url='.$permalink,
			'logo' => plugin_dir_url(__FILE__).'images/ln-24.png',
			'visible' => get_option('basic_sharer_linkedin', true)			
		),
		'Bluesky' => array(
			'link' => 'https://bsky.app/intent/compose?text='.$title.' '.$permalink,
			'logo' => plugin_dir_url(__FILE__).'images/bsky-24.png',
			'visible' => get_option('basic_sharer_bluesky', true)		
		),
		'Whatsapp' => array(
			'link' => 'whatsapp://send?text='.$title.' '.$permalink,
			'logo' => plugin_dir_url(__FILE__).'images/whatsapp-24.png',
			'visible' => get_option('basic_sharer_whatsapp', true)		
		)
	);
	
	$share_links  = '<div id="sharer_links">';
	$share_links .= '<span class="share_links_text">'.__('Share', 'basic_sharer').': </span>';

	foreach ( $links as $network_name => $link_info ){
		if ($link_info['visible']) {
			$share_links .= '<a href="'.$link_info['link'].'" class="external share_'.strtolower($network_name).'" target="_blank"><img style="display: inline" src="'.$link_info['logo'].'" alt="'.$network_name.'" /></a> &nbsp; ';
		}
	}	
	$share_links .= '</div>';
	
	return $content.$share_links;
	
});


add_action( 'admin_menu', function(){
	add_submenu_page( 'options-general.php', 'Basic Sharer Options', 'Basic Sharer', 'manage_options', 'basic_sharer_options', 'basic_sharer_render_options_page');
});

function basic_sharer_render_options_page(){
	
	
	if ( isset($_POST['basic_share_nonce']) && wp_verify_nonce( sanitize_text_field(wp_unslash($_POST['basic_share_nonce'])), 'basic_share_save' ) ) {

		$basic_sharer_facebook = isset($_POST['basic_sharer_facebook']);
		$basic_sharer_twitter  = isset($_POST['basic_sharer_twitter']);
		$basic_sharer_linkedin = isset($_POST['basic_sharer_linkedin']);
		$basic_sharer_bluesky  = isset($_POST['basic_sharer_bluesky']);
		$basic_sharer_whatsapp  = isset($_POST['basic_sharer_whatsapp']);
		
		update_option('basic_sharer_facebook', $basic_sharer_facebook);
		update_option('basic_sharer_twitter',  $basic_sharer_twitter);
		update_option('basic_sharer_linkedin', $basic_sharer_linkedin);	
		update_option('basic_sharer_bluesky',  $basic_sharer_bluesky);
		update_option('basic_sharer_whatsapp',  $basic_sharer_whatsapp);

	}
	else {
		$basic_sharer_facebook = get_option('basic_sharer_facebook', true);
		$basic_sharer_twitter  = get_option('basic_sharer_twitter',  true);
		$basic_sharer_linkedin = get_option('basic_sharer_linkedin', true);
		$basic_sharer_bluesky  = get_option('basic_sharer_bluesky',  true);
		$basic_sharer_whatsapp  = get_option('basic_sharer_whatsapp',  true);
	}
	
	include('options_page.php');
}