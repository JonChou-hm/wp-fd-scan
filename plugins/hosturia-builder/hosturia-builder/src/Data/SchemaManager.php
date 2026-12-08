<?php
/**
 * Custom table creation and upgrades.
 *
 * @package Hosturia\Builder
 */

declare(strict_types=1);

namespace Hosturia\Builder\Data;

use Hosturia\Builder\Contracts\LoggerInterface;

defined( 'ABSPATH' ) || exit;

/**
 * Owns the plugin's two tables. Runs dbDelta only when HOSTURIA_BUILDER_DB_VERSION changes,
 * so a normal request costs one autoloaded option read and nothing else.
 *
 * The version is recorded only after both tables were found in the database.
 * When they could not be created (for example the database user may not
 * create tables), the version stays unset, the plugin keeps its features off
 * (SchemaNotice tells the administrator) and the creation is tried again.
 */
final class SchemaManager {

	public const OPTION_VERSION = 'hosturia_builder_db_version';

	public const TABLE_DOCUMENTS  = 'hosturia_builder_documents';
	public const TABLE_CONDITIONS = 'hosturia_builder_conditions';
	// Table of the removed Widget Creator (1.4 and older): dropped on upgrade.
	private const TABLE_LEGACY_WIDGETS = 'hosturia_builder_widgets';

	// After a failed creation, wait this long before trying again (seconds).
	private const RETRY_AFTER     = 5 * MINUTE_IN_SECONDS;
	private const TRANSIENT_RETRY = 'hosturia_builder_schema_retry';

	/**
	 * Full table name with the site prefix.
	 *
	 * @param string $table One of the TABLE_* constants.
	 */
	public static function table( string $table ): string {
		global $wpdb;

		return $wpdb->prefix . $table;
	}

	/**
	 * Constructor.
	 *
	 * @param LoggerInterface|null $logger Logger for a failed creation (none during activation).
	 */
	public function __construct(
		private readonly ?LoggerInterface $logger = null
	) {}

	/**
	 * Whether the tables exist (in this or an older version that still
	 * waits for its upgrade). False after a creation that failed.
	 */
	public function is_installed(): bool {
		return false !== get_option( self::OPTION_VERSION );
	}

	/**
	 * Whether the tables are installed in the current version.
	 */
	public function is_ready(): bool {
		return get_option( self::OPTION_VERSION ) === HOSTURIA_BUILDER_DB_VERSION;
	}

	/**
	 * Install or upgrade the tables when the stored version is older. After
	 * a failure the next try waits a few minutes, so a site whose database
	 * refuses the tables is not slowed down on every request.
	 *
	 * @return bool Whether the tables are ready.
	 */
	public function maybe_upgrade(): bool {
		if ( $this->is_ready() ) {
			return true;
		}
		if ( false !== get_transient( self::TRANSIENT_RETRY ) ) {
			return false;
		}

		return $this->install();
	}

	/**
	 * Create or update all tables, then check that they exist.
	 *
	 * @return bool False when a table is missing afterwards.
	 */
	public function install(): bool {
		global $wpdb;

		require_once ABSPATH . 'wp-admin/includes/upgrade.php';

		$charset    = $wpdb->get_charset_collate();
		$documents  = self::table( self::TABLE_DOCUMENTS );
		$conditions = self::table( self::TABLE_CONDITIONS );

		// A refused query must not print into the activation response; the result is checked below.
		$suppressed = $wpdb->suppress_errors( true );

		// dbDelta needs two spaces after PRIMARY KEY and one field per line.
		dbDelta(
			"CREATE TABLE {$documents} (
				id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
				post_id bigint(20) unsigned NOT NULL,
				doc_type varchar(32) NOT NULL DEFAULT 'page',
				schema_version smallint(5) unsigned NOT NULL DEFAULT 1,
				content longtext NOT NULL,
				css mediumtext NOT NULL,
				css_hash char(32) NOT NULL DEFAULT '',
				assets text NOT NULL,
				updated_at datetime NOT NULL,
				PRIMARY KEY  (id),
				UNIQUE KEY post_id (post_id),
				KEY doc_type (doc_type)
			) {$charset};"
		);

		dbDelta(
			"CREATE TABLE {$conditions} (
				id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
				template_id bigint(20) unsigned NOT NULL,
				template_type varchar(32) NOT NULL,
				rule varchar(8) NOT NULL DEFAULT 'include',
				context varchar(32) NOT NULL,
				subject varchar(64) NOT NULL DEFAULT '',
				object_id bigint(20) unsigned NOT NULL DEFAULT 0,
				language varchar(12) NOT NULL DEFAULT '',
				specificity tinyint(3) unsigned NOT NULL DEFAULT 0,
				priority tinyint(3) unsigned NOT NULL DEFAULT 10,
				active tinyint(1) unsigned NOT NULL DEFAULT 1,
				updated_at datetime NOT NULL DEFAULT '1970-01-01 00:00:00',
				PRIMARY KEY  (id),
				KEY lookup (template_type,active,context,object_id),
				KEY template_id (template_id)
			) {$charset};"
		);

		$wpdb->suppress_errors( $suppressed );

		$missing = $this->missing_tables();
		if ( array() !== $missing ) {
			$this->logger?->error( 'The database tables could not be created.', array( 'tables' => $missing ) );

			// Not installed: forget the version so the next upgrade check tries again.
			delete_option( self::OPTION_VERSION );
			set_transient( self::TRANSIENT_RETRY, 1, self::RETRY_AFTER );

			return false;
		}

		$this->drop_legacy();
		delete_transient( self::TRANSIENT_RETRY );
		update_option( self::OPTION_VERSION, HOSTURIA_BUILDER_DB_VERSION, true );

		return true;
	}

	/**
	 * The plugin's tables that are not in the database (full names).
	 *
	 * @return string[]
	 */
	public function missing_tables(): array {
		global $wpdb;

		$missing = array();
		foreach ( array( self::TABLE_DOCUMENTS, self::TABLE_CONDITIONS ) as $table ) {
			$name = self::table( $table );
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Runs only on install and upgrade.
			$found = $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $name ) ) );
			if ( ! is_string( $found ) || 0 !== strcasecmp( $found, $name ) ) {
				$missing[] = $name;
			}
		}

		return $missing;
	}

	/**
	 * Drop all tables (uninstall only).
	 */
	public function drop(): void {
		global $wpdb;

		foreach ( array( self::TABLE_DOCUMENTS, self::TABLE_CONDITIONS, self::TABLE_LEGACY_WIDGETS ) as $table ) {
			$name = self::table( $table );
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.SchemaChange, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Uninstall only.
			$wpdb->query( $wpdb->prepare( 'DROP TABLE IF EXISTS %i', $name ) );
		}

		delete_option( self::OPTION_VERSION );
		delete_transient( self::TRANSIENT_RETRY );
	}

	/**
	 * Remove what the Widget Creator (removed in 1.5.0) left: its table and
	 * its capability.
	 */
	private function drop_legacy(): void {
		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.SchemaChange, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- One-time upgrade.
		$wpdb->query( $wpdb->prepare( 'DROP TABLE IF EXISTS %i', self::table( self::TABLE_LEGACY_WIDGETS ) ) );

		foreach ( wp_roles()->role_objects as $role ) {
			$role->remove_cap( 'hosturia_builder_manage_widgets' );
		}
	}
}
