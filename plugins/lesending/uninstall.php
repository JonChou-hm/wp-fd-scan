<?php
/**
 * 卸载时清理（仅在用户从后台删除插件时执行）。
 *
 * @package Lesending
 */

if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

delete_option( 'lesending_options' );
delete_option( 'lesending_db_version' );

delete_post_meta_by_key( '_lesending_target_mode' );
delete_post_meta_by_key( '_lesending_remote_site_ids' );
delete_post_meta_by_key( '_lesending_remote_post_ids' );
delete_post_meta_by_key( '_lesending_last_sync_log' );
delete_post_meta_by_key( '_lesending_last_sync_at' );
delete_post_meta_by_key( '_lesending_sync_hash' );
delete_post_meta_by_key( '_lesending_remote_media_map' );
