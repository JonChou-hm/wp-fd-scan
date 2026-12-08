<?php
if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

// Delete plugin options.
delete_option( 'xtra_settings' );

// Delete all transients.
delete_transient( 'xtra_library_manifest' );

// Forget which Xtra Library images were imported (the images themselves stay in the Media Library — they are the user's files).
delete_post_meta_by_key( '_xtra_library_asset' );

// Delete all saved local templates (CPT: xtra_template).
$xtra_template_posts = get_posts(
	array(
		'post_type'      => 'xtra_template',
		'posts_per_page' => -1,
		'post_status'    => 'any',
		'fields'         => 'ids',
	)
);

foreach ( $xtra_template_posts as $xtra_template_post_id ) {
	wp_delete_post( $xtra_template_post_id, true );
}
