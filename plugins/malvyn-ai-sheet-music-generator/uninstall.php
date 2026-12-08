<?php
/**
 * Malvyn AI Sheet Music Generator — uninstall cleanup.
 *
 * Removes the plugin's options, cached account transient, scheduled
 * polling event, and all local job records. Imported media files
 * (the lead sheets, MusicXML and MIDI files, and the owner's own
 * recordings) are the site owner's property and are deliberately
 * NOT deleted.
 *
 * @package Malvyn_AI_Sheet_Music_Generator
 */

if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

// Options and transients.
delete_option( 'masm_options' );
delete_transient( 'masm_account_cache' );

// Scheduled polling event.
$masm_timestamp = wp_next_scheduled( 'masm_poll_jobs' );
if ( $masm_timestamp ) {
	wp_unschedule_event( $masm_timestamp, 'masm_poll_jobs' );
}
wp_clear_scheduled_hook( 'masm_poll_jobs' );

// Local job records (posts + their meta). Media Library attachments
// created from finished jobs are left untouched on purpose.
$masm_jobs = get_posts(
	array(
		'post_type'      => 'masm_job',
		'post_status'    => 'any',
		'posts_per_page' => -1,
		'fields'         => 'ids',
	)
);
foreach ( $masm_jobs as $masm_job_id ) {
	wp_delete_post( (int) $masm_job_id, true );
}
