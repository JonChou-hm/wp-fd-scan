<?php
/**
 * Runs when the plugin is deleted from the Plugins screen.
 *
 * Always removes the plugin's settings. Reviews themselves are only
 * removed when "Delete all reviews when the plugin is uninstalled" was
 * ticked in Reviews → Display Settings, so a careless uninstall cannot
 * destroy years of collected feedback.
 *
 * @package Wholefeed
 */

if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

// Another copy of this plugin is active (one from GitHub, one from the plugin
// directory): it uses the same reviews, settings and connection.
foreach ( array_merge( (array) get_option( 'active_plugins', array() ), array_keys( (array) get_site_option( 'active_sitewide_plugins', array() ) ) ) as $wholefeed_plugin ) {
	if ( WP_UNINSTALL_PLUGIN !== $wholefeed_plugin && in_array( basename( $wholefeed_plugin ), array( 'if-reviews.php', 'wholefeed-customer-reviews.php' ), true ) ) {
		return;
	}
}

$wholefeed_options = get_option( 'wholefeed_options', array() );

if ( is_array( $wholefeed_options ) && ! empty( $wholefeed_options['delete_on_uninstall'] ) ) {

	global $wpdb;

	// Every review in any state, including the trash and auto-drafts.
	$wholefeed_ids = $wpdb->get_col( "SELECT ID FROM {$wpdb->posts} WHERE post_type = 'wholefeed_review'" ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- one-off cleanup on uninstall, constant query.

	foreach ( $wholefeed_ids as $wholefeed_id ) {
		wp_delete_post( (int) $wholefeed_id, true );
	}

	// And the review categories (the plugin is not loaded here, so register
	// the taxonomy just long enough to delete its terms).
	if ( ! taxonomy_exists( 'wholefeed_review_category' ) ) {
		register_taxonomy( 'wholefeed_review_category', 'wholefeed_review' );
	}

	$wholefeed_terms = get_terms(
		array(
			'taxonomy'   => 'wholefeed_review_category',
			'hide_empty' => false,
			'fields'     => 'ids',
		)
	);

	if ( is_array( $wholefeed_terms ) ) {
		foreach ( $wholefeed_terms as $wholefeed_term ) {
			wp_delete_term( (int) $wholefeed_term, 'wholefeed_review_category' );
		}
	}
}

// Revoke the Google connection, if any, so the token stops working.
require_once __DIR__ . '/includes/legacy.php';
require_once __DIR__ . '/includes/crypto.php';

$wholefeed_google = get_option( 'wholefeed_google', array() );
$wholefeed_token  = is_array( $wholefeed_google ) && ! empty( $wholefeed_google['refresh_token'] ) ? wholefeed_decrypt( $wholefeed_google['refresh_token'] ) : '';

if ( is_string( $wholefeed_token ) && '' !== $wholefeed_token ) {
	wp_remote_post(
		'https://oauth2.googleapis.com/revoke',
		array( 'timeout' => 10, 'body' => array( 'token' => $wholefeed_token ) )
	);
}

delete_option( 'wholefeed_options' );
delete_option( 'wholefeed_google' );
delete_option( 'wholefeed_version' );
delete_option( 'wholefeed_legacy' );
delete_option( 'wholefeed_legacy_lock' );
delete_option( 'wholefeed_rating_filter_removed' );
delete_option( 'wholefeed_google_sync_lock' );
wp_clear_scheduled_hook( 'wholefeed_google_sync_event' );

// Short-lived data (Google sign-in state, location lists, previews, notices,
// import results), stored per user.
global $wpdb;
$wpdb->query( "DELETE FROM {$wpdb->options} WHERE option_name LIKE '\\_transient\\_wholefeed\\_%' OR option_name LIKE '\\_transient\\_timeout\\_wholefeed\\_%'" ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- one-off cleanup on uninstall, constant query.

delete_transient( 'wholefeed_review_cache' );
delete_transient( 'wholefeed_stats_cache' );

// Update-checker housekeeping (safe if the keys do not exist).
delete_option( 'external_updates-if-reviews' );
delete_site_option( 'external_updates-if-reviews' );
