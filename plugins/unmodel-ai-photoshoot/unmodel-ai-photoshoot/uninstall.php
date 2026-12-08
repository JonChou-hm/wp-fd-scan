<?php
/**
 * Removing the plugin also removes Unmodel's access: the REST API keys WooCommerce's approval page
 * made for Unmodel are deleted, and so is the webhook Unmodel added to hear about new products
 * ("Unmodel - new products"). The plugin's one option goes too: the last summary of sends and credits
 * Unmodel posted for its page. It has no tables of its own.
 *
 * @package Unmodel_AI_Photoshoot
 */

defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

delete_option( 'unmodel_ai_photoshoot_status' );

global $wpdb;
$unmodel_table = $wpdb->prefix . 'woocommerce_api_keys';
// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- WooCommerce's own key table.
$wpdb->query(
	$wpdb->prepare(
		"DELETE FROM {$unmodel_table} WHERE description LIKE %s", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$wpdb->esc_like( 'Unmodel - API' ) . '%'
	)
);

// Unmodel's webhook: named "Unmodel - …" and delivering to Unmodel's webhook address (a webhook of
// the merchant's own is never touched). Through WooCommerce when it's running, so it clears its own
// caches; straight from its table when it isn't, so turning WooCommerce back on sends nothing.
$unmodel_hook_name = 'Unmodel - ';
$unmodel_hook_path = '/api/woocommerce/webhook';
if ( function_exists( 'wc_get_webhook' ) && class_exists( 'WC_Data_Store' ) ) {
	try {
		$unmodel_hook_ids = WC_Data_Store::load( 'webhook' )->search_webhooks(
			array(
				'search' => $unmodel_hook_name,
				'limit'  => -1,
			)
		);
		foreach ( (array) $unmodel_hook_ids as $unmodel_hook_id ) {
			$unmodel_hook = wc_get_webhook( (int) $unmodel_hook_id );
			if ( $unmodel_hook && 0 === strpos( $unmodel_hook->get_name(), $unmodel_hook_name ) && false !== strpos( $unmodel_hook->get_delivery_url(), $unmodel_hook_path ) ) {
				$unmodel_hook->delete( true );
			}
		}
	} catch ( Exception $unmodel_error ) {
		// WooCommerce couldn't load its webhooks: nothing more to do here.
		unset( $unmodel_error );
	}
} else {
	$unmodel_hooks_table = $wpdb->prefix . 'wc_webhooks';
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- WooCommerce isn't running: its own webhook table.
	if ( $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $unmodel_hooks_table ) ) ) === $unmodel_hooks_table ) {
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- as above.
		$unmodel_hook_ids = $wpdb->get_col(
			$wpdb->prepare(
				"SELECT webhook_id FROM {$unmodel_hooks_table} WHERE name LIKE %s AND delivery_url LIKE %s", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
				$wpdb->esc_like( $unmodel_hook_name ) . '%',
				'%' . $wpdb->esc_like( $unmodel_hook_path ) . '%'
			)
		);
		foreach ( $unmodel_hook_ids as $unmodel_hook_id ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- as above.
			$wpdb->delete( $unmodel_hooks_table, array( 'webhook_id' => (int) $unmodel_hook_id ), array( '%d' ) );
			wp_cache_delete( (int) $unmodel_hook_id, 'webhooks' );
		}
		// WooCommerce's remembered lists of webhooks, so it doesn't look for the removed ones.
		foreach ( array( 'woocommerce_webhook_ids', 'woocommerce_webhook_ids_status_active', 'woocommerce_webhook_ids_status_paused', 'woocommerce_webhook_ids_status_disabled' ) as $unmodel_transient ) {
			delete_transient( $unmodel_transient );
		}
	}
}
