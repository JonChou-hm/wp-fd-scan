<?php
/**
 * Removes the plugin's options and markers. Featured images are left on posts and pages.
 *
 * @package BPFIR
 */

defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

// The main plugin file is not loaded on uninstall, so names are literals.
delete_option( 'bpfir_pool' );
delete_option( 'bpfir_queue' );
delete_option( 'bpfir_auto_assign' );
delete_option( 'bpfir_pool_page' );
delete_option( 'bpfir_queue_page' );
delete_option( 'bpfir_auto_assign_page' );
delete_post_meta_by_key( '_bpfir_assigned' );
delete_metadata( 'user', 0, 'bpfir_guide_seen', '', true );
