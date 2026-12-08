<?php
/**
 * Uninstall: remove plugin options.
 *
 * @package Fixora404RedirectHomepage
 */

if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

$fx404_options = array(
	'fx404_redirect_mode',
	'fx404_redirect_type',
	'fx404_redirect_destination',
	'fx404_redirect_page_id',
	'fx404_log_enabled',
	'fx404_404_log',
);

foreach ( $fx404_options as $fx404_option_name ) {
	delete_option( $fx404_option_name );
}
