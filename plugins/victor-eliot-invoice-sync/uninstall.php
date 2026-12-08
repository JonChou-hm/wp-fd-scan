<?php
/**
 * Uninstall cleanup.
 *
 * @package VictorEliotInvoiceSync
 */

if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

delete_option( 'vedais_options' );
delete_option( 'vedais_site_instance_id' );
