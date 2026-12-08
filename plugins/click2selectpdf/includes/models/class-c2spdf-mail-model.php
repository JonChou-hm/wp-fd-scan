<?php
/**
 * Model for database operations c2spdf_mails table..
 *
 *
 * @since      1.0.0
 * @package    C2spdf
 * @subpackage C2spdf/includes
 * @author     jointMedia Deutschland GmbH <felix.zimmermann@jointmedia.de>
 */

// If this file is called directly, abort.
if ( ! defined( 'WPINC' ) ) {
	die;
}

/**
 * Handles Database operation on flat table.
 *
 * This class defines all code necessary for database operations on c2spdf_mails table.
 *
 * @since      1.0.0
 * @package    C2spdf
 * @subpackage C2spdf/includes/models
 */
class C2spdf_Mail_Model {

	/**
	 * Primary Key.
	 *
	 * @since   1.0.0
	 * @var     int $primary_key                ID.
	 */
	public static $primary_key = 'id';

	/**
	 * Gets the table name with WordPress DB prefix.
	 *
	 * @since   1.0.0
	 *
	 * @return  string  Table name.
	 */
	private static function table() {

		global $wpdb;

		$tablename = $wpdb->prefix . 'c2spdf_mails';

		// Set table name.
		return $tablename;

	}

	/**
	 * Create table
	 */
	public static function create_table() {
		global $wpdb;
		$table_name      = self::table();
		$charset_collate = $wpdb->get_charset_collate();

		$sql = "CREATE TABLE IF NOT EXISTS $table_name (
                 `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
                 `email` varchar(150) DEFAULT NULL,
                 `admin_body` text DEFAULT NULL,
                 `admin_subject` text DEFAULT NULL,
                 `customer_body` text DEFAULT NULL,
                 `customer_subject` text DEFAULT NULL,
                 `attachments` json DEFAULT NULL,
                 `unique_id` text NOT NULL,
                 `created_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
                 `updated_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
                 PRIMARY KEY (`id`)
                ) $charset_collate;";
		require_once ABSPATH . 'wp-admin/includes/upgrade.php';
		dbDelta( $sql );
	}

	/**
	 * Gets data from the table on the basis of primary key value specified in argument.
	 *
	 * @since   1.0.0
	 * @param   string $column Name of the key field.
	 * @param   string $value Value of the key field.
	 *
	 * @return  mixed           Result of database fetch query.
	 */
	public static function get_row( $column, $value ) {

		global $wpdb;

		// Fetch data.
		return $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$wpdb->prefix}c2spdf_mails WHERE unique_id = %s", $value ) );

	}

	/**
	 * Inserts data in the table.
	 *
	 * @since   1.0.0
	 *
	 * @param   array $data Data to be inserted in key value pair.
	 */
	public static function insert( $data ) {

		global $wpdb;

		// Insert data.
		$wpdb->insert( self::table(), $data );
		return $wpdb->insert_id;
	}

	/**
	 * Deletes a row from the table specified by the value of the primary key.
	 *
	 * @since   1.0.0
	 *
	 * @param   string $value Value of the primary key field.
	 *
	 * @return  int|false       Number of rows affected/selected or false on error.
	 */
	public static function delete( $value ) {

		global $wpdb;

		// Prepare the delete sql query.
		return $wpdb->query( $wpdb->prepare( "DELETE FROM {$wpdb->prefix}c2spdf_mails WHERE id = %d", $value ) );

	}

}
