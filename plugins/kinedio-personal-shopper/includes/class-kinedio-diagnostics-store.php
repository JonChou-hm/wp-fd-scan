<?php
/**
 * Diagnostics storage: one compact, privacy-safe row per chat turn.
 *
 * Stores ONLY non-personal operational metrics (token usage, iterations, timing,
 * tool names, outcome). The raw shopper message is never written here, by design.
 *
 * Growth is bounded by a daily cron that deletes rows older than the configured
 * retention window and trims the table to a hard row cap.
 *
 * @package Kinedio
 */

defined( 'ABSPATH' ) || exit;

/**
 * Class Kinedio_Diagnostics_Store
 */
class Kinedio_Diagnostics_Store {

	/**
	 * Schema version stored in an option; bump when the table changes.
	 */
	const DB_VERSION = '3';

	/**
	 * Columns that must exist for the current schema version (upgrade verification).
	 *
	 * @var array<int,string>
	 */
	const REQUIRED_COLUMNS = array( 'api_total_ms', 'tools_total_ms' );

	/**
	 * Option holding the installed schema version.
	 */
	const DB_VERSION_OPTION = 'kinedio_diagnostics_db_version';

	/**
	 * On/off switch option.
	 */
	const OPTION_ENABLED = 'kinedio_diagnostics_enabled';

	/**
	 * Retention window option (days).
	 */
	const OPTION_RETENTION_DAYS = 'kinedio_diagnostics_retention_days';

	/**
	 * Hard row cap option.
	 */
	const OPTION_MAX_ROWS = 'kinedio_diagnostics_max_rows';

	/**
	 * Daily purge cron hook.
	 */
	const CRON_HOOK = 'kinedio_diagnostics_purge';

	/**
	 * Default retention window (days).
	 */
	const DEFAULT_RETENTION_DAYS = 30;

	/**
	 * Default hard row cap.
	 */
	const DEFAULT_MAX_ROWS = 50000;

	/**
	 * Fully-qualified table name (with WordPress prefix).
	 *
	 * @return string
	 */
	public static function table_name() {
		global $wpdb;
		return $wpdb->prefix . 'kinedio_turns';
	}

	/**
	 * Whether diagnostics recording is enabled.
	 *
	 * @return bool
	 */
	public static function is_enabled() {
		return (bool) apply_filters( 'kinedio_diagnostics_enabled', (bool) get_option( self::OPTION_ENABLED, false ) );
	}

	/**
	 * Configured retention window in days (clamped).
	 *
	 * @return int
	 */
	public static function get_retention_days() {
		$days = (int) get_option( self::OPTION_RETENTION_DAYS, self::DEFAULT_RETENTION_DAYS );
		return max( 1, min( 365, $days ) );
	}

	/**
	 * Configured hard row cap (clamped).
	 *
	 * @return int
	 */
	public static function get_max_rows() {
		$rows = (int) get_option( self::OPTION_MAX_ROWS, self::DEFAULT_MAX_ROWS );
		return max( 1000, min( 1000000, $rows ) );
	}

	/**
	 * Create or upgrade the table (idempotent; safe to call on every load).
	 *
	 * @return void
	 */
	public static function maybe_install() {
		if ( (string) get_option( self::DB_VERSION_OPTION, '' ) === self::DB_VERSION ) {
			return;
		}
		self::install();
	}

	/**
	 * Create the table via dbDelta.
	 *
	 * @return void
	 */
	public static function install() {
		global $wpdb;
		require_once ABSPATH . 'wp-admin/includes/upgrade.php';

		$table           = self::table_name();
		$charset_collate = $wpdb->get_charset_collate();

		$sql = "CREATE TABLE {$table} (
			id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
			created_at DATETIME NOT NULL,
			outcome VARCHAR(20) NOT NULL DEFAULT 'success',
			terminated_by VARCHAR(40) NOT NULL DEFAULT '',
			duration_ms INT UNSIGNED NOT NULL DEFAULT 0,
			api_total_ms INT UNSIGNED NOT NULL DEFAULT 0,
			tools_total_ms INT UNSIGNED NOT NULL DEFAULT 0,
			iterations SMALLINT UNSIGNED NOT NULL DEFAULT 0,
			input_tokens INT UNSIGNED NOT NULL DEFAULT 0,
			output_tokens INT UNSIGNED NOT NULL DEFAULT 0,
			cache_read_tokens INT UNSIGNED NOT NULL DEFAULT 0,
			cache_creation_tokens INT UNSIGNED NOT NULL DEFAULT 0,
			tool_calls SMALLINT UNSIGNED NOT NULL DEFAULT 0,
			tools_used VARCHAR(255) NOT NULL DEFAULT '',
			cards_count SMALLINT UNSIGNED NOT NULL DEFAULT 0,
			hydration_source VARCHAR(40) NOT NULL DEFAULT '',
			error_code VARCHAR(60) NOT NULL DEFAULT '',
			model VARCHAR(60) NOT NULL DEFAULT '',
			PRIMARY KEY  (id),
			KEY created_at (created_at)
		) {$charset_collate};";

		dbDelta( $sql );

		// Persist the schema version only when the upgrade really landed: dbDelta can fail
		// silently on some hosts, and a wrongly stored version would block any retry forever.
		if ( self::schema_is_current() ) {
			update_option( self::DB_VERSION_OPTION, self::DB_VERSION, false );
		}
	}

	/**
	 * Whether the live table contains every column required by the current schema version.
	 *
	 * Runs only inside install() (never on regular requests), so the SHOW COLUMNS cost is paid
	 * once per upgrade attempt.
	 *
	 * @return bool
	 */
	private static function schema_is_current() {
		global $wpdb;
		$table = self::table_name();
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Plugin-owned diagnostics table (kinedio_turns); only the table name is interpolated (from $wpdb->prefix, no user input) and cannot be bound via prepare; static schema check with no dynamic values; runs only during upgrade verification.
		$columns = $wpdb->get_col( "SHOW COLUMNS FROM {$table}", 0 );
		if ( ! is_array( $columns ) || empty( $columns ) ) {
			return false;
		}
		foreach ( self::REQUIRED_COLUMNS as $required ) {
			if ( ! in_array( $required, $columns, true ) ) {
				return false;
			}
		}
		return true;
	}

	/**
	 * Record one turn. No-op when disabled or when the table is missing.
	 *
	 * Accepts the same context array the turn logger receives; extracts only
	 * non-personal fields. The shopper message is intentionally ignored.
	 *
	 * @param array $data Turn context.
	 * @return void
	 */
	public static function record( array $data ) {
		if ( ! self::is_enabled() ) {
			return;
		}

		global $wpdb;
		$table = self::table_name();

		$usage = isset( $data['usage'] ) && is_array( $data['usage'] ) ? $data['usage'] : array();

		list( $tools_used, $tool_calls ) = self::summarize_tools( $data );

		$api_total_ms = 0;
		if ( ! empty( $data['api_calls_ms'] ) && is_array( $data['api_calls_ms'] ) ) {
			$api_total_ms = (int) array_sum( array_map( 'intval', $data['api_calls_ms'] ) );
		}

		$tools_total_ms = 0;
		if ( ! empty( $data['tool_trace'] ) && is_array( $data['tool_trace'] ) ) {
			foreach ( $data['tool_trace'] as $step ) {
				if ( is_array( $step ) && isset( $step['duration_ms'] ) ) {
					$tools_total_ms += max( 0, (int) $step['duration_ms'] );
				}
			}
		}

		$row = array(
			'created_at'            => current_time( 'mysql', true ),
			'outcome'               => isset( $data['outcome'] ) ? substr( (string) $data['outcome'], 0, 20 ) : 'success',
			'terminated_by'         => isset( $data['terminated_by'] ) ? substr( (string) $data['terminated_by'], 0, 40 ) : '',
			'duration_ms'           => isset( $data['duration_ms'] ) ? max( 0, (int) $data['duration_ms'] ) : 0,
			'api_total_ms'          => max( 0, $api_total_ms ),
			'tools_total_ms'        => max( 0, $tools_total_ms ),
			'iterations'            => isset( $data['iterations'] ) ? max( 0, (int) $data['iterations'] ) : 0,
			'input_tokens'          => (int) ( $usage['input_tokens'] ?? 0 ),
			'output_tokens'         => (int) ( $usage['output_tokens'] ?? 0 ),
			'cache_read_tokens'     => (int) ( $usage['cache_read_input_tokens'] ?? 0 ),
			'cache_creation_tokens' => (int) ( $usage['cache_creation_input_tokens'] ?? 0 ),
			'tool_calls'            => $tool_calls,
			'tools_used'            => substr( $tools_used, 0, 255 ),
			'cards_count'           => isset( $data['cards_count'] ) ? max( 0, (int) $data['cards_count'] ) : 0,
			'hydration_source'      => isset( $data['hydration_source'] ) ? substr( (string) $data['hydration_source'], 0, 40 ) : '',
			'error_code'            => isset( $data['error_code'] ) ? substr( (string) $data['error_code'], 0, 60 ) : '',
			'model'                 => isset( $data['model'] ) ? substr( (string) $data['model'], 0, 60 ) : Kinedio_Model_Tiers::get_selected_model_id(),
		);

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Insert into the plugin's own diagnostics table (kinedio_turns) via $wpdb->insert() with a typed format array; a write that is not cacheable.
		$wpdb->insert(
			$table,
			$row,
			array( '%s', '%s', '%s', '%d', '%d', '%d', '%d', '%d', '%d', '%d', '%d', '%d', '%s', '%d', '%s', '%s', '%s' )
		);
	}

	/**
	 * Distinct tool-name list (comma separated) and total tool-call count from a trace.
	 *
	 * @param array $data Turn context (tool_trace or tools_used).
	 * @return array{0:string,1:int}
	 */
	private static function summarize_tools( array $data ) {
		$names = array();
		$calls = 0;

		if ( ! empty( $data['tool_trace'] ) && is_array( $data['tool_trace'] ) ) {
			foreach ( $data['tool_trace'] as $step ) {
				if ( ! is_array( $step ) || empty( $step['tool'] ) ) {
					continue;
				}
				++$calls;
				$names[ (string) $step['tool'] ] = true;
			}
		} elseif ( ! empty( $data['tools_used'] ) && is_array( $data['tools_used'] ) ) {
			foreach ( $data['tools_used'] as $name ) {
				if ( '' === (string) $name ) {
					continue;
				}
				++$calls;
				$names[ (string) $name ] = true;
			}
		}

		return array( implode( ',', array_keys( $names ) ), $calls );
	}

	/**
	 * Aggregate metrics over a recent window.
	 *
	 * @param int $days Window size in days.
	 * @return array<string,mixed>
	 */
	public static function get_aggregates( $days = 30 ) {
		global $wpdb;
		$table = self::table_name();
		$days  = max( 1, min( 365, (int) $days ) );
		$since = gmdate( 'Y-m-d H:i:s', time() - ( $days * DAY_IN_SECONDS ) );

		$empty = array(
			'turns'                 => 0,
			'errors'                => 0,
			'avg_iterations'        => 0.0,
			'avg_duration_ms'       => 0.0,
			'max_duration_ms'       => 0,
			'avg_api_total_ms'      => 0.0,
			'avg_tools_total_ms'    => 0.0,
			'input_tokens'          => 0,
			'output_tokens'         => 0,
			'cache_read_tokens'     => 0,
			'cache_creation_tokens' => 0,
			'finalized'             => 0,
			'by_model'              => array(),
			'by_terminated'         => array(),
		);

		if ( ! self::table_exists() ) {
			return $empty;
		}

		// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Aggregate reads over the plugin's own diagnostics table (kinedio_turns); table name from $wpdb->prefix cannot be bound via prepare, the date window is bound via $wpdb->prepare, analytics rows are not cacheable.
		$totals = $wpdb->get_row(
			$wpdb->prepare(
				"SELECT
					COUNT(*) AS turns,
					SUM(CASE WHEN outcome = 'error' THEN 1 ELSE 0 END) AS errors,
					SUM(CASE WHEN terminated_by = 'finalize_shop_reply' THEN 1 ELSE 0 END) AS finalized,
					AVG(iterations) AS avg_iterations,
					AVG(duration_ms) AS avg_duration_ms,
					MAX(duration_ms) AS max_duration_ms,
					AVG(api_total_ms) AS avg_api_total_ms,
					AVG(tools_total_ms) AS avg_tools_total_ms,
					SUM(input_tokens) AS input_tokens,
					SUM(output_tokens) AS output_tokens,
					SUM(cache_read_tokens) AS cache_read_tokens,
					SUM(cache_creation_tokens) AS cache_creation_tokens
				FROM {$table}
				WHERE created_at >= %s",
				$since
			),
			ARRAY_A
		);

		$by_model = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT model,
					SUM(input_tokens) AS input_tokens,
					SUM(output_tokens) AS output_tokens,
					SUM(cache_read_tokens) AS cache_read_tokens,
					SUM(cache_creation_tokens) AS cache_creation_tokens,
					COUNT(*) AS turns
				FROM {$table}
				WHERE created_at >= %s
				GROUP BY model",
				$since
			),
			ARRAY_A
		);

		$by_terminated = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT terminated_by, COUNT(*) AS turns
				FROM {$table}
				WHERE created_at >= %s
				GROUP BY terminated_by
				ORDER BY turns DESC",
				$since
			),
			ARRAY_A
		);
		// phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared

		if ( ! is_array( $totals ) ) {
			return $empty;
		}

		return array(
			'turns'                 => (int) $totals['turns'],
			'errors'                => (int) $totals['errors'],
			'finalized'             => (int) $totals['finalized'],
			'avg_iterations'        => (float) $totals['avg_iterations'],
			'avg_duration_ms'       => (float) $totals['avg_duration_ms'],
			'max_duration_ms'       => (int) $totals['max_duration_ms'],
			'avg_api_total_ms'      => isset( $totals['avg_api_total_ms'] ) ? (float) $totals['avg_api_total_ms'] : 0.0,
			'avg_tools_total_ms'    => isset( $totals['avg_tools_total_ms'] ) ? (float) $totals['avg_tools_total_ms'] : 0.0,
			'input_tokens'          => (int) $totals['input_tokens'],
			'output_tokens'         => (int) $totals['output_tokens'],
			'cache_read_tokens'     => (int) $totals['cache_read_tokens'],
			'cache_creation_tokens' => (int) $totals['cache_creation_tokens'],
			'by_model'              => is_array( $by_model ) ? $by_model : array(),
			'by_terminated'         => is_array( $by_terminated ) ? $by_terminated : array(),
		);
	}

	/**
	 * Most recent rows for the table view.
	 *
	 * @param int $limit Maximum rows.
	 * @return array<int,array<string,mixed>>
	 */
	public static function get_recent( $limit = 50 ) {
		global $wpdb;
		$table = self::table_name();
		$limit = max( 1, min( 500, (int) $limit ) );

		if ( ! self::table_exists() ) {
			return array();
		}

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQL.NotPrepared -- Read from the plugin's own diagnostics table (kinedio_turns); only the table name is interpolated (from $wpdb->prefix, no user input), the LIMIT is bound via $wpdb->prepare; analytics rows are not cacheable.
		$rows = $wpdb->get_results(
			// Table name is plugin-controlled (wpdb prefix); only the limit is dynamic and is prepared.
			$wpdb->prepare( "SELECT * FROM {$table} ORDER BY id DESC LIMIT %d", $limit ), // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			ARRAY_A
		);

		return is_array( $rows ) ? $rows : array();
	}

	/**
	 * Total number of stored rows.
	 *
	 * @return int
	 */
	public static function count_rows() {
		global $wpdb;
		$table = self::table_name();
		if ( ! self::table_exists() ) {
			return 0;
		}
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Plugin-owned diagnostics table (kinedio_turns); only the table name is interpolated (from $wpdb->prefix, no user input) and cannot be bound via prepare; static aggregate with no dynamic values; analytics rows are not cacheable.
		return (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$table}" );
	}

	/**
	 * Timestamp of the oldest stored row (mysql format) or '' when empty.
	 *
	 * @return string
	 */
	public static function oldest_row_date() {
		global $wpdb;
		$table = self::table_name();
		if ( ! self::table_exists() ) {
			return '';
		}
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Plugin-owned diagnostics table (kinedio_turns); only the table name is interpolated (from $wpdb->prefix, no user input) and cannot be bound via prepare; static aggregate with no dynamic values; analytics rows are not cacheable.
		return (string) $wpdb->get_var( "SELECT MIN(created_at) FROM {$table}" );
	}

	/**
	 * Delete rows older than the retention window.
	 *
	 * @param int $retention_days Days to keep.
	 * @return int Rows deleted.
	 */
	public static function purge_old( $retention_days ) {
		global $wpdb;
		$table = self::table_name();
		if ( ! self::table_exists() ) {
			return 0;
		}
		$days   = max( 1, min( 365, (int) $retention_days ) );
		$cutoff = gmdate( 'Y-m-d H:i:s', time() - ( $days * DAY_IN_SECONDS ) );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Plugin-owned diagnostics table (kinedio_turns); only the table name is interpolated (from $wpdb->prefix, no user input) and cannot be bound via prepare; the cutoff timestamp is bound via $wpdb->prepare; scheduled purge write is not cacheable.
		return (int) $wpdb->query( $wpdb->prepare( "DELETE FROM {$table} WHERE created_at < %s", $cutoff ) );
	}

	/**
	 * Trim the oldest rows so the table never exceeds the hard cap.
	 *
	 * @param int $max_rows Maximum rows to keep.
	 * @return int Rows deleted.
	 */
	public static function enforce_cap( $max_rows ) {
		global $wpdb;
		$table = self::table_name();
		if ( ! self::table_exists() ) {
			return 0;
		}
		$max   = max( 1000, min( 1000000, (int) $max_rows ) );
		$total = self::count_rows();
		if ( $total <= $max ) {
			return 0;
		}
		$excess = $total - $max;
		// Delete the lowest IDs (oldest) beyond the cap.
		// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Row-cap pruning on the plugin's own diagnostics table (kinedio_turns); table name from $wpdb->prefix cannot be bound via prepare, the limit/offset are bound via $wpdb->prepare, and this maintenance write is not cacheable.
		$threshold = (int) $wpdb->get_var(
			$wpdb->prepare( "SELECT id FROM {$table} ORDER BY id ASC LIMIT 1 OFFSET %d", $excess - 1 )
		);
		if ( $threshold <= 0 ) {
			return 0;
		}
		$deleted = (int) $wpdb->query( $wpdb->prepare( "DELETE FROM {$table} WHERE id <= %d", $threshold ) );
		// phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		return $deleted;
	}

	/**
	 * Delete every stored row (admin "clear now").
	 *
	 * @return int Rows deleted.
	 */
	public static function truncate_all() {
		global $wpdb;
		$table = self::table_name();
		if ( ! self::table_exists() ) {
			return 0;
		}
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Plugin-owned diagnostics table (kinedio_turns); only the table name is interpolated (from $wpdb->prefix, no user input) and cannot be bound via prepare; static truncate with no dynamic values; intentional admin reset write.
		return (int) $wpdb->query( "DELETE FROM {$table}" );
	}

	/**
	 * Drop the table (uninstall).
	 *
	 * @return void
	 */
	public static function drop_table() {
		global $wpdb;
		$table = self::table_name();
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery.SchemaChange -- Drops the plugin's own diagnostics table (kinedio_turns) on reset/uninstall; table name from $wpdb->prefix (no user input), an intentional one-off schema change.
		$wpdb->query( "DROP TABLE IF EXISTS {$table}" );
		delete_option( self::DB_VERSION_OPTION );
	}

	/**
	 * Cron callback: retention purge + cap enforcement.
	 *
	 * @return void
	 */
	public static function run_scheduled_purge() {
		self::purge_old( self::get_retention_days() );
		self::enforce_cap( self::get_max_rows() );
	}

	/**
	 * Ensure the daily purge cron is scheduled.
	 *
	 * @return void
	 */
	public static function maybe_schedule_cron() {
		if ( ! wp_next_scheduled( self::CRON_HOOK ) ) {
			wp_schedule_event( time() + HOUR_IN_SECONDS, 'daily', self::CRON_HOOK );
		}
	}

	/**
	 * Remove the scheduled cron (deactivation).
	 *
	 * @return void
	 */
	public static function clear_cron() {
		$timestamp = wp_next_scheduled( self::CRON_HOOK );
		while ( false !== $timestamp ) {
			wp_unschedule_event( $timestamp, self::CRON_HOOK );
			$timestamp = wp_next_scheduled( self::CRON_HOOK );
		}
	}

	/**
	 * Per-million-token pricing (USD) per model id, with standard cache multipliers.
	 *
	 * Cache write is billed at about 1.25x the input rate and cache read at about 0.1x
	 * the input rate, following Anthropic's prompt-caching convention.
	 *
	 * @return array<string,array{input:float,output:float}>
	 */
	public static function model_pricing() {
		$pricing = array(
			'claude-opus-5'             => array(
				'input'  => 5.0,
				'output' => 25.0,
			),
			// Kept for historical diagnostics rows recorded before the Opus 5 upgrade.
			'claude-opus-4-8'           => array(
				'input'  => 5.0,
				'output' => 25.0,
			),
			'claude-sonnet-5'           => array(
				'input'  => 2.0,
				'output' => 10.0,
			),
			'claude-haiku-4-5-20251001' => array(
				'input'  => 1.0,
				'output' => 5.0,
			),
		);
		return apply_filters( 'kinedio_model_pricing', $pricing );
	}

	/**
	 * Estimated USD cost for one model's token sums.
	 *
	 * @param string $model Model id.
	 * @param int    $input Input tokens.
	 * @param int    $output Output tokens.
	 * @param int    $cache_read Cache-read tokens.
	 * @param int    $cache_creation Cache-creation tokens.
	 * @return float|null Null when the model has no known pricing.
	 */
	public static function estimate_cost( $model, $input, $output, $cache_read, $cache_creation ) {
		$pricing = self::model_pricing();
		if ( empty( $pricing[ $model ] ) ) {
			return null;
		}
		$in_rate  = (float) $pricing[ $model ]['input'];
		$out_rate = (float) $pricing[ $model ]['output'];
		$cost     = ( (int) $input * $in_rate )
			+ ( (int) $output * $out_rate )
			+ ( (int) $cache_read * $in_rate * 0.1 )
			+ ( (int) $cache_creation * $in_rate * 1.25 );
		return $cost / 1000000.0;
	}

	/**
	 * Whether the table currently exists.
	 *
	 * @return bool
	 */
	private static function table_exists() {
		global $wpdb;
		$table = self::table_name();
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Plugin-owned diagnostics table (kinedio_turns); table name from $wpdb->prefix (no user input) is bound via $wpdb->prepare; existence check is not cacheable.
		$found = $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $table ) );
		return (string) $found === $table;
	}
}
