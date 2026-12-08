<?php
// Exit if accessed directly
if (!defined('ABSPATH')) {
	exit;
}

require_once NEUROON_PLUGIN_DIR . 'includes/widget/class-neuroon-widget-source.php';

class Neuroon_Sync_Schema {

	const TABLE_NAME = 'neuroon_product_sync';
	const VERSION = '5.3.0';
	const OPTION_PRODUCT_TYPES = array('variable', 'variation', 'grouped', 'external');

	public static function create_table() {
		global $wpdb;

		$table_name = $wpdb->prefix . self::TABLE_NAME;
		$charset_collate = $wpdb->get_charset_collate();

		$sql = "CREATE TABLE {$wpdb->prefix}neuroon_product_sync (
			product_id BIGINT(20) UNSIGNED NOT NULL,
			status VARCHAR(20) NOT NULL DEFAULT 'PENDING',
			has_changes TINYINT(1) NOT NULL DEFAULT 0 COMMENT 'Product has unsynchronized changes',
			neuroon_description TEXT NULL COMMENT 'Custom description for semantic search (NULL = use WC description)',
			retry_count INT NOT NULL DEFAULT 0 COMMENT 'Number of failed sync attempts',
			last_retry_at DATETIME NULL COMMENT 'Last failed sync retry timestamp (UTC)',
			last_synced_at DATETIME NULL,
			last_modified_at DATETIME NOT NULL,
			last_wc_modified_at DATETIME NULL COMMENT 'Last modification timestamp from WooCommerce (UTC)',
			last_api_modified_at DATETIME NULL COMMENT 'Last modification timestamp from Neuroon API (UTC)',
			drift_checked_at DATETIME NULL COMMENT 'Last time drift was checked (UTC)',
			pre_sync_validated_at DATETIME NULL COMMENT 'Last time pre-sync validation ran (UTC)',
			claimed_at DATETIME NULL COMMENT 'When the running batch claimed this row (UTC)',
			error_message TEXT NULL,
			sync_attempts INT NOT NULL DEFAULT 0,
			created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
			parent_product_id BIGINT(20) UNSIGNED NULL COMMENT 'Parent product ID for variations',
			is_variation TINYINT(1) NOT NULL DEFAULT 0 COMMENT 'Whether this is a variation',
			product_type VARCHAR(20) NULL COMMENT 'WooCommerce product type (simple, variable, variation)',
			PRIMARY KEY (product_id),
			KEY status (status),
			KEY has_changes (has_changes),
			KEY retry_count (retry_count),
			KEY last_modified_at (last_modified_at),
			KEY drift_check_idx (drift_checked_at, last_api_modified_at),
			KEY idx_status_modified (status, last_modified_at),
			KEY idx_error_retry (status, retry_count, last_retry_at),
			KEY idx_synced_drift (status, last_synced_at),
			KEY idx_syncing_claimed (status, claimed_at),
			KEY parent_product_id (parent_product_id),
			KEY is_variation (is_variation)
		) $charset_collate;";

		require_once(ABSPATH . 'wp-admin/includes/upgrade.php');
		dbDelta($sql);

		$current_version = get_option('neuroon_product_sync_db_version', '0.0.0');
		if (version_compare($current_version, '2.0.0', '<')) {
			self::migrate_to_v2();
		}
		if (version_compare($current_version, '3.0.0', '<')) {
			self::migrate_to_v3();
		}
		if (version_compare($current_version, '3.1.0', '<')) {
			self::migrate_to_v3_1();
		}
		if (version_compare($current_version, '4.0.0', '<')) {
			self::migrate_to_v4();
		}
		if (version_compare($current_version, '5.0.0', '<')) {
			self::migrate_to_v5();
		}
		if (version_compare($current_version, '5.1.0', '<')) {
			self::migrate_to_v5_1();
		}
		if (version_compare($current_version, '5.3.0', '<')) {
			self::migrate_to_v5_3();
		}

		update_option('neuroon_product_sync_db_version', self::VERSION);

		if ( file_exists( NEUROON_PLUGIN_DIR . 'includes/class-neuroon-activity-logger.php' ) ) {
			require_once NEUROON_PLUGIN_DIR . 'includes/class-neuroon-activity-logger.php';
			Neuroon_Activity_Logger::create_table();
		}
	}

	public static function table_exists() {
		global $wpdb;
		$table_name = $wpdb->prefix . self::TABLE_NAME;
		// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
		return $wpdb->get_var($wpdb->prepare("SHOW TABLES LIKE %s", $table_name)) === $table_name;
		// phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
	}

	private static function migrate_to_v2() {
		global $wpdb;
		$table_name = $wpdb->prefix . self::TABLE_NAME;

		if (!self::table_exists()) {
			return;
		}

		// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.DirectDatabaseQuery.SchemaChange,WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$has_changes_exists = $wpdb->get_var("SHOW COLUMNS FROM {$wpdb->prefix}neuroon_product_sync LIKE 'has_changes'");
		// phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.DirectDatabaseQuery.SchemaChange,WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		if (!$has_changes_exists) {
			// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.DirectDatabaseQuery.SchemaChange,WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			$wpdb->query("ALTER TABLE {$wpdb->prefix}neuroon_product_sync ADD COLUMN has_changes TINYINT(1) NOT NULL DEFAULT 0 COMMENT 'Product has unsynchronized changes' AFTER status");
			// phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.DirectDatabaseQuery.SchemaChange,WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.DirectDatabaseQuery.SchemaChange,WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			$wpdb->query("ALTER TABLE {$wpdb->prefix}neuroon_product_sync ADD INDEX has_changes (has_changes)");
			// phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.DirectDatabaseQuery.SchemaChange,WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		}

		// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.DirectDatabaseQuery.SchemaChange,WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$retry_count_exists = $wpdb->get_var("SHOW COLUMNS FROM {$wpdb->prefix}neuroon_product_sync LIKE 'retry_count'");
		// phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.DirectDatabaseQuery.SchemaChange,WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		if (!$retry_count_exists) {
			// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.DirectDatabaseQuery.SchemaChange,WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			$wpdb->query("ALTER TABLE {$wpdb->prefix}neuroon_product_sync ADD COLUMN retry_count INT NOT NULL DEFAULT 0 COMMENT 'Number of failed sync attempts' AFTER has_changes");
			// phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.DirectDatabaseQuery.SchemaChange,WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.DirectDatabaseQuery.SchemaChange,WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			$wpdb->query("ALTER TABLE {$wpdb->prefix}neuroon_product_sync ADD INDEX retry_count (retry_count)");
			// phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.DirectDatabaseQuery.SchemaChange,WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		}

		// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.DirectDatabaseQuery.SchemaChange,WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$last_retry_exists = $wpdb->get_var("SHOW COLUMNS FROM {$wpdb->prefix}neuroon_product_sync LIKE 'last_retry_at'");
		// phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.DirectDatabaseQuery.SchemaChange,WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		if (!$last_retry_exists) {
			// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.DirectDatabaseQuery.SchemaChange,WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			$wpdb->query("ALTER TABLE {$wpdb->prefix}neuroon_product_sync ADD COLUMN last_retry_at DATETIME NULL COMMENT 'Last failed sync retry timestamp (UTC)' AFTER retry_count");
			// phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.DirectDatabaseQuery.SchemaChange,WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		}

		// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
		$wpdb->query($wpdb->prepare(
			// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- internal admin operation, table from prefix
			"UPDATE {$wpdb->prefix}neuroon_product_sync SET status = %s, has_changes = %d WHERE status = %s",
			'SYNCED', 1, 'DRIFT'
		));
		// phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching

		// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
		$wpdb->query($wpdb->prepare(
			// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- internal admin operation, table from prefix
			"UPDATE {$wpdb->prefix}neuroon_product_sync SET status = %s WHERE status IN (%s, %s)",
			'PENDING', 'NOT_SYNCED', 'PROCESSING'
		));
		// phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching

		// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
		$wpdb->query($wpdb->prepare(
			// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- internal admin operation, table from prefix
			"UPDATE {$wpdb->prefix}neuroon_product_sync SET status = %s WHERE status = %s",
			'ERROR', 'FAILED'
		));
		// phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching

		// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
		$wpdb->query($wpdb->prepare(
			// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- internal admin operation, table from prefix
			"UPDATE {$wpdb->prefix}neuroon_product_sync SET retry_count = sync_attempts WHERE status = %s",
			'ERROR'
		));
		// phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching

		neuroon_log('Neuroon: Database migrated to v2.0.0 (state consolidation completed)');
	}

	private static function migrate_to_v3() {
		global $wpdb;
		$table_name = $wpdb->prefix . self::TABLE_NAME;

		if (!self::table_exists()) {
			return;
		}

		// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.DirectDatabaseQuery.SchemaChange,WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$column_exists = $wpdb->get_var("SHOW COLUMNS FROM {$wpdb->prefix}neuroon_product_sync LIKE 'neuroon_description'");
		// phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.DirectDatabaseQuery.SchemaChange,WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		if (!$column_exists) {
			// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.DirectDatabaseQuery.SchemaChange,WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			$wpdb->query("ALTER TABLE {$wpdb->prefix}neuroon_product_sync ADD COLUMN neuroon_description TEXT NULL COMMENT 'Custom description for semantic search (NULL = use WC description)' AFTER has_changes");
			// phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.DirectDatabaseQuery.SchemaChange,WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		}

		neuroon_log('Neuroon: Database migrated to v3.0.0 (neuroon_description column added)');
	}

	private static function migrate_to_v3_1() {
		global $wpdb;
		$table_name = $wpdb->prefix . self::TABLE_NAME;

		if (!self::table_exists()) {
			return;
		}

		$indexes = array(
			'idx_status_modified' => '(status, last_modified_at)',
			'idx_error_retry' => '(status, retry_count, last_retry_at)',
			'idx_synced_drift' => '(status, last_synced_at)'
		);

		foreach ($indexes as $index_name => $columns) {
			// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
			$index_exists = $wpdb->get_var(
				$wpdb->prepare(
					"SELECT COUNT(1) FROM INFORMATION_SCHEMA.STATISTICS WHERE table_schema = DATABASE() AND table_name = %s AND index_name = %s",
					$table_name,
					$index_name
				)
			);
			// phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
			if (!$index_exists) {
				// phpcs:disable PluginCheck.Security.DirectDB.UnescapedDBParameter,WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.DirectDatabaseQuery.SchemaChange,WordPress.DB.PreparedSQL.InterpolatedNotPrepared
				$wpdb->query("ALTER TABLE {$wpdb->prefix}neuroon_product_sync ADD INDEX $index_name $columns");
				// phpcs:enable PluginCheck.Security.DirectDB.UnescapedDBParameter,WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.DirectDatabaseQuery.SchemaChange,WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			}
		}

		neuroon_log('Neuroon: Database migrated to v3.1.0 (composite indexes added)');
	}

	private static function migrate_to_v4() {
		global $wpdb;
		$table_name = $wpdb->prefix . self::TABLE_NAME;

		if (!self::table_exists()) {
			return;
		}

		// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.DirectDatabaseQuery.SchemaChange,WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$column_exists = $wpdb->get_var("SHOW COLUMNS FROM {$wpdb->prefix}neuroon_product_sync LIKE 'parent_product_id'");
		// phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.DirectDatabaseQuery.SchemaChange,WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		if (!$column_exists) {
			// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.DirectDatabaseQuery.SchemaChange,WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			$wpdb->query("ALTER TABLE {$wpdb->prefix}neuroon_product_sync
				ADD COLUMN parent_product_id BIGINT(20) UNSIGNED NULL COMMENT 'Parent product ID for variations',
				ADD COLUMN is_variation TINYINT(1) NOT NULL DEFAULT 0 COMMENT 'Whether this is a variation',
				ADD COLUMN product_type VARCHAR(20) NULL COMMENT 'WooCommerce product type',
				ADD KEY parent_product_id (parent_product_id),
				ADD KEY is_variation (is_variation)");
			// phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.DirectDatabaseQuery.SchemaChange,WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		}

		neuroon_log('Neuroon: Database migrated to v4.0.0 (variation support added)');
	}

	private static function migrate_to_v5() {
		Neuroon_Product_Sync_DB::create_locks_table();
		neuroon_log('Neuroon: Database migrated to v5.0.0 (atomic locks table added)');
	}

	private static function migrate_to_v5_3() {
		if (!self::table_exists() || !Neuroon_Widget_Source::serves_product_families()) {
			return;
		}

		$resynced = Neuroon_Product_Sync_DB::reset_synced_products_of_types(self::OPTION_PRODUCT_TYPES);

		neuroon_log(sprintf('Neuroon: Database migrated to v5.3.0 (%d variable, variation, grouped and external products resynced for option axes)', $resynced));
	}

	private static function migrate_to_v5_1() {
		global $wpdb;
		$table_name = $wpdb->prefix . self::TABLE_NAME;

		if (!self::table_exists()) {
			return;
		}

		$index_name = 'idx_error_retry_v2';
		// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
		$index_exists = $wpdb->get_var(
			$wpdb->prepare(
				"SELECT COUNT(1) FROM INFORMATION_SCHEMA.STATISTICS
				 WHERE table_schema = DATABASE() AND table_name = %s AND index_name = %s",
				$table_name,
				$index_name
			)
		);
		// phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching

		if (!$index_exists) {
			// phpcs:disable PluginCheck.Security.DirectDB.UnescapedDBParameter,WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.DirectDatabaseQuery.SchemaChange,WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			$wpdb->query("ALTER TABLE {$wpdb->prefix}neuroon_product_sync ADD INDEX $index_name (status, retry_count, has_changes, last_retry_at)");
			// phpcs:enable PluginCheck.Security.DirectDB.UnescapedDBParameter,WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.DirectDatabaseQuery.SchemaChange,WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			neuroon_log('Neuroon: Added idx_error_retry_v2 index for optimized auto-retry queries');
		}

		neuroon_log('Neuroon: Database migrated to v5.1.0 (optimized auto-retry index)');
	}
}
