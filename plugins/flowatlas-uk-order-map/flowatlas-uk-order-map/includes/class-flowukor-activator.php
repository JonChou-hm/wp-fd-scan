<?php
/**
 * Plugin activator: creates zero-PII local tables and default options.
 *
 * @package FlowAtlas_UK_Order_Map
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Handles plugin activation and database schema setup.
 */
class Flowukor_Activator {

	/**
	 * Create the tables when the recorded schema version is out of date.
	 *
	 * Activation only fires once, so this also covers version upgrades and the
	 * other sites of a multisite network.
	 */
	public static function maybe_upgrade() {
		if ( FLOWUKOR_VERSION !== get_option( 'flowukor_db_version' ) ) {
			self::activate();
		}
	}

	/**
	 * Run on plugin activation.
	 */
	public static function activate() {
		global $wpdb;

		require_once ABSPATH . 'wp-admin/includes/upgrade.php';

		$charset_collate = $wpdb->get_charset_collate();
		$stats_table     = $wpdb->prefix . 'flowukor_district_stats';
		$campaigns_table = $wpdb->prefix . 'flowukor_campaigns';

		// Zero-PII aggregated UK postcode district statistics table.
		$sql_stats = "CREATE TABLE {$stats_table} (
			period_days SMALLINT UNSIGNED NOT NULL DEFAULT 90,
			outward_district VARCHAR(8) NOT NULL,
			order_count INT UNSIGNED NOT NULL DEFAULT 0,
			revenue_gbp DECIMAL(12,2) NOT NULL DEFAULT 0.00,
			unique_customers INT UNSIGNED NOT NULL DEFAULT 0,
			synced_at DATETIME NOT NULL,
			PRIMARY KEY  (period_days, outward_district)
		) {$charset_collate};";

		// Ad postcode campaign lift tracking table.
		$sql_campaigns = "CREATE TABLE {$campaigns_table} (
			id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
			name VARCHAR(120) NOT NULL,
			channel VARCHAR(20) NOT NULL DEFAULT 'meta',
			postcodes_json TEXT NOT NULL,
			baseline_orders INT UNSIGNED NOT NULL DEFAULT 0,
			baseline_rev_gbp DECIMAL(12,2) NOT NULL DEFAULT 0.00,
			started_at DATETIME NOT NULL,
			status VARCHAR(20) NOT NULL DEFAULT 'active',
			PRIMARY KEY  (id)
		) {$charset_collate};";

		dbDelta( $sql_stats );
		dbDelta( $sql_campaigns );

		update_option( 'flowukor_db_version', FLOWUKOR_VERSION, false );
	}
}
