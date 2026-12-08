<?php
/**
 * Uninstall Clearyvo Spell Checker: removes its table and options on every site, unless another installed plugin
 * ships the same checker and keeps using the data.
 *
 * @package Clearyvo_Spell_Checker
 */

defined( 'WP_UNINSTALL_PLUGIN' ) || exit;
defined( 'ABSPATH' ) || exit;

require_once __DIR__ . '/family/uninstall-helper.php';

// Family 3.8.0: the checkers this plugin includes. Each one's data goes only when no other installed plugin ships it.

wpsitechecker_uninstall_each_site(
	function () {
		foreach ( array( 'clearyvo_bundle_clearyvo_spell_checker', 'cvb_clearyvo_spell_checker' ) as $clearyvo_bundle_opt ) {
			delete_option( $clearyvo_bundle_opt . '_setup' );
			delete_option( $clearyvo_bundle_opt . '_off' );
		}
	}
);

if ( is_file( __DIR__ . '/modules/translation/uninstall-data.php' ) && ! wpsitechecker_uninstall_providers( __DIR__, 'translation' ) ) {
	wpsitechecker_uninstall_each_site(
		function () {
			require __DIR__ . '/modules/translation/uninstall-data.php';
		}
	);
}

wpsitechecker_uninstall_family_options( __DIR__ );

if ( wpsitechecker_uninstall_providers( __DIR__, 'spell' ) ) {
	return;
}

wpsitechecker_uninstall_each_site(
	function () {
		global $wpdb;
		foreach ( array( 'cvspl_settings', 'cvspl_dictionary', 'cvspl_ignored', 'cvspl_ignored_on', 'cvspl_scan', 'cvspl_db_version', 'cvspl_own_languages', 'cvspl_grammar' ) as $cvspl_option ) {
			delete_option( $cvspl_option );
		}
		// Dictionaries uploaded on the Settings tab (0.2.12).
		$cvspl_uploads = wp_upload_dir( null, false );
		$cvspl_dir     = trailingslashit( $cvspl_uploads['basedir'] ) . 'clearyvo-spell-checker';
		if ( is_dir( $cvspl_dir ) ) {
			require_once ABSPATH . 'wp-admin/includes/file.php';
			if ( WP_Filesystem() ) {
				global $wp_filesystem;
				$wp_filesystem->rmdir( $cvspl_dir, true );
			}
		}
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.DirectDatabaseQuery.SchemaChange -- Own table, removed on uninstall.
		$wpdb->query( "DROP TABLE IF EXISTS {$wpdb->prefix}cvspl_words" );
	}
);
