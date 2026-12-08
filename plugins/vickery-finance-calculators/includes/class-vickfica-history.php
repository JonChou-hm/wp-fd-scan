<?php
/**
 * Calculation history storage for Vickery Finance Calculators.
 *
 * Built-in feature: logged-in users can save a snapshot of a calculation
 * (inputs + results) to a per-site custom table, then review their own
 * history with the [vickfica_history] shortcode. Site administrators can
 * review and delete entries from the plugin's History admin page.
 *
 * Nothing is stored automatically and nothing ever leaves the site:
 * entries are written only when a user clicks "Save to history".
 *
 * @package VickeryFinanceCalculators
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * History table access.
 */
class VICKFICA_History {

	/**
	 * Full table name (with prefix).
	 *
	 * @return string
	 */
	public static function table_name() {
		global $wpdb;
		return $wpdb->prefix . 'vickfica_history';
	}

	/**
	 * Create the history table (called on activation and version bumps).
	 */
	public static function install() {
		global $wpdb;
		$table           = self::table_name();
		$charset_collate = $wpdb->get_charset_collate();
		$sql             = "CREATE TABLE $table (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			user_id bigint(20) unsigned NOT NULL DEFAULT 0,
			calculator varchar(32) NOT NULL DEFAULT '',
			title varchar(190) NOT NULL DEFAULT '',
			inputs longtext NOT NULL,
			results longtext NOT NULL,
			created_at datetime NOT NULL DEFAULT '0000-00-00 00:00:00',
			PRIMARY KEY  (id),
			KEY user_id (user_id),
			KEY calculator (calculator)
		) $charset_collate;";
		require_once ABSPATH . 'wp-admin/includes/upgrade.php';
		dbDelta( $sql );
	}

	/**
	 * Insert one entry.
	 *
	 * @param int    $user_id    WordPress user ID.
	 * @param string $calculator Calculator slug.
	 * @param string $title      Human-readable calculator title.
	 * @param array  $inputs     Input label/value pairs.
	 * @param array  $results    Result label/value pairs.
	 * @return int|false Inserted row ID, or false on failure.
	 */
	public static function add( $user_id, $calculator, $title, $inputs, $results ) {
		global $wpdb;
		$ok = $wpdb->insert(
			self::table_name(),
			array(
				'user_id'    => absint( $user_id ),
				'calculator' => sanitize_key( $calculator ),
				'title'      => sanitize_text_field( $title ),
				'inputs'     => wp_json_encode( $inputs ),
				'results'    => wp_json_encode( $results ),
				'created_at' => current_time( 'mysql' ),
			),
			array( '%d', '%s', '%s', '%s', '%s', '%s' )
		);
		return $ok ? (int) $wpdb->insert_id : false;
	}

	/**
	 * Fetch entries for one user, newest first.
	 *
	 * @param int $user_id WordPress user ID.
	 * @param int $limit   Maximum rows.
	 * @return array Rows as objects.
	 */
	public static function for_user( $user_id, $limit = 50 ) {
		global $wpdb;
		$table = self::table_name();
		// Table name is built from $wpdb->prefix plus a fixed suffix.
		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		return $wpdb->get_results( $wpdb->prepare( "SELECT * FROM $table WHERE user_id = %d ORDER BY created_at DESC, id DESC LIMIT %d", absint( $user_id ), absint( $limit ) ) );
	}

	/**
	 * Fetch the most recent entries across all users (admin view).
	 *
	 * @param int $limit Maximum rows.
	 * @return array Rows as objects.
	 */
	public static function recent( $limit = 100 ) {
		global $wpdb;
		$table = self::table_name();
		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		return $wpdb->get_results( $wpdb->prepare( "SELECT * FROM $table ORDER BY created_at DESC, id DESC LIMIT %d", absint( $limit ) ) );
	}

	/**
	 * Delete one entry.
	 *
	 * @param int $id Row ID.
	 * @return bool
	 */
	public static function delete( $id ) {
		global $wpdb;
		return false !== $wpdb->delete( self::table_name(), array( 'id' => absint( $id ) ), array( '%d' ) );
	}

	/**
	 * Delete every entry (admin "clear history").
	 *
	 * @return bool
	 */
	public static function clear_all() {
		global $wpdb;
		$table = self::table_name();
		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		return false !== $wpdb->query( "TRUNCATE TABLE $table" );
	}

	/**
	 * Decode a stored label/value payload for display.
	 *
	 * @param string $json Stored JSON.
	 * @return array List of array( 'label' => string, 'value' => string ).
	 */
	public static function decode_pairs( $json ) {
		$data  = json_decode( (string) $json, true );
		$pairs = array();
		if ( is_array( $data ) ) {
			foreach ( $data as $row ) {
				if ( isset( $row['label'], $row['value'] ) ) {
					$pairs[] = array(
						'label' => (string) $row['label'],
						'value' => (string) $row['value'],
					);
				}
			}
		}
		return $pairs;
	}
}
