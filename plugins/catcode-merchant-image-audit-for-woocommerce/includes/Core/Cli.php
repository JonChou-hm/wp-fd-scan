<?php
/**
 * WP-CLI: wp catcode-mia scan | summary | export.
 *
 * @package CatcodeMia
 */

namespace CatcodeMia\Core;

defined( 'ABSPATH' ) || exit;

class Cli {

	public static function register(): void {
		if ( class_exists( '\WP_CLI' ) ) {
			\WP_CLI::add_command( 'catcode-mia', __CLASS__ );
		}
	}

	/**
	 * Audit all product images (clears the previous results).
	 *
	 * ## OPTIONS
	 *
	 * [--batch=<n>]
	 * : Products per batch. Default 100.
	 *
	 * @param array<int,string>    $args  Positional.
	 * @param array<string,string> $assoc Options.
	 */
	public function scan( $args, $assoc ): void {
		$batch = isset( $assoc['batch'] ) ? max( 1, (int) $assoc['batch'] ) : 100;
		$state = Scanner::start( 'cli' );
		\WP_CLI::log( sprintf( 'Products to audit: %d', (int) $state['total'] ) );
		do {
			$state = Scanner::step( $batch );
			\WP_CLI::log( sprintf( '%d / %d', (int) $state['done'], (int) $state['total'] ) );
		} while ( 'running' === $state['status'] );
		$this->summary( array(), array() );
	}

	/**
	 * Counters of the last audit.
	 *
	 * @param array<int,string>    $args  Positional.
	 * @param array<string,string> $assoc Options.
	 */
	public function summary( $args, $assoc ): void {
		foreach ( Store::summary() as $key => $value ) {
			\WP_CLI::log( sprintf( '%-12s %d', $key, $value ) );
		}
	}

	/**
	 * Write the audit to a CSV file.
	 *
	 * ## OPTIONS
	 *
	 * <file>
	 * : Path of the CSV file.
	 *
	 * [--all]
	 * : Every image, not only the problems.
	 *
	 * [--delimiter=<char>]
	 * : , or ;. Default ,.
	 *
	 * @param array<int,string>    $args  Positional.
	 * @param array<string,string> $assoc Options.
	 */
	public function export( $args, $assoc ): void {
		$fh = fopen( $args[0], 'wb' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fopen -- CLI writes to a path the operator chose.
		if ( ! $fh ) {
			\WP_CLI::error( 'Cannot write ' . $args[0] );
		}
		$lines = Csv::write( $fh, empty( $assoc['all'] ), isset( $assoc['delimiter'] ) ? (string) $assoc['delimiter'] : ',' );
		fclose( $fh ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose -- see above.
		\WP_CLI::success( sprintf( '%d lines written to %s', $lines, $args[0] ) );
	}
}
