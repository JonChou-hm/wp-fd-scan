<?php

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Data access for scan runs.
 */
class Exatio_Catalog_Audit_Run_Repository {
	// This repository intentionally uses direct SQL for run analytics/history queries.
	// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.PreparedSQL.NotPrepared,PluginCheck.Security.DirectDB.UnescapedDBParameter

	/**
	 * Config service.
	 *
	 * @var Exatio_Catalog_Audit_Config
	 */
	private $config;

	/**
	 * Constructor.
	 */
	public function __construct() {
		$this->config = new Exatio_Catalog_Audit_Config();
	}

	/**
	 * Creates a new scan run.
	 *
	 * @param int                  $total_items Expected product count.
	 * @param array<string,mixed>  $summary     Initial summary state.
	 *
	 * @return int
	 */
	public function create_run( $total_items, array $summary ) {
		global $wpdb;

		$table = $this->config->get_runs_table();
		$now   = current_time( 'mysql' );

		$inserted = $wpdb->insert(
			$table,
			array(
				'status'           => 'queued',
				'started_at'       => null,
				'finished_at'      => null,
				'processed_items'  => 0,
				'total_items'      => max( 0, absint( $total_items ) ),
				'progress_percent' => 0,
				'current_step'     => '',
				'health_score'     => 0,
				'summary_json'     => wp_json_encode( $summary ),
				'created_at'       => $now,
				'updated_at'       => $now,
			),
			array( '%s', '%s', '%s', '%d', '%d', '%f', '%s', '%f', '%s', '%s', '%s' )
		);

		if ( false === $inserted ) {
			return 0;
		}

		$run_id = (int) $wpdb->insert_id;

		if ( $run_id > 0 ) {
			update_option( EXATIO_CATALOG_AUDIT_ACTIVE_RUN_OPTION, $run_id, false );
		}

		return $run_id;
	}

	/**
	 * Returns a run by ID.
	 *
	 * @param int $run_id Run ID.
	 *
	 * @return array<string,mixed>|null
	 */
	public function get_run( $run_id ) {
		global $wpdb;

		$table = $this->config->get_runs_table();
		$run   = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$table} WHERE id = %d", absint( $run_id ) ), ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared

		if ( ! is_array( $run ) ) {
			return null;
		}

		return $this->normalize_run( $run );
	}

	/**
	 * Returns currently active run if present.
	 *
	 * @return array<string,mixed>|null
	 */
	public function get_active_run() {
		$run_id = (int) get_option( EXATIO_CATALOG_AUDIT_ACTIVE_RUN_OPTION, 0 );

		if ( $run_id <= 0 ) {
			return null;
		}

		$run = $this->get_run( $run_id );
		if ( null === $run ) {
			delete_option( EXATIO_CATALOG_AUDIT_ACTIVE_RUN_OPTION );
			return null;
		}

		if ( ! in_array( $run['status'], array( 'queued', 'running' ), true ) ) {
			delete_option( EXATIO_CATALOG_AUDIT_ACTIVE_RUN_OPTION );
		}

		return $run;
	}

	/**
	 * Returns most recently created run.
	 *
	 * @return array<string,mixed>|null
	 */
	public function get_latest_run() {
		global $wpdb;

		$table = $this->config->get_runs_table();
		$row   = $wpdb->get_row( "SELECT * FROM {$table} ORDER BY id DESC LIMIT 1", ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared,WordPress.DB.DirectDatabaseQuery.DirectQuery

		if ( ! is_array( $row ) ) {
			return null;
		}

		return $this->normalize_run( $row );
	}

	/**
	 * Returns most recently completed run.
	 *
	 * @return array<string,mixed>|null
	 */
	public function get_latest_completed_run() {
		global $wpdb;

		$table = $this->config->get_runs_table();
		$row   = $wpdb->get_row(
			$wpdb->prepare(
				"SELECT * FROM {$table} WHERE status = %s ORDER BY id DESC LIMIT 1",
				'completed'
			),
			ARRAY_A
		); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared

		if ( ! is_array( $row ) ) {
			return null;
		}

		return $this->normalize_run( $row );
	}

	/**
	 * Returns recent runs ordered by newest first.
	 *
	 * @param int $limit Max rows to return.
	 *
	 * @return array<int,array<string,mixed>>
	 */
	public function list_recent_runs( $limit = 20 ) {
		global $wpdb;

		$limit = absint( $limit );
		if ( $limit <= 0 ) {
			$limit = 20;
		}

		if ( $limit > 200 ) {
			$limit = 200;
		}

		$table = $this->config->get_runs_table();
		$rows  = $wpdb->get_results( $wpdb->prepare( "SELECT * FROM {$table} ORDER BY id DESC LIMIT %d", $limit ), ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared

		if ( ! is_array( $rows ) ) {
			return array();
		}

		$runs = array();
		foreach ( $rows as $row ) {
			if ( ! is_array( $row ) ) {
				continue;
			}

			$runs[] = $this->normalize_run( $row );
		}

		return $runs;
	}

	/**
	 * Returns total number of scan runs.
	 *
	 * @return int
	 */
	public function count_runs() {
		global $wpdb;

		$table = $this->config->get_runs_table();
		$total = $wpdb->get_var( "SELECT COUNT(*) FROM {$table}" ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared,WordPress.DB.DirectDatabaseQuery.DirectQuery

		return max( 0, absint( $total ) );
	}

	/**
	 * Returns paginated runs ordered by newest first.
	 *
	 * @param int $page     Page number (1-based).
	 * @param int $per_page Rows per page.
	 *
	 * @return array<int,array<string,mixed>>
	 */
	public function list_runs_paged( $page = 1, $per_page = 20 ) {
		global $wpdb;

		$page     = max( 1, absint( $page ) );
		$per_page = absint( $per_page );

		if ( $per_page <= 0 ) {
			$per_page = 20;
		}

		if ( $per_page > 100 ) {
			$per_page = 100;
		}

		$offset = ( $page - 1 ) * $per_page;
		$table  = $this->config->get_runs_table();
		$rows   = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT * FROM {$table} ORDER BY id DESC LIMIT %d OFFSET %d",
				$per_page,
				$offset
			),
			ARRAY_A
		); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared

		if ( ! is_array( $rows ) ) {
			return array();
		}

		$runs = array();
		foreach ( $rows as $row ) {
			if ( ! is_array( $row ) ) {
				continue;
			}

			$runs[] = $this->normalize_run( $row );
		}

		return $runs;
	}

	/**
	 * Returns previous completed run before current one.
	 *
	 * @param int $current_run_id Current run ID.
	 *
	 * @return array<string,mixed>|null
	 */
	public function get_previous_completed_run( $current_run_id ) {
		global $wpdb;

		$current_run_id = absint( $current_run_id );
		if ( $current_run_id <= 0 ) {
			return null;
		}

		$table = $this->config->get_runs_table();
		$row   = $wpdb->get_row(
			$wpdb->prepare(
				"SELECT * FROM {$table} WHERE id < %d AND status = %s ORDER BY id DESC LIMIT 1",
				$current_run_id,
				'completed'
			),
			ARRAY_A
		); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared

		if ( ! is_array( $row ) ) {
			return null;
		}

		return $this->normalize_run( $row );
	}

	/**
	 * Updates selected run fields.
	 *
	 * @param int                  $run_id Run ID.
	 * @param array<string,mixed>  $fields Fields to update.
	 *
	 * @return bool
	 */
	public function update_run( $run_id, array $fields ) {
		global $wpdb;

		$run_id = absint( $run_id );
		if ( $run_id <= 0 || empty( $fields ) ) {
			return false;
		}

		$allowed_fields = array(
			'status',
			'started_at',
			'finished_at',
			'processed_items',
			'total_items',
			'progress_percent',
			'current_step',
			'health_score',
			'summary_json',
		);

		$data   = array();
		$format = array();

		foreach ( $fields as $key => $value ) {
			if ( ! in_array( $key, $allowed_fields, true ) ) {
				continue;
			}

			switch ( $key ) {
				case 'processed_items':
				case 'total_items':
					$data[ $key ] = absint( $value );
					$format[]     = '%d';
					break;
				case 'progress_percent':
				case 'health_score':
					$data[ $key ] = (float) $value;
					$format[]     = '%f';
					break;
				case 'summary_json':
					$data[ $key ] = is_string( $value ) ? $value : wp_json_encode( $value );
					$format[]     = '%s';
					break;
				default:
					$data[ $key ] = sanitize_text_field( (string) $value );
					$format[]     = '%s';
					break;
			}
		}

		if ( empty( $data ) ) {
			return false;
		}

		$data['updated_at'] = current_time( 'mysql' );
		$format[]           = '%s';

		$table = $this->config->get_runs_table();
		$ok    = $wpdb->update( $table, $data, array( 'id' => $run_id ), $format, array( '%d' ) );

		return false !== $ok;
	}

	/**
	 * Marks run as started/running.
	 *
	 * @param int $run_id Run ID.
	 *
	 * @return bool
	 */
	public function mark_running( $run_id ) {
		return $this->update_run(
			$run_id,
			array(
				'status'     => 'running',
				'started_at' => current_time( 'mysql' ),
			)
		);
	}

	/**
	 * Marks run as completed.
	 *
	 * @param int   $run_id       Run ID.
	 * @param float $health_score Final health score.
	 *
	 * @return bool
	 */
	public function mark_completed( $run_id, $health_score ) {
		$run = $this->get_run( $run_id );
		if ( null === $run ) {
			return false;
		}

		$this->set_active_run_option_if_matches( $run_id, 0 );

		return $this->update_run(
			$run_id,
			array(
				'status'           => 'completed',
				'finished_at'      => current_time( 'mysql' ),
				'progress_percent' => 100,
				'health_score'     => (float) $health_score,
			)
		);
	}

	/**
	 * Marks run as failed.
	 *
	 * @param int    $run_id  Run ID.
	 * @param string $message Failure message.
	 *
	 * @return bool
	 */
	public function mark_failed( $run_id, $message ) {
		$this->append_log( $run_id, $message );
		$this->set_active_run_option_if_matches( $run_id, 0 );

		return $this->update_run(
			$run_id,
			array(
				'status'      => 'failed',
				'finished_at' => current_time( 'mysql' ),
			)
		);
	}

	/**
	 * Marks run as canceled.
	 *
	 * @param int $run_id Run ID.
	 *
	 * @return bool
	 */
	public function mark_canceled( $run_id ) {
		$this->append_log( $run_id, __( 'Scan canceled by user.', 'exatio-catalog-audit' ) );
		$this->set_active_run_option_if_matches( $run_id, 0 );

		return $this->update_run(
			$run_id,
			array(
				'status'      => 'canceled',
				'finished_at' => current_time( 'mysql' ),
			)
		);
	}

	/**
	 * Appends a human-readable message to run backlog log.
	 *
	 * @param int    $run_id  Run ID.
	 * @param string $message Log message.
	 *
	 * @return bool
	 */
	public function append_log( $run_id, $message ) {
		$run = $this->get_run( $run_id );
		if ( null === $run ) {
			return false;
		}

		$summary = $run['summary'];
		if ( ! isset( $summary['logs'] ) || ! is_array( $summary['logs'] ) ) {
			$summary['logs'] = array();
		}

		$summary['logs'][] = array(
			'at'      => current_time( 'mysql' ),
			'message' => sanitize_text_field( (string) $message ),
		);

		if ( count( $summary['logs'] ) > 30 ) {
			$summary['logs'] = array_slice( $summary['logs'], -30 );
		}

		return $this->update_run( $run_id, array( 'summary_json' => wp_json_encode( $summary ) ) );
	}

	/**
	 * Updates run progress and current step.
	 *
	 * @param int    $run_id          Run ID.
	 * @param int    $processed_items Processed products count.
	 * @param int    $total_items     Total products count.
	 * @param string $current_step    Current scan step label.
	 *
	 * @return bool
	 */
	public function update_progress( $run_id, $processed_items, $total_items, $current_step ) {
		$total_items     = max( 0, absint( $total_items ) );
		$processed_items = max( 0, absint( $processed_items ) );

		$progress = 0.0;
		if ( $total_items > 0 ) {
			$progress = min( 100, max( 0, ( $processed_items / $total_items ) * 100 ) );
		}

		return $this->update_run(
			$run_id,
			array(
				'processed_items'  => $processed_items,
				'total_items'      => $total_items,
				'progress_percent' => $progress,
				'current_step'     => sanitize_text_field( $current_step ),
			)
		);
	}

	/**
	 * Updates arbitrary summary payload fields.
	 *
	 * @param int                  $run_id         Run ID.
	 * @param array<string,mixed>  $summary_fields Fields merged into summary_json.
	 *
	 * @return bool
	 */
	public function update_summary( $run_id, array $summary_fields ) {
		$run = $this->get_run( $run_id );
		if ( null === $run ) {
			return false;
		}

		$summary = array_merge( $run['summary'], $summary_fields );

		return $this->update_run( $run_id, array( 'summary_json' => wp_json_encode( $summary ) ) );
	}

	/**
	 * Returns normalized run payload for API/UI responses.
	 *
	 * @param array<string,mixed> $run Raw row from DB.
	 *
	 * @return array<string,mixed>
	 */
	private function normalize_run( array $run ) {
		$summary = array();

		if ( isset( $run['summary_json'] ) && is_string( $run['summary_json'] ) && '' !== $run['summary_json'] ) {
			$decoded = json_decode( $run['summary_json'], true );
			if ( is_array( $decoded ) ) {
				$summary = $decoded;
			}
		}

		if ( ! isset( $summary['logs'] ) || ! is_array( $summary['logs'] ) ) {
			$summary['logs'] = array();
		}

		if ( ! isset( $summary['cursor'] ) ) {
			$summary['cursor'] = 0;
		}

		return array(
			'id'               => (int) $run['id'],
			'status'           => sanitize_key( (string) $run['status'] ),
			'started_at'       => (string) $run['started_at'],
			'finished_at'      => (string) $run['finished_at'],
			'processed_items'  => (int) $run['processed_items'],
			'total_items'      => (int) $run['total_items'],
			'progress_percent' => (float) $run['progress_percent'],
			'current_step'     => (string) $run['current_step'],
			'health_score'     => (float) $run['health_score'],
			'summary'          => $summary,
			'created_at'       => (string) $run['created_at'],
			'updated_at'       => (string) $run['updated_at'],
		);
	}

	/**
	 * Sets active run option only if current value equals provided run_id.
	 *
	 * @param int $run_id Run ID expected in option.
	 * @param int $value  New option value.
	 *
	 * @return void
	 */
	private function set_active_run_option_if_matches( $run_id, $value ) {
		$current = (int) get_option( EXATIO_CATALOG_AUDIT_ACTIVE_RUN_OPTION, 0 );
		if ( $current === (int) $run_id ) {
			if ( $value > 0 ) {
				update_option( EXATIO_CATALOG_AUDIT_ACTIVE_RUN_OPTION, (int) $value, false );
			} else {
				delete_option( EXATIO_CATALOG_AUDIT_ACTIVE_RUN_OPTION );
			}
		}
	}
	// phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.PreparedSQL.NotPrepared,PluginCheck.Security.DirectDB.UnescapedDBParameter
}
