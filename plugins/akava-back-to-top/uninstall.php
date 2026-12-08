<?php
/**
 * Remove plugin data only when the site owner explicitly opted in.
 *
 * @package AkavaBackToTop
 */

defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

$akava_btt_settings = get_option( 'akava_btt_options', array() );

if ( is_array( $akava_btt_settings ) && ! empty( $akava_btt_settings['delete_on_uninstall'] ) ) {
	delete_option( 'akava_btt_options' );
	delete_option( 'akava_btt_version' );
	delete_option( 'akava_btt_review_prompt' );
}
