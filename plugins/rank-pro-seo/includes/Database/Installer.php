<?php
/**
 * Database installer.
 *
 * @package RankProSEO
 */

namespace RankProSEO\Database;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Creates high-volume tables.
 */
final class Installer {
	/**
	 * Create/update tables.
	 *
	 * @return void
	 */
	public static function install(): void {
		global $wpdb;

		require_once ABSPATH . 'wp-admin/includes/upgrade.php';

		$charset = $wpdb->get_charset_collate();

		$redirects = $wpdb->prefix . 'rank_pro_seo_redirects';
		$logs404   = $wpdb->prefix . 'rank_pro_seo_404_logs';
		$audit     = $wpdb->prefix . 'rank_pro_seo_audit';
		$links     = $wpdb->prefix . 'rank_pro_seo_link_index';

		dbDelta(
			"CREATE TABLE {$redirects} (
				id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
				source_url varchar(255) NOT NULL,
				destination_url varchar(255) NOT NULL DEFAULT '',
				redirect_type smallint(3) unsigned NOT NULL DEFAULT 301,
				match_type varchar(20) NOT NULL DEFAULT 'exact',
				status tinyint(1) unsigned NOT NULL DEFAULT 1,
				hits bigint(20) unsigned NOT NULL DEFAULT 0,
				created_at datetime NOT NULL,
				last_accessed datetime NULL,
				PRIMARY KEY  (id),
				KEY source_url (source_url(191)),
				KEY status (status)
			) {$charset};"
		);

		dbDelta(
			"CREATE TABLE {$logs404} (
				id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
				requested_url varchar(255) NOT NULL,
				referrer varchar(255) NOT NULL DEFAULT '',
				hit_count bigint(20) unsigned NOT NULL DEFAULT 1,
				first_detected datetime NOT NULL,
				last_accessed datetime NOT NULL,
				status varchar(20) NOT NULL DEFAULT 'active',
				PRIMARY KEY  (id),
				UNIQUE KEY requested_url (requested_url(191)),
				KEY status (status),
				KEY last_accessed (last_accessed)
			) {$charset};"
		);

		dbDelta(
			"CREATE TABLE {$audit} (
				id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
				object_type varchar(30) NOT NULL,
				object_id bigint(20) unsigned NOT NULL DEFAULT 0,
				severity varchar(20) NOT NULL,
				issue_type varchar(80) NOT NULL,
				message text NOT NULL,
				recommendation text NOT NULL,
				created_at datetime NOT NULL,
				PRIMARY KEY  (id),
				KEY object_lookup (object_type, object_id),
				KEY severity (severity),
				KEY issue_type (issue_type)
			) {$charset};"
		);

		dbDelta(
			"CREATE TABLE {$links} (
				id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
				source_id bigint(20) unsigned NOT NULL,
				target_url varchar(255) NOT NULL,
				link_type varchar(20) NOT NULL DEFAULT 'internal',
				anchor_text varchar(255) NOT NULL DEFAULT '',
				http_status smallint(3) unsigned NULL,
				last_checked datetime NULL,
				PRIMARY KEY  (id),
				KEY source_id (source_id),
				KEY target_url (target_url(191)),
				KEY link_type (link_type)
			) {$charset};"
		);

		update_option( 'rank_pro_seo_db_version', RANK_PRO_SEO_VERSION, false );
	}
}
