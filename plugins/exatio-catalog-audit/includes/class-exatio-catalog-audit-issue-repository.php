<?php

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Data access for issue definitions/results and issue item rows.
 */
class Exatio_Catalog_Audit_Issue_Repository {
	// This repository intentionally uses direct SQL for reporting/aggregation tables.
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
	 * Initializes issue rows for a run based on issue definitions.
	 *
	 * @param int                                 $run_id       Run ID.
	 * @param array<string,array<string,mixed>>   $definitions  Issue definitions.
	 *
	 * @return array<string,int> Issue key => issue ID map.
	 */
	public function initialize_run_issues( $run_id, array $definitions ) {
		global $wpdb;

		$run_id = absint( $run_id );
		if ( $run_id <= 0 || empty( $definitions ) ) {
			return array();
		}

		$table = $this->config->get_issues_table();
		$now   = current_time( 'mysql' );

		foreach ( $definitions as $issue_key => $definition ) {
			$issue_key = sanitize_key( $issue_key );
			if ( '' === $issue_key ) {
				continue;
			}

			$severity = isset( $definition['severity'] ) ? sanitize_key( (string) $definition['severity'] ) : 'medium';
			if ( ! in_array( $severity, array( 'high', 'medium', 'low' ), true ) ) {
				$severity = 'medium';
			}

			$wpdb->replace( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery
				$table,
				array(
					'run_id'         => $run_id,
					'issue_key'      => $issue_key,
					'severity'       => $severity,
					'affected_count' => 0,
					'priority_score' => 0,
					'created_at'     => $now,
					'updated_at'     => $now,
				),
				array( '%d', '%s', '%s', '%d', '%f', '%s', '%s' )
			);
		}

		return $this->get_issue_map( $run_id );
	}

	/**
	 * Returns issue key => issue ID map for a run.
	 *
	 * @param int $run_id Run ID.
	 *
	 * @return array<string,int>
	 */
	public function get_issue_map( $run_id ) {
		global $wpdb;

		$run_id = absint( $run_id );
		if ( $run_id <= 0 ) {
			return array();
		}

		$table = $this->config->get_issues_table();
		$rows  = $wpdb->get_results( $wpdb->prepare( "SELECT id, issue_key FROM {$table} WHERE run_id = %d", $run_id ), ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared

		if ( ! is_array( $rows ) ) {
			return array();
		}

		$map = array();
		foreach ( $rows as $row ) {
			if ( ! isset( $row['issue_key'], $row['id'] ) ) {
				continue;
			}

			$map[ sanitize_key( (string) $row['issue_key'] ) ] = (int) $row['id'];
		}

		return $map;
	}

	/**
	 * Inserts issue item row.
	 *
	 * @param int                 $issue_id      Issue ID.
	 * @param int                 $product_id    Product ID.
	 * @param int|null            $variation_id  Variation ID.
	 * @param array<string,mixed> $context       Context payload.
	 *
	 * @return bool
	 */
	public function insert_issue_item( $issue_id, $product_id, $variation_id, array $context ) {
		global $wpdb;

		$issue_id   = absint( $issue_id );
		$product_id = absint( $product_id );

		if ( $issue_id <= 0 || $product_id <= 0 ) {
			return false;
		}

		$table = $this->config->get_issue_items_table();
		$now   = current_time( 'mysql' );

		$inserted = $wpdb->insert(
			$table,
			array(
				'issue_id'      => $issue_id,
				'product_id'    => $product_id,
				'variation_id'  => $variation_id ? absint( $variation_id ) : null,
				'context_json'  => wp_json_encode( $context ),
				'created_at'    => $now,
			),
			array( '%d', '%d', '%d', '%s', '%s' )
		);

		return false !== $inserted;
	}

	/**
	 * Recalculates affected_count and priority_score for run issues.
	 *
	 * @param int $run_id      Run ID.
	 * @param int $total_items Total scanned products.
	 *
	 * @return void
	 */
	public function recalculate_issue_totals( $run_id, $total_items ) {
		global $wpdb;

		$run_id      = absint( $run_id );
		$total_items = max( 1, absint( $total_items ) );

		if ( $run_id <= 0 ) {
			return;
		}

		$issues_table = $this->config->get_issues_table();
		$items_table  = $this->config->get_issue_items_table();

		$rows = $wpdb->get_results(
			$wpdb->prepare(
				"
				SELECT i.id, i.severity, COUNT(it.id) AS affected_count
				FROM {$issues_table} i
				LEFT JOIN {$items_table} it ON it.issue_id = i.id
				WHERE i.run_id = %d
				GROUP BY i.id, i.severity
				",
				$run_id
			),
			ARRAY_A
		); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared

		if ( ! is_array( $rows ) ) {
			return;
		}

		$now = current_time( 'mysql' );

		foreach ( $rows as $row ) {
			$issue_id       = isset( $row['id'] ) ? absint( $row['id'] ) : 0;
			$affected_count = isset( $row['affected_count'] ) ? absint( $row['affected_count'] ) : 0;
			$severity       = isset( $row['severity'] ) ? sanitize_key( (string) $row['severity'] ) : 'medium';

			if ( $issue_id <= 0 ) {
				continue;
			}

			$priority = $this->calculate_priority_score( $affected_count, $total_items, $severity );

			$wpdb->update(
				$issues_table,
				array(
					'affected_count' => $affected_count,
					'priority_score' => $priority,
					'updated_at'     => $now,
				),
				array( 'id' => $issue_id ),
				array( '%d', '%f', '%s' ),
				array( '%d' )
			);
		}
	}

	/**
	 * Overrides affected_count and priority_score for specific run issue key.
	 *
	 * @param int    $run_id         Run ID.
	 * @param string $issue_key      Issue key.
	 * @param int    $affected_count Affected count.
	 * @param float  $priority_score Priority score.
	 *
	 * @return bool
	 */
	public function set_issue_totals_by_key( $run_id, $issue_key, $affected_count, $priority_score ) {
		global $wpdb;

		$run_id    = absint( $run_id );
		$issue_key = sanitize_key( (string) $issue_key );

		if ( $run_id <= 0 || '' === $issue_key ) {
			return false;
		}

		$table = $this->config->get_issues_table();
		$ok    = $wpdb->update(
			$table,
			array(
				'affected_count' => max( 0, absint( $affected_count ) ),
				'priority_score' => max( 0, (float) $priority_score ),
				'updated_at'     => current_time( 'mysql' ),
			),
			array(
				'run_id'    => $run_id,
				'issue_key' => $issue_key,
			),
			array( '%d', '%f', '%s' ),
			array( '%d', '%s' )
		);

		return false !== $ok;
	}

	/**
	 * Returns issue summaries for run.
	 *
	 * @param int $run_id Run ID.
	 *
	 * @return array<int,array<string,mixed>>
	 */
	public function get_issues_for_run( $run_id ) {
		global $wpdb;

		$run_id = absint( $run_id );
		if ( $run_id <= 0 ) {
			return array();
		}

		$table = $this->config->get_issues_table();
		$rows  = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT id, issue_key, severity, affected_count, priority_score FROM {$table} WHERE run_id = %d AND affected_count > 0 ORDER BY priority_score DESC, affected_count DESC",
				$run_id
			),
			ARRAY_A
		); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared

		if ( ! is_array( $rows ) ) {
			return array();
		}

		$definitions  = $this->config->get_issue_definitions();
		$guidance_map = $this->config->get_issue_fix_guidance_map();
		$issues       = array();

		foreach ( $rows as $row ) {
			$issue_key = isset( $row['issue_key'] ) ? sanitize_key( (string) $row['issue_key'] ) : '';
			if ( '' === $issue_key ) {
				continue;
			}

			$label = isset( $definitions[ $issue_key ]['label'] ) ? (string) $definitions[ $issue_key ]['label'] : $issue_key;
			$bucket = isset( $definitions[ $issue_key ]['bucket'] ) ? sanitize_key( (string) $definitions[ $issue_key ]['bucket'] ) : 'catalog_data';

			$issues[] = array(
				'id'             => isset( $row['id'] ) ? absint( $row['id'] ) : 0,
				'issue_key'      => $issue_key,
				'label'          => $label,
				'severity'       => isset( $row['severity'] ) ? sanitize_key( (string) $row['severity'] ) : 'medium',
				'affected_count' => isset( $row['affected_count'] ) ? absint( $row['affected_count'] ) : 0,
				'priority_score' => isset( $row['priority_score'] ) ? (float) $row['priority_score'] : 0,
				'bucket'         => $bucket,
				'fix_hint'       => isset( $guidance_map[ $issue_key ] ) ? sanitize_text_field( (string) $guidance_map[ $issue_key ] ) : '',
			);
		}

		return $issues;
	}

	/**
	 * Returns total affected findings count for one run.
	 *
	 * @param int               $run_id             Run ID.
	 * @param array<int,string> $exclude_issue_keys Optional issue keys excluded from the sum.
	 *
	 * @return int
	 */
	public function get_total_findings_for_run( $run_id, array $exclude_issue_keys = array() ) {
		global $wpdb;

		$run_id = absint( $run_id );
		if ( $run_id <= 0 ) {
			return 0;
		}

		$table = $this->config->get_issues_table();
		$sql   = "SELECT COALESCE(SUM(affected_count), 0) FROM {$table} WHERE run_id = %d";
		$args  = array( $run_id );

		if ( ! empty( $exclude_issue_keys ) ) {
			$exclude_issue_keys = array_values(
				array_filter(
					array_map( 'sanitize_key', $exclude_issue_keys )
				)
			);

			if ( ! empty( $exclude_issue_keys ) ) {
				$placeholders = implode( ', ', array_fill( 0, count( $exclude_issue_keys ), '%s' ) );
				$sql         .= " AND issue_key NOT IN ({$placeholders})";
				$args         = array_merge( $args, $exclude_issue_keys );
			}
		}

		$query = $wpdb->prepare( $sql, $args );
		$total = $wpdb->get_var( $query ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared

		return max( 0, absint( $total ) );
	}

	/**
	 * Returns all detail rows for a scan run, grouped by issue key.
	 *
	 * @param int $run_id Run ID.
	 *
	 * @return array<string,array<int,array<string,mixed>>>
	 */
	public function get_issue_details( $run_id ) {
		$issues = $this->get_issues_for_run( $run_id );
		if ( empty( $issues ) ) {
			return array();
		}

		$items = array();

		foreach ( $issues as $issue ) {
			$issue_items = $this->get_issue_items_by_issue_id( (int) $issue['id'], (string) $issue['issue_key'] );

			if ( empty( $issue_items ) ) {
				continue;
			}

			$items[ $issue['issue_key'] ] = $issue_items;
		}

		return $items;
	}

	/**
	 * Returns issue item rows for one issue ID.
	 *
	 * @param int    $issue_id  Issue ID.
	 * @param string $issue_key Issue key.
	 *
	 * @return array<int,array<string,mixed>>
	 */
	private function get_issue_items_by_issue_id( $issue_id, $issue_key = '' ) {
		global $wpdb;

		$issue_id = absint( $issue_id );
		if ( $issue_id <= 0 ) {
			return array();
		}

		$table = $this->config->get_issue_items_table();

		$rows = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT product_id, variation_id, context_json FROM {$table} WHERE issue_id = %d ORDER BY id ASC",
				$issue_id
			),
			ARRAY_A
		); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared

		if ( ! is_array( $rows ) ) {
			return array();
		}

		$items = array();

		foreach ( $rows as $row ) {
			$items[] = $this->format_issue_item_row( $row, $issue_key );
		}

		return $items;
	}

	/**
	 * Calculates sortable issue priority score.
	 *
	 * @param int    $affected_count Affected count.
	 * @param int    $total_items    Total scanned products.
	 * @param string $severity       Severity key.
	 *
	 * @return float
	 */
	private function calculate_priority_score( $affected_count, $total_items, $severity ) {
		$affected_count = max( 0, absint( $affected_count ) );
		$total_items    = max( 1, absint( $total_items ) );
		$severity       = sanitize_key( (string) $severity );

		$severity_weight_map = array(
			'high'   => 3.0,
			'medium' => 2.0,
			'low'    => 1.0,
		);

		$weight = isset( $severity_weight_map[ $severity ] ) ? $severity_weight_map[ $severity ] : 1.0;
		$share  = $affected_count / $total_items;

		return round( ( $share * 100 ) * $weight, 2 );
	}

	/**
	 * Normalizes issue item row for UI and export payloads.
	 *
	 * @param array<string,mixed> $row       Raw DB row.
	 * @param string              $issue_key Issue key.
	 *
	 * @return array<string,mixed>
	 */
	private function format_issue_item_row( array $row, $issue_key ) {
		$issue_key = sanitize_key( (string) $issue_key );
		$context   = array();

		if ( isset( $row['context_json'] ) && is_string( $row['context_json'] ) && '' !== $row['context_json'] ) {
			$decoded = json_decode( $row['context_json'], true );
			if ( is_array( $decoded ) ) {
				$context = $decoded;
			}
		}

		$product_id      = isset( $row['product_id'] ) ? absint( $row['product_id'] ) : 0;
		$variation_id    = isset( $row['variation_id'] ) ? absint( $row['variation_id'] ) : 0;
		$product_title   = $product_id > 0 ? get_the_title( $product_id ) : '';
		$product_edit    = $product_id > 0 ? get_edit_post_link( $product_id, 'raw' ) : false;
		$variation_edit  = $variation_id > 0 ? get_edit_post_link( $variation_id, 'raw' ) : false;
		$product_view    = $product_id > 0 ? get_permalink( $product_id ) : false;
		static $guidance_map = null;
		if ( null === $guidance_map ) {
			$guidance_map = $this->config->get_issue_fix_guidance_map();
		}
		$context_summary = $this->build_context_summary( $context );

		if ( ! is_string( $product_title ) || '' === trim( $product_title ) ) {
			$product_title = sprintf(
				/* translators: %d: product ID. */
				__( 'Product #%d', 'exatio-catalog-audit' ),
				$product_id
			);
		}

		return array(
			'product_id'       => $product_id,
			'product_title'    => sanitize_text_field( (string) $product_title ),
			'product_edit_url' => $product_edit ? esc_url_raw( $product_edit ) : '',
			'product_view_url' => $product_view ? esc_url_raw( $product_view ) : '',
			'variation_id'     => $variation_id,
			'variation_edit_url' => $variation_edit ? esc_url_raw( $variation_edit ) : '',
			'target_edit_url'  => $variation_edit ? esc_url_raw( $variation_edit ) : ( $product_edit ? esc_url_raw( $product_edit ) : '' ),
			'context'          => $context,
			'context_summary'  => $context_summary,
			'fix_hint'         => isset( $guidance_map[ $issue_key ] ) ? sanitize_text_field( (string) $guidance_map[ $issue_key ] ) : '',
		);
	}

	/**
	 * Builds concise human-readable context summary.
	 *
	 * @param array<string,mixed> $context Context payload.
	 *
	 * @return string
	 */
	private function build_context_summary( array $context ) {
		if ( empty( $context ) ) {
			return '';
		}

		$parts = array();
		$max   = 3;

		foreach ( $context as $key => $value ) {
			$key = sanitize_key( (string) $key );
			if ( '' === $key ) {
				continue;
			}

			if ( is_scalar( $value ) || null === $value ) {
				$value_text = sanitize_text_field( (string) $value );
			} else {
				$value_text = sanitize_text_field( wp_json_encode( $value ) );
			}

			$parts[] = $key . '=' . $value_text;

			if ( count( $parts ) >= $max ) {
				break;
			}
		}

		return implode( '; ', $parts );
	}
	// phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.PreparedSQL.NotPrepared,PluginCheck.Security.DirectDB.UnescapedDBParameter
}
