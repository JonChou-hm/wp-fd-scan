<?php

namespace Neuroon\Connector\Lifecycle;

use Neuroon\Connector\Store\Schema;

defined( 'ABSPATH' ) || exit;

final class WpCleaner implements Cleaner {
	public function wipe(): void {
		global $wpdb;
		foreach ( array( 'nrn_connector_', '_transient_nrn_connector_', '_transient_timeout_nrn_connector_' ) as $prefix ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- uninstall cleanup of this connector's own options
			$wpdb->query( $wpdb->prepare( "DELETE FROM {$wpdb->options} WHERE option_name LIKE %s", $wpdb->esc_like( $prefix ) . '%' ) );
		}
		Schema::drop();
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- uninstall cleanup of this connector's own order meta
		$wpdb->query( $wpdb->prepare( "DELETE FROM {$wpdb->postmeta} WHERE meta_key LIKE %s", $wpdb->esc_like( '_nrn_' ) . '%' ) );
		$orders_meta = $wpdb->prefix . 'wc_orders_meta';
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- looking for the HPOS meta table before touching it
		if ( $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $orders_meta ) ) ) === $orders_meta ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- the table name comes from the WordPress prefix and the pattern is bound by prepare()
			$wpdb->query( $wpdb->prepare( "DELETE FROM {$orders_meta} WHERE meta_key LIKE %s", $wpdb->esc_like( '_nrn_' ) . '%' ) );
		}
		wp_cache_flush();
	}
}
