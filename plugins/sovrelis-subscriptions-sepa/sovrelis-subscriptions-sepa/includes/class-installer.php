<?php
/**
 * Installation et migration du schema de base de donnees Sovrelis SEPA.
 *
 * @package Sovrelis_Sepa_Subscriptions
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Sovrelis_Sepa_Installer {

	/**
	 * Execute a l'activation du plugin.
	 */
	public static function activate(): void {
		self::create_tables();
		self::set_default_options();
		update_option( 'sovrelis_sepa_db_version', SOVRELIS_SEPA_DB_VERSION );
	}

	/**
	 * Cree la table dediee aux abonnements (compatible HPOS, zero dependance wp_posts).
	 */
	public static function create_tables(): void {
		global $wpdb;

		$table_name      = $wpdb->prefix . 'sovrelis_subscriptions';
		$charset_collate = $wpdb->get_charset_collate();

		$sql = "CREATE TABLE {$table_name} (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			user_id bigint(20) unsigned NOT NULL,
			parent_order_id bigint(20) unsigned NOT NULL,
			product_id bigint(20) unsigned NOT NULL,
			variation_id bigint(20) unsigned NOT NULL DEFAULT 0,
			status varchar(20) NOT NULL DEFAULT 'pending',
			billing_period varchar(20) NOT NULL DEFAULT 'month',
			billing_interval smallint(5) unsigned NOT NULL DEFAULT 1,
			recurring_amount decimal(19,4) NOT NULL DEFAULT 0.0000,
			currency varchar(10) NOT NULL DEFAULT 'EUR',
			gateway_id varchar(60) NOT NULL DEFAULT 'stripe_sepa',
			payment_token_id bigint(20) unsigned NOT NULL DEFAULT 0,
			stripe_customer_id varchar(100) NOT NULL DEFAULT '',
			stripe_payment_method_id varchar(100) NOT NULL DEFAULT '',
			mandate_rum varchar(100) NOT NULL DEFAULT '',
			anchor_day tinyint(2) unsigned NOT NULL DEFAULT 0,
			trial_end_date datetime NULL DEFAULT NULL,
			next_payment_date datetime NULL DEFAULT NULL,
			last_payment_date datetime NULL DEFAULT NULL,
			end_date datetime NULL DEFAULT NULL,
			retry_count tinyint(2) unsigned NOT NULL DEFAULT 0,
			created_at datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
			updated_at datetime NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
			PRIMARY KEY  (id),
			KEY user_id (user_id),
			KEY parent_order_id (parent_order_id),
			KEY status (status),
			KEY next_payment_date (next_payment_date)
		) {$charset_collate};";

		require_once ABSPATH . 'wp-admin/includes/upgrade.php';
		dbDelta( $sql );
	}

	/**
	 * Initialise les options par defaut sans ecraser une configuration existante.
	 */
	private static function set_default_options(): void {
		$defaults = array(
			'sovrelis_sepa_restrict_onetime_sepa' => 'yes',
			'sovrelis_sepa_block_mixed_cart'      => 'yes',
			'sovrelis_sepa_mandate_notice' => 'By placing this order, you authorize recurring SEPA Direct Debit payments according to your subscription billing schedule.',
		);

		foreach ( $defaults as $key => $value ) {
			if ( false === get_option( $key ) ) {
				add_option( $key, $value );
			}
		}
	}
}