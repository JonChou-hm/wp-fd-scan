<?php
/**
 * Printers and the print-job queue.
 *
 * @package Flowvia\AutoPrintPackingSlips
 */

namespace Flowvia\AutoPrintPackingSlips\Database\Migrations;

use Flowvia\AutoPrintPackingSlips\Framework\Database\Migration;

defined( 'ABSPATH' ) || exit;

final class CreateTables extends Migration {

	public function version(): string {
		return '1.0.4';
	}

	public function up(): void {
		$this->delta(
			"CREATE TABLE {$this->table( 'printers' )} (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			name varchar(190) NOT NULL DEFAULT '',
			email varchar(190) NOT NULL DEFAULT '',
			enabled tinyint(1) NOT NULL DEFAULT 1,
			auto_print tinyint(1) NOT NULL DEFAULT 1,
			created_at datetime NOT NULL,
			PRIMARY KEY  (id)
		) {$this->charset()};"
		);

		$this->delta(
			"CREATE TABLE {$this->table( 'jobs' )} (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			printer_id bigint(20) unsigned NOT NULL,
			printer_name varchar(190) NOT NULL DEFAULT '',
			order_id bigint(20) unsigned NOT NULL DEFAULT 0,
			source varchar(20) NOT NULL DEFAULT 'auto',
			status varchar(20) NOT NULL DEFAULT 'pending',
			payload longtext NOT NULL,
			error varchar(255) NOT NULL DEFAULT '',
			user_id bigint(20) unsigned NOT NULL DEFAULT 0,
			created_at datetime NOT NULL,
			sent_at datetime NULL,
			printed_at datetime NULL,
			PRIMARY KEY  (id),
			KEY printer_status (printer_id, status),
			KEY order_id (order_id),
			KEY created_at (created_at)
		) {$this->charset()};"
		);
	}

	public function down(): void {
		$this->drop( 'jobs' );
		$this->drop( 'printers' );
	}
}
