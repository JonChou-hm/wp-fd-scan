<?php
/**
 * Private log table. Replaces the log files used up to 1.0.8; those are imported and deleted.
 *
 * @package Flowvia\AutoPrintPackingSlips
 */

namespace Flowvia\AutoPrintPackingSlips\Database\Migrations;

use Flowvia\AutoPrintPackingSlips\Framework\Database\Migration;

defined( 'ABSPATH' ) || exit;

final class PrivateLogs extends Migration {

	public function version(): string {
		return '1.0.9';
	}

	public function up(): void {
		$this->delta(
			"CREATE TABLE {$this->table( 'logs' )} (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			created_at datetime NOT NULL,
			message longtext NOT NULL,
			entry_key varchar(64) NULL,
			PRIMARY KEY  (id),
			KEY created_at (created_at),
			UNIQUE KEY entry_key (entry_key)
		) {$this->charset()};"
		);

		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Confirm the table exists before the version is recorded.
		if ( $this->table( 'logs' ) !== $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $this->table( 'logs' ) ) ) ) ) {
			throw new \RuntimeException( 'The log table could not be created.' );
		}

		// Import and delete the log files of earlier versions.
		\flowvia_auto_print_packing_slips()->logger()->import_legacy_files();
	}

	public function down(): void {
		$this->drop( 'logs' );
	}
}
