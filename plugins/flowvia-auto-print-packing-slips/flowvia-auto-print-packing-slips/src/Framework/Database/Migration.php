<?php
/**
 * A versioned schema change. Use dbDelta()-compatible SQL in up().
 *
 * Example:
 *   final class CreateRunsTable extends Migration {
 *       public function version(): string { return '1.0.0'; }
 *       public function up(): void {
 *           $this->delta( "CREATE TABLE {$this->table( 'runs' )} (
 *               id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
 *               status varchar(20) NOT NULL DEFAULT 'pending',
 *               created_at datetime NOT NULL,
 *               PRIMARY KEY  (id),
 *               KEY status (status)
 *           ) {$this->charset()};" );
 *       }
 *       public function down(): void { $this->drop( 'runs' ); }
 *   }
 *
 * @package Flowvia\AutoPrintPackingSlips
 */

namespace Flowvia\AutoPrintPackingSlips\Framework\Database;

defined( 'ABSPATH' ) || exit;

abstract class Migration {

	public function __construct( protected string $prefix ) {}

	/** Plugin DB version this migration brings the schema to, e.g. "1.2.0". */
	abstract public function version(): string;

	abstract public function up(): void;

	/** Reverse the migration (used on uninstall when data removal is enabled). */
	public function down(): void {}

	/** Full table name: wp_{plugin_prefix}_{name}. */
	protected function table( string $name ): string {
		global $wpdb;
		return $wpdb->prefix . $this->prefix . '_' . $name;
	}

	protected function charset(): string {
		global $wpdb;
		return $wpdb->get_charset_collate();
	}

	/** @return string[] Messages from dbDelta. */
	protected function delta( string $sql ): array {
		require_once ABSPATH . 'wp-admin/includes/upgrade.php';
		return dbDelta( $sql );
	}

	protected function drop( string $name ): void {
		global $wpdb;
		$wpdb->query( 'DROP TABLE IF EXISTS ' . esc_sql( $this->table( $name ) ) ); // phpcs:ignore WordPress.DB
	}
}
