<?php
/**
 * Database Migration
 *
 * Handles database table creation for form submissions.
 *
 * @package Sweipe
 */

namespace MobiusStudio\SweipeWidgets\Forms\Submissions\Database;

/**
 * Class Migration
 *
 * Creates and manages database tables.
 */
class Migration {

	/**
	 * Database version.
	 *
	 * @var string
	 */
	const DB_VERSION = '1.0.0';

	/**
	 * Database version option name.
	 *
	 * @var string
	 */
	const DB_VERSION_OPTION = 'sweipe_forms_db_version';

	/**
	 * Run database migrations.
	 *
	 * @return void
	 */
	public static function run(): void {
		$installed_version = get_option( self::DB_VERSION_OPTION );

		if ( $installed_version !== self::DB_VERSION ) {
			self::create_tables();
			update_option( self::DB_VERSION_OPTION, self::DB_VERSION );
		}
	}

	/**
	 * Create database tables.
	 *
	 * @return void
	 */
	public static function create_tables(): void {
		global $wpdb;

		$charset_collate = $wpdb->get_charset_collate();

		$submissions_table = $wpdb->prefix . 'sweipe_form_submissions';
		$values_table      = $wpdb->prefix . 'sweipe_form_submission_values';

		$sql = "CREATE TABLE $submissions_table (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			form_id varchar(60) NOT NULL,
			form_name varchar(255) NOT NULL,
			post_id bigint(20) unsigned NOT NULL DEFAULT 0,
			user_id bigint(20) unsigned DEFAULT NULL,
			user_ip varchar(46) DEFAULT '',
			user_agent text,
			referrer varchar(500) DEFAULT '',
			page_url varchar(500) DEFAULT '',
			status varchar(20) NOT NULL DEFAULT 'unread',
			created_at datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
			created_at_gmt datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
			PRIMARY KEY (id),
			KEY form_id (form_id),
			KEY post_id (post_id),
			KEY user_id (user_id),
			KEY status (status),
			KEY created_at (created_at)
		) $charset_collate;

		CREATE TABLE $values_table (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			submission_id bigint(20) unsigned NOT NULL,
			field_id varchar(60) NOT NULL,
			field_label varchar(255) DEFAULT '',
			field_type varchar(30) NOT NULL DEFAULT 'text',
			value longtext,
			PRIMARY KEY (id),
			KEY submission_id (submission_id),
			KEY field_id (field_id),
			CONSTRAINT fk_submission_id FOREIGN KEY (submission_id) REFERENCES $submissions_table(id) ON DELETE CASCADE
		) $charset_collate;";

		require_once ABSPATH . 'wp-admin/includes/upgrade.php';
		dbDelta( $sql );
	}

	/**
	 * Drop database tables.
	 *
	 * @return void
	 */
	public static function drop_tables(): void {
		global $wpdb;

		// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.DirectDatabaseQuery.SchemaChange -- uninstall removes the plugin's own tables.
		$values_table      = $wpdb->prefix . 'sweipe_form_submission_values';
		$submissions_table = $wpdb->prefix . 'sweipe_form_submissions';

		// Drop values table first (has foreign key).
		$wpdb->query( $wpdb->prepare( 'DROP TABLE IF EXISTS %i', $values_table ) );
		$wpdb->query( $wpdb->prepare( 'DROP TABLE IF EXISTS %i', $submissions_table ) );
		// phpcs:enable

		delete_option( self::DB_VERSION_OPTION );
	}

	/**
	 * Get submissions table name.
	 *
	 * @return string
	 */
	public static function get_submissions_table(): string {
		global $wpdb;
		return $wpdb->prefix . 'sweipe_form_submissions';
	}

	/**
	 * Get submission values table name.
	 *
	 * @return string
	 */
	public static function get_values_table(): string {
		global $wpdb;
		return $wpdb->prefix . 'sweipe_form_submission_values';
	}
}
