<?php
/**
 * Remove everything this plugin stored.
 *
 * @package Versionsafe
 */

if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

foreach ( array( 'versionsafe_job', 'versionsafe_results' ) as $versionsafe_option ) {
	delete_option( $versionsafe_option );
	delete_site_option( $versionsafe_option );
}
