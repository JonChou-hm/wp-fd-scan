<?php
/**
 * Uninstall handler for Risaksin – Service Bundle Pricing.
 *
 * This file runs ONLY when the plugin is deleted via the WordPress admin
 * ("Delete" on the Plugins screen). It must NOT run on deactivation.
 *
 * @package RisaksinServiceBundlePricing
 */

// Exit if not called by WordPress during uninstall.
if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

$risaksin_options = array( 'risaksin_groups', 'risaksin_rules' );

foreach ( $risaksin_options as $risaksin_option ) {
	delete_option( $risaksin_option );
}

// Dismissed getting-started notice, for every user.
delete_metadata( 'user', 0, 'risaksin_welcome_dismissed', '', true );

// For multisite installs, clean up every site.
if ( is_multisite() ) {
	$risaksin_sites = get_sites(
		array(
			'fields' => 'ids',
			'number' => 0,
		)
	);
	foreach ( $risaksin_sites as $risaksin_site_id ) {
		switch_to_blog( (int) $risaksin_site_id );
		foreach ( $risaksin_options as $risaksin_option ) {
			delete_option( $risaksin_option );
		}
		restore_current_blog();
	}
}
