<?php
/**
 * WP-CLI commands: wp linkastra-scanner …
 *
 * @package Linkastra
 */

namespace Linkastra\BrokenLinkScanner\Cli;

use Linkastra\BrokenLinkScanner\Cron\Scheduler;
use Linkastra\BrokenLinkScanner\Database\JobRepository;
use Linkastra\BrokenLinkScanner\Database\UrlRepository;
use Linkastra\BrokenLinkScanner\Jobs\BatchRunner;
use Linkastra\BrokenLinkScanner\Jobs\JobManager;
use Linkastra\BrokenLinkScanner\Settings;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Find broken links in your content (Linkastra - Broken Link Scanner).
 *
 * Uses the same engine as the background scanner, so a scan started here,
 * by WP-Cron or from the admin screen is the same scan.
 *
 * ## EXAMPLES
 *
 *     # Scan now and wait for the result
 *     $ wp linkastra-scanner scan
 *
 *     # Show progress and results summary
 *     $ wp linkastra-scanner status
 *
 *     # List broken links of the last scan
 *     $ wp linkastra-scanner report --status=broken
 *
 *     # Real cron job: process due work every 5 minutes
 *     $ wp linkastra-scanner run --max-time=240
 */
final class Command {

	/** Command name (never plain "linkastra": another Linkastra plugin may own it). */
	const NAME = 'linkastra-scanner';

	/** Statuses a user can filter by. */
	const STATUSES = array( 'ok', 'redirect_ok', 'broken', 'blocked', 'server_error', 'unverified', 'skipped' );

	/** Seconds to wait between retries while another worker holds the lock. */
	const LOCK_WAIT = 5;

	/**
	 * Runner factory (tests inject runners with scripted HTTP).
	 *
	 * @var callable
	 */
	private $runner_factory;

	/**
	 * Sleep function (tests skip waiting).
	 *
	 * @var callable
	 */
	private $sleep;

	/**
	 * Constructor.
	 *
	 * @param callable|null $runner_factory callable(): BatchRunner.
	 * @param callable|null $sleep          callable( int $seconds ).
	 */
	public function __construct( $runner_factory = null, $sleep = null ) {
		$this->runner_factory = $runner_factory ? $runner_factory : function () {
			return new BatchRunner();
		};
		$this->sleep          = $sleep ? $sleep : 'sleep';
	}

	/**
	 * Register the command unless the name is already taken.
	 *
	 * @return bool Whether it was registered.
	 */
	public static function register() {
		if ( ! class_exists( '\WP_CLI' ) ) {
			return false;
		}

		$probe = array( self::NAME );
		$root  = \WP_CLI::get_root_command();

		if ( is_object( $root ) && method_exists( $root, 'find_subcommand' ) && $root->find_subcommand( $probe ) ) {
			\WP_CLI::warning( sprintf( 'Linkastra - Broken Link Scanner: the command "%s" is already registered by another plugin; skipping.', self::NAME ) );
			return false;
		}

		\WP_CLI::add_command( self::NAME, self::class );

		return true;
	}

	/**
	 * Start a scan (or continue the active one) and run it to completion.
	 *
	 * ## OPTIONS
	 *
	 * [--background]
	 * : Only start the scan; WP-Cron processes it in small batches.
	 *
	 * [--posts=<number>]
	 * : Posts read per batch. Default: the "Posts read per batch" setting.
	 *
	 * [--urls=<number>]
	 * : Links checked per batch. Default: the "Links checked per batch" setting.
	 *
	 * [--seconds=<number>]
	 * : Maximum seconds per batch. Default: 60.
	 *
	 * ## EXAMPLES
	 *
	 *     $ wp linkastra-scanner scan
	 *     $ wp linkastra-scanner scan --background
	 *     $ wp linkastra-scanner scan --posts=100 --urls=30
	 *
	 * @param array $args       Positional arguments.
	 * @param array $assoc_args Options.
	 * @return void
	 */
	public function scan( $args, $assoc_args ) {
		$manager = new JobManager();
		$active  = $manager->active();

		if ( $active && JobRepository::STATUS_PAUSED === $active->status ) {
			\WP_CLI::error( sprintf( 'Scan #%d is paused. Run "wp %s resume" to continue it.', (int) $active->id, self::NAME ) );
			return;
		}

		$start = $manager->start( 'cli' );

		if ( ! $start['job_id'] ) {
			\WP_CLI::error( 'Could not start a scan.' );
			return;
		}

		\WP_CLI::log( $start['created'] ? sprintf( 'Started scan #%d.', $start['job_id'] ) : sprintf( 'Continuing scan #%d.', $start['job_id'] ) );

		if ( self::flag( $assoc_args, 'background' ) ) {
			\WP_CLI::success( 'Scan queued. WP-Cron will process it in the background; check progress with "wp ' . self::NAME . ' status".' );
			return;
		}

		$limits = array_filter(
			array(
				'posts'   => isset( $assoc_args['posts'] ) ? self::positive_int( $assoc_args['posts'], 'posts' ) : null,
				'urls'    => isset( $assoc_args['urls'] ) ? self::positive_int( $assoc_args['urls'], 'urls' ) : null,
				'seconds' => isset( $assoc_args['seconds'] ) ? self::positive_int( $assoc_args['seconds'], 'seconds' ) : 60,
			)
		);

		$last = $this->process( $limits, 0, (int) $start['job_id'] );

		if ( 'completed' === $last['status'] || 'idle' === $last['status'] ) {
			$this->print_summary();
			\WP_CLI::success( sprintf( 'Scan #%d completed.', $start['job_id'] ) );
			return;
		}

		\WP_CLI::warning( sprintf( 'Scan #%d stopped (%s). Run "wp %s status" for details.', $start['job_id'], $last['status'], self::NAME ) );
	}

	/**
	 * Process due work: the active scan and any due rechecks. For real cron jobs.
	 *
	 * ## OPTIONS
	 *
	 * [--max-time=<seconds>]
	 * : Stop starting new batches after this many seconds. Default: 240.
	 *
	 * ## EXAMPLES
	 *
	 *     # From a real cron job every 5 minutes (in the site folder):
	 *     $ wp linkastra-scanner run --max-time=240 --quiet
	 *
	 *     $ wp linkastra-scanner run
	 *
	 * @param array $args       Positional arguments.
	 * @param array $assoc_args Options.
	 * @return void
	 */
	public function run( $args, $assoc_args ) {
		$max  = isset( $assoc_args['max-time'] ) ? self::positive_int( $assoc_args['max-time'], 'max-time' ) : 240;
		$last = $this->process( array(), $max, 0 );

		\WP_CLI::success( sprintf( 'Done (%s).', $last['status'] ) );
	}

	/**
	 * Show the current scan, the last completed scan and link counts.
	 *
	 * ## OPTIONS
	 *
	 * [--format=<format>]
	 * : Output format.
	 * ---
	 * default: table
	 * options:
	 *   - table
	 *   - json
	 *   - yaml
	 * ---
	 *
	 * ## EXAMPLES
	 *
	 *     $ wp linkastra-scanner status
	 *     $ wp linkastra-scanner status --format=json
	 *
	 * @param array $args       Positional arguments.
	 * @param array $assoc_args Options.
	 * @return void
	 */
	public function status( $args, $assoc_args ) {
		$format = isset( $assoc_args['format'] ) ? (string) $assoc_args['format'] : 'table';
		$jobs   = new JobRepository();
		$active = ( new JobManager() )->active();
		$latest = $jobs->latest_completed_id();
		$done   = $latest ? $jobs->get( $latest ) : null;
		$health = Scheduler::health();
		$counts = ( new UrlRepository() )->count_by_status();

		$data = array(
			'active_scan'         => $active ? self::job_summary( $active ) : null,
			'last_completed_scan' => $done ? self::job_summary( $done ) : null,
			'links_by_status'     => $counts,
			'automatic_scans'     => (string) Settings::get( 'scan_frequency' ),
			'next_automatic_scan' => null === $health['next_scan'] ? null : gmdate( 'Y-m-d H:i:s', $health['next_scan'] ) . ' UTC',
			'background_issues'   => wp_list_pluck( $health['issues'], 'message' ),
		);

		if ( 'table' !== $format ) {
			\WP_CLI::print_value( $data, array( 'format' => $format ) );
			return;
		}

		$rows = array();
		foreach ( array(
			'active_scan'         => 'Active scan',
			'last_completed_scan' => 'Last completed scan',
		) as $key => $label ) {
			$rows[] = array(
				'item'  => $label,
				'value' => null === $data[ $key ] ? '—' : self::describe_job( $data[ $key ] ),
			);
		}
		foreach ( self::STATUSES as $status ) {
			$rows[] = array(
				'item'  => 'Links: ' . $status,
				'value' => isset( $counts[ $status ] ) ? (string) $counts[ $status ] : '0',
			);
		}
		$rows[] = array(
			'item'  => 'Automatic scans',
			'value' => $data['automatic_scans'] . ( $data['next_automatic_scan'] ? ' (next: ' . $data['next_automatic_scan'] . ')' : '' ),
		);

		\WP_CLI\Utils\format_items( 'table', $rows, array( 'item', 'value' ) );

		foreach ( $data['background_issues'] as $issue ) {
			\WP_CLI::warning( $issue );
		}
	}

	/**
	 * Pause the active scan.
	 *
	 * @return void
	 */
	public function pause() {
		if ( ( new JobManager() )->pause() ) {
			\WP_CLI::success( 'Scan paused. Resume with "wp ' . self::NAME . ' resume".' );
			return;
		}

		\WP_CLI::error( 'There is no running scan to pause.' );
	}

	/**
	 * Resume a paused scan (it then continues in the background, or run "scan" to finish it here).
	 *
	 * @return void
	 */
	public function resume() {
		if ( ( new JobManager() )->resume() ) {
			Scheduler::kick();
			\WP_CLI::success( 'Scan resumed.' );
			return;
		}

		\WP_CLI::error( 'There is no paused scan to resume.' );
	}

	/**
	 * Cancel the active scan. The last completed scan's results stay in place.
	 *
	 * ## OPTIONS
	 *
	 * [--yes]
	 * : Do not ask for confirmation.
	 *
	 * @param array $args       Positional arguments.
	 * @param array $assoc_args Options.
	 * @return void
	 */
	public function cancel( $args, $assoc_args ) {
		$manager = new JobManager();

		if ( ! $manager->active() ) {
			\WP_CLI::error( 'There is no active scan to cancel.' );
			return;
		}

		\WP_CLI::confirm( 'Cancel the active scan?', $assoc_args );

		if ( $manager->cancel() ) {
			\WP_CLI::success( 'Scan cancelled.' );
			return;
		}

		\WP_CLI::error( 'Could not cancel the scan.' );
	}

	/**
	 * Re-check links by status or URL.
	 *
	 * ## OPTIONS
	 *
	 * [--status=<statuses>]
	 * : Comma-separated statuses, e.g. broken,unverified,server_error.
	 *
	 * [--url=<url>]
	 * : One URL exactly as listed by "report".
	 *
	 * [--all]
	 * : Re-check every link.
	 *
	 * [--now]
	 * : Run the checks immediately instead of in the background.
	 *
	 * ## EXAMPLES
	 *
	 *     $ wp linkastra-scanner recheck --status=broken --now
	 *     $ wp linkastra-scanner recheck --url=https://example.com/page
	 *
	 * @param array $args       Positional arguments.
	 * @param array $assoc_args Options.
	 * @return void
	 */
	public function recheck( $args, $assoc_args ) {
		$manager = new JobManager();

		if ( self::flag( $assoc_args, 'all' ) ) {
			$queued = $manager->recheck_statuses( self::STATUSES );
		} elseif ( ! empty( $assoc_args['url'] ) ) {
			$id     = ( new UrlRepository() )->find_id( (string) $assoc_args['url'] );
			$queued = $id ? $manager->recheck_urls( array( $id ) ) : 0;

			if ( ! $id ) {
				\WP_CLI::error( 'That URL is not in the results. Use the exact URL shown by "wp ' . self::NAME . ' report".' );
				return;
			}
		} elseif ( ! empty( $assoc_args['status'] ) ) {
			$statuses = array_map( 'trim', explode( ',', (string) $assoc_args['status'] ) );
			$unknown  = array_diff( $statuses, self::STATUSES );

			if ( array() !== $unknown ) {
				\WP_CLI::error( sprintf( 'Unknown status: %s. Allowed: %s.', implode( ', ', $unknown ), implode( ', ', self::STATUSES ) ) );
				return;
			}

			$queued = $manager->recheck_statuses( $statuses );
		} else {
			\WP_CLI::error( 'Say what to re-check: --status=…, --url=… or --all.' );
			return;
		}//end if

		\WP_CLI::log( sprintf( '%d link(s) queued for re-checking.', $queued ) );

		if ( $queued > 0 && self::flag( $assoc_args, 'now' ) ) {
			$this->process( array(), 0, 0 );
			$this->print_summary();
		} elseif ( $queued > 0 ) {
			Scheduler::kick();
		}

		\WP_CLI::success( 'Done.' );
	}

	/**
	 * List links found by the last completed scan.
	 *
	 * ## OPTIONS
	 *
	 * [--status=<statuses>]
	 * : Comma-separated statuses. Default: broken,blocked,server_error,unverified.
	 *
	 * [--limit=<number>]
	 * : Maximum rows. Default: 100.
	 *
	 * [--format=<format>]
	 * : Output format.
	 * ---
	 * default: table
	 * options:
	 *   - table
	 *   - json
	 *   - yaml
	 *   - ids
	 *   - count
	 *   - csv
	 * ---
	 *
	 * CSV output is the same file as the admin export (UTF-8 with BOM, formulas
	 * neutralised). With --format=csv the default limit is the export maximum (50,000).
	 *
	 * ## EXAMPLES
	 *
	 *     $ wp linkastra-scanner report
	 *     $ wp linkastra-scanner report --status=broken --format=json
	 *     $ wp linkastra-scanner report --status=broken --format=csv > broken-links.csv
	 *
	 * @param array $args       Positional arguments.
	 * @param array $assoc_args Options.
	 * @return void
	 */
	public function report( $args, $assoc_args ) {
		global $wpdb;

		$job_id = ( new JobRepository() )->latest_completed_id();

		if ( ! $job_id ) {
			\WP_CLI::error( 'No completed scan yet. Run "wp ' . self::NAME . ' scan" first.' );
			return;
		}

		$statuses = ! empty( $assoc_args['status'] ) ? array_map( 'trim', explode( ',', (string) $assoc_args['status'] ) ) : array( 'broken', 'blocked', 'server_error', 'unverified' );
		$unknown  = array_diff( $statuses, self::STATUSES );

		if ( array() !== $unknown ) {
			\WP_CLI::error( sprintf( 'Unknown status: %s. Allowed: %s.', implode( ', ', $unknown ), implode( ', ', self::STATUSES ) ) );
			return;
		}

		$format = isset( $assoc_args['format'] ) ? (string) $assoc_args['format'] : 'table';
		$limit  = isset( $assoc_args['limit'] ) ? self::positive_int( $assoc_args['limit'], 'limit' ) : ( 'csv' === $format ? \Linkastra\BrokenLinkScanner\Export\CsvExporter::max_rows() : 100 );

		if ( 'csv' === $format ) {
			$out    = fopen( 'php://output', 'w' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fopen -- Standard output.
			$result = ( new \Linkastra\BrokenLinkScanner\Export\CsvExporter() )->write(
				$out,
				array(
					'job_id'   => $job_id,
					'statuses' => $statuses,
				),
				$limit
			);
			fclose( $out ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose -- Standard output.
			if ( $result['truncated'] ) {
				\WP_CLI::warning( sprintf( 'Output limited to %d rows; use --limit to raise it.', $result['rows'] ) );
			}
			return;
		}
		$urls   = esc_sql( $wpdb->prefix . 'linkastra_bls_urls' );
		$links  = esc_sql( $wpdb->prefix . 'linkastra_bls_links' );
		$in     = implode( ', ', array_fill( 0, count( $statuses ), '%s' ) );
		$params = array_merge( array( $job_id ), $statuses, array( $limit ) );

		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Internal tables; one %s per status.
		$rows = $wpdb->get_results( $wpdb->prepare( "SELECT u.id, u.url, u.status, u.http_code, u.error_code, l.post_id, l.anchor_text, l.occurrences FROM `{$links}` l INNER JOIN `{$urls}` u ON u.id = l.url_id WHERE l.job_id = %d AND u.status IN ({$in}) AND u.ignored = 0 ORDER BY u.status, u.url LIMIT %d", $params ), ARRAY_A );

		if ( 'count' === $format ) {
			\WP_CLI::log( (string) count( $rows ) );
			return;
		}

		if ( 'ids' === $format ) {
			\WP_CLI::log( implode( ' ', array_unique( wp_list_pluck( $rows, 'id' ) ) ) );
			return;
		}

		foreach ( $rows as &$row ) {
			$row['post']      = '#' . $row['post_id'] . ' ' . get_the_title( (int) $row['post_id'] );
			$row['http_code'] = '0' === (string) $row['http_code'] ? '' : $row['http_code'];
		}
		unset( $row );

		\WP_CLI\Utils\format_items( $format, $rows, array( 'url', 'status', 'http_code', 'error_code', 'post', 'anchor_text', 'occurrences' ) );
	}

	/**
	 * Run ticks until finished, a time limit, or a stop; waits while another worker holds the lock.
	 *
	 * @param array $limits   Tick limits.
	 * @param int   $max_time Seconds (0 = no limit).
	 * @param int   $job_id   Job being processed (0 = whatever is due).
	 * @return array Last tick result.
	 */
	private function process( array $limits, $max_time, $job_id ) {
		$deadline = $max_time > 0 ? microtime( true ) + $max_time : 0;
		$waited   = 0;
		$last     = array( 'status' => 'idle' );

		while ( true ) {
			$runner = call_user_func( $this->runner_factory );
			$last   = Scheduler::on_run_batch( $runner, $limits );

			if ( 'locked' === $last['status'] ) {
				if ( $waited >= 60 ) {
					\WP_CLI::warning( 'Another process (probably WP-Cron) is working on the scan; it will continue there.' );
					return $last;
				}
				if ( 0 === $waited ) {
					\WP_CLI::log( 'Waiting for another worker to finish its batch…' );
				}
				call_user_func( $this->sleep, self::LOCK_WAIT );
				++$waited;
				continue;
			}

			$waited = 0;

			if ( $last['posts'] > 0 || $last['urls'] > 0 ) {
				\WP_CLI::log( self::describe_tick( $last ) );
			}

			$finished = in_array( $last['status'], array( 'completed', 'cancelled', 'paused' ), true )
				|| ( 'idle' === $last['status'] && empty( $last['more'] ) )
				|| ( $job_id && 'idle' === $last['status'] );

			if ( $finished || ( $deadline && microtime( true ) >= $deadline ) ) {
				return $last;
			}
		}//end while
	}

	/**
	 * Print counts of the last completed scan.
	 *
	 * @return void
	 */
	private function print_summary() {
		$counts = ( new UrlRepository() )->count_by_status();
		$parts  = array();

		foreach ( self::STATUSES as $status ) {
			if ( ! empty( $counts[ $status ] ) ) {
				$parts[] = $status . ': ' . $counts[ $status ];
			}
		}

		\WP_CLI::log( 'Links — ' . ( $parts ? implode( ', ', $parts ) : 'none found' ) );

		if ( ! empty( $counts['broken'] ) ) {
			\WP_CLI::log( sprintf( 'See them with: wp %s report --status=broken', self::NAME ) );
		}
	}

	/**
	 * One-line description of a tick.
	 *
	 * @param array $tick Tick result.
	 * @return string
	 */
	private static function describe_tick( array $tick ) {
		$job = $tick['job_id'] ? ( new JobRepository() )->get( (int) $tick['job_id'] ) : null;

		if ( $job ) {
			return sprintf( 'Scan #%d: %d/%d posts read, %d links checked (%s)', $job->id, $job->posts_scanned, $job->posts_total, $job->urls_checked, $tick['status'] );
		}

		return sprintf( 'Re-checked %d link(s)', $tick['urls'] );
	}

	/**
	 * Job fields for status output.
	 *
	 * @param object $job Job row.
	 * @return array
	 */
	private static function job_summary( $job ) {
		return array(
			'id'            => (int) $job->id,
			'status'        => (string) $job->status,
			'source'        => (string) $job->source,
			'posts_scanned' => (int) $job->posts_scanned,
			'posts_total'   => (int) $job->posts_total,
			'urls_found'    => (int) $job->urls_found,
			'urls_checked'  => (int) $job->urls_checked,
			'errors'        => (int) $job->errors,
			'started_at'    => $job->started_at,
			'finished_at'   => $job->finished_at,
		);
	}

	/**
	 * Human description of a job summary.
	 *
	 * @param array $job Summary.
	 * @return string
	 */
	private static function describe_job( array $job ) {
		return sprintf( '#%d %s (%s) — %d/%d posts, %d links found, %d checked%s', $job['id'], $job['status'], $job['source'], $job['posts_scanned'], $job['posts_total'], $job['urls_found'], $job['urls_checked'], $job['finished_at'] ? ', finished ' . $job['finished_at'] . ' UTC' : '' );
	}

	/**
	 * Boolean flag value.
	 *
	 * @param array  $assoc_args Options.
	 * @param string $name       Flag.
	 * @return bool
	 */
	private static function flag( array $assoc_args, $name ) {
		return function_exists( '\WP_CLI\Utils\get_flag_value' ) ? (bool) \WP_CLI\Utils\get_flag_value( $assoc_args, $name, false ) : ! empty( $assoc_args[ $name ] );
	}

	/**
	 * Validate a positive integer option.
	 *
	 * @param mixed  $value Value.
	 * @param string $name  Option name.
	 * @return int
	 */
	private static function positive_int( $value, $name ) {
		if ( ! is_scalar( $value ) || ! \Linkastra\BrokenLinkScanner\Support\Ascii::is_digits( (string) $value ) || (int) $value < 1 ) {
			\WP_CLI::error( sprintf( '--%s must be a positive whole number.', $name ) );
		}

		return (int) $value;
	}
}
