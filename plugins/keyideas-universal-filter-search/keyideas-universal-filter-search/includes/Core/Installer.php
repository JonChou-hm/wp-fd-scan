<?php
/**
 * Database installation and upgrade behavior.
 *
 * @package KeyideasUniversalFilterSearch
 */

namespace KeyideasUniversalFilterSearch\Core;

defined( 'ABSPATH' ) || exit;

/**
 * Creates and updates plugin database tables.
 */
class Installer {

	/**
	 * Create or update all plugin database tables.
	 *
	 * @return void
	 */
	public static function install() {
		self::create_tables();

		update_option( 'kufs_db_version', KUFS_DB_VERSION, false );
	}

	/**
	 * Create plugin tables with WordPress dbDelta.
	 *
	 * @return void
	 */
	private static function create_tables() {
		global $wpdb;

		require_once ABSPATH . 'wp-admin/includes/upgrade.php';

		$charset_collate = $wpdb->get_charset_collate();
		$tables          = self::get_table_names();

		$sql = array(
			"CREATE TABLE {$tables['filter_sets']} (
				id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
				name varchar(190) NOT NULL,
				post_type varchar(64) NOT NULL DEFAULT 'product',
				context varchar(64) NOT NULL DEFAULT 'archive',
				status varchar(20) NOT NULL DEFAULT 'active',
				assignment_type varchar(40) NOT NULL DEFAULT 'categories',
				assignment_data longtext NULL,
				settings_json longtext NULL,
				created_at datetime NOT NULL,
				updated_at datetime NOT NULL,
				PRIMARY KEY  (id),
				KEY post_type_context (post_type, context),
				KEY status (status),
				KEY assignment_type (assignment_type)
			) {$charset_collate};",
			"CREATE TABLE {$tables['filter_items']} (
				id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
				filter_set_id bigint(20) unsigned NOT NULL,
				source_type varchar(32) NOT NULL,
				source_key varchar(190) NOT NULL,
				label varchar(190) NOT NULL,
				ui_type varchar(40) NOT NULL,
				selection_mode varchar(20) NOT NULL DEFAULT 'multiple',
				order_no int(11) NOT NULL DEFAULT 0,
				status varchar(20) NOT NULL DEFAULT 'active',
				config_json longtext NULL,
				created_at datetime NOT NULL,
				updated_at datetime NOT NULL,
				PRIMARY KEY  (id),
				KEY filter_set_id (filter_set_id),
				KEY source_lookup (source_type, source_key),
				KEY status_order (status, order_no)
			) {$charset_collate};",
			"CREATE TABLE {$tables['scan_cache']} (
				id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
				cache_key varchar(190) NOT NULL,
				post_type varchar(64) NULL,
				source_type varchar(32) NULL,
				payload_json longtext NOT NULL,
				checksum varchar(64) NULL,
				expires_at datetime NULL,
				created_at datetime NOT NULL,
				updated_at datetime NOT NULL,
				PRIMARY KEY  (id),
				UNIQUE KEY cache_key (cache_key),
				KEY source_lookup (post_type, source_type),
				KEY expires_at (expires_at)
			) {$charset_collate};",
			"CREATE TABLE {$tables['search_forms']} (
				id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
				name varchar(190) NOT NULL,
				status varchar(20) NOT NULL DEFAULT 'active',
				is_theme_replacement tinyint(1) unsigned NOT NULL DEFAULT 0,
				config_json longtext NULL,
				created_at datetime NOT NULL,
				updated_at datetime NOT NULL,
				PRIMARY KEY  (id),
				KEY status (status),
				KEY is_theme_replacement (is_theme_replacement)
			) {$charset_collate};",
		);
foreach ( $sql as $statement ) {
			dbDelta( $statement );
		}
	}

	/**
	 * Return plugin table names.
	 *
	 * @return array<string, string>
	 */
	public static function get_table_names() {
		global $wpdb;

		return array(
			'filter_sets'  => $wpdb->prefix . 'kufs_filter_sets',
			'filter_items' => $wpdb->prefix . 'kufs_filter_items',
			'scan_cache'   => $wpdb->prefix . 'kufs_scan_cache',
			'search_forms'    => $wpdb->prefix . 'kufs_search_forms',
);
	}
}
