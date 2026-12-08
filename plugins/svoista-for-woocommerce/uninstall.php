<?php
/**
 * Deleting the plugin removes its settings. Svoista already heard the plugin was switched off when
 * it was deactivated. The Svoista marks on past orders stay with the orders, as part of their history.
 *
 * @package Svoista_For_WooCommerce
 */

defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

delete_option( 'svoista_wc_key' );
delete_transient( 'svoista_wc_status' );
wp_clear_scheduled_hook( 'svoista_wc_heartbeat' );
