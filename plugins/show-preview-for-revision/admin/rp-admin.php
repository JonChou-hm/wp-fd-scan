<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit; // Exit if accessed directly
}


add_filter( 'load_textdomain_mofile', 'eos_rp_load_translation_file',99,2 ); //loads plugin translation files
//Filter function to read plugin translation files
function eos_rp_load_translation_file( $mofile, $domain ) {
	if ( 'eos-rp' === $domain ) {
		$loc = function_exists( 'get_user_locale' ) ? get_user_locale() : get_locale();
		$mofile = EOS_RP_PLUGIN_DIR.'/languages/eos-rp-' . $loc . '.mo';
	}
	return $mofile;
}
load_plugin_textdomain( 'eos-rp',false,EOS_RP_PLUGIN_DIR.'/languages/' );

add_filter( 'wp_post_revision_title_expanded','eos_rp_add_revision_preview',3,99 );
//Add query argument to see the revision preview
function eos_rp_add_revision_preview( $revision_date_author,$rev,$link ){
	global $post;
	$url = wp_nonce_url(
		add_query_arg( 'rp',$rev->ID,get_permalink( $post->ID ) ),
		'eos_rp_nonce',
		'eos_rp_nonce'
	);
	$preview_link = '<a style="text-decoration:none;color:inherit" title="'.esc_attr__( 'Show the preview of this revision','eos-rp' ).'" href="'.esc_url( $url ).'" target="_blank"/><span class="dashicons dashicons-search"></span></a>';
	return $revision_date_author.$preview_link;
}