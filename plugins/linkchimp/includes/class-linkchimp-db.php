<?php
/**
 * Database Class for LinkChimp
 *
 * Handles custom database table creation and CRUD operations with caching support.
 *
 * @package           LinkChimp
 * @subpackage        LinkChimp/includes
 * @author            Chimpjar <support@chimpjar.com>
 * @license           GPL-2.0+
 * @link              https://chimpjar.com
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class LinkChimp_DB
 */
class LinkChimp_DB {

	/**
	 * Cache key constant.
	 */
	const CACHE_KEY = 'linkchimp_keywords_cache';

	/**
	 * Create custom database tables.
	 */
	public static function create_tables() {
		global $wpdb;

		$charset_collate = $wpdb->get_charset_collate();
		$table_keywords  = $wpdb->prefix . 'linkchimp_keywords';

		$sql = "CREATE TABLE $table_keywords (
			id bigint(20) NOT NULL AUTO_INCREMENT,
			keyword varchar(255) NOT NULL,
			target_url text NOT NULL,
			rel_type varchar(20) DEFAULT 'dofollow' NOT NULL,
			open_new_tab tinyint(1) DEFAULT 1 NOT NULL,
			times_linked bigint(20) DEFAULT 0 NOT NULL,
			created_at datetime DEFAULT CURRENT_TIMESTAMP NOT NULL,
			PRIMARY KEY  (id),
			KEY keyword (keyword)
		) $charset_collate;";

		require_once ABSPATH . 'wp-admin/includes/upgrade.php';
		dbDelta( $sql );

		update_option( 'linkchimp_db_version', LINKCHIMP_VERSION );
	}

	/**
	 * Insert a new keyword into the database.
	 *
	 * @param array $data Keyword data array.
	 * @return int|bool Inserted ID or false on failure.
	 */
	public static function insert_keyword( $data ) {
		global $wpdb;
		$table = $wpdb->prefix . 'linkchimp_keywords';

		$result = $wpdb->insert(
			$table,
			array(
				'keyword'      => sanitize_text_field( $data['keyword'] ),
				'target_url'   => esc_url_raw( $data['target_url'] ),
				'rel_type'     => ! empty( $data['rel_type'] ) ? sanitize_text_field( $data['rel_type'] ) : 'dofollow',
				'open_new_tab' => isset( $data['open_new_tab'] ) ? (int) $data['open_new_tab'] : 1,
			),
			array( '%s', '%s', '%s', '%d' )
		);

		if ( $result ) {
			// Clear cache when a new keyword is added
			self::clear_keywords_cache();
			return $wpdb->insert_id;
		}

		return false;
	}

	/**
	 * Get all keywords from database.
	 *
	 * @return array List of keywords.
	 */
	public static function get_all_keywords() {
		global $wpdb;
		$table = $wpdb->prefix . 'linkchimp_keywords';

		$results = $wpdb->get_results( "SELECT * FROM {$table} ORDER BY id DESC", ARRAY_A );

		return is_array( $results ) ? $results : array();
	}

	/**
	 * Delete a keyword by ID.
	 *
	 * @param int $id Keyword ID.
	 * @return bool True on success, false on failure.
	 */
	public static function delete_keyword( $id ) {
		global $wpdb;
		$table = $wpdb->prefix . 'linkchimp_keywords';

		$result = $wpdb->delete(
			$table,
			array( 'id' => absint( $id ) ),
			array( '%d' )
		);

		if ( false !== $result ) {
			// Clear cache when a keyword is deleted
			self::clear_keywords_cache();
			return true;
		}

		return false;
	}

	/**
	 * Get total keyword count.
	 *
	 * @return int Total count.
	 */
	public static function get_total_keywords_count() {
		global $wpdb;
		$table = $wpdb->prefix . 'linkchimp_keywords';

		return (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$table}" );
	}

	/**
	 * Clear keywords cache transient.
	 */
	public static function clear_keywords_cache() {
		delete_transient( self::CACHE_KEY );
	}
}