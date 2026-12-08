<?php
/** GroWright Lite uninstall cleanup. */
defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

/** Remove GroWright Lite data and capabilities. */
function growright_lite_uninstall_cleanup(): void {
	global $wpdb;

	wp_clear_scheduled_hook( 'growright_lite_expire_carts' );

	$growright_lite_page_options = array( 'growright_lite_create_order_page_id', 'growright_lite_edit_order_page_id' );
	foreach ( $growright_lite_page_options as $growright_lite_option ) {
		$growright_lite_page_id = (int) get_option( $growright_lite_option );
		if ( $growright_lite_page_id && get_post_meta( $growright_lite_page_id, '_growright_lite_managed_page', true ) ) {
			wp_delete_post( $growright_lite_page_id, true );
		}
	}

	$growright_lite_tables = array(
		'cart_item_sources', 'cart_items', 'carts', 'order_item_sources', 'order_items', 'orders',
		'inventory_bins', 'inventory_columns', 'inventory_log', 'customer_documents', 'document_requirements',
		'products', 'sizes', 'categories', 'customer_users', 'customers', 'routes',
	);
	foreach ( $growright_lite_tables as $growright_lite_table ) {
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.DirectDatabaseQuery.SchemaChange -- Uninstall intentionally removes plugin-owned custom tables.
		$wpdb->query( $wpdb->prepare( 'DROP TABLE IF EXISTS %i', $wpdb->prefix . 'growright_lite_' . $growright_lite_table ) );
	}

	$growright_lite_like = $wpdb->esc_like( 'growright_lite_' ) . '%';
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Uninstall intentionally removes plugin-owned options.
	$wpdb->query( $wpdb->prepare( 'DELETE FROM %i WHERE option_name LIKE %s', $wpdb->options, $growright_lite_like ) );
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Uninstall intentionally removes plugin-owned user meta.
	$wpdb->query( $wpdb->prepare( 'DELETE FROM %i WHERE meta_key LIKE %s', $wpdb->usermeta, $growright_lite_like ) );
	$growright_lite_meta_like = $wpdb->esc_like( '_growright_lite_' ) . '%';
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Uninstall intentionally removes plugin-owned post meta.
	$wpdb->query( $wpdb->prepare( 'DELETE FROM %i WHERE meta_key LIKE %s', $wpdb->postmeta, $growright_lite_meta_like ) );

	foreach ( array( 'administrator', 'shop_manager' ) as $growright_lite_role_name ) {
		$growright_lite_role = get_role( $growright_lite_role_name );
		if ( $growright_lite_role ) {
			$growright_lite_role->remove_cap( 'manage_growright_lite' );
		}
	}
}

growright_lite_uninstall_cleanup();
