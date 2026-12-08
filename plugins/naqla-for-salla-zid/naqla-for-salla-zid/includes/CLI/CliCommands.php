<?php
/**
 * WP-CLI Commands for Naqla Store Migrator for Salla and Zid.
 *
 * Commands:
 *  - wp naqla-sz import <file> --platform=auto --type=products [--dry-run]
 *  - wp naqla-sz rollback <batch_id>
 *  - wp naqla-sz stats
 *
 * @package NaqlaSallaZid\CLI
 */

declare(strict_types=1);

namespace NaqlaSallaZid\CLI;

use NaqlaSallaZid\Core\Database;
use NaqlaSallaZid\Migrator\MigrationEngine;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class CliCommands {

	public static function register(): void {
		if ( ! defined( 'WP_CLI' ) || ! WP_CLI || ! class_exists( 'WP_CLI' ) ) {
			return;
		}

		\WP_CLI::add_command( 'naqla-sz', __CLASS__ );
	}

	/**
	 * Import a raw Salla or Zid CSV/XLSX export file into WooCommerce.
	 *
	 * @param array<int, string>    $args       File path.
	 * @param array<string, string> $assoc_args Options.
	 */
	public function import( array $args, array $assoc_args ): void {
		$file = $args[0] ?? '';
		if ( '' === $file || ! is_readable( $file ) ) {
			\WP_CLI::error( 'Please provide a readable .xlsx or .csv file path.' );
		}

		$platform = sanitize_key( $assoc_args['platform'] ?? 'auto' );
		$type     = sanitize_key( $assoc_args['type'] ?? 'products' );
		$dry_run  = isset( $assoc_args['dry-run'] );

		$staged = MigrationEngine::stage_file( $file, basename( $file ), $type, $platform );
		if ( ! $staged['ok'] ) {
			\WP_CLI::error( (string) $staged['message'] );
		}

		\WP_CLI::log( sprintf( 'Detected platform: %s | Rows: %d', strtoupper( (string) $staged['platform'] ), (int) $staged['total_rows'] ) );

		$batch = MigrationEngine::start_batch_from_job( (string) $staged['job_id'], (string) $staged['platform'], array(), $dry_run );
		if ( ! $batch['ok'] ) {
			\WP_CLI::error( (string) $batch['message'] );
		}

		$offset = 0;
		do {
			$res = MigrationEngine::process_chunk( (int) $batch['batch_id'], (string) $staged['job_id'], $offset );
			if ( ! $res['ok'] ) {
				\WP_CLI::error( (string) $res['message'] );
			}
			\WP_CLI::log( sprintf( 'Processed %d/%d (created=%d, updated=%d, failed=%d)', $res['next_offset'], $res['total'], $res['created'], $res['updated'], $res['failed'] ) );
			$offset = (int) $res['next_offset'];
		} while ( ! empty( $res['has_more'] ) );

		\WP_CLI::success( sprintf( 'Import batch #%d completed.', (int) $batch['batch_id'] ) );
	}

	/**
	 * Roll back an imported batch by ID.
	 *
	 * @param array<int, string> $args Batch ID.
	 */
	public function rollback( array $args ): void {
		$batch_id = isset( $args[0] ) ? absint( $args[0] ) : 0;
		if ( $batch_id <= 0 ) {
			\WP_CLI::error( 'Provide a valid batch ID.' );
		}
		$res = MigrationEngine::rollback_batch( $batch_id );
		\WP_CLI::success( sprintf( 'Rolled back batch #%d (products=%d, orders=%d, images=%d, redirects=%d).', $batch_id, $res['products'] ?? 0, $res['orders'] ?? 0, $res['images'] ?? 0, $res['redirects'] ?? 0 ) );
	}

	/**
	 * Display migration statistics.
	 */
	public function stats(): void {
		foreach ( Database::get_stats() as $k => $v ) {
			\WP_CLI::log( sprintf( '%s: %d', $k, $v ) );
		}
	}
}
