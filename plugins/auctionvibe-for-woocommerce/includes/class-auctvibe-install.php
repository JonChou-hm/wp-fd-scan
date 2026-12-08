<?php
/**
 * Installer class to handle database tables and schema upgrades.
 *
 * @package    AuctionVibe
 * @subpackage AuctionVibe/includes
 */

namespace Auctvibe;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class AUCTVIBE_Install {


	/**
	 * Current database schema version.
	 *
	 * Bump this whenever the schema in create_tables() changes so that
	 * maybe_upgrade() re-runs dbDelta on existing sites. dbDelta applies
	 * additive changes (new columns/indexes) without destroying data.
	 *
	 * @var string
	 */
	const DB_VERSION = '1.1.0';

	/**
	 * Run the installation routines (fires on plugin activation).
	 */
	public static function install() {
		self::create_tables();
		update_option( 'auctvibe_db_version', self::DB_VERSION );
	}

	/**
	 * Run schema upgrades on existing sites.
	 *
	 * Plugin activation hooks do NOT fire on a normal dashboard update, so this
	 * runs on every load, compares the stored schema version to DB_VERSION, and
	 * only touches the database when an upgrade is actually needed. This is what
	 * lets future releases add columns/indexes without breaking existing installs.
	 */
	public static function maybe_upgrade() {
		$installed = get_option( 'auctvibe_db_version', '0' );

		if ( version_compare( $installed, self::DB_VERSION, '<' ) ) {
			self::create_tables();
			update_option( 'auctvibe_db_version', self::DB_VERSION );
		}
	}

	/**
	 * Create or reconcile the plugin's custom tables via dbDelta.
	 */
	private static function create_tables() {
		global $wpdb;

		$table_name      = $wpdb->prefix . 'auctvibe_bids';
		$charset_collate = $wpdb->get_charset_collate();

		// The composite (product_id, bid_amount) index accelerates the hot
		// "highest bid for this auction" query used throughout the plugin.
		$sql = "CREATE TABLE $table_name (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			product_id bigint(20) unsigned NOT NULL,
			user_id bigint(20) unsigned NOT NULL,
			bid_amount decimal(10,2) NOT NULL,
			date datetime NOT NULL,
			PRIMARY KEY  (id),
			KEY product_id (product_id),
			KEY user_id (user_id),
			KEY product_bid (product_id, bid_amount)
		) $charset_collate;";

		include_once ABSPATH . 'wp-admin/includes/upgrade.php';
		dbDelta( $sql );
	}
}
