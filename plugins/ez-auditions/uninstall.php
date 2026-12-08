<?php

/**
 * Uninstall handler for EZ Auditions.
 *
 * @package EZAuditions
 */

if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {

    exit;

}

global $wpdb;

$tables = array(

    $wpdb->prefix . 'ezau_activity',

    $wpdb->prefix . 'ezau_reservations',

    $wpdb->prefix . 'ezau_slots',

    $wpdb->prefix . 'ezau_rooms',

    $wpdb->prefix . 'ezau_event_settings',

    $wpdb->prefix . 'ezau_events',

);

foreach ( $tables as $table ) {

    $wpdb->query(
        $wpdb->prepare(
            'DROP TABLE IF EXISTS %i',
            $table
        )
    );

}

delete_option( 'ezau_db_version' );

delete_option( 'ezau_public_page_id' );

delete_option( 'ezau_style_mode' );

delete_option( 'ezau_install_time' );

delete_option( 'ezau_feedback_site_token' );

delete_option( 'ezau_review_prompt_dismissed' );

delete_option( 'ezau_review_prompt_snoozed_until' );