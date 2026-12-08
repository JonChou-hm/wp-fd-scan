<?php
/**
 * Database tables and activation.
 *
 * @package Uploadwise
 */

defined( 'ABSPATH' ) || exit;

/**
 * Name of one of the plugin's tables.
 *
 * @param string $name images or usage.
 * @return string
 */
function imgw_table( $name ) {
	global $wpdb;
	return $wpdb->prefix . 'imgw_' . $name;
}

/** Creates or updates the tables. */
function imgw_install_tables() {
	global $wpdb;
	require_once ABSPATH . 'wp-admin/includes/upgrade.php';
	$charset = $wpdb->get_charset_collate();
	$images  = imgw_table( 'images' );
	$usage   = imgw_table( 'usage' );

	/*
	 * images: one row per image in the media library.
	 * used: 0 not in use, 1 in use, 2 not checked yet.
	 * opt:  0 not optimised, 1 optimised, 2 nothing to gain, 3 could not be optimised.
	 * keep: 1 when the owner has said "keep this", so it is never listed as not in use or deleted here.
	 * hash: fingerprint of the file as it was first seen, for finding identical copies.
	 * conv: 0 no WebP or AVIF copy, 1 has copies, 2 no copy to be had (none came out smaller, or it could not be made).
	 */
	dbDelta(
		"CREATE TABLE $images (
			attachment_id bigint(20) unsigned NOT NULL,
			file_key char(32) NOT NULL DEFAULT '',
			mime varchar(40) NOT NULL DEFAULT '',
			width int(10) unsigned NOT NULL DEFAULT 0,
			height int(10) unsigned NOT NULL DEFAULT 0,
			files smallint(5) unsigned NOT NULL DEFAULT 0,
			bytes bigint(20) unsigned NOT NULL DEFAULT 0,
			used tinyint(1) NOT NULL DEFAULT 2,
			opt tinyint(1) NOT NULL DEFAULT 0,
			saved bigint(20) unsigned NOT NULL DEFAULT 0,
			backup_bytes bigint(20) unsigned NOT NULL DEFAULT 0,
			scanned datetime NOT NULL DEFAULT '2000-01-01 00:00:00',
			keep tinyint(1) NOT NULL DEFAULT 0,
			hash char(32) NOT NULL DEFAULT '',
			conv tinyint(1) NOT NULL DEFAULT 0,
			conv_bytes bigint(20) unsigned NOT NULL DEFAULT 0,
			conv_saved bigint(20) unsigned NOT NULL DEFAULT 0,
			PRIMARY KEY  (attachment_id),
			KEY file_key (file_key),
			KEY hash (hash),
			KEY used (used),
			KEY bytes (bytes)
		) $charset;"
	);

	/* usage: where each image was found. */
	dbDelta(
		"CREATE TABLE $usage (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			attachment_id bigint(20) unsigned NOT NULL,
			kind varchar(20) NOT NULL DEFAULT '',
			object_id bigint(20) unsigned NOT NULL DEFAULT 0,
			note varchar(64) NOT NULL DEFAULT '',
			PRIMARY KEY  (id),
			UNIQUE KEY found (attachment_id,kind,object_id,note)
		) $charset;"
	);

	update_option( 'imgw_db', IMGW_DB, false );
}

/** Activation. */
function imgw_activate() {
	imgw_install_tables();
	add_option( 'imgw_settings', imgw_defaults() );
	imgw_schedule_check();
}

/** Deactivation: stop the automatic check. */
function imgw_deactivate() {
	wp_clear_scheduled_hook( 'imgw_auto_check' );
	wp_clear_scheduled_hook( 'imgw_auto_check_more' );
}

/** Creates the tables after an update, or on a site in a network that was added later. */
function imgw_maybe_upgrade() {
	if ( IMGW_DB !== get_option( 'imgw_db' ) ) {
		imgw_install_tables();
	}
}
