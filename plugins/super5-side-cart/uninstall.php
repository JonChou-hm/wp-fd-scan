<?php
/**
 * Removes the plugin's settings and cache when it is deleted.
 *
 * The cart itself belongs to WooCommerce and is not touched.
 *
 * @package Super5_Side_Cart
 */

defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

/**
 * Deletes the option and transient of the current site.
 */
function super5_side_cart_uninstall_site(): void {
	delete_option( 'super5_side_cart_settings' );
	delete_transient( 'super5_side_cart_free_min' );
}

if ( is_multisite() ) {
	$super5_side_cart_site_ids = get_sites(
		array(
			'fields' => 'ids',
			'number' => 0,
		)
	);
	foreach ( $super5_side_cart_site_ids as $super5_side_cart_site_id ) {
		switch_to_blog( (int) $super5_side_cart_site_id );
		super5_side_cart_uninstall_site();
		restore_current_blog();
	}
} else {
	super5_side_cart_uninstall_site();
}
