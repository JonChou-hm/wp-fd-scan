<?php

declare(strict_types=1);

namespace Tablewright\DatabaseManager\Cli;

defined( 'ABSPATH' ) || exit;

use Tablewright\DatabaseManager\Actions\ActionLog;
use Tablewright\DatabaseManager\Dataset;
use Tablewright\DatabaseManager\Growth\Snapshots;
use Tablewright\DatabaseManager\ScanRun;
use Tablewright\DatabaseManager\Trash\Trash;
use WP_CLI;
use Tablewright\DatabaseManager\Findings\Findings;


/**
 * Database size, owners and growth, from the command line.
 *
 * Reading never changes anything. The cleanups only describe what they would do until you pass --yes.
 * Output has no stored option values.
 */
final class Commands {
	public static function register(): void {
		ActionLog::setSource( 'CLI' );
		WP_CLI::add_command( 'tablewright', self::class );
		WP_CLI::add_command( 'tablewright trash', TrashCommands::class );
		WP_CLI::add_command( 'tablewright cleanup', CleanupCommands::class );
		WP_CLI::add_command( 'tablewright woo', WooCommands::class );
		WP_CLI::add_command( 'tablewright comments', CommentsCommands::class );
		WP_CLI::add_command( 'tablewright posts', PostsCommands::class );
		WP_CLI::add_command( 'tablewright charset', CharsetCommands::class );
		WP_CLI::add_command( 'tablewright meta', MetaCommands::class );
		WP_CLI::add_command( 'tablewright locks', LocksCommands::class );
		WP_CLI::add_command( 'tablewright dupes', DupesCommands::class );
		WP_CLI::add_command( 'tablewright cron', CronCommands::class );
		WP_CLI::add_command( 'tablewright embeds', EmbedsCommands::class );
		WP_CLI::add_command( 'tablewright terms', TermsCommands::class );
	}

	/** @return array<string,mixed> The stored report, or exits with an error that says how to make one. */
	public static function report(): array {
		$r = ScanRun::report();
		if ( null === $r ) {
			WP_CLI::error( 'No scan yet. Run: wp tablewright scan' );
		}
		return $r;
	}

	/**
	 * Runs a full scan. It only reads.
	 *
	 * ## OPTIONS
	 *
	 * [--format=<format>]
	 * : table (default) or json.
	 *
	 * ## EXAMPLES
	 *
	 *     wp tablewright scan
	 *
	 * @param list<string>         $args
	 * @param array<string,string> $assoc
	 */
	public function scan( array $args, array $assoc ): void {
		ScanRun::start();
		do {
			$state = ScanRun::step( 20.0 );
		} while ( 'done' !== $state['phase'] );
		Findings::refresh(); // Keeps the menu badge in step with a scan run from here.
		$this->summary( array(), $assoc );
	}

	/**
	 * Shows sizes and when the last scan ran.
	 *
	 * ## OPTIONS
	 *
	 * [--format=<format>]
	 * : table (default) or json.
	 *
	 * @param list<string>         $args
	 * @param array<string,string> $assoc
	 */
	public function summary( array $args, array $assoc ): void {
		$r    = self::report();
		$data = array(
			'tested_at'      => (string) $r['tested_at'],
			'coverage'       => (string) $r['coverage'],
			'db_bytes'       => (int) $r['db_bytes'],
			'autoload_count' => (int) $r['autoload_count'],
			'autoload_bytes' => (int) $r['autoload_bytes'],
			'options_count'  => (int) $r['options_count'],
			'trash_bytes'    => Trash::bytes(),
			'names_list'     => Dataset::info()['built'] . ' (' . Dataset::info()['listed'] . ' plugins)',
		);
		if ( 'json' === ( $assoc['format'] ?? '' ) ) {
			WP_CLI::print_value( $data, array( 'format' => 'json' ) );
			return;
		}
		$rows = array();
		foreach ( $data as $k => $v ) {
			$rows[] = array(
				'field' => $k,
				'value' => (string) $v,
			);
		}
		WP_CLI\Utils\format_items( 'table', $rows, array( 'field', 'value' ) );
	}

	/**
	 * Lists option or table groups from the last scan, biggest first.
	 *
	 * ## OPTIONS
	 *
	 * [--kind=<kind>]
	 * : options (default) or tables.
	 *
	 * [--limit=<n>]
	 * : How many rows, 1 to 200. Default 25.
	 *
	 * [--format=<format>]
	 * : table (default), json or csv.
	 *
	 * @param list<string>         $args
	 * @param array<string,string> $assoc
	 */
	public function groups( array $args, array $assoc ): void {
		$kind  = $assoc['kind'] ?? 'options';
		$limit = isset( $assoc['limit'] ) ? (int) $assoc['limit'] : 25;
		if ( ! in_array( $kind, array( 'options', 'tables' ), true ) || $limit < 1 || $limit > 200 ) {
			WP_CLI::error( '--kind must be options or tables, and --limit between 1 and 200.' );
		}
		$out = array();
		foreach ( array_slice( (array) self::report()[ $kind ], 0, $limit ) as $g ) {
			$out[] = array(
				'prefix'         => (string) $g['prefix'],
				'rows'           => (int) $g['count'],
				'bytes'          => (int) $g['bytes'],
				'autoload_bytes' => (int) ( $g['autoload_bytes'] ?? 0 ),
				'owner'          => (string) $g['owner']['kind'] . ( empty( $g['owner']['slug'] ) ? '' : ':' . $g['owner']['slug'] ),
				'confidence'     => (string) $g['owner']['confidence'],
				'advice'         => (string) $g['statement'],
			);
		}
		WP_CLI\Utils\format_items( $assoc['format'] ?? 'table', $out, array( 'prefix', 'rows', 'bytes', 'autoload_bytes', 'owner', 'confidence', 'advice' ) );
	}

	/**
	 * Shows the daily database size history.
	 *
	 * ## OPTIONS
	 *
	 * [--days=<n>]
	 * : How many days back, 1 to 90. Default 30.
	 *
	 * [--format=<format>]
	 * : table (default), json or csv.
	 *
	 * @param list<string>         $args
	 * @param array<string,string> $assoc
	 */
	public function growth( array $args, array $assoc ): void {
		$days = isset( $assoc['days'] ) ? (int) $assoc['days'] : 30;
		if ( $days < 1 || $days > 90 ) {
			WP_CLI::error( '--days must be between 1 and 90.' );
		}
		WP_CLI\Utils\format_items( $assoc['format'] ?? 'table', Snapshots::series( $days ), array( 'day', 'db_bytes', 'autoload_bytes', 'autoload_count' ) );
	}
}
