<?php
if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

global $wpdb;

$table_name = $wpdb->prefix . 'mwr_counter';

$wpdb->query( "DROP TABLE IF EXISTS {$table_name}" );

delete_option( 'mwr_counter_start' );
delete_option( 'mwr_counter_current' );
delete_option( 'mwr_counter_style' );
delete_option( 'mwr_counter_animation' );
delete_option( 'mwr_counter_size' );
delete_option( 'mwr_counter_count_mode' );
delete_option( 'mwr_counter_alignment' );
delete_option( 'mwr_counter_prefix' );
delete_option( 'mwr_counter_suffix' );
delete_option( 'mwr_counter_number_format' );
delete_option( 'mwr_counter_compact_precision' );
delete_option( 'mwr_counter_exclude_admins' );
delete_option( 'mwr_counter_db_version' );
