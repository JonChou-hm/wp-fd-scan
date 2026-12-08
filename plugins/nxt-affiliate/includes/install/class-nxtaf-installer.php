<?php
/**
 * Plugin installation tasks.
 *
 * @package NXT_Affiliate
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class NXTAF_Installer
 */
class NXTAF_Installer {


	/**
	 * Run activation routines.
	 *
	 * @return void
	 */
	public static function activate() {
		self::install_database();
		self::install_defaults();
	}

	/**
	 * Run deactivation routines.
	 *
	 * @return void
	 */
	public static function deactivate() {
		wp_clear_scheduled_hook( 'nxtaf_cleanup_trashed_affiliates' );
	}

	/**
	 * Run database maintenance when plugin code changes.
	 *
	 * @return void
	 */
	public static function maybe_upgrade() {
		if ( self::needs_database_upgrade() ) {
			self::install_database();
		}

		self::install_defaults();
	}

	/**
	 * Install or update tables.
	 *
	 * @return void
	 */
	protected static function install_database() {
		include_once ABSPATH . 'wp-admin/includes/upgrade.php';

		$db_version        = get_option( 'nxtaf_db_version', '' );
		$force_schema_sync = ! is_string( $db_version ) || version_compare( $db_version, NXTAF_DB_VERSION, '<' );

		foreach ( NXTAF_DB_Schema::get_schema_map() as $table_name => $schema_sql ) {
			$table_exists         = self::table_exists( $table_name );
			$schema_repair_needed = $table_exists && self::table_missing_required_columns( $table_name );

			if ( ! $force_schema_sync && $table_exists && ! $schema_repair_needed ) {
				continue;
			}

			dbDelta( $schema_sql );
		}

		update_option( 'nxtaf_db_version', NXTAF_DB_VERSION, false );
	}

	/**
	 * Install default option values.
	 *
	 * @return void
	 */
	protected static function install_defaults() {
		$option_name = NXTAF_Config::get_settings_option_name();
		$defaults    = NXTAF_Config::get_settings_defaults();
		$settings    = get_option( $option_name, null );

		if ( is_array( $settings ) ) {
			update_option( $option_name, wp_parse_args( $settings, $defaults ), false );
			return;
		}

		add_option( $option_name, $defaults, '', 'no' );
	}

	/**
	 * Determine whether the DB schema should run again.
	 *
	 * @return bool
	 */
	protected static function needs_database_upgrade() {
		$db_version = get_option( 'nxtaf_db_version', '' );

		if ( ! is_string( $db_version ) || version_compare( $db_version, NXTAF_DB_VERSION, '<' ) ) {
			return true;
		}

		foreach ( self::get_required_tables() as $table_name ) {
			if ( ! self::table_exists( $table_name ) ) {
				return true;
			}
		}

		foreach ( array_keys( NXTAF_DB_Schema::get_required_columns_map() ) as $table_name ) {
			if ( self::table_exists( $table_name ) && self::table_missing_required_columns( $table_name ) ) {
				return true;
			}
		}

		return false;
	}

	/**
	 * Get the WordPress database instance.
	 *
	 * @return wpdb
	 */
	protected static function get_wpdb() {
		global $wpdb;

		return $wpdb;
	}

	/**
	 * Get the core plugin tables that must exist.
	 *
	 * @return string[]
	 */
	protected static function get_required_tables() {
		$wpdb = self::get_wpdb();

		return array(
			$wpdb->prefix . 'nxtaf_applications',
			$wpdb->prefix . 'nxtaf_affiliates',
			$wpdb->prefix . 'nxtaf_coupon_mappings',
			$wpdb->prefix . 'nxtaf_tracking',
			$wpdb->prefix . 'nxtaf_commissions',
			$wpdb->prefix . 'nxtaf_payments',
			$wpdb->prefix . 'nxtaf_payment_items',
			$wpdb->prefix . 'nxtaf_notifications',
		);
	}

	/**
	 * Determine whether one table already exists.
	 *
	 * @param  string $table_name Table name.
	 * @return bool
	 */
	protected static function table_exists( $table_name ) {
		$wpdb = self::get_wpdb();

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Schema existence checks must query the database directly during installs/upgrades.
		$existing_table = $wpdb->get_var(
			$wpdb->prepare(
				'SHOW TABLES LIKE %s',
				$table_name
			)
		);

		return $table_name === $existing_table;
	}

	/**
	 * Determine whether one table is missing required columns.
	 *
	 * @param  string $table_name Table name.
	 * @return bool
	 */
	protected static function table_missing_required_columns( $table_name ) {
		$required_columns_map = NXTAF_DB_Schema::get_required_columns_map();

		if ( empty( $required_columns_map[ $table_name ] ) || ! is_array( $required_columns_map[ $table_name ] ) ) {
			return false;
		}

		$existing_columns = self::get_table_columns( $table_name );

		if ( empty( $existing_columns ) ) {
			return true;
		}

		foreach ( $required_columns_map[ $table_name ] as $column_name ) {
			if ( ! in_array( $column_name, $existing_columns, true ) ) {
				return true;
			}
		}

		return false;
	}

	/**
	 * Get the existing column names for one table.
	 *
	 * @param  string $table_name Table name.
	 * @return string[]
	 */
	protected static function get_table_columns( $table_name ) {
		$wpdb = self::get_wpdb();

		if ( '' === (string) $table_name ) {
			return array();
		}

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Schema existence checks must query the database directly during installs/upgrades.
		$results = $wpdb->get_col(
			$wpdb->prepare(
				'SELECT COLUMN_NAME FROM INFORMATION_SCHEMA.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = %s',
				$table_name
			)
		);

		return is_array( $results ) ? array_values( array_filter( array_map( 'strval', $results ) ) ) : array();
	}
}
