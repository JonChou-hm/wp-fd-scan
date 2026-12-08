<?php
defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

global $wpdb;
$brasa_prefix = $wpdb->esc_like( 'woocommerce_brasa_cotacao_me_' );
$brasa_suffix = $wpdb->esc_like( '_settings' );
$brasa_names  = $wpdb->get_col( $wpdb->prepare( "SELECT option_name FROM {$wpdb->options} WHERE option_name LIKE %s", $brasa_prefix . '%' . $brasa_suffix ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- locate per-zone settings to erase the personal token when the plugin is uninstalled.
delete_option( 'brasa_me_token_recusado' );
foreach ( $brasa_names as $brasa_name ) {
	delete_option( $brasa_name );
}
