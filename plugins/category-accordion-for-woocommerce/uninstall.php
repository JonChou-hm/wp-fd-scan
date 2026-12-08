<?php
/**
 * Clean up plugin options on uninstall.
 *
 * @package CategoryAccordionForWooCommerce
 */

if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

delete_option( 'tpcafw_defaults' );
delete_option( 'tpcafw_cache_ver' );
