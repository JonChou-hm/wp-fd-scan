<?php
/**
 * Removes the plugin's one option when the plugin is deleted.
 *
 * ONLY WORDPRESS RUNS THIS, and only on Delete in the Plugins screen, not on
 * Deactivate, so switching the plugin off for a while keeps the website ID.
 *
 * @package ChatRelay
 */

defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

// EVERY SITE ON A NETWORK. Each site keeps its own settings, so deleting the
// plugin from a multisite network clears them all, not only the main site's.
if ( is_multisite() ) {
	foreach ( get_sites(
		array(
			'fields' => 'ids',
			'number' => 0,
		)
	) as $chatrelay_site ) {
		switch_to_blog( $chatrelay_site );
		delete_option( 'chatrelay_settings' );
		restore_current_blog();
	}
} else {
	delete_option( 'chatrelay_settings' );
}
