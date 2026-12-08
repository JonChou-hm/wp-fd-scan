<?php
// exit if uninstall is not called
if ( !defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit();
}

$daquote_keep = get_option( 'daquote-setting-1' );
if ( $daquote_keep != 'yes' ) {
	// set global
	global $wpdb;

	// delete custom post meta
	$wpdb->query( "DELETE FROM {$wpdb->postmeta} WHERE meta_key LIKE 'daquote%'" );

	// delete options
	$wpdb->query( "DELETE FROM {$wpdb->options} WHERE option_name LIKE 'daquote-setting%'" );
	$wpdb->query( "DELETE FROM {$wpdb->options} WHERE option_name = 'widget_daquote_widget'" );

	// delete terms
	$wpdb->query( "
		DELETE FROM
		{$wpdb->terms}
		WHERE term_id IN
		( SELECT * FROM (
			SELECT {$wpdb->terms}.term_id
			FROM {$wpdb->terms}
			JOIN {$wpdb->term_taxonomy}
			ON {$wpdb->term_taxonomy}.term_id = {$wpdb->terms}.term_id
			WHERE taxonomy = 'daquote_cat'
		) as T );
 	" );

	// delete taxonomy
	$wpdb->query( "DELETE FROM {$wpdb->term_taxonomy} WHERE taxonomy = 'daquote_cat'" );

	// delete quotes
	$wpdb->query( "DELETE FROM {$wpdb->posts} WHERE post_type = 'daquote_quote'" );
}
