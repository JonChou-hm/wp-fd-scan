<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Storage for emails captured through a page's opt-in form. A dedicated
 * table (rather than post meta) since subscribers need to be queried,
 * counted, and exported independently of any one page.
 */
class MeadowPages_DB {

	public static function table() {
		global $wpdb;
		return $wpdb->prefix . 'meadowpages_subscribers';
	}

	public static function activate() {
		global $wpdb;
		$charset_collate = $wpdb->get_charset_collate();
		$table = self::table();

		require_once ABSPATH . 'wp-admin/includes/upgrade.php';

		$sql = "CREATE TABLE $table (
			id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
			page_id BIGINT UNSIGNED NOT NULL,
			email VARCHAR(255) NOT NULL,
			created_at DATETIME NOT NULL,
			PRIMARY KEY (id),
			KEY page_id (page_id),
			KEY email (email)
		) $charset_collate;";

		dbDelta( $sql );
	}

	public static function insert_subscriber( $page_id, $email ) {
		global $wpdb;
		return $wpdb->insert(
			self::table(),
			array(
				'page_id'    => $page_id,
				'email'      => $email,
				'created_at' => current_time( 'mysql' ),
			),
			array( '%d', '%s', '%s' )
		);
	}

	public static function subscriber_exists( $page_id, $email ) {
		global $wpdb;
		$table = self::table();
		return (bool) $wpdb->get_var(
			$wpdb->prepare( "SELECT COUNT(*) FROM $table WHERE page_id = %d AND email = %s", $page_id, $email ) // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		);
	}

	public static function get_subscribers( $page_id = 0 ) {
		global $wpdb;
		$table = self::table();

		if ( $page_id ) {
			return $wpdb->get_results(
				$wpdb->prepare( "SELECT * FROM $table WHERE page_id = %d ORDER BY created_at DESC", $page_id ) // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			);
		}

		return $wpdb->get_results( "SELECT * FROM $table ORDER BY created_at DESC" ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
	}

	public static function count_subscribers( $page_id = 0 ) {
		global $wpdb;
		$table = self::table();

		if ( $page_id ) {
			return (int) $wpdb->get_var(
				$wpdb->prepare( "SELECT COUNT(*) FROM $table WHERE page_id = %d", $page_id ) // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			);
		}

		return (int) $wpdb->get_var( "SELECT COUNT(*) FROM $table" ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
	}

	public static function delete_subscriber( $id ) {
		global $wpdb;
		return $wpdb->delete( self::table(), array( 'id' => $id ), array( '%d' ) );
	}
}
