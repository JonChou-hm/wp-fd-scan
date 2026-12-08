<?php
/**
 * Removes the plugin's data when the plugin is deleted.
 *
 * @package Simple_LLMO
 */

if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

delete_option( 'simple_llmo_organization' );
delete_option( 'simple_llmo_llms_txt' );
delete_option( 'simple_llmo_rewrite_version' );
delete_post_meta_by_key( '_simple_llmo_disabled' );
delete_post_meta_by_key( '_simple_llmo_faq' );
delete_post_meta_by_key( '_simple_llmo_faq_title' );
delete_post_meta_by_key( '_simple_llmo_faq_hidden' );
