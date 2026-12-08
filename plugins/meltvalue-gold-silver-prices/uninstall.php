<?php
/**
 * Removes the plugin's stored data on uninstall.
 *
 * @package MeltValue_Prices
 */

if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

delete_option( 'mvgsp_settings' );
delete_option( 'mvgsp_last_good' );
delete_transient( 'mvgsp_prices' );
delete_transient( 'mvgsp_backoff' );
