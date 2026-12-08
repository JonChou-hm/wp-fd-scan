<?php
/**
 * Deletes the plugin data when the user removes the plugin.
 *
 * The data goes only when the option delete_on_uninstall is 1.
 *
 * @package HeadFoot
 */

if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

$headfoot_settings = get_option( 'headfoot_settings', [] );

if ( ! is_array( $headfoot_settings ) || empty( $headfoot_settings['delete_on_uninstall'] ) ) {
	return;
}

$headfoot_ids = get_posts(
	[
		'post_type'      => 'headfoot_template',
		'post_status'    => 'any',
		'posts_per_page' => -1,
		'fields'         => 'ids',
		'no_found_rows'  => true,
	]
);

foreach ( $headfoot_ids as $headfoot_id ) {
	wp_delete_post( $headfoot_id, true );
}

delete_option( 'headfoot_settings' );

$headfoot_cpt_support = get_option( 'elementor_cpt_support' );

if ( is_array( $headfoot_cpt_support ) ) {
	$headfoot_cpt_support = array_values( array_diff( $headfoot_cpt_support, [ 'headfoot_template' ] ) );
	update_option( 'elementor_cpt_support', $headfoot_cpt_support );
}
