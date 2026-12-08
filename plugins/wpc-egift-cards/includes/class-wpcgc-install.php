<?php
defined( 'ABSPATH' ) || exit;

/**
 * Handles plugin activation: DB table creation and scheduled events.
 */
class Wpcgc_Install {

	/**
	 * DB version option key.
	 */
	const DB_VERSION_KEY = 'wpcgc_db_version';
	const DB_VERSION = '1.3.0';

	/**
	 * Run on plugin activation.
	 */
	public static function activate() {
		self::create_tables();
		self::schedule_events();
		update_option( self::DB_VERSION_KEY, self::DB_VERSION );
	}

	/**
	 * Check if DB needs upgrading and run migration if needed.
	 * Called on every page load via plugins_loaded — lightweight check.
	 */
	public static function maybe_upgrade() {
		$installed_version = get_option( self::DB_VERSION_KEY, '0' );

		if ( version_compare( $installed_version, self::DB_VERSION, '>=' ) ) {
			return;
		}

		wc_get_logger()->info( 'Upgrading DB from ' . $installed_version . ' to ' . self::DB_VERSION, [ 'source' => 'wpcgc' ] );

		self::create_tables();
		self::schedule_events();
		update_option( self::DB_VERSION_KEY, self::DB_VERSION );
	}

	/**
	 * Create custom tables for gift cards and transactions.
	 */
	public static function create_tables() {
		global $wpdb;

		$charset_collate = $wpdb->get_charset_collate();
		$cards_table      = $wpdb->prefix . 'wpc_gc_cards';
		$txn_table        = $wpdb->prefix . 'wpc_gc_transactions';

		$sql = "CREATE TABLE {$cards_table} (
			id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
			code VARCHAR(32) NOT NULL,
			product_id BIGINT UNSIGNED NOT NULL DEFAULT 0,
			order_id BIGINT UNSIGNED NOT NULL DEFAULT 0,
			order_item_id BIGINT UNSIGNED NOT NULL DEFAULT 0,
			initial_balance DECIMAL(10,2) NOT NULL DEFAULT 0.00,
			current_balance DECIMAL(10,2) NOT NULL DEFAULT 0.00,
			currency VARCHAR(3) NOT NULL DEFAULT '',
			status VARCHAR(20) NOT NULL DEFAULT 'active',
			sender_name VARCHAR(255) NOT NULL DEFAULT '',
			sender_email VARCHAR(255) NOT NULL DEFAULT '',
			recipient_name VARCHAR(255) NOT NULL DEFAULT '',
			recipient_email VARCHAR(255) NOT NULL DEFAULT '',
			personal_message TEXT,
			image_id BIGINT UNSIGNED DEFAULT NULL,
			individual_use TINYINT(1) NOT NULL DEFAULT 0,
			delivery_date DATETIME DEFAULT NULL,
			delivered_at DATETIME DEFAULT NULL,
			expires_at DATETIME DEFAULT NULL,
			reminder_sent_at DATETIME DEFAULT NULL,
			created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
			updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
			PRIMARY KEY (id),
			UNIQUE KEY code (code),
			KEY product_id (product_id),
			KEY order_id (order_id),
			KEY recipient_email (recipient_email),
			KEY status (status),
			KEY delivery_date (delivery_date),
			KEY expires_at (expires_at)
		) {$charset_collate};

		CREATE TABLE {$txn_table} (
			id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
			card_id BIGINT UNSIGNED NOT NULL,
			order_id BIGINT UNSIGNED DEFAULT NULL,
			type VARCHAR(20) NOT NULL DEFAULT 'debit',
			amount DECIMAL(10,2) NOT NULL DEFAULT 0.00,
			balance_after DECIMAL(10,2) NOT NULL DEFAULT 0.00,
			note TEXT,
			created_by BIGINT UNSIGNED NOT NULL DEFAULT 0,
			created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
			PRIMARY KEY (id),
			KEY card_id (card_id),
			KEY order_id (order_id),
			KEY type (type),
			KEY created_at (created_at)
		) {$charset_collate};";

		require_once ABSPATH . 'wp-admin/includes/upgrade.php';
		dbDelta( $sql );
	}

	/**
	 * Schedule cron events.
	 */
	public static function schedule_events() {
		// Scheduled delivery check — every 5 minutes
		if ( ! wp_next_scheduled( 'wpcgc_process_scheduled_deliveries' ) ) {
			wp_schedule_event( time(), 'five_minutes', 'wpcgc_process_scheduled_deliveries' );
		}

		// Expiration check — daily
		if ( ! wp_next_scheduled( 'wpcgc_check_expirations' ) ) {
			wp_schedule_event( time(), 'daily', 'wpcgc_check_expirations' );
		}

		// Reminder check — daily
		if ( ! wp_next_scheduled( 'wpcgc_check_reminders' ) ) {
			wp_schedule_event( time(), 'daily', 'wpcgc_check_reminders' );
		}

		// Analytics aggregation — daily
		if ( ! wp_next_scheduled( 'wpcgc_aggregate_analytics' ) ) {
			wp_schedule_event( time(), 'daily', 'wpcgc_aggregate_analytics' );
		}

		// Garbage collection for temp images — daily
		if ( ! wp_next_scheduled( 'wpcgc_cleanup_temp_images' ) ) {
			wp_schedule_event( time(), 'daily', 'wpcgc_cleanup_temp_images' );
		}
	}

	/**
	 * Add custom cron interval.
	 *
	 * @param array $schedules Existing schedules.
	 *
	 * @return array
	 */
	public static function cron_schedules( $schedules ) {
		if ( ! isset( $schedules['five_minutes'] ) ) {
			$schedules['five_minutes'] = [
				'interval' => 300,
				'display'  => esc_html__( 'Every 5 Minutes', 'wpc-egift-cards' ),
			];
		}

		return $schedules;
	}

	/**
	 * Get the cards table name.
	 *
	 * @return string
	 */
	public static function cards_table() {
		global $wpdb;

		return $wpdb->prefix . 'wpc_gc_cards';
	}

	/**
	 * Get the transactions table name.
	 *
	 * @return string
	 */
	public static function transactions_table() {
		global $wpdb;

		return $wpdb->prefix . 'wpc_gc_transactions';
	}
}

// Register custom cron interval
add_filter( 'cron_schedules', [ 'Wpcgc_Install', 'cron_schedules' ] );
