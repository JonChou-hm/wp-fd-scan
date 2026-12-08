<?php
/**
 * Remove what the plugin stored, when it is DELETED — not when it is deactivated.
 *
 * WordPress runs this file only on delete, which is the distinction that matters: somebody
 * deactivating a plugin to test a conflict expects their settings to still be there when
 * they switch it back on, and wiping the key on deactivate would make a five-minute
 * diagnosis into a trip back to the dashboard to find it again.
 *
 * Two options, both ours, both named with the plugin's prefix. Nothing else is touched:
 * the conversations live in Nestled, and removing the plugin is not a request to delete an
 * account's data.
 */

// Set by WordPress when it invokes this file. Its absence means the file was reached some
// other way, and nothing here should run.
if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

delete_option( 'nestled_lc_website_key' );
delete_option( 'nestled_lc_embed_src' );

// Multisite: options are per site, so a network-wide delete has to walk them. Guarded by
// a site count so a large network is not iterated in one request.
if ( is_multisite() ) {
	// Prefixed because this file runs at WordPress's GLOBAL scope — an uninstall routine is
	// not a function body, so a plain `$sites` here really is a global and really can collide
	// with one belonging to core or to whatever else is loaded at the time.
	$nestled_lc_sites = get_sites(
		array(
			'fields' => 'ids',
			'number' => 500,
		)
	);

	foreach ( $nestled_lc_sites as $nestled_lc_site_id ) {
		switch_to_blog( $nestled_lc_site_id );
		delete_option( 'nestled_lc_website_key' );
		delete_option( 'nestled_lc_embed_src' );
		restore_current_blog();
	}
}
