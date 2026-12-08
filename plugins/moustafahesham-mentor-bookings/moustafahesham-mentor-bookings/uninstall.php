<?php
/**
 * Fires when the plugin is deleted from the Plugins screen.
 */

if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

$mhmb_options = get_option( 'mhmb_settings' );

// Data removal is opt-in — only proceed if the admin explicitly checked
// "Remove Data on Uninstall" in the plugin's settings.
if ( empty( $mhmb_options['mhmb_remove_data_on_uninstall'] ) ) {
	return;
}

delete_option( 'mhmb_settings' );

foreach ( array( 'mhmb_booking', 'mhmb_mentor' ) as $post_type ) {
	$post_ids = get_posts( array(
		'post_type'      => $post_type,
		'post_status'    => 'any',
		'posts_per_page' => -1,
		'fields'         => 'ids',
	) );

	foreach ( $post_ids as $post_id ) {
		wp_delete_post( $post_id, true );
	}
}

$mhmb_class_terms = get_terms( array(
	'taxonomy'   => 'mhmb_class',
	'hide_empty' => false,
	'fields'     => 'ids',
) );

if ( ! is_wp_error( $mhmb_class_terms ) ) {
	foreach ( $mhmb_class_terms as $term_id ) {
		wp_delete_term( $term_id, 'mhmb_class' );
	}
}
