<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Handles table creation and low-level CRUD for forms and entries.
 */
class PetalForms_DB {

	public static function forms_table() {
		global $wpdb;
		return $wpdb->prefix . 'petalforms_forms';
	}

	public static function entries_table() {
		global $wpdb;
		return $wpdb->prefix . 'petalforms_entries';
	}

	public static function activate() {
		global $wpdb;

		$charset_collate = $wpdb->get_charset_collate();
		$forms_table     = self::forms_table();
		$entries_table   = self::entries_table();

		require_once ABSPATH . 'wp-admin/includes/upgrade.php';

		$sql_forms = "CREATE TABLE $forms_table (
			id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
			title VARCHAR(255) NOT NULL DEFAULT '',
			fields LONGTEXT NULL,
			settings LONGTEXT NULL,
			status VARCHAR(20) NOT NULL DEFAULT 'publish',
			created_at DATETIME NOT NULL,
			updated_at DATETIME NOT NULL,
			PRIMARY KEY  (id)
		) $charset_collate;";

		$sql_entries = "CREATE TABLE $entries_table (
			id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
			form_id BIGINT UNSIGNED NOT NULL,
			entry_data LONGTEXT NULL,
			user_ip VARCHAR(100) NULL,
			user_agent VARCHAR(255) NULL,
			status VARCHAR(20) NOT NULL DEFAULT 'unread',
			created_at DATETIME NOT NULL,
			PRIMARY KEY  (id),
			KEY form_id (form_id)
		) $charset_collate;";

		dbDelta( $sql_forms );
		dbDelta( $sql_entries );

		update_option( 'petalforms_db_version', PETALFORMS_DB_VERSION );
	}

	public static function deactivate() {
		// Intentionally left blank — deactivating should not delete data.
	}

	/* ---------------- Forms ---------------- */

	public static function get_form( $id ) {
		global $wpdb;
		$row = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM " . self::forms_table() . " WHERE id = %d", $id ), ARRAY_A );
		if ( ! $row ) {
			return null;
		}
		$row['fields']   = json_decode( $row['fields'], true );
		$row['settings'] = json_decode( $row['settings'], true );
		if ( ! is_array( $row['fields'] ) ) {
			$row['fields'] = array();
		}
		if ( ! is_array( $row['settings'] ) ) {
			$row['settings'] = array();
		}
		return $row;
	}

	public static function get_forms() {
		global $wpdb;
		$rows = $wpdb->get_results( "SELECT id, title, status, created_at, updated_at FROM " . self::forms_table() . " ORDER BY updated_at DESC", ARRAY_A );
		return $rows ? $rows : array();
	}

	public static function insert_form( $title, $fields = array(), $settings = array() ) {
		global $wpdb;
		$now = current_time( 'mysql' );
		$wpdb->insert(
			self::forms_table(),
			array(
				'title'      => $title,
				'fields'     => wp_json_encode( $fields ),
				'settings'   => wp_json_encode( $settings ),
				'status'     => 'publish',
				'created_at' => $now,
				'updated_at' => $now,
			),
			array( '%s', '%s', '%s', '%s', '%s', '%s' )
		);
		return $wpdb->insert_id;
	}

	public static function update_form( $id, $title, $fields, $settings ) {
		global $wpdb;
		return $wpdb->update(
			self::forms_table(),
			array(
				'title'      => $title,
				'fields'     => wp_json_encode( $fields ),
				'settings'   => wp_json_encode( $settings ),
				'updated_at' => current_time( 'mysql' ),
			),
			array( 'id' => $id ),
			array( '%s', '%s', '%s', '%s' ),
			array( '%d' )
		);
	}

	public static function delete_form( $id ) {
		global $wpdb;
		$wpdb->delete( self::entries_table(), array( 'form_id' => $id ), array( '%d' ) );
		return $wpdb->delete( self::forms_table(), array( 'id' => $id ), array( '%d' ) );
	}

	/* ---------------- Entries ---------------- */

	public static function insert_entry( $form_id, $entry_data, $ip, $user_agent ) {
		global $wpdb;
		$wpdb->insert(
			self::entries_table(),
			array(
				'form_id'    => $form_id,
				'entry_data' => wp_json_encode( $entry_data ),
				'user_ip'    => $ip,
				'user_agent' => substr( (string) $user_agent, 0, 255 ),
				'status'     => 'unread',
				'created_at' => current_time( 'mysql' ),
			),
			array( '%d', '%s', '%s', '%s', '%s', '%s' )
		);
		return $wpdb->insert_id;
	}

	public static function get_entry( $id ) {
		global $wpdb;
		$row = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM " . self::entries_table() . " WHERE id = %d", $id ), ARRAY_A );
		if ( $row ) {
			$row['entry_data'] = json_decode( $row['entry_data'], true );
		}
		return $row;
	}

	public static function get_entries( $form_id, $paged = 1, $per_page = 20 ) {
		global $wpdb;
		$offset = max( 0, ( $paged - 1 ) * $per_page );
		$rows   = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT * FROM " . self::entries_table() . " WHERE form_id = %d ORDER BY created_at DESC LIMIT %d OFFSET %d",
				$form_id,
				$per_page,
				$offset
			),
			ARRAY_A
		);
		foreach ( $rows as &$row ) {
			$row['entry_data'] = json_decode( $row['entry_data'], true );
		}
		return $rows ? $rows : array();
	}

	public static function count_entries( $form_id ) {
		global $wpdb;
		return (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM " . self::entries_table() . " WHERE form_id = %d", $form_id ) );
	}

	public static function mark_entry_status( $id, $status ) {
		global $wpdb;
		return $wpdb->update( self::entries_table(), array( 'status' => $status ), array( 'id' => $id ), array( '%s' ), array( '%d' ) );
	}

	public static function delete_entry( $id ) {
		global $wpdb;
		return $wpdb->delete( self::entries_table(), array( 'id' => $id ), array( '%d' ) );
	}
}
