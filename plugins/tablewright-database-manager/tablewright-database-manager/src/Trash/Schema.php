<?php

declare(strict_types=1);

namespace Tablewright\DatabaseManager\Trash;

defined( 'ABSPATH' ) || exit;

/** Creates this plugin's two small tables. Versioned, so a later change is explicit. */
final class Schema {
	public const VERSION = '1';
	public const OPTION  = 'tablewright_dm_schema';

	/** Set when this request could not create a table: the database error, or a short reason. */
	private static string $failed = '';

	public static function table( string $name ): string {
		global $wpdb;
		return $wpdb->prefix . 'tablewright_dm_' . $name;
	}

	public static function ensure(): void {
		global $wpdb;
		static $done = array(); // Per table prefix, so a switch_to_blog() on a network still prepares each site.
		if ( isset( $done[ $wpdb->prefix ] ) ) {
			return;
		}
		$done[ $wpdb->prefix ] = true;
		if ( get_option( self::OPTION ) === self::VERSION ) {
			return;
		}
		require_once ABSPATH . 'wp-admin/includes/upgrade.php';
		$charset = $wpdb->get_charset_collate();
		$trash   = self::table( 'trash' );
		$snaps   = self::table( 'snapshots' );
		dbDelta(
			"CREATE TABLE {$trash} (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  kind varchar(10) NOT NULL,
  label varchar(191) NOT NULL,
  group_key varchar(64) NOT NULL,
  items int(11) NOT NULL DEFAULT 0,
  bytes bigint(20) unsigned NOT NULL DEFAULT 0,
  payload longtext NOT NULL,
  renamed_to varchar(64) NOT NULL DEFAULT '',
  user_id bigint(20) unsigned NOT NULL DEFAULT 0,
  created_at datetime NOT NULL,
  expires_at datetime NOT NULL,
  PRIMARY KEY  (id),
  KEY group_key (group_key),
  KEY expires_at (expires_at)
) {$charset};"
		);
		dbDelta(
			"CREATE TABLE {$snaps} (
  day date NOT NULL,
  db_bytes bigint(20) unsigned NOT NULL DEFAULT 0,
  autoload_bytes bigint(20) unsigned NOT NULL DEFAULT 0,
  autoload_count int(11) NOT NULL DEFAULT 0,
  groups_json longtext NULL,
  PRIMARY KEY  (day)
) {$charset};"
		);
		// Save the version only when both tables exist, so a failed creation is retried on the next request.
		foreach ( array( $trash, $snaps ) as $name ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- checks the table exists right after creating it; a cached answer would defeat the check.
			if ( $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $name ) ) ) !== $name ) {
				self::$failed = '' !== $wpdb->last_error ? $wpdb->last_error : $name;
				return;
			}
		}
		update_option( self::OPTION, self::VERSION, false );
	}

	/** Tells admins when the tables could not be created, instead of failing quietly later. */
	public static function notice(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		self::ensure();
		if ( '' === self::$failed ) {
			return;
		}
		printf(
			'<div class="notice notice-error"><p>%s</p><p><code>%s</code></p></div>',
			esc_html__( 'Tablewright Database Manager could not create its database tables, so the trash and the growth history are off. It tries again on every admin page. Ask your host whether this database user may create tables. The database said:', 'tablewright-database-manager' ),
			esc_html( self::$failed )
		);
	}
}
