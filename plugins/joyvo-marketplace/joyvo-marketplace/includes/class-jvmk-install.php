<?php
/**
 * Tables, the seller role and the dashboard page.
 *
 * @package JoyvoMarketplace
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Install / upgrade.
 */
class JVMK_Install {

	const DB_VERSION = '1';

	/**
	 * Activation: tables, role, pages, rewrite rules.
	 */
	public static function activate() {
		self::create_tables();
		self::add_role();
		self::create_pages();
		JVMK_Store::add_rewrite();
		flush_rewrite_rules();
		update_option( 'jvmk_db_version', self::DB_VERSION );
	}

	/**
	 * Deactivation: forget the rewrite rules (data is kept until uninstall).
	 */
	public static function deactivate() {
		flush_rewrite_rules();
	}

	/**
	 * Re-run table creation after an update.
	 */
	public static function maybe_upgrade() {
		if ( get_option( 'jvmk_db_version' ) !== self::DB_VERSION ) {
			self::create_tables();
			self::add_role();
			update_option( 'jvmk_db_version', self::DB_VERSION );
		}
	}

	/**
	 * Ledger (one row per vendor line of an order) and withdrawals.
	 */
	public static function create_tables() {
		global $wpdb;
		$charset = $wpdb->get_charset_collate();
		require_once ABSPATH . 'wp-admin/includes/upgrade.php';
		dbDelta(
			"CREATE TABLE {$wpdb->prefix}jvmk_ledger (
				id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
				vendor_id BIGINT UNSIGNED NOT NULL,
				order_id BIGINT UNSIGNED NOT NULL,
				item_id BIGINT UNSIGNED NOT NULL,
				gross DECIMAL(19,4) NOT NULL DEFAULT 0,
				commission DECIMAL(19,4) NOT NULL DEFAULT 0,
				net DECIMAL(19,4) NOT NULL DEFAULT 0,
				rate DECIMAL(6,3) NOT NULL DEFAULT 0,
				status VARCHAR(20) NOT NULL DEFAULT 'pending',
				created_at DATETIME NOT NULL,
				available_at DATETIME NULL,
				PRIMARY KEY  (id),
				UNIQUE KEY item (item_id),
				KEY vendor (vendor_id, status),
				KEY order_id (order_id)
			) $charset;"
		);
		dbDelta(
			"CREATE TABLE {$wpdb->prefix}jvmk_withdrawals (
				id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
				vendor_id BIGINT UNSIGNED NOT NULL,
				amount DECIMAL(19,4) NOT NULL DEFAULT 0,
				method VARCHAR(40) NOT NULL DEFAULT '',
				details TEXT NULL,
				status VARCHAR(20) NOT NULL DEFAULT 'pending',
				note TEXT NULL,
				created_at DATETIME NOT NULL,
				updated_at DATETIME NULL,
				PRIMARY KEY  (id),
				KEY vendor (vendor_id, status)
			) $charset;"
		);
	}

	/**
	 * The seller role: a customer who may also manage their own products.
	 */
	public static function add_role() {
		add_role(
			JVMK_ROLE,
			__( 'Marketplace seller', 'joyvo-marketplace' ),
			array(
				'read'         => true,
				'upload_files' => true,
			)
		);
	}

	/**
	 * The seller dashboard page (shortcode).
	 */
	public static function create_pages() {
		$page_id = (int) get_option( 'jvmk_dashboard_page' );
		if ( $page_id && get_post( $page_id ) ) {
			return;
		}
		$page_id = wp_insert_post(
			array(
				'post_title'   => __( 'Seller dashboard', 'joyvo-marketplace' ),
				'post_name'    => 'seller-dashboard',
				'post_status'  => 'publish',
				'post_type'    => 'page',
				'post_content' => '[jvmk_seller_dashboard]',
			)
		);
		if ( $page_id && ! is_wp_error( $page_id ) ) {
			update_option( 'jvmk_dashboard_page', (int) $page_id );
		}
	}
}
