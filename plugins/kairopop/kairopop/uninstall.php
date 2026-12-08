<?php
/**
 * Removes the plugin's options. The store's data at Kairopop is kept (docs/baglanti-sozlesmesi.md §7).
 *
 * @package Kairopop
 */

defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

foreach ( array( 'kairopop_site_id', 'kairopop_store_id', 'kairopop_site_secret', 'kairopop_wc_key_id', 'kairopop_connected_at', 'kairopop_webhook_ids' ) as $kairopop_option ) {
	delete_option( $kairopop_option );
}
delete_transient( 'kairopop_pending_connect' );
