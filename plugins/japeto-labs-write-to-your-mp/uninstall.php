<?php

if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

delete_option( 'wtym_migrated' );

global $wpdb;
$wpdb->query( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
	"DELETE FROM {$wpdb->options}
	 WHERE option_name LIKE '\_transient\_wtym\_%'
	    OR option_name LIKE '\_transient\_timeout\_wtym\_%'"
);

// Campaign posts are user content and are intentionally left in place.
