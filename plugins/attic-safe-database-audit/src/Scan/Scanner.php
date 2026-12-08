<?php
namespace Attic\Scan;

use Attic\Support\Caps;
use Attic\Support\Log;
use Attic\Support\ScannerState;
use Attic\Schedule\EmailDigest;

defined( 'ABSPATH' ) || exit;

final class Scanner {

	private const CHUNK       = 500;
	private const MAX_SECONDS = 5.0;
	private const MAX_MEM     = 67108864; // 64MB delta.

	/** Safety net: force-complete after this many ticks. */
	public const MAX_TICKS = 500;

	private int $scan_id;

	/** @var Rules\Rule[] */
	private array $rules;

	private function __construct( int $scan_id, array $rules ) {
		$this->scan_id = $scan_id;
		$this->rules   = $rules;
	}

	public static function init_ajax(): void {
		add_action( 'wp_ajax_attic_scan_start', [ self::class, 'ajax_start' ] );
		add_action( 'wp_ajax_attic_scan_tick', [ self::class, 'ajax_tick' ] );
		add_action( 'wp_ajax_attic_scan_stop', [ self::class, 'ajax_stop' ] );
		add_action( 'wp_ajax_attic_quarantine', [ self::class, 'ajax_quarantine' ] );
	}

	public static function ajax_quarantine(): void {
		check_ajax_referer( 'attic_admin', 'nonce' );

		if ( ! Caps::current_user_can() ) {
			wp_send_json_error( [ 'message' => 'forbidden' ], 403 );
		}

		$ids = array_map(
			'absint',
			(array) ( $_POST['finding_ids'] ?? [] )
		);

		if ( ! $ids ) {
			wp_send_json_error( [ 'message' => 'no_findings_selected' ], 400 );
		}

		$result = \Attic\Quarantine\Quarantine::quarantine_finding_ids(
			$ids,
			sanitize_text_field( wp_unslash( $_POST['note'] ?? '' ) )
		);

		if ( ! $result['quarantined'] && $result['batch_id'] === 0 ) {
			wp_send_json_error( [ 'message' => 'nothing_to_quarantine' ], 400 );
		}

		wp_send_json_success( $result );
	}

	public static function start_scan(): int {
		global $wpdb;

		// A person runs one scan at a time; anything still 'running' from a
		// previous request cycle is dead and gets marked as such.
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- own tables; unique operational data, caching not applicable.
		$running_ids = $wpdb->get_col(
			"SELECT id FROM {$wpdb->prefix}attic_scans WHERE status = 'running'"
		);
		if ( $running_ids ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- own tables; unique operational data, caching not applicable.
			$wpdb->update(
				"{$wpdb->prefix}attic_scans",
				[ 'status' => 'aborted', 'finished_at' => current_time( 'mysql' ) ],
				[ 'status' => 'running' ]
			);
			foreach ( $running_ids as $old_id ) {
				delete_transient( 'attic_ref_files_' . (int) $old_id );
			}
		}

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- own tables; unique operational data, caching not applicable.
		$wpdb->insert(
			"{$wpdb->prefix}attic_scans",
			[
				'started_at'      => current_time( 'mysql' ),
				'status'          => 'running',
				'ruleset_version' => \Attic\ATTIC_VERSION,
				'wp_version'      => get_bloginfo( 'version' ),
				'stats'           => wp_json_encode( [] ),
			]
		);
		$scan_id = (int) $wpdb->insert_id;
		ScannerState::save_cursors( $scan_id, [] );

		return $scan_id;
	}

	public static function ajax_start(): void {
		check_ajax_referer( 'attic_admin', 'nonce' );

		if ( ! Caps::current_user_can() ) {
			wp_send_json_error( [ 'message' => 'forbidden' ], 403 );
		}

		$scan_id = self::start_scan();

		try {
			$payload = self::tick_payload( $scan_id );
		} catch ( \Throwable $e ) {
			wp_send_json_error(
				[ 'message' => 'tick_failed: ' . $e->getMessage() ],
				500
			);
		}

		wp_send_json_success( $payload );
	}

	public static function ajax_tick(): void {
		check_ajax_referer( 'attic_admin', 'nonce' );

		if ( ! Caps::current_user_can() ) {
			wp_send_json_error( [ 'message' => 'forbidden' ], 403 );
		}

		$scan_id = isset( $_POST['scan_id'] ) ? absint( $_POST['scan_id'] ) : 0;
		if ( ! $scan_id ) {
			wp_send_json_error( [ 'message' => 'missing_scan_id' ], 400 );
		}

		try {
			wp_send_json_success( self::tick_payload( $scan_id ) );
		} catch ( \Throwable $e ) {
			// Surface the real reason in the UI instead of a generic failure.
			wp_send_json_error( [ 'message' => 'tick_failed: ' . $e->getMessage() ], 500 );
		}
	}

	public static function ajax_stop(): void {
		check_ajax_referer( 'attic_admin', 'nonce' );

		if ( ! Caps::current_user_can() ) {
			wp_send_json_error( [ 'message' => 'forbidden' ], 403 );
		}

		$scan_id = isset( $_POST['scan_id'] ) ? absint( $_POST['scan_id'] ) : 0;
		if ( ! $scan_id ) {
			wp_send_json_error( [ 'message' => 'missing_scan_id' ], 400 );
		}

		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- own tables; unique operational data, caching not applicable.
		$wpdb->update(
			"{$wpdb->prefix}attic_scans",
			[ 'status' => 'aborted', 'finished_at' => current_time( 'mysql' ) ],
			[ 'id' => $scan_id, 'status' => 'running' ]
		);

		ScannerState::delete_cursors( $scan_id );
		delete_transient( 'attic_ref_files_' . $scan_id );

		wp_send_json_success( [ 'scan_id' => $scan_id ] );
	}

	/**
	 * WP-Cron handler: runs a full scan and sends the email digest.
	 *
	 * Fires the `attic_scheduled_scan` hook scheduled by EmailDigest::update_schedule().
	 */
	public static function run_scheduled(): void {
		$scan_id = self::run_to_completion();

		if ( $scan_id > 0 ) {
			\Attic\Schedule\EmailDigest::send( $scan_id );
		}
	}

	/**
	 * Start a scan and tick it to completion in the current process.
	 *
	 * Bounded twice over: by MAX_TICKS, and by a wall-clock ceiling derived
	 * from max_execution_time, so a cron or network run can never spin
	 * forever or get killed mid-tick with the scan stuck at 'running'.
	 *
	 * @return int Scan id, or 0 if the scan did not complete.
	 */
	public static function run_to_completion(): int {
		global $wpdb;

		$scan_id = self::start_scan();

		$max_exec = (float) ini_get( 'max_execution_time' );
		$deadline = microtime( true ) + ( $max_exec > 0 ? $max_exec * 0.8 : 300.0 );

		for ( $tick = 0; $tick < self::MAX_TICKS; $tick++ ) {
			$payload = self::tick_payload( $scan_id );

			if ( ! empty( $payload['done'] ) ) {
				return empty( $payload['aborted'] ) ? $scan_id : 0;
			}

			if ( microtime( true ) >= $deadline ) {
				break;
			}
		}

		// Out of budget with rules still pending: leave an honest record
		// rather than a row stuck at 'running' forever.
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- own tables; unique operational data, caching not applicable.
		$wpdb->update(
			"{$wpdb->prefix}attic_scans",
			[ 'status' => 'aborted', 'finished_at' => current_time( 'mysql' ) ],
			[ 'id' => $scan_id, 'status' => 'running' ]
		);
		ScannerState::delete_cursors( $scan_id );
		delete_transient( 'attic_ref_files_' . $scan_id );

		return 0;
	}

	/**
	 * The tick() contract — one budgeted AJAX request:
	 *
	 *   budget = min( 5s wall clock, 80% of max_execution_time, 64MB memory delta )
	 *   while budget remains and rules remain:
	 *       rule     = next incomplete rule
	 *       findings = rule->batch( cursor )
	 *       persist findings + cursor
	 *   return { progress, phase_label, done }
	 */
	public static function tick_payload( int $scan_id ): array {
		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- own tables; single row check.
		$status = $wpdb->get_var(
			$wpdb->prepare(
				"SELECT status FROM {$wpdb->prefix}attic_scans WHERE id = %d",
				$scan_id
			)
		);
		if ( 'running' !== $status ) {
			return [
				'scan_id'         => $scan_id,
				'done'            => true,
				'aborted'         => true,
				'progress'        => 0,
				'phase_label'     => __( 'Scan stopped.', 'attic-safe-database-audit' ),
				'findings_so_far' => 0,
				'autoload_total_bytes' => 0,
				'autoload_count'       => 0,
			];
		}

		// Safety net: force-complete after MAX_TICKS to prevent infinite scans.
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- own tables; single row read.
		$stats_json = $wpdb->get_var(
			$wpdb->prepare(
				"SELECT stats FROM {$wpdb->prefix}attic_scans WHERE id = %d",
				$scan_id
			)
		);
		$scan_stats = json_decode( (string) $stats_json, true );
		$scan_stats = is_array( $scan_stats ) ? $scan_stats : [];
		$tick_count = (int) ( $scan_stats['tick_count'] ?? 0 ) + 1;

		// Persist the counter on EVERY tick. Writing it only in the overflow
		// branch below left it permanently at zero, so the safety net that
		// branch implements could never fire.
		$scan_stats['tick_count'] = $tick_count;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- own tables; unique operational data, caching not applicable.
		$wpdb->update(
			"{$wpdb->prefix}attic_scans",
			[ 'stats' => wp_json_encode( $scan_stats ) ],
			[ 'id' => $scan_id ]
		);

		if ( $tick_count > self::MAX_TICKS ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- own tables; unique operational data, caching not applicable.
			$wpdb->update(
				"{$wpdb->prefix}attic_scans",
				[
					'status'      => 'done',
					'finished_at' => current_time( 'mysql' ),
					'stats'       => wp_json_encode( array_merge( $scan_stats, [
						'tick_count'      => $tick_count,
						'auto_completed'  => true,
					] ) ),
				],
				[ 'id' => $scan_id ]
			);

			ScannerState::delete_cursors( $scan_id );

			return [
				'scan_id'         => $scan_id,
				'done'            => true,
				'aborted'         => false,
				'progress'        => 100,
				'phase_label'     => __( 'Scan complete (safety limit reached)', 'attic-safe-database-audit' ),
				'findings_so_far' => 0,
				'autoload_total_bytes' => 0,
				'autoload_count'       => 0,
			];
		}

		$rules = apply_filters( 'attic_scan_rules', [
			new Rules\AutoloadBloat(),
			new Rules\GhostCron(),
			new Rules\OrphanTables(),
			new Rules\StrandedTransients(),
			new Rules\DeletedPluginData(),
			new Rules\ReferenceScan(),
			new Rules\OrphanedMeta(),
		] );

		$cursors = ScannerState::load_cursors( $scan_id );

		// Every rule's cursor carries the owning scan id.
		foreach ( $rules as $rule ) {
			if ( empty( $cursors[ $rule->id() ]['stats']['scan_id'] ) ) {
				$cursors[ $rule->id() ]['stats']['scan_id'] = $scan_id;
			}
		}

		$deadline = microtime( true ) + self::budget_seconds();
		$mem_at_start = memory_get_usage( true );

		$did_work = false;

		Log::clear();

		while ( microtime( true ) < $deadline
			&& ( memory_get_usage( true ) - $mem_at_start ) < self::MAX_MEM ) {

			$index = self::next_incomplete_rule( $rules, $cursors );
			if ( -1 === $index ) {
				break; // All rules complete.
			}

			$rule        = $rules[ $index ];
			$cursor      = Cursor::from_array( $cursors[ $rule->id() ] ?? null );
			[ $findings, $new_cursor ] = $rule->batch( $cursor );

			self::persist_findings( $scan_id, $findings );
			$cursors[ $rule->id() ] = $new_cursor->jsonSerialize();
			ScannerState::save_cursors( $scan_id, $cursors );

			$did_work = true;

			if ( $new_cursor->done ) {
				continue;
			}
			break; // Rule still has more batches; re-enter on next tick.
		}

		$log = Log::get();
		Log::clear();

		return self::status( $scan_id, $rules, $cursors, $did_work, $log );
	}

	private static function budget_seconds(): float {
		$max_exec = (float) ini_get( 'max_execution_time' );
		$limit    = $max_exec > 0 ? $max_exec * 0.8 : self::MAX_SECONDS;
		return min( self::MAX_SECONDS, $limit );
	}

	/** @param array<int,string> $cursors */
	private static function next_incomplete_rule( array $rules, array $cursors ): int {
		foreach ( $rules as $i => $rule ) {
			$cur = $cursors[ $rule->id() ] ?? null;
			if ( ! $cur || empty( $cur['done'] ) ) {
				return (int) $i;
			}
		}
		return -1;
	}

	/** @param Finding[] $findings */
	private static function persist_findings( int $scan_id, array $findings ): void {
		global $wpdb;

		foreach ( $findings as $finding ) {
			$row = $finding->to_row( $scan_id );

			// One item, one row. A large option left behind by a deleted
			// plugin matches both autoload_bloat (by size) and
			// deleted_plugin_data (by owner), and listing it twice makes the
			// findings table read as two problems. Keep the report that
			// carries attribution — more evidence, same item.
			if ( self::superseded( $scan_id, $row ) ) {
				continue;
			}

			// Link to first sighting so history survives across scans.
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- own tables; unique operational data, caching not applicable.
			$prior = $wpdb->get_var(
				$wpdb->prepare(
					"SELECT first_seen_scan FROM {$wpdb->prefix}attic_findings
					WHERE fingerprint = %s AND scan_id < %d
					ORDER BY first_seen_scan ASC LIMIT 1",
					$row['fingerprint'],
					$scan_id
				)
			);
			if ( $prior ) {
				$row['first_seen_scan'] = (int) $prior;
			}

			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- bulk upsert of batch findings; no core API writes custom tables.
			$wpdb->replace( "{$wpdb->prefix}attic_findings", $row );
		}
	}

	/**
	 * Is this target already reported in this scan by a rule with at least as
	 * much evidence? If an existing row has no attribution and the incoming
	 * one does, the existing row is replaced instead.
	 *
	 * @param array<string,mixed> $row Prepared finding row.
	 */
	private static function superseded( int $scan_id, array $row ): bool {
		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- own tables; per-scan duplicate check, not cacheable.
		$existing = $wpdb->get_row(
			$wpdb->prepare(
				"SELECT id, attributed_slug FROM {$wpdb->prefix}attic_findings
				WHERE scan_id = %d AND target_type = %s AND target_key = %s
				LIMIT 1",
				$scan_id,
				$row['target_type'],
				$row['target_key']
			)
		);

		if ( ! $existing ) {
			return false;
		}

		$existing_attributed = ! empty( $existing->attributed_slug );
		$incoming_attributed = ! empty( $row['attributed_slug'] );

		// The incoming report knows who owned it and the stored one does not:
		// drop the weaker row so the replace below takes its place.
		if ( $incoming_attributed && ! $existing_attributed ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- own tables; removing the superseded duplicate.
			$wpdb->delete( "{$wpdb->prefix}attic_findings", [ 'id' => (int) $existing->id ] );
			return false;
		}

		return true;
	}

	private static function status( int $scan_id, array $rules, array $cursors, bool $did_work, array $log = [] ): array {
		global $wpdb;

		$total = count( $rules );
		$done  = 0;
		foreach ( $rules as $i => $rule ) {
			$cur = $cursors[ $rule->id() ] ?? null;
			if ( $cur && ! empty( $cur['done'] ) ) {
				++$done;
			}
		}
		$is_done = $done === $total && $total > 0;

		if ( $is_done ) {
			$stats = self::collect_stats( $cursors );

			// Preserve tick_count from the running scan stats.
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- own tables; single row read, not cacheable.
			$existing_json = $wpdb->get_var(
				$wpdb->prepare(
					"SELECT stats FROM {$wpdb->prefix}attic_scans WHERE id = %d",
					$scan_id
				)
			);

			$existing = json_decode( (string) $existing_json, true );
			if ( is_array( $existing ) && isset( $existing['tick_count'] ) ) {
				$stats['tick_count'] = $existing['tick_count'];
			}

			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- own tables; unique operational data, caching not applicable.
			$wpdb->update(
				"{$wpdb->prefix}attic_scans",
				[
					'status'      => 'done',
					'finished_at' => current_time( 'mysql' ),
					'stats'       => wp_json_encode( $stats ),
				],
				[ 'id' => $scan_id ]
			);
		}

		$current_rule = null;
		foreach ( $rules as $rule ) {
			$cur = $cursors[ $rule->id() ] ?? null;
			if ( ! $cur || empty( $cur['done'] ) ) {
				$current_rule = $rule->label();
				break;
			}
		}

		$progress = $total > 0 ? (int) floor( ( $done / $total ) * 100 ) : 100;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- own tables; unique operational data, caching not applicable.
		$findings_so_far = (int) $wpdb->get_var(
			$wpdb->prepare(
				"SELECT COUNT(*) FROM {$wpdb->prefix}attic_findings WHERE scan_id = %d",
				$scan_id
			)
		);

		return [
			'scan_id'         => $scan_id,
			'done'            => $is_done,
			'progress'        => $progress,
			'phase_label'     => $is_done ? __( 'Scan complete', 'attic-safe-database-audit' ) : $current_rule,
			'findings_so_far' => $findings_so_far,

			// Aggregate autoload figures for the summary chip. The cursor
			// stats persist across ticks, so these are current even mid-scan.
			'autoload_total_bytes' => (int) ( $cursors['autoload_bloat']['stats']['total_bytes'] ?? 0 ),
			'autoload_count'       => (int) ( $cursors['autoload_bloat']['stats']['total_count'] ?? 0 ),
			'log'                  => $log,
		];
	}

	private static function collect_stats( array $cursors ): array {
		$stats = [];
		foreach ( $cursors as $rule_id => $cursor_data ) {
			$stats[ $rule_id ] = $cursor_data['stats'] ?? [];
		}
		return $stats;
	}
}
