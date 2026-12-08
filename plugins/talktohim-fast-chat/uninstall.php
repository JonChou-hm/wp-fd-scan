<?php
/**
 * Uninstall TalkToHim Fast Chat.
 *
 * This file is called automatically by WordPress when the plugin is deleted
 * from the Plugins screen. It removes all data stored by the plugin.
 *
 * @package TalkToHimFastChat
 */

// Exit if not called by WordPress uninstall process.
if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

// ── Single-site cleanup ────────────────────────────────────────────────────
delete_option( 'wsnm277_default_prefix' );
delete_option( 'wsnm277_default_message' );
delete_option( 'wsnm277_widget_enabled' );
delete_option( 'wsnm277_widget_prefix' );
delete_option( 'wsnm277_widget_phone' );
delete_option( 'wsnm277_widget_message' );
delete_option( 'wsnm277_widget_label' );
delete_option( 'wsnm277_widget_position' );
delete_option( 'wsnm277_widget_display_mode' );
delete_option( 'wsnm277_widget_color' );
delete_option( 'wsnm277_widget_show_mobile' );
delete_option( 'wsnm277_widget_show_desktop' );
delete_option( 'wsnm277_widget_v2' );
delete_option( 'wsnm277_v2_migrated' );
$wsnm277_operator_ids = get_posts( array( 'post_type' => 'wsnm277_operator', 'post_status' => 'any', 'posts_per_page' => -1, 'fields' => 'ids' ) );
foreach ( $wsnm277_operator_ids as $wsnm277_operator_id ) { wp_delete_post( $wsnm277_operator_id, true ); }


// ── Multisite cleanup ──────────────────────────────────────────────────────
if ( is_multisite() ) {
	$wsnm277_sites = get_sites( array( 'fields' => 'ids', 'number' => 0 ) );
	foreach ( $wsnm277_sites as $wsnm277_site_id ) {
		switch_to_blog( $wsnm277_site_id );
		delete_option( 'wsnm277_default_prefix' );
		delete_option( 'wsnm277_default_message' );
		delete_option( 'wsnm277_widget_enabled' );
		delete_option( 'wsnm277_widget_prefix' );
		delete_option( 'wsnm277_widget_phone' );
		delete_option( 'wsnm277_widget_message' );
		delete_option( 'wsnm277_widget_label' );
		delete_option( 'wsnm277_widget_position' );
		delete_option( 'wsnm277_widget_display_mode' );
		delete_option( 'wsnm277_widget_color' );
		delete_option( 'wsnm277_widget_show_mobile' );
		delete_option( 'wsnm277_widget_show_desktop' );
		delete_option( 'wsnm277_widget_v2' );
		delete_option( 'wsnm277_v2_migrated' );
		$wsnm277_operator_ids = get_posts( array( 'post_type' => 'wsnm277_operator', 'post_status' => 'any', 'posts_per_page' => -1, 'fields' => 'ids' ) );
		foreach ( $wsnm277_operator_ids as $wsnm277_operator_id ) { wp_delete_post( $wsnm277_operator_id, true ); }

		restore_current_blog();
	}
}
