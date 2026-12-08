<?php

if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

delete_option( 'easysheet_settings' );
delete_site_option( 'easysheet_settings' );
delete_transient( 'easysheet_product_cache' );
delete_site_transient( 'easysheet_product_cache' );