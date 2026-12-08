<?php
/**
 * Database schema and lifecycle.
 *
 * @package SafeMediaCleaner
 */

namespace SafeMediaCleaner;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** Installer service. */
final class Installer {

	const DB_VERSION = '9';

	/**
	 * Install plugin storage on activation.
	 *
	 * @param bool|null $network_wide Activate every network site.
	 */
	public static function activate( ?bool $network_wide = false ): void {
		if ( $network_wide && is_multisite() ) {
			self::network( 'activate' );
			return;
		}
		self::install();
		Routing_Window::interrupt( 'activation' );
		Routing_Window::repair();
		Quarantine::ensure_dir();
		Deferred_Index::repair();
	}

	/**
	 * Unschedule plugin background work.
	 *
	 * @param bool|null $network_wide Deactivate every network site.
	 */
	public static function deactivate( ?bool $network_wide = false ): void {
		if ( $network_wide && is_multisite() ) {
			self::network( 'deactivate' );
			return;
		}
		wp_clear_scheduled_hook( Scan_Runner::CRON_HOOK );
		wp_clear_scheduled_hook( Scan_Runner::CLEANUP_HOOK );
		wp_clear_scheduled_hook( Status_Index::HOOK );
		wp_clear_scheduled_hook( Deferred_Index::HOOK );
		wp_clear_scheduled_hook( Maintenance::HOOK );
		wp_clear_scheduled_hook( Routing_Window::HOOK );
		Routing_Window::interrupt( 'deactivation' );
		// Legacy shared slot only; current challenges expire under their own ticket keys.
		delete_transient( Server_Watch::PROBE );
		Scan_Runner::cancel();
		delete_option( Request_Watcher::RATE_OPTION );
	}

	/**
	 * Run a fixed lifecycle method on every current network site in bounded pages.
	 *
	 * @param string $method Internal activate/deactivate method.
	 * @throws \RuntimeException Failed network inventory.
	 */
	private static function network( string $method ): void {
		global $wpdb;
		$after = 0;
		do {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Fresh keyset network lifecycle enumeration, at most one hundred IDs.
			$ids = $wpdb->get_col( $wpdb->prepare( "SELECT blog_id FROM {$wpdb->blogs} WHERE blog_id>%d ORDER BY blog_id LIMIT 100", $after ) );
			if ( $wpdb->last_error || ! is_array( $ids ) ) {
				throw new \RuntimeException( 'safe_media_cleaner_network_inventory_failed' );
			}
			foreach ( $ids as $id ) {
				$after = (int) $id;
				switch_to_blog( $after );
				try {
					self::$method( false );
				} finally {
					restore_current_blog();
				}
			}
			$count = count( $ids );
		} while ( 100 === $count );
	}

	/**
	 * Initialize a newly provisioned site only while this plugin is network active.
	 *
	 * @param \WP_Site $site Newly initialized site.
	 */
	public static function new_site( \WP_Site $site ): void {
		if ( ! is_multisite() || ! array_key_exists( plugin_basename( SAFE_MEDIA_CLEANER_PATH . 'rapid-media-reclaim.php' ), (array) get_site_option( 'active_sitewide_plugins', array() ) ) ) {
			return;
		}
		switch_to_blog( (int) $site->blog_id );
		try {
			self::activate();
		} finally {
			restore_current_blog();
		}
	}

	/**
	 * Upgrade storage when the schema version changes.
	 */
	public static function maybe_upgrade(): void {
		if ( get_option( 'safe_media_cleaner_db_version' ) !== self::DB_VERSION ) {
				self::install();
		}
	}


	/**
	 * Restore all active recovery records; unresolved manifests block destructive uninstall.
	 */
	public static function restore_for_uninstall(): bool {
		global $wpdb;
		$table = self::table( 'quarantine' );
		$ids   = $wpdb->get_col( $wpdb->prepare( "SELECT DISTINCT attachment_id FROM {$table} WHERE status=%s", 'quarantined' ) ); // phpcs:ignore PluginCheck.Security.DirectDB.UnescapedDBParameter, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Custom index/recovery query requires current database state; identifiers are internal, values are prepared or integer-normalized.
		if ( $wpdb->last_error ) {
			return false; }
		$result = Quarantine::restore( array_map( 'intval', (array) $ids ) );
		if ( ! empty( $result['failed'] ) ) {
			return false; }
		$remaining = $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$table} WHERE status=%s", 'quarantined' ) ); // phpcs:ignore PluginCheck.Security.DirectDB.UnescapedDBParameter, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Custom index/recovery query requires current database state; identifiers are internal, values are prepared or integer-normalized.
		return ! $wpdb->last_error && 0 === (int) $remaining && self::quarantine_directory_clear();
	}

	/**
	 * Streaming, constant-memory preflight: even empty unknown directories require review.
	 */
	public static function quarantine_directory_clear(): bool {
		$name = get_option( Quarantine::DIR_OPTION );
		if ( ! $name ) {
			return true; }
		if ( ! is_string( $name ) || ! preg_match( '/^smc-quarantine-[a-z0-9]{16}$/D', $name ) ) {
			return false; }
		$uploads = wp_get_upload_dir();
		$path    = trailingslashit( $uploads['basedir'] ) . $name;
		if ( is_link( $path ) ) {
			return false; }
		// A failed stat can mean inaccessible storage, not an empty directory.
		if ( ! file_exists( $path ) ) {
			return false; }
		if ( ! is_dir( $path ) || ! is_readable( $path ) ) {
			return false; }
		try {
			$entries = new \DirectoryIterator( $path );
			foreach ( $entries as $entry ) {
				if ( $entry->isDot() ) {
					continue; }
				if ( $entry->isLink() || ! $entry->isFile() || ! $entry->isReadable() || ! in_array( $entry->getFilename(), array( '.htaccess', 'index.php', 'web.config' ), true ) ) {
					return false; }
			}
		} catch ( \Throwable $error ) {
			return false; }
		return true;
	}

	/**
	 * Return the plugin table names.
	 */
	public static function tables(): array {
		global $wpdb;
		return array(
			'ledger_payloads' => $wpdb->prefix . 'safe_media_cleaner_ledger_payloads',
			'ledger_events'   => $wpdb->prefix . 'safe_media_cleaner_ledger_events',
			'pending'         => $wpdb->prefix . 'safe_media_cleaner_pending',
			'status'          => $wpdb->prefix . 'safe_media_cleaner_status',
			'discovery'       => $wpdb->prefix . 'safe_media_cleaner_discovery',
			'files'           => $wpdb->prefix . 'safe_media_cleaner_files',
			'refs'            => $wpdb->prefix . 'safe_media_cleaner_refs',
			'quarantine'      => $wpdb->prefix . 'safe_media_cleaner_quarantine',
		);
	}

	/**
	 * Resolve an internal plugin table name.
	 *
	 * @param string $name Name.
	 */
	public static function table( string $name ): string {
		return self::tables()[ $name ];
	}

	/**
	 * Create or upgrade the plugin tables.
	 */
	public static function install(): void {
		global $wpdb;
		require_once ABSPATH . 'wp-admin/includes/upgrade.php';

		$charset = $wpdb->get_charset_collate();
		$t       = self::tables();

		dbDelta(
			"CREATE TABLE {$t['files']} (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			attachment_id bigint(20) unsigned NOT NULL,
			path varchar(255) NOT NULL,
			name varchar(191) NOT NULL DEFAULT '',
			kind varchar(20) NOT NULL DEFAULT 'original',
			size_name varchar(64) NOT NULL DEFAULT '',
			bytes bigint(20) unsigned NOT NULL DEFAULT 0,
			generation int(10) unsigned NOT NULL DEFAULT 0,
			PRIMARY KEY  (id),
			KEY attachment (attachment_id,generation),
			KEY path (path(191)),
			KEY shared_path (generation,kind,path(128),attachment_id),
			KEY name (generation,name),
			KEY generation (generation)
			) $charset;"
		);

		dbDelta(
			"CREATE TABLE {$t['refs']} (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			attachment_id bigint(20) unsigned NOT NULL,
			strength varchar(8) NOT NULL DEFAULT 'strong',
			source_type varchar(32) NOT NULL,
			source_id bigint(20) unsigned NOT NULL DEFAULT 0,
			source_key varchar(191) NOT NULL DEFAULT '',
			context varchar(191) NOT NULL DEFAULT '',
			match_type varchar(12) NOT NULL DEFAULT 'id',
			generation int(10) unsigned NOT NULL DEFAULT 0,
			PRIMARY KEY  (id),
			KEY attachment (attachment_id,generation,strength),
			KEY source (source_type,source_id),
			KEY generation (generation)
			) $charset;"
		);

		dbDelta(
			"CREATE TABLE {$t['quarantine']} (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			attachment_id bigint(20) unsigned NOT NULL,
			owner_id bigint(20) unsigned NOT NULL DEFAULT 0,
			purge_intent tinyint(1) unsigned NOT NULL DEFAULT 0,
			ledger_pending tinyint(1) unsigned NOT NULL DEFAULT 0,
			status varchar(12) NOT NULL DEFAULT 'quarantined',
			files longtext NOT NULL,
			bytes bigint(20) unsigned NOT NULL DEFAULT 0,
			user_id bigint(20) unsigned NOT NULL DEFAULT 0,
			batch varchar(32) NOT NULL DEFAULT '',
			hits int(10) unsigned NOT NULL DEFAULT 0,
			last_hit_at datetime NULL DEFAULT NULL,
			created_at datetime NOT NULL,
			updated_at datetime NOT NULL,
			PRIMARY KEY  (id),
			KEY attachment_id (attachment_id),
			KEY owner_id (owner_id,status),
			KEY status (status),
			KEY ledger_pending (ledger_pending),
			KEY batch (batch)
			) $charset;"
		);

		dbDelta(
			"CREATE TABLE {$t['status']} (
			generation int(10) unsigned NOT NULL,
			attachment_id bigint(20) unsigned NOT NULL,
			used tinyint(1) unsigned NOT NULL DEFAULT 0,
			weak_ref tinyint(1) unsigned NOT NULL DEFAULT 0,
			weak_name tinyint(1) unsigned NOT NULL DEFAULT 0,
			bytes bigint(20) unsigned NOT NULL DEFAULT 0,
			is_copy tinyint(1) unsigned NOT NULL DEFAULT 0,
			PRIMARY KEY  (generation,attachment_id),
			KEY flags (generation,is_copy,used,bytes)
			) $charset;"
		);

		dbDelta(
			"CREATE TABLE {$t['pending']} (
			phase varchar(12) NOT NULL,
			source_id bigint(20) unsigned NOT NULL,
			revision char(32) NOT NULL,
			queued_at datetime NOT NULL,
			attempts int(10) unsigned NOT NULL DEFAULT 0,
			PRIMARY KEY  (phase,source_id),
			KEY queued (queued_at),
			KEY attempts (attempts)
			) $charset;"
		);

		dbDelta(
			"CREATE TABLE {$t['ledger_payloads']} (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			version tinyint(3) unsigned NOT NULL DEFAULT 1,
			payload_key char(64) NOT NULL,
			root_key char(64) NOT NULL,
			record_id bigint(20) unsigned NOT NULL,
			attachment_id bigint(20) unsigned NOT NULL,
			bytes bigint(20) unsigned NOT NULL DEFAULT 0,
			manifest_files int(10) unsigned NOT NULL DEFAULT 0,
			origin varchar(12) NOT NULL,
			storage_state varchar(12) NOT NULL DEFAULT 'unknown',
			updated_at datetime NOT NULL,
			PRIMARY KEY  (id),
			UNIQUE KEY payload_key (payload_key),
			KEY root_key (root_key),
			KEY record_id (record_id),
			KEY storage (storage_state,bytes,updated_at)
			) $charset;"
		);
		dbDelta(
			"CREATE TABLE {$t['ledger_events']} (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			version tinyint(3) unsigned NOT NULL DEFAULT 1,
			payload_key char(64) NOT NULL,
			record_id bigint(20) unsigned NOT NULL,
			attachment_id bigint(20) unsigned NOT NULL,
			operation varchar(12) NOT NULL,
			result varchar(12) NOT NULL DEFAULT 'pending',
			bytes bigint(20) unsigned NOT NULL DEFAULT 0,
			coverage varchar(12) NOT NULL,
			created_at datetime NOT NULL,
			updated_at datetime NOT NULL,
			PRIMARY KEY  (id),
			UNIQUE KEY operation_payload (payload_key,operation),
			KEY result (result,operation,bytes),
			KEY record_id (record_id)
			) $charset;"
		);
		// No legacy statuses are imported as historical events.
		add_option( Operation_Ledger::STARTED, current_time( 'mysql', true ), '', false );

		// Read on every request: keep these two tiny options autoloaded.
		update_option( 'safe_media_cleaner_db_version', self::DB_VERSION, true );
		add_option( Settings::OPTION, Settings::defaults(), '', true );
		if ( function_exists( 'wp_set_option_autoload_values' ) ) {
			wp_set_option_autoload_values(
				array(
					'safe_media_cleaner_db_version' => true,
					Settings::OPTION                => true,
				)
			);
		}
		add_option( 'safe_media_cleaner_index_generation', 0, '', false );
	}
}
