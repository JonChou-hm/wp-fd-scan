<?php
/**
 * Database schema definitions.
 *
 * @package NXT_Affiliate
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class NXTAF_DB_Schema
 */
class NXTAF_DB_Schema {


	/**
	 * Get dbDelta-compatible schema SQL keyed by table name.
	 *
	 * @return array<string, string>
	 */
	public static function get_schema_map() {
		global $wpdb;

		$charset_collate = $wpdb->get_charset_collate();

		return array(
			$wpdb->prefix . 'nxtaf_applications'    => self::get_applications_schema( $wpdb->prefix . 'nxtaf_applications', $charset_collate ),
			$wpdb->prefix . 'nxtaf_affiliates'      => self::get_affiliates_schema( $wpdb->prefix . 'nxtaf_affiliates', $charset_collate ),
			$wpdb->prefix . 'nxtaf_coupon_mappings' => self::get_coupon_mappings_schema( $wpdb->prefix . 'nxtaf_coupon_mappings', $charset_collate ),
			$wpdb->prefix . 'nxtaf_tracking'        => self::get_tracking_schema( $wpdb->prefix . 'nxtaf_tracking', $charset_collate ),
			$wpdb->prefix . 'nxtaf_commissions'     => self::get_commissions_schema( $wpdb->prefix . 'nxtaf_commissions', $charset_collate ),
			$wpdb->prefix . 'nxtaf_payments'        => self::get_payments_schema( $wpdb->prefix . 'nxtaf_payments', $charset_collate ),
			$wpdb->prefix . 'nxtaf_payment_items'   => self::get_payment_items_schema( $wpdb->prefix . 'nxtaf_payment_items', $charset_collate ),
			$wpdb->prefix . 'nxtaf_notifications'   => self::get_notifications_schema( $wpdb->prefix . 'nxtaf_notifications', $charset_collate ),
		);
	}

	/**
	 * Get dbDelta-compatible schema SQL.
	 *
	 * @return string[]
	 */
	public static function get_schema_sql() {
		return array_values( self::get_schema_map() );
	}

	/**
	 * Get the applications table schema.
	 *
	 * @param  string $table_name      Table name.
	 * @param  string $charset_collate Charset and collate clause.
	 * @return string
	 */
	protected static function get_applications_schema( $table_name, $charset_collate ) {
		return "CREATE TABLE {$table_name} (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			application_number varchar(50) NOT NULL,
			status varchar(50) NOT NULL DEFAULT 'pending',
			applied_date datetime NOT NULL,
			full_name varchar(190) NOT NULL,
			email varchar(190) NOT NULL,
			username varchar(190) NOT NULL DEFAULT '',
			gender varchar(50) NOT NULL,
			phone_number varchar(50) NOT NULL DEFAULT '',
			whatsapp_number varchar(50) NOT NULL DEFAULT '',
			website_profile_url text NULL,
			address_line_1 varchar(190) NOT NULL DEFAULT '',
			address_line_2 varchar(190) NOT NULL DEFAULT '',
			town_city varchar(190) NOT NULL DEFAULT '',
			state_county varchar(190) NOT NULL,
			country_region varchar(190) NOT NULL,
			postcode_zip varchar(50) NOT NULL DEFAULT '',
			promotion_data_json longtext NOT NULL,
			custom_data_json longtext NOT NULL,
			admin_notes longtext NULL,
			status_reason longtext NULL,
			status_changed_by bigint(20) unsigned NOT NULL DEFAULT 0,
			status_changed_at datetime NULL,
			status_history_json longtext NULL,
			ip_address varchar(100) NOT NULL DEFAULT '',
			user_agent text NULL,
			created_at datetime NOT NULL,
			updated_at datetime NOT NULL,
			PRIMARY KEY  (id),
			UNIQUE KEY application_number (application_number),
			UNIQUE KEY application_email_unique (email),
			KEY status (status),
			KEY status_applied_date_id (status, applied_date, id),
			KEY applied_date (applied_date),
			KEY created_at (created_at)
		) {$charset_collate};";
	}

	/**
	 * Get required columns for schema repair checks.
	 *
	 * @return array<string, string[]>
	 */
	public static function get_required_columns_map() {
		global $wpdb;

		return array(
			$wpdb->prefix . 'nxtaf_applications' => array(
				'status_reason',
				'status_changed_by',
				'status_changed_at',
				'status_history_json',
			),
		);
	}

	/**
	 * Get the affiliates table schema.
	 *
	 * @param  string $table_name      Table name.
	 * @param  string $charset_collate Charset and collate clause.
	 * @return string
	 */
	protected static function get_affiliates_schema( $table_name, $charset_collate ) {
		return "CREATE TABLE {$table_name} (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			affiliate_number varchar(50) NOT NULL,
			application_id bigint(20) unsigned NOT NULL DEFAULT 0,
			wp_user_id bigint(20) unsigned NOT NULL DEFAULT 0,
			source_type varchar(50) NOT NULL DEFAULT 'application',
			referral_code varchar(50) NOT NULL,
			full_name varchar(190) NOT NULL,
			email varchar(190) NOT NULL,
			username varchar(190) NOT NULL DEFAULT '',
			gender varchar(50) NOT NULL DEFAULT '',
			website_profile_url text NULL,
			phone_number varchar(50) NOT NULL DEFAULT '',
			whatsapp_number varchar(50) NOT NULL DEFAULT '',
			address_line_1 varchar(190) NOT NULL DEFAULT '',
			address_line_2 varchar(190) NOT NULL DEFAULT '',
			town_city varchar(190) NOT NULL DEFAULT '',
			state_county varchar(190) NOT NULL DEFAULT '',
			country_region varchar(190) NOT NULL DEFAULT '',
			postcode_zip varchar(50) NOT NULL DEFAULT '',
			affiliate_status varchar(50) NOT NULL DEFAULT 'active',
			portal_status varchar(50) NOT NULL DEFAULT 'pending',
			preferred_payment_method varchar(50) NOT NULL DEFAULT '',
			payout_paypal_email varchar(190) NOT NULL DEFAULT '',
			payout_upi_id varchar(190) NOT NULL DEFAULT '',
			payout_bank_account_name varchar(190) NOT NULL DEFAULT '',
			payout_bank_account_number varchar(190) NOT NULL DEFAULT '',
			payout_bank_name varchar(190) NOT NULL DEFAULT '',
			payout_bank_ifsc_code varchar(50) NOT NULL DEFAULT '',
			notes longtext NULL,
			custom_data_json longtext NOT NULL,
			approved_by bigint(20) unsigned NOT NULL DEFAULT 0,
			approved_at datetime NULL,
			last_login_at datetime NULL,
			is_trashed tinyint(1) NOT NULL DEFAULT 0,
			trashed_by bigint(20) unsigned NOT NULL DEFAULT 0,
			trashed_at datetime NULL,
			created_at datetime NOT NULL,
			updated_at datetime NOT NULL,
			PRIMARY KEY  (id),
			UNIQUE KEY affiliate_number (affiliate_number),
			UNIQUE KEY referral_code (referral_code),
			UNIQUE KEY email (email),
			KEY application_id (application_id),
			KEY wp_user_id (wp_user_id),
			KEY wp_user_id_trashed (wp_user_id, is_trashed),
			KEY source_type (source_type),
			KEY username (username),
			KEY affiliate_status (affiliate_status),
			KEY portal_status (portal_status),
			KEY preferred_payment_method (preferred_payment_method),
			KEY is_trashed (is_trashed),
			KEY trashed_affiliate_status_created_id (is_trashed, affiliate_status, created_at, id),
			KEY trashed_portal_status_created_id (is_trashed, portal_status, created_at, id),
			KEY created_at (created_at)
		) {$charset_collate};";
	}

	/**
	 * Get the coupon mappings table schema.
	 *
	 * @param  string $table_name      Table name.
	 * @param  string $charset_collate Charset and collate clause.
	 * @return string
	 */
	protected static function get_coupon_mappings_schema( $table_name, $charset_collate ) {
		return "CREATE TABLE {$table_name} (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			mapping_number varchar(50) NOT NULL,
			affiliate_id bigint(20) unsigned NOT NULL DEFAULT 0,
			coupon_id bigint(20) unsigned NOT NULL DEFAULT 0,
			template_id bigint(20) unsigned NOT NULL DEFAULT 0,
			coupon_code_snapshot varchar(190) NOT NULL,
			mapping_status varchar(50) NOT NULL DEFAULT 'active',
			coupon_status_snapshot varchar(50) NOT NULL DEFAULT 'valid',
			priority int NOT NULL DEFAULT 0,
			auto_generated tinyint(1) NOT NULL DEFAULT 0,
			valid_from datetime NULL,
			valid_to datetime NULL,
			override_commission_json longtext NOT NULL,
			product_scope_json longtext NOT NULL,
			notes longtext NULL,
			meta_json longtext NOT NULL,
			created_by bigint(20) unsigned NOT NULL DEFAULT 0,
			updated_by bigint(20) unsigned NOT NULL DEFAULT 0,
			last_synced_at datetime NULL,
			created_at datetime NOT NULL,
			updated_at datetime NOT NULL,
			PRIMARY KEY  (id),
			UNIQUE KEY mapping_number (mapping_number),
			UNIQUE KEY coupon_id (coupon_id),
			KEY affiliate_id (affiliate_id),
			KEY affiliate_mapping_status_created_id (affiliate_id, mapping_status, created_at, id),
			KEY template_id (template_id),
			KEY mapping_status (mapping_status),
			KEY mapping_status_created_id (mapping_status, created_at, id),
			KEY coupon_status_snapshot (coupon_status_snapshot),
			KEY priority (priority),
			KEY auto_generated (auto_generated),
			KEY created_at (created_at),
			KEY updated_at (updated_at),
			KEY last_synced_at (last_synced_at)
		) {$charset_collate};";
	}

	/**
	 * Get the tracking table schema.
	 *
	 * @param  string $table_name      Table name.
	 * @param  string $charset_collate Charset and collate clause.
	 * @return string
	 */
	protected static function get_tracking_schema( $table_name, $charset_collate ) {
		return "CREATE TABLE {$table_name} (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			tracking_number varchar(50) NOT NULL,
			affiliate_id bigint(20) unsigned NOT NULL DEFAULT 0,
			order_id bigint(20) unsigned NOT NULL DEFAULT 0,
			customer_id bigint(20) unsigned NULL DEFAULT NULL,
			customer_email varchar(190) NOT NULL DEFAULT '',
			source_type varchar(50) NOT NULL DEFAULT 'coupon',
			source_value varchar(190) NOT NULL DEFAULT '',
			referral_code_snapshot varchar(190) NOT NULL DEFAULT '',
			coupon_id bigint(20) unsigned NOT NULL DEFAULT 0,
			coupon_code_snapshot varchar(190) NOT NULL DEFAULT '',
			campaign_id bigint(20) unsigned NULL DEFAULT NULL,
			status varchar(50) NOT NULL DEFAULT 'tracked',
			reason_code varchar(100) NOT NULL DEFAULT '',
			matched_coupon_count int NOT NULL DEFAULT 0,
			matched_affiliate_count int NOT NULL DEFAULT 0,
			attribution_mode varchar(50) NOT NULL DEFAULT '',
			is_multi_coupon tinyint(1) NOT NULL DEFAULT 0,
			is_multi_affiliate tinyint(1) NOT NULL DEFAULT 0,
			winner_count int NOT NULL DEFAULT 0,
			attribution_group_key varchar(190) NOT NULL DEFAULT '',
			notes longtext NULL,
			meta_json longtext NOT NULL,
			created_at datetime NOT NULL,
			updated_at datetime NOT NULL,
			PRIMARY KEY  (id),
			UNIQUE KEY tracking_number (tracking_number),
			KEY affiliate_id (affiliate_id),
			KEY order_id (order_id),
			KEY customer_id (customer_id),
			KEY source_type (source_type),
			KEY coupon_id (coupon_id),
			KEY status (status),
			KEY reason_code (reason_code),
			KEY order_id_source_type (order_id, source_type),
			KEY source_status_created_id (source_type, status, created_at, id),
			KEY affiliate_status_coupon_created_id (affiliate_id, status, coupon_id, created_at),
			KEY attribution_mode (attribution_mode),
			KEY is_multi_coupon (is_multi_coupon),
			KEY is_multi_affiliate (is_multi_affiliate),
			KEY attribution_group_key (attribution_group_key),
			KEY order_coupon_affiliate_source (order_id, coupon_id, affiliate_id, source_type),
			KEY created_at (created_at),
			KEY updated_at (updated_at)
		) {$charset_collate};";
	}

	/**
	 * Get the commissions table schema.
	 *
	 * @param  string $table_name      Table name.
	 * @param  string $charset_collate Charset and collate clause.
	 * @return string
	 */
	protected static function get_commissions_schema( $table_name, $charset_collate ) {
		return "CREATE TABLE {$table_name} (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			commission_number varchar(50) NOT NULL,
			affiliate_id bigint(20) unsigned NOT NULL DEFAULT 0,
			tracking_id bigint(20) unsigned NOT NULL DEFAULT 0,
			tracking_share_id bigint(20) unsigned NULL DEFAULT NULL,
			parent_commission_id bigint(20) unsigned NOT NULL DEFAULT 0,
			order_id bigint(20) unsigned NOT NULL DEFAULT 0,
			customer_id bigint(20) unsigned NOT NULL DEFAULT 0,
			customer_email varchar(190) NOT NULL DEFAULT '',
			source_type varchar(50) NOT NULL DEFAULT 'coupon',
			source_value varchar(190) NOT NULL DEFAULT '',
			coupon_id bigint(20) unsigned NOT NULL DEFAULT 0,
			coupon_code_snapshot varchar(190) NOT NULL DEFAULT '',
			rule_id bigint(20) unsigned NOT NULL DEFAULT 0,
			override_source varchar(50) NOT NULL DEFAULT '',
			tier_level int NOT NULL DEFAULT 0,
			recurrence_key varchar(190) NOT NULL DEFAULT '',
			base_amount decimal(18,6) NOT NULL DEFAULT 0.000000,
			commission_type varchar(50) NOT NULL DEFAULT 'percentage',
			commission_rate decimal(18,6) NOT NULL DEFAULT 0.000000,
			original_amount decimal(18,6) NOT NULL DEFAULT 0.000000,
			commission_amount decimal(18,6) NOT NULL DEFAULT 0.000000,
			invalidated_amount decimal(18,6) NOT NULL DEFAULT 0.000000,
			currency varchar(20) NOT NULL DEFAULT '',
			status varchar(50) NOT NULL DEFAULT 'pending',
			reason_code varchar(100) NOT NULL DEFAULT '',
			allocation_mode varchar(50) NOT NULL DEFAULT '',
			allocation_percent decimal(18,6) NOT NULL DEFAULT 0.000000,
			notes longtext NULL,
			action_reason longtext NULL,
			meta_json longtext NOT NULL,
			approved_by bigint(20) unsigned NOT NULL DEFAULT 0,
			approved_at datetime NULL,
			paid_by bigint(20) unsigned NOT NULL DEFAULT 0,
			paid_at datetime NULL,
			invalidated_at datetime NULL,
			created_at datetime NOT NULL,
			updated_at datetime NOT NULL,
			PRIMARY KEY  (id),
			UNIQUE KEY commission_number (commission_number),
			UNIQUE KEY tracking_id (tracking_id),
			KEY affiliate_id (affiliate_id),
			KEY order_id (order_id),
			KEY source_type (source_type),
			KEY coupon_id (coupon_id),
			KEY customer_id (customer_id),
			KEY tracking_share_id (tracking_share_id),
			KEY status (status),
			KEY reason_code (reason_code),
			KEY affiliate_status_created_id (affiliate_id, status, created_at, id),
			KEY status_approved_at_affiliate_id (status, approved_at, affiliate_id, id),
			KEY created_at (created_at),
			KEY updated_at (updated_at),
			KEY approved_at (approved_at),
			KEY paid_at (paid_at)
		) {$charset_collate};";
	}

	/**
	 * Get the payments table schema.
	 *
	 * @param  string $table_name      Table name.
	 * @param  string $charset_collate Charset and collate clause.
	 * @return string
	 */
	protected static function get_payments_schema( $table_name, $charset_collate ) {
		return "CREATE TABLE {$table_name} (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			payment_number varchar(50) NOT NULL,
			affiliate_id bigint(20) unsigned NOT NULL DEFAULT 0,
			payment_method varchar(50) NOT NULL DEFAULT '',
			gateway varchar(50) NOT NULL DEFAULT '',
			gateway_batch_id varchar(190) NOT NULL DEFAULT '',
			external_payout_id varchar(190) NOT NULL DEFAULT '',
			reference_number varchar(190) NOT NULL DEFAULT '',
			status varchar(50) NOT NULL DEFAULT 'draft',
			currency varchar(20) NOT NULL DEFAULT '',
			target_currency varchar(20) NOT NULL DEFAULT '',
			exchange_rate decimal(18,6) NOT NULL DEFAULT 0.000000,
			gross_amount decimal(18,6) NOT NULL DEFAULT 0.000000,
			adjustment_amount decimal(18,6) NOT NULL DEFAULT 0.000000,
			adjustment_reason longtext NULL,
			fee_amount decimal(18,6) NOT NULL DEFAULT 0.000000,
			carryover_amount decimal(18,6) NOT NULL DEFAULT 0.000000,
			reconciliation_amount decimal(18,6) NOT NULL DEFAULT 0.000000,
			net_amount decimal(18,6) NOT NULL DEFAULT 0.000000,
			balance_direction varchar(20) NOT NULL DEFAULT '',
			hold_reason longtext NULL,
			notes longtext NULL,
			meta_json longtext NOT NULL,
			processed_at datetime NULL,
			paid_by bigint(20) unsigned NOT NULL DEFAULT 0,
			paid_at datetime NULL,
			cancelled_by bigint(20) unsigned NOT NULL DEFAULT 0,
			cancelled_at datetime NULL,
			created_at datetime NOT NULL,
			updated_at datetime NOT NULL,
			PRIMARY KEY  (id),
			UNIQUE KEY payment_number (payment_number),
			KEY affiliate_id (affiliate_id),
			KEY status (status),
			KEY payment_method (payment_method),
			KEY currency (currency),
			KEY affiliate_status_created_id (affiliate_id, status, created_at, id),
			KEY affiliate_currency_created_id (affiliate_id, currency, created_at, id),
			KEY created_at (created_at),
			KEY updated_at (updated_at),
			KEY processed_at (processed_at),
			KEY paid_at (paid_at)
		) {$charset_collate};";
	}

	/**
	 * Get the payment items table schema.
	 *
	 * @param  string $table_name      Table name.
	 * @param  string $charset_collate Charset and collate clause.
	 * @return string
	 */
	protected static function get_payment_items_schema( $table_name, $charset_collate ) {
		return "CREATE TABLE {$table_name} (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			payment_id bigint(20) unsigned NOT NULL DEFAULT 0,
			commission_id bigint(20) unsigned NOT NULL DEFAULT 0,
			affiliate_id bigint(20) unsigned NOT NULL DEFAULT 0,
			currency varchar(20) NOT NULL DEFAULT '',
			amount decimal(18,6) NOT NULL DEFAULT 0.000000,
			adjustment_amount decimal(18,6) NOT NULL DEFAULT 0.000000,
			invalidated_amount_snapshot decimal(18,6) NOT NULL DEFAULT 0.000000,
			meta_json longtext NOT NULL,
			created_at datetime NOT NULL,
			PRIMARY KEY  (id),
			KEY payment_id (payment_id),
			KEY commission_id (commission_id),
			KEY commission_id_payment_id (commission_id, payment_id),
			KEY affiliate_id (affiliate_id),
			KEY created_at (created_at)
		) {$charset_collate};";
	}

	/**
	 * Get the notifications table schema.
	 *
	 * @param  string $table_name      Table name.
	 * @param  string $charset_collate Charset and collate clause.
	 * @return string
	 */
	protected static function get_notifications_schema( $table_name, $charset_collate ) {
		return "CREATE TABLE {$table_name} (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			notification_number varchar(50) NOT NULL,
			parent_notification_id bigint(20) unsigned NULL DEFAULT NULL,
			dispatch_key varchar(190) NULL DEFAULT NULL,
			channel varchar(50) NOT NULL DEFAULT 'email',
			event_key varchar(100) NOT NULL DEFAULT '',
			entity_type varchar(50) NOT NULL DEFAULT '',
			entity_id bigint(20) unsigned NOT NULL DEFAULT 0,
			recipient_mode varchar(50) NOT NULL DEFAULT '',
			recipient_target text NULL,
			content_type varchar(50) NOT NULL DEFAULT 'text/html',
			subject_snapshot text NULL,
			message_text_snapshot longtext NULL,
			message_html_snapshot longtext NULL,
			payload_json longtext NOT NULL,
			context_json longtext NOT NULL,
			provider_message_id varchar(190) NOT NULL DEFAULT '',
			provider_response_json longtext NOT NULL,
			status varchar(50) NOT NULL DEFAULT 'pending',
			attempt_count int NOT NULL DEFAULT 0,
			last_error_code varchar(100) NOT NULL DEFAULT '',
			last_error_message text NULL,
			triggered_by_user_id bigint(20) unsigned NOT NULL DEFAULT 0,
			sent_at datetime NULL,
			last_attempt_at datetime NULL,
			created_at datetime NOT NULL,
			updated_at datetime NOT NULL,
			PRIMARY KEY  (id),
			UNIQUE KEY notification_number (notification_number),
			UNIQUE KEY dispatch_key (dispatch_key),
			KEY parent_notification_id (parent_notification_id),
			KEY channel (channel),
			KEY event_key (event_key),
			KEY entity_type_entity_id (entity_type, entity_id),
			KEY status (status),
			KEY status_created_at_id (status, created_at, id),
			KEY created_at (created_at),
			KEY sent_at (sent_at)
		) {$charset_collate};";
	}
}
