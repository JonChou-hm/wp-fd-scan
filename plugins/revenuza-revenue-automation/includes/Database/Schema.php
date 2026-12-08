<?php
/**
 * Database schema definitions.
 *
 * @package Revenuza\RevenueAutomation
 */

namespace Revenuza\RevenueAutomation\Database;

defined( 'ABSPATH' ) || exit;

/**
 * Class Schema
 */
final class Schema {

	/**
	 * Get all table creation SQL statements keyed by table suffix.
	 *
	 * @return array<string, string>
	 */
	public static function get_tables(): array {
		global $wpdb;

		$charset_collate = method_exists( $wpdb, 'get_charset_collate' ) ? $wpdb->get_charset_collate() : '';

		return array(
			'messages'        => "CREATE TABLE {$wpdb->prefix}revenuza_messages (
				id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
				order_id bigint(20) unsigned DEFAULT NULL,
				customer_id bigint(20) unsigned DEFAULT NULL,
				automation_id bigint(20) unsigned DEFAULT NULL,
				cart_id bigint(20) unsigned DEFAULT NULL,
				phone varchar(30) NOT NULL DEFAULT '',
				template_name varchar(191) NOT NULL DEFAULT '',
				template_language varchar(20) NOT NULL DEFAULT '',
				message_type varchar(50) NOT NULL DEFAULT '',
				meta_message_id varchar(191) DEFAULT NULL,
				status varchar(30) NOT NULL DEFAULT 'queued',
				error_code varchar(100) DEFAULT NULL,
				error_message text DEFAULT NULL,
				sent_at datetime DEFAULT NULL,
				delivered_at datetime DEFAULT NULL,
				read_at datetime DEFAULT NULL,
				created_at datetime NOT NULL,
				updated_at datetime NOT NULL,
				PRIMARY KEY  (id),
				KEY order_id (order_id),
				KEY customer_id (customer_id),
				KEY automation_id (automation_id),
				KEY cart_id (cart_id),
				KEY status (status),
				KEY message_type (message_type),
				KEY created_at (created_at)
			) {$charset_collate};",
			'abandoned_carts' => "CREATE TABLE {$wpdb->prefix}revenuza_abandoned_carts (
				id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
				session_id varchar(191) NOT NULL DEFAULT '',
				customer_id bigint(20) unsigned DEFAULT NULL,
				email varchar(191) NOT NULL DEFAULT '',
				phone varchar(30) NOT NULL DEFAULT '',
				cart_hash varchar(191) NOT NULL DEFAULT '',
				cart_data longtext DEFAULT NULL,
				cart_total decimal(19,4) NOT NULL DEFAULT 0.0000,
				currency varchar(10) NOT NULL DEFAULT '',
				status varchar(30) NOT NULL DEFAULT 'active',
				consent varchar(20) NOT NULL DEFAULT 'no',
				consented_at datetime DEFAULT NULL,
				recovery_token varchar(191) DEFAULT NULL,
				recovered_order_id bigint(20) unsigned DEFAULT NULL,
				abandoned_at datetime DEFAULT NULL,
				recovered_at datetime DEFAULT NULL,
				expires_at datetime DEFAULT NULL,
				created_at datetime NOT NULL,
				updated_at datetime NOT NULL,
				PRIMARY KEY  (id),
				UNIQUE KEY recovery_token (recovery_token),
				KEY session_id (session_id),
				KEY customer_id (customer_id),
				KEY status (status),
				KEY abandoned_at (abandoned_at)
			) {$charset_collate};",
			'automations'     => "CREATE TABLE {$wpdb->prefix}revenuza_automations (
				id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
				name varchar(191) NOT NULL DEFAULT '',
				trigger_type varchar(50) NOT NULL DEFAULT '',
				conditions longtext DEFAULT NULL,
				actions longtext DEFAULT NULL,
				status varchar(20) NOT NULL DEFAULT 'draft',
				created_at datetime NOT NULL,
				updated_at datetime NOT NULL,
				PRIMARY KEY  (id),
				KEY trigger_type (trigger_type),
				KEY status (status)
			) {$charset_collate};",
			'automation_logs' => "CREATE TABLE {$wpdb->prefix}revenuza_automation_logs (
				id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
				automation_id bigint(20) unsigned NOT NULL DEFAULT 0,
				order_id bigint(20) unsigned DEFAULT NULL,
				cart_id bigint(20) unsigned DEFAULT NULL,
				customer_id bigint(20) unsigned DEFAULT NULL,
				action_type varchar(50) NOT NULL DEFAULT '',
				status varchar(30) NOT NULL DEFAULT '',
				message_id bigint(20) unsigned DEFAULT NULL,
				error_message text DEFAULT NULL,
				executed_at datetime DEFAULT NULL,
				created_at datetime NOT NULL,
				PRIMARY KEY  (id),
				KEY automation_id (automation_id),
				KEY order_id (order_id),
				KEY cart_id (cart_id),
				KEY customer_id (customer_id),
				KEY status (status),
				KEY executed_at (executed_at)
			) {$charset_collate};",
			'templates'       => "CREATE TABLE {$wpdb->prefix}revenuza_templates (
				id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
				waba_id varchar(60) NOT NULL DEFAULT '',
				template_name varchar(100) NOT NULL DEFAULT '',
				language varchar(20) NOT NULL DEFAULT '',
				category varchar(50) NOT NULL DEFAULT '',
				status varchar(30) NOT NULL DEFAULT 'draft',
				variables longtext DEFAULT NULL,
				created_at datetime NOT NULL,
				updated_at datetime NOT NULL,
				PRIMARY KEY  (id),
				UNIQUE KEY template_name_language_waba (template_name, language, waba_id),
				KEY status (status),
				KEY category (category),
				KEY waba_id (waba_id)
			) {$charset_collate};",
			'revenue'         => "CREATE TABLE {$wpdb->prefix}revenuza_revenue (
				id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
				order_id bigint(20) unsigned NOT NULL DEFAULT 0,
				customer_id bigint(20) unsigned DEFAULT NULL,
				automation_id bigint(20) unsigned DEFAULT NULL,
				message_id bigint(20) unsigned DEFAULT NULL,
				cart_id bigint(20) unsigned DEFAULT NULL,
				order_total decimal(19,4) NOT NULL DEFAULT 0.0000,
				currency varchar(10) NOT NULL DEFAULT '',
				attribution_type varchar(50) NOT NULL DEFAULT '',
				attributed_at datetime NOT NULL,
				created_at datetime NOT NULL,
				PRIMARY KEY  (id),
				KEY order_id (order_id),
				KEY customer_id (customer_id),
				KEY automation_id (automation_id),
				KEY message_id (message_id),
				KEY cart_id (cart_id),
				KEY attribution_type (attribution_type),
				KEY attributed_at (attributed_at)
			) {$charset_collate};",
			'cod_verifications' => "CREATE TABLE {$wpdb->prefix}revenuza_cod_verifications (
				id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
				order_id bigint(20) unsigned NOT NULL,
				customer_id bigint(20) unsigned DEFAULT NULL,
				phone varchar(30) NOT NULL DEFAULT '',
				status varchar(30) NOT NULL DEFAULT 'pending',
				token varchar(191) DEFAULT NULL,
				verification_action varchar(30) DEFAULT NULL,
				sent_at datetime DEFAULT NULL,
				responded_at datetime DEFAULT NULL,
				expires_at datetime DEFAULT NULL,
				reminder_count int(10) unsigned NOT NULL DEFAULT 0,
				created_at datetime NOT NULL,
				updated_at datetime NOT NULL,
				PRIMARY KEY  (id),
				UNIQUE KEY token (token),
				KEY order_id (order_id),
				KEY status (status),
				KEY expires_at (expires_at)
			) {$charset_collate};",
			'campaigns'       => "CREATE TABLE {$wpdb->prefix}revenuza_campaigns (
				id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
				name varchar(191) NOT NULL DEFAULT '',
				template_id bigint(20) unsigned NOT NULL DEFAULT 0,
				segment_filters longtext DEFAULT NULL,
				coupon_config longtext DEFAULT NULL,
				status varchar(30) NOT NULL DEFAULT 'draft',
				last_customer_id bigint(20) unsigned NOT NULL DEFAULT 0,
				scheduled_at datetime DEFAULT NULL,
				started_at datetime DEFAULT NULL,
				completed_at datetime DEFAULT NULL,
				created_at datetime NOT NULL,
				updated_at datetime NOT NULL,
				PRIMARY KEY  (id),
				KEY status (status),
				KEY scheduled_at (scheduled_at)
			) {$charset_collate};",
		);
	}

	/**
	 * Get fully qualified table names keyed by suffix.
	 *
	 * @return array<string, string>
	 */
	public static function get_table_names(): array {
		global $wpdb;

		$names = array();

		foreach ( array_keys( self::get_tables() ) as $suffix ) {
			$names[ $suffix ] = $wpdb->prefix . 'revenuza_' . $suffix;
		}

		return $names;
	}

	/**
	 * Get a single table name.
	 *
	 * @param string $suffix Table suffix without prefix.
	 * @return string
	 */
	public static function get_table_name( string $suffix ): string {
		global $wpdb;

		return $wpdb->prefix . 'revenuza_' . $suffix;
	}
}
