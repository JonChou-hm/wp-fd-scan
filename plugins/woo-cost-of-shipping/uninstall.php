<?php
/**
 * Fires when the plugin is deleted (Plugins > Delete, or `wp plugin delete`)
 * - never on deactivation, which leaves everything as-is.
 *
 * COS-3: the default is to keep every order's Cost of Shipping data
 * (`_wc_cost_of_shipping`, `_wc_cos_method`, `_wc_cos_history`,
 * `_wc_cos_carrier`) on uninstall. For a cost-tracking plugin this is the
 * right default - a store that removes and reinstalls the plugin should not
 * lose its shipping-cost history. Deleting is opt-in only, via the
 * `wc_cos_delete_data_on_uninstall` filter:
 *
 *     add_filter( 'wc_cos_delete_data_on_uninstall', '__return_true' );
 *
 * set from a site's own `functions.php` or a small mu-plugin before the
 * plugin is deleted - never from a setting inside this plugin itself. This
 * plugin has no settings page today (nothing else in it needs one), so a
 * filter - the standard WordPress-developer way to opt a specific site into
 * a non-default behavior - is the smaller, safer surface than building an
 * admin page for a single checkbox. It is also the same shape WooCommerce
 * core itself uses for the identical question on its own uninstall data:
 * keep by default, delete only behind an explicit opt-in.
 *
 * See todos/pitch-midnight/woo-cost-of-shipping.md, COS-3.
 *
 * @package WC_COS
 * @since 1.5.6
 */

if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

/**
 * Whether to delete Cost of Shipping's order meta when the plugin is
 * uninstalled. Defaults to false - see this file's header for why, and how
 * a site opts in.
 *
 * @since 1.5.6
 * @param bool $delete_data
 */
if ( ! apply_filters( 'wc_cos_delete_data_on_uninstall', false ) ) {
	return;
}

global $wpdb;

$meta_keys = array(
	'_wc_cost_of_shipping',
	'_wc_cos_method',
	'_wc_cos_history',
	'_wc_cos_carrier',
);

// Both storage tables, unconditionally - same reasoning as the COS-1 CLI
// cleanup: a store's HPOS mode may have changed since any given order was
// saved, so data can exist in either table regardless of the mode in force
// at uninstall time.
$tables = array( $wpdb->postmeta );

$hpos_table = $wpdb->prefix . 'wc_orders_meta';
if ( $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $hpos_table ) ) === $hpos_table ) {
	$tables[] = $hpos_table;
}

foreach ( $tables as $table ) {
	foreach ( $meta_keys as $meta_key ) {
		$wpdb->delete( $table, array( 'meta_key' => $meta_key ) ); // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- one-time uninstall routine, not a request-path query.
	}
}
