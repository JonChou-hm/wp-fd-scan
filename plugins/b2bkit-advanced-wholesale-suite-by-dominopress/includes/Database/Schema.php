<?php
/**
 * Database Schema
 *
 * @package B2BKit\Database
 */

namespace B2BKit\Database;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Schema {

	/**
	 * Initialize schema hooks.
	 */
	public function init() {
		// Future: Handle schema updates if version changes.
	}

	/**
	 * Install database tables.
	 */
	public function install_tables() {
		global $wpdb;

		$charset_collate = $wpdb->get_charset_collate();

		$sql = "";

		// Companies Table
		$table_companies = $wpdb->prefix . 'b2bkit_companies';
		$sql .= "CREATE TABLE {$table_companies} (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			name varchar(255) NOT NULL,
			legal_name varchar(255) DEFAULT '' NOT NULL,
			registration_number varchar(100) DEFAULT '' NOT NULL,
			tax_id varchar(100) DEFAULT '' NOT NULL,
			status varchar(50) DEFAULT 'active' NOT NULL,
			created_at datetime DEFAULT CURRENT_TIMESTAMP NOT NULL,
			PRIMARY KEY  (id)
		) $charset_collate;\n";

		// Company Users Table
		$table_company_users = $wpdb->prefix . 'b2bkit_company_users';
		$sql .= "CREATE TABLE {$table_company_users} (
			company_id bigint(20) unsigned NOT NULL,
			user_id bigint(20) unsigned NOT NULL,
			role varchar(100) DEFAULT '' NOT NULL,
			PRIMARY KEY  (company_id, user_id),
			KEY user_id (user_id)
		) $charset_collate;\n";

		// Customer Groups Table
		$table_groups = $wpdb->prefix . 'b2bkit_customer_groups';
		$sql .= "CREATE TABLE {$table_groups} (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			name varchar(255) NOT NULL,
			description text,
			PRIMARY KEY  (id)
		) $charset_collate;\n";

		// Rules Table
		$table_rules = $wpdb->prefix . 'b2bkit_rules';
		$sql .= "CREATE TABLE {$table_rules} (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			name varchar(255) NOT NULL,
			type varchar(50) NOT NULL, /* e.g., 'pricing', 'visibility' */
			priority int(11) DEFAULT 10 NOT NULL,
			status varchar(50) DEFAULT 'active' NOT NULL,
			start_date datetime,
			end_date datetime,
			created_at datetime DEFAULT CURRENT_TIMESTAMP NOT NULL,
			PRIMARY KEY  (id)
		) $charset_collate;\n";

		// Rule Conditions Table
		$table_rule_conditions = $wpdb->prefix . 'b2bkit_rule_conditions';
		$sql .= "CREATE TABLE {$table_rule_conditions} (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			rule_id bigint(20) unsigned NOT NULL,
			type varchar(100) NOT NULL, /* e.g., 'customer_group', 'cart_subtotal' */
			operator varchar(50) NOT NULL, /* e.g., 'equals', 'greater_than' */
			value text NOT NULL,
			PRIMARY KEY  (id),
			KEY rule_id (rule_id)
		) $charset_collate;\n";

		// Rule Actions Table
		$table_rule_actions = $wpdb->prefix . 'b2bkit_rule_actions';
		$sql .= "CREATE TABLE {$table_rule_actions} (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			rule_id bigint(20) unsigned NOT NULL,
			type varchar(100) NOT NULL, /* e.g., 'set_discount', 'hide_product' */
			value text NOT NULL,
			PRIMARY KEY  (id),
			KEY rule_id (rule_id)
		) $charset_collate;\n";

		// Price Lists Table
		$table_price_lists = $wpdb->prefix . 'b2bkit_price_lists';
		$sql .= "CREATE TABLE {$table_price_lists} (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			name varchar(255) NOT NULL,
			currency varchar(10) DEFAULT '' NOT NULL,
			status varchar(50) DEFAULT 'active' NOT NULL,
			PRIMARY KEY  (id)
		) $charset_collate;\n";

		// Price List Items Table
		$table_price_list_items = $wpdb->prefix . 'b2bkit_price_list_items';
		$sql .= "CREATE TABLE {$table_price_list_items} (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			price_list_id bigint(20) unsigned NOT NULL,
			product_id bigint(20) unsigned NOT NULL,
			variation_id bigint(20) unsigned DEFAULT 0 NOT NULL,
			price decimal(19,4) NOT NULL,
			min_qty int(11) DEFAULT 1 NOT NULL,
			max_qty int(11),
			PRIMARY KEY  (id),
			KEY price_list_id (price_list_id),
			KEY product_id (product_id)
		) $charset_collate;\n";

		// Contracts Table
		$table_contracts = $wpdb->prefix . 'b2bkit_contracts';
		$sql .= "CREATE TABLE {$table_contracts} (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			company_id bigint(20) unsigned NOT NULL,
			start_date datetime NOT NULL,
			end_date datetime NOT NULL,
			status varchar(50) DEFAULT 'active' NOT NULL,
			PRIMARY KEY  (id),
			KEY company_id (company_id)
		) $charset_collate;\n";

		// Quotes Table
		$table_quotes = $wpdb->prefix . 'b2bkit_quotes';
		$sql .= "CREATE TABLE {$table_quotes} (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			user_id bigint(20) unsigned NOT NULL,
			company_id bigint(20) unsigned NOT NULL,
			status varchar(50) DEFAULT 'draft' NOT NULL,
			total decimal(19,4) NOT NULL,
			created_at datetime DEFAULT CURRENT_TIMESTAMP NOT NULL,
			PRIMARY KEY  (id)
		) $charset_collate;\n";

		// Quote Items Table
		$table_quote_items = $wpdb->prefix . 'b2bkit_quote_items';
		$sql .= "CREATE TABLE {$table_quote_items} (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			quote_id bigint(20) unsigned NOT NULL,
			product_id bigint(20) unsigned NOT NULL,
			quantity int(11) NOT NULL,
			target_price decimal(19,4) NOT NULL,
			PRIMARY KEY  (id),
			KEY quote_id (quote_id)
		) $charset_collate;\n";

		// Approvals Table
		$table_approvals = $wpdb->prefix . 'b2bkit_approvals';
		$sql .= "CREATE TABLE {$table_approvals} (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			order_id bigint(20) unsigned NOT NULL,
			company_id bigint(20) unsigned NOT NULL,
			status varchar(50) DEFAULT 'pending' NOT NULL,
			created_at datetime DEFAULT CURRENT_TIMESTAMP NOT NULL,
			PRIMARY KEY  (id)
		) $charset_collate;\n";

		// Credit Accounts Table
		$table_credit = $wpdb->prefix . 'b2bkit_credit_accounts';
		$sql .= "CREATE TABLE {$table_credit} (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			company_id bigint(20) unsigned NOT NULL,
			credit_limit decimal(19,4) NOT NULL,
			balance decimal(19,4) DEFAULT 0 NOT NULL,
			status varchar(50) DEFAULT 'active' NOT NULL,
			PRIMARY KEY  (id),
			KEY company_id (company_id)
		) $charset_collate;\n";

		// Credit Transactions Table
		$table_credit_tx = $wpdb->prefix . 'b2bkit_credit_transactions';
		$sql .= "CREATE TABLE {$table_credit_tx} (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			account_id bigint(20) unsigned NOT NULL,
			type varchar(50) NOT NULL,
			amount decimal(19,4) NOT NULL,
			reference varchar(255) NOT NULL,
			created_at datetime DEFAULT CURRENT_TIMESTAMP NOT NULL,
			PRIMARY KEY  (id),
			KEY account_id (account_id)
		) $charset_collate;\n";

		// Invoices Table
		$table_invoices = $wpdb->prefix . 'b2bkit_invoices';
		$sql .= "CREATE TABLE {$table_invoices} (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			order_id bigint(20) unsigned NOT NULL,
			company_id bigint(20) unsigned NOT NULL,
			amount decimal(19,4) NOT NULL,
			paid decimal(19,4) DEFAULT 0 NOT NULL,
			due_date datetime NOT NULL,
			status varchar(50) DEFAULT 'unpaid' NOT NULL,
			PRIMARY KEY  (id)
		) $charset_collate;\n";

		// Messages Table
		$table_messages = $wpdb->prefix . 'b2bkit_messages';
		$sql .= "CREATE TABLE {$table_messages} (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			quote_id bigint(20) unsigned DEFAULT 0 NOT NULL,
			order_id bigint(20) unsigned DEFAULT 0 NOT NULL,
			sender_id bigint(20) unsigned NOT NULL,
			message text NOT NULL,
			created_at datetime DEFAULT CURRENT_TIMESTAMP NOT NULL,
			PRIMARY KEY  (id),
			KEY quote_id (quote_id)
		) $charset_collate;\n";

		require_once ABSPATH . 'wp-admin/includes/upgrade.php';
		dbDelta( $sql );
	}
}
