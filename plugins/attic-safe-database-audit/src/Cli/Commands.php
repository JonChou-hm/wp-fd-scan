<?php
namespace Attic\Cli;

use Attic\Scan\Scanner;
use Attic\Scan\Finding;

defined( 'ABSPATH' ) || exit;

/**
 * WP-CLI command surface: wp attic <command>.
 *
 * The scan engine is the same budget-aware tick loop the admin UI drives
 * over AJAX — CLI just runs it in a blocking loop instead of one request
 * per tick.
 */
final class Commands {

	public static function register(): void {
		\WP_CLI::add_command( 'attic', self::class );
	}

	/**
	 * Runs a full database audit scan.
	 *
	 * [--format=<format>]
	 * : Output format for the final summary.
	 * ---
	 * default: table
	 * options:
	 *   - table
	 *   - json
	 *
	 * [--email=<email>]
	 * : Send an email digest to this address when the scan completes.
	 *
	 * [--schedule=<frequency>]
	 * : Output a crontab line for the given frequency instead of running a scan.
	 * ---
	 * options:
	 *   - daily
	 *   - weekly
	 *   - monthly
	 *
	 * ## EXAMPLES
	 *
	 *     wp attic scan
	 *     wp attic scan --format=json
	 *     wp attic scan --email=admin@example.com
	 *     wp attic scan --schedule=daily
	 *
	 * @param array<string>              $args       Positional args (unused).
	 * @param array{format?: string}     $assoc_args Flags.
	 */
	public function scan( array $args, array $assoc_args ): void {
		$assoc_args = wp_parse_args( $assoc_args, [ 'format' => 'table' ] );

		// --schedule: output a crontab line and exit.
		if ( ! empty( $assoc_args['schedule'] ) ) {
			$frequency = $assoc_args['schedule'];
			if ( ! in_array( $frequency, [ 'daily', 'weekly', 'monthly' ], true ) ) {
				\WP_CLI::error( 'Invalid frequency. Use: daily, weekly, monthly.' );
			}

			// crontab fields: minute hour day-of-month month day-of-week.
			// Monthly pins day-of-month; weekly pins day-of-week; the unused
			// field must stay '*' or cron rejects the line.
			$schedule_fields = [
				'daily'   => [ 'dom' => '*', 'month' => '*', 'dow' => '*' ],
				'weekly'  => [ 'dom' => '*', 'month' => '*', 'dow' => '0' ],
				'monthly' => [ 'dom' => '1', 'month' => '*', 'dow' => '*' ],
			][ $frequency ];

			$recipient = \Attic\Schedule\EmailDigest::recipient() ?? (string) get_option( 'admin_email' );

			$line = sprintf(
				'0 3 %s %s %s cd %s && wp attic scan --quiet --email=%s',
				$schedule_fields['dom'],
				$schedule_fields['month'],
				$schedule_fields['dow'],
				escapeshellarg( untrailingslashit( ABSPATH ) ),
				escapeshellarg( $recipient )
			);

			\WP_CLI::log( 'Add this line to your crontab (crontab -e):' );
			\WP_CLI::log( '' );
			\WP_CLI::line( $line );
			\WP_CLI::log( '' );
			\WP_CLI::log( 'Frequency: ' . $frequency );
			\WP_CLI::log( '' );
			\WP_CLI::log( 'Note: For system cron, email is sent via wp_mail().' );
			\WP_CLI::log( '      Make sure a mail transport is configured on the server.' );
			return;
		}

		// --email: recipient for THIS scan only; saved settings are untouched.
		$email = '';
		if ( ! empty( $assoc_args['email'] ) ) {
			$email = (string) $assoc_args['email'];
			if ( ! is_email( $email ) ) {
				\WP_CLI::error( 'Invalid email address.' );
			}
		}

		$scan_id = Scanner::start_scan();
		\WP_CLI::log( sprintf( 'Starting scan #%d…', $scan_id ) );

		$progress = \WP_CLI\Utils\make_progress_bar( 'Scanning', 100 );

		$last  = 0;
		$final = [];
		$ticks = 0;

		while ( true ) {
			$payload = Scanner::tick_payload( $scan_id );
			++$ticks;

			$pct = (int) $payload['progress'];
			if ( $pct > $last ) {
				$progress->tick( $pct - $last );
				$last = $pct;
			}

			if ( ! empty( $payload['done'] ) ) {
				$final = $payload;
				break;
			}

			if ( $ticks >= Scanner::MAX_TICKS ) {
				$progress->finish();
				\WP_CLI::error( sprintf(
					'Scan #%d did not complete within %d ticks; aborting.',
					$scan_id,
					Scanner::MAX_TICKS
				) );
			}
		}

		$progress->finish();

		// Send email digest if --email was passed.
		if ( '' !== $email ) {
			\Attic\Schedule\EmailDigest::send( $scan_id, $email );
			\WP_CLI::log( sprintf( 'Email digest sent to %s.', $email ) );
		}

		if ( 'json' === $assoc_args['format'] ) {
			\WP_CLI::line( wp_json_encode( $final ) );
			return;
		}

		\WP_CLI::success( sprintf(
			'Scan #%d complete: %d finding(s). Autoloaded: %s across %d options.',
			$scan_id,
			(int) $final['findings_so_far'],
			size_format( (int) $final['autoload_total_bytes'] ),
			(int) $final['autoload_count']
		) );
		\WP_CLI::log( sprintf( 'View findings: %s', admin_url( 'tools.php?page=attic-safe-database-audit&view=findings&scan=' . $scan_id ) ) );
	}

	/**
	 * Lists findings, newest scan by default.
	 *
	 * [--scan=<id>]
	 * : Scan id. Defaults to the most recent scan.
	 *
	 * [--rule=<rule>]
	 * : Filter by rule id (autoload_bloat, ghost_cron, orphan_tables, stranded_transients, deleted_plugin_data).
	 *
	 * [--confidence=<confidence>]
	 * : Filter by confidence (high, review, info).
	 *
	 * [--state=<state>]
	 * : Filter by state.
	 * ---
	 * default: open
	 * options:
	 *   - open
	 *   - quarantined
	 *   - restored
	 *   - all
	 *
	 * [--format=<format>]
	 * : Output format.
	 * ---
	 * default: table
	 * options:
	 *   - table
	 *   - json
	 *   - csv
	 *
	 * ## EXAMPLES
	 *
	 *     wp attic findings --confidence=high
	 *     wp attic findings --rule=ghost_cron --format=csv
	 *
	 * @param array<string>              $args       Positional args (unused).
	 * @param array<string,string> $assoc_args Flags.
	 */
	public function findings( array $args, array $assoc_args ): void {
		global $wpdb;

		$defaults = [
			'scan'       => 0,
			'rule'       => '',
			'confidence' => '',
			'state'      => 'open',
			'format'     => 'table',
		];
		$a = wp_parse_args( $assoc_args, $defaults );

		$scan_id = (int) $a['scan'];
		if ( ! $scan_id ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- own tables; latest scan id, not cacheable.
			$scan_id = (int) $wpdb->get_var(
				"SELECT id FROM {$wpdb->prefix}attic_scans ORDER BY id DESC LIMIT 1"
			);
		}

		if ( ! $scan_id ) {
			\WP_CLI::error( 'No scans found. Run `wp attic scan` first.' );
		}

		// Every filter is optional, so the WHERE clause is assembled from a
		// fixed set of literal fragments — no user input reaches the SQL
		// string itself, only the prepared placeholders.
		$params = [ $scan_id ];
		$sql    = "SELECT id, rule, target_type, target_key, size_bytes, confidence,
			attributed_slug, code_refs, prefix_refs, state
			FROM {$wpdb->prefix}attic_findings WHERE scan_id = %d";

		if ( '' !== $a['rule'] ) {
			$sql     .= ' AND rule = %s';
			$params[] = (string) $a['rule'];
		}
		if ( '' !== $a['confidence'] ) {
			$sql     .= ' AND confidence = %s';
			$params[] = (string) $a['confidence'];
		}
		if ( 'all' !== $a['state'] ) {
			$sql     .= ' AND state = %s';
			$params[] = (string) $a['state'];
		}

		$sql .= ' ORDER BY size_bytes DESC';

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter -- own tables; $sql is assembled from literal fragments only, every value bound via prepare().
		$rows = $wpdb->get_results( $wpdb->prepare( $sql, ...$params ), ARRAY_A );

		if ( ! is_array( $rows ) || ! $rows ) {
			\WP_CLI::log( sprintf( 'No matching findings for scan #%d.', $scan_id ) );
			return;
		}

		\WP_CLI\Utils\format_items(
			(string) $a['format'],
			$rows,
			[ 'id', 'rule', 'target_type', 'target_key', 'size_bytes', 'confidence', 'attributed_slug', 'code_refs', 'prefix_refs', 'state' ]
		);
	}

	/**
	 * Shows plugin and last-scan status.
	 *
	 * [--format=<format>]
	 * : Output format.
	 * ---
	 * default: table
	 * options:
	 *   - table
	 *   - json
	 *
	 * ## EXAMPLES
	 *
	 *     wp attic status
	 *
	 * @param array<string>          $args       Positional args (unused).
	 * @param array{format?: string} $assoc_args Flags.
	 */
	public function status( array $args, array $assoc_args ): void {
		global $wpdb;

		$a = wp_parse_args( $assoc_args, [ 'format' => 'table' ] );

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- own tables; latest scan, not cacheable.
		$scan = $wpdb->get_row(
			"SELECT id, started_at, finished_at, status, stats FROM {$wpdb->prefix}attic_scans ORDER BY id DESC LIMIT 1"
		);

		$stats = $scan ? json_decode( (string) $scan->stats, true ) : [];

		$rows = [
			[ 'key' => 'plugin_version', 'value' => \Attic\ATTIC_VERSION ],
			[ 'key' => 'db_version', 'value' => (string) get_option( 'attic_db_version', '' ) ],
			[ 'key' => 'last_scan_id', 'value' => $scan ? (string) $scan->id : '—' ],
			[ 'key' => 'last_scan_status', 'value' => $scan ? (string) $scan->status : '—' ],
			[ 'key' => 'last_scan_started', 'value' => $scan ? (string) $scan->started_at : '—' ],
			[ 'key' => 'autoload_bytes', 'value' => $scan ? (string) ( $stats['autoload_bloat']['total_bytes'] ?? 0 ) : '—' ],
			[ 'key' => 'autoload_options', 'value' => $scan ? (string) ( $stats['autoload_bloat']['total_count'] ?? 0 ) : '—' ],
		];

		\WP_CLI\Utils\format_items( (string) $a['format'], $rows, [ 'key', 'value' ] );
	}

	/**
	 * Quarantine operations.
	 *
	 * ## SUBCOMMANDS
	 *
	 * list                 List quarantine batches.
	 * restore <batch_id>   Restore every item in a batch.
	 * purge <batch_id>     Irreversibly purge a batch. Requires --yes.
	 *
	 * ## EXAMPLES
	 *
	 *     wp attic quarantine list
	 *     wp attic quarantine restore 3
	 *     wp attic quarantine purge 3 --yes
	 *
	 * @param array<string>       $args       Positional args: subcommand + args.
	 * @param array<string,mixed> $assoc_args Flags.
	 */
	public function quarantine( array $args, array $assoc_args ): void {
		$sub = array_shift( $args );

		switch ( $sub ) {
			case 'list':
				$this->quarantine_list( $assoc_args );
				break;
			case 'restore':
				$this->quarantine_restore( $args );
				break;
			case 'purge':
				$this->quarantine_purge( $args, $assoc_args );
				break;
			default:
				\WP_CLI::error( 'Usage: wp attic quarantine <list|restore|purge>' );
		}
	}

	/**
	 * @param array<string,mixed> $assoc_args Flags.
	 */
	private function quarantine_list( array $assoc_args ): void {
		global $wpdb;

		$a = wp_parse_args( $assoc_args, [ 'format' => 'table' ] );

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- own tables; operational listing, not cacheable.
		$rows = $wpdb->get_results(
			"SELECT id, created_at, created_by, note, item_count, restored_at, purge_after
			FROM {$wpdb->prefix}attic_quarantine_batches ORDER BY id DESC",
			ARRAY_A
		);

		if ( ! is_array( $rows ) || ! $rows ) {
			\WP_CLI::log( 'No quarantine batches.' );
			return;
		}

		\WP_CLI\Utils\format_items(
			(string) $a['format'],
			$rows,
			[ 'id', 'created_at', 'created_by', 'note', 'item_count', 'restored_at', 'purge_after' ]
		);
	}

	/**
	 * @param array<int,string> $args [batch_id]
	 */
	private function quarantine_restore( array $args ): void {
		$batch_id = (int) ( $args[0] ?? 0 );
		if ( ! $batch_id ) {
			\WP_CLI::error( 'Usage: wp attic quarantine restore <batch_id>' );
		}

		$result = \Attic\Quarantine\Quarantine::restore_batch( $batch_id );

		\WP_CLI::success( sprintf(
			'Batch #%d restored: %d restored, %d skipped, %d error(s).',
			$batch_id,
			$result['restored'],
			$result['skipped'],
			count( $result['errors'] )
		) );

		foreach ( $result['errors'] as $error ) {
			\WP_CLI::warning( $error );
		}
	}

	/**
	 * @param array<int,string>   $args       [batch_id]
	 * @param array<string,mixed> $assoc_args Flags (--yes).
	 */
	private function quarantine_purge( array $args, array $assoc_args ): void {
		$batch_id = (int) ( $args[0] ?? 0 );
		if ( ! $batch_id ) {
			\WP_CLI::error( 'Usage: wp attic quarantine purge <batch_id> --yes' );
		}

		if ( empty( $assoc_args['yes'] ) ) {
			\WP_CLI::error( 'Purge is irreversible and drops quarantined tables. Re-run with --yes to confirm.' );
		}

		$purged = \Attic\Quarantine\Quarantine::purge_batch( $batch_id );

		if ( 0 === $purged ) {
			\WP_CLI::warning( sprintf( 'Batch #%d not found or already restored.', $batch_id ) );
			return;
		}

		\WP_CLI::success( sprintf( 'Batch #%d purged.', $batch_id ) );
	}

	/**
	 * Inspect the plugin attribution map.
	 *
	 * The map ships with the plugin and updates with plugin releases; nothing
	 * is fetched at runtime. Add site-specific attributions with the
	 * `attic_prefix_map_entries` filter.
	 *
	 * ## SUBCOMMANDS
	 *
	 * status   Show map version and entry count.
	 *
	 * ## EXAMPLES
	 *
	 *     wp attic map status
	 *
	 * @param array<string>       $args       Positional args: subcommand + args.
	 * @param array<string,mixed> $assoc_args Flags.
	 */
	public function map( array $args, array $assoc_args ): void {
		$sub = array_shift( $args );

		if ( 'status' === $sub ) {
			$this->map_status();
			return;
		}
		\WP_CLI::error( 'Usage: wp attic map status' );
	}

	private function map_status(): void {
		$map = \Attic\Inventory\PrefixMap::load();

		\WP_CLI::log( sprintf( 'Entries: %d', $map->entry_count() ) );
		\WP_CLI::log( sprintf( 'Map version: %s', $map->version() ?: 'unknown' ) );
		\WP_CLI::log( 'Source: bundled with the plugin; updates ship with plugin releases.' );
		\WP_CLI::log( 'Extend with the attic_prefix_map_entries filter.' );
	}
}
