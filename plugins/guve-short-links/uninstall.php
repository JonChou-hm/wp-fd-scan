<?php
/**
 * Removes the plugin options. Short links already created stay on Guve and in the posts.
 *
 * @package GuveShortLinks
 */

if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

delete_option( 'guvesl_api_key' );
delete_option( 'guvesl_account_name' );
delete_option( 'guvesl_settings' );
