<?php
/**
 * Uninstall: remove TabKit data only if the user asked for it in the settings.
 *
 * @package TabKit
 */

defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

$tabkit_settings = get_option( 'tabkit_settings', array() );
if ( empty( $tabkit_settings['delete_data'] ) ) {
	return;
}

delete_post_meta_by_key( '_tabkit_tabs' );
delete_post_meta_by_key( '_tabkit_default_tabs' );

$tabkit_saved = get_posts(
	array(
		'post_type'      => 'tabkit_saved_tab',
		'post_status'    => 'any',
		'posts_per_page' => -1,
		'fields'         => 'ids',
	)
);
foreach ( $tabkit_saved as $tabkit_id ) {
	wp_delete_post( $tabkit_id, true );
}

delete_option( 'tabkit_settings' );
delete_option( 'tabkit_migration_report' );
