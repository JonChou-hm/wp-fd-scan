<?php
/**
 * DB Manager — creates and upgrades custom plugin tables via dbDelta.
 *
 * @package LeadInsightsCF7
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class Li_CF7_DB
 *
 * Handles table creation and schema upgrades for:
 *   {prefix}li_cf7_events  — view and submission events
 *   {prefix}li_cf7_blocked — blocked submission records
 */
class Li_CF7_DB {

	/**
	 * Create or upgrade custom plugin tables.
	 *
	 * Called on activation via register_activation_hook() AND on every
	 * plugins_loaded when LI_CF7_DB_VERSION does not match the stored option.
	 * This dual-path ensures auto-updates and manual file replacements also
	 * trigger schema upgrades (activation hook alone does not cover these).
	 *
	 * @return void
	 */
	public static function install() {
		global $wpdb;

		$charset_collate = $wpdb->get_charset_collate();

		// upgrade.php must be included before every dbDelta() call.
		// It is not loaded by default outside wp-admin context.
		require_once ABSPATH . 'wp-admin/includes/upgrade.php';

		// ----------------------------------------------------------------
		// Table 1: {prefix}li_cf7_events
		// Stores both view events (event_type='view') and submission events
		// (event_type='submission'). status is NULL for views.
		// ----------------------------------------------------------------
		$table_events = $wpdb->prefix . 'li_cf7_events';
		$sql_events   = "CREATE TABLE {$table_events} (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  form_id bigint(20) unsigned NOT NULL,
  event_type varchar(20) NOT NULL,
  status varchar(20) DEFAULT NULL,
  ip_hash char(64) NOT NULL,
  page_url varchar(500) DEFAULT NULL,
  form_name varchar(255) DEFAULT NULL,
  user_agent_hash char(64) DEFAULT NULL,
  created_at datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY  (id),
  KEY event_type (event_type),
  KEY form_id (form_id),
  KEY created_at (created_at)
) {$charset_collate};";

		dbDelta( $sql_events );

		// ----------------------------------------------------------------
		// Table 2: {prefix}li_cf7_blocked
		// Records each blocked submission attempt with reason and domain.
		// ----------------------------------------------------------------
		$table_blocked = $wpdb->prefix . 'li_cf7_blocked';
		$sql_blocked   = "CREATE TABLE {$table_blocked} (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  form_id bigint(20) unsigned NOT NULL,
  form_name varchar(255) DEFAULT NULL,
  block_reason varchar(50) NOT NULL,
  email_domain varchar(255) DEFAULT NULL,
  ip_hash char(64) NOT NULL,
  created_at datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY  (id),
  KEY form_id (form_id),
  KEY block_reason (block_reason),
  KEY created_at (created_at)
) {$charset_collate};";

		dbDelta( $sql_blocked );

		// Update stored version so the plugins_loaded gate stops calling install().
		update_option( 'li_cf7_db_version', LI_CF7_DB_VERSION );
	}
}
