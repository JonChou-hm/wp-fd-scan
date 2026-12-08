<?php
/**
 * Read-only report queries for the dashboard, results table and exports.
 *
 * @package Linkastra
 */

namespace Linkastra\BrokenLinkScanner\Reports;

use Linkastra\BrokenLinkScanner\Database\JobRepository;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Counts, insights and paged results for one scan (by default the latest
 * completed scan, which is what the report shows).
 *
 * Every query starts from linkastra_bls_links filtered by job_id (index
 * job_post_url) and joins URLs by primary key; filters use whitelisted
 * values and prepared placeholders.
 */
final class ReportRepository {

	/** Result tabs. "ignored" is a view across statuses. */
	const TABS = array( 'all', 'broken', 'server_error', 'blocked', 'unverified', 'redirect_ok', 'ok', 'skipped', 'ignored' );

	/** Sortable columns → result column (names selected by results()). */
	const ORDER_BY = array(
		'url'          => 'url',
		'status'       => 'status',
		'http_code'    => 'http_code',
		'last_checked' => 'last_checked_at',
		'occurrences'  => 'occurrences',
		'post'         => 'post_id',
	);

	/** Broken-URL IDs kept per scan summary (for "new" / "fixed" insights). */
	const MAX_SNAPSHOT_IDS = 5000;

	/**
	 * Database object.
	 *
	 * @var \wpdb|object
	 */
	private $wpdb;

	/**
	 * Constructor.
	 *
	 * @param \wpdb|object|null $wpdb Database object.
	 */
	public function __construct( $wpdb = null ) {
		$this->wpdb = null === $wpdb ? $GLOBALS['wpdb'] : $wpdb;
	}

	/**
	 * Table names.
	 *
	 * @return array{urls:string, links:string, jobs:string}
	 */
	private function t() {
		return array(
			'urls'  => $this->wpdb->prefix . 'linkastra_bls_urls',
			'links' => $this->wpdb->prefix . 'linkastra_bls_links',
			'jobs'  => $this->wpdb->prefix . 'linkastra_bls_jobs',
		);
	}

	/**
	 * Latest completed scan ID (0 if none).
	 *
	 * @return int
	 */
	public function latest_job_id() {
		return ( new JobRepository( $this->wpdb ) )->latest_completed_id();
	}

	/**
	 * Completed scan before $job_id (0 if none).
	 *
	 * @param int $job_id Job ID.
	 * @return int
	 */
	public function previous_job_id( $job_id ) {
		$wpdb = $this->wpdb;
		$t    = array_map( 'esc_sql', $this->t() );

		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Internal table.
		return (int) $wpdb->get_var( $wpdb->prepare( "SELECT id FROM `{$t['jobs']}` WHERE status = 'completed' AND id < %d ORDER BY id DESC LIMIT 1", $job_id ) );
	}

	/**
	 * Distinct URLs per status in a scan; ignored URLs are counted under "ignored" only.
	 *
	 * @param int $job_id Job ID.
	 * @return array<string, int>
	 */
	public function counts( $job_id ) {
		$wpdb = $this->wpdb;
		$t    = array_map( 'esc_sql', $this->t() );

		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Internal tables.
		$rows = $wpdb->get_results( $wpdb->prepare( "SELECT IF(u.ignored = 1, 'ignored', u.status) AS st, COUNT(DISTINCT u.id) AS n FROM `{$t['links']}` l INNER JOIN `{$t['urls']}` u ON u.id = l.url_id WHERE l.job_id = %d GROUP BY st", $job_id ) );

		$out = array_fill_keys( array_slice( self::TABS, 1 ), 0 );
		foreach ( (array) $rows as $row ) {
			$out[ (string) $row->st ] = (int) $row->n;
		}

		return $out;
	}

	/**
	 * Link rows per results tab (what each tab will list).
	 *
	 * @param int $job_id Job ID.
	 * @return array<string, int>
	 */
	public function tab_counts( $job_id ) {
		$wpdb = $this->wpdb;
		$t    = array_map( 'esc_sql', $this->t() );

		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Internal tables.
		$rows = $wpdb->get_results( $wpdb->prepare( "SELECT IF(u.ignored = 1, 'ignored', u.status) AS st, COUNT(*) AS n FROM `{$t['links']}` l INNER JOIN `{$t['urls']}` u ON u.id = l.url_id WHERE l.job_id = %d GROUP BY st", $job_id ) );

		$out = array_fill_keys( self::TABS, 0 );
		foreach ( (array) $rows as $row ) {
			$out[ (string) $row->st ] = (int) $row->n;
			$out['all']              += (int) $row->n;
		}

		return $out;
	}

	/**
	 * Totals for a scan.
	 *
	 * @param int $job_id Job ID.
	 * @return array{unique_urls:int, occurrences:int, posts:int, posts_with_broken:int}
	 */
	public function totals( $job_id ) {
		$wpdb = $this->wpdb;
		$t    = array_map( 'esc_sql', $this->t() );

		// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Internal tables.
		$row    = $wpdb->get_row( $wpdb->prepare( "SELECT COUNT(DISTINCT url_id) AS urls, COALESCE(SUM(occurrences), 0) AS occ, COUNT(DISTINCT post_id) AS posts FROM `{$t['links']}` WHERE job_id = %d", $job_id ) );
		$broken = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(DISTINCT l.post_id) FROM `{$t['links']}` l INNER JOIN `{$t['urls']}` u ON u.id = l.url_id WHERE l.job_id = %d AND u.status = 'broken' AND u.ignored = 0", $job_id ) );
		// phpcs:enable

		return array(
			'unique_urls'       => $row ? (int) $row->urls : 0,
			'occurrences'       => $row ? (int) $row->occ : 0,
			'posts'             => $row ? (int) $row->posts : 0,
			'posts_with_broken' => $broken,
		);
	}

	/**
	 * Link rows by where they were found (html | block | elementor).
	 *
	 * @param int $job_id Job ID.
	 * @return array<string, int>
	 */
	public function by_source( $job_id ) {
		$wpdb = $this->wpdb;
		$t    = array_map( 'esc_sql', $this->t() );

		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Internal table.
		$rows = $wpdb->get_results( $wpdb->prepare( "SELECT source, COUNT(*) AS n FROM `{$t['links']}` WHERE job_id = %d GROUP BY source", $job_id ) );
		$out  = array();

		foreach ( (array) $rows as $row ) {
			$out[ (string) $row->source ] = (int) $row->n;
		}

		return $out;
	}

	/**
	 * Domains with the most broken URLs.
	 *
	 * @param int $job_id Job ID.
	 * @param int $limit  Max rows.
	 * @return array<int, array{host:string, broken:int}>
	 */
	public function top_broken_domains( $job_id, $limit = 10 ) {
		$wpdb = $this->wpdb;
		$t    = array_map( 'esc_sql', $this->t() );

		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Internal tables.
		$rows = $wpdb->get_results( $wpdb->prepare( "SELECT u.host, COUNT(DISTINCT u.id) AS broken FROM `{$t['links']}` l INNER JOIN `{$t['urls']}` u ON u.id = l.url_id WHERE l.job_id = %d AND u.status = 'broken' AND u.ignored = 0 GROUP BY u.host ORDER BY broken DESC, u.host ASC LIMIT %d", $job_id, max( 1, (int) $limit ) ), ARRAY_A );

		return array_map(
			function ( $r ) {
				return array(
					'host'   => (string) $r['host'],
					'broken' => (int) $r['broken'],
				);
			},
			(array) $rows
		);
	}

	/**
	 * Posts with the most broken links.
	 *
	 * @param int $job_id Job ID.
	 * @param int $limit  Max rows.
	 * @return array<int, array{post_id:int, broken:int}>
	 */
	public function posts_most_broken( $job_id, $limit = 10 ) {
		$wpdb = $this->wpdb;
		$t    = array_map( 'esc_sql', $this->t() );

		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Internal tables.
		$rows = $wpdb->get_results( $wpdb->prepare( "SELECT l.post_id, COUNT(*) AS broken FROM `{$t['links']}` l INNER JOIN `{$t['urls']}` u ON u.id = l.url_id WHERE l.job_id = %d AND u.status = 'broken' AND u.ignored = 0 GROUP BY l.post_id ORDER BY broken DESC, l.post_id ASC LIMIT %d", $job_id, max( 1, (int) $limit ) ), ARRAY_A );

		return array_map(
			function ( $r ) {
				return array(
					'post_id' => (int) $r['post_id'],
					'broken'  => (int) $r['broken'],
				);
			},
			(array) $rows
		);
	}

	/**
	 * Summary stored on a scan when it completes (used for trend and new/fixed insights).
	 *
	 * @param int $job_id Job ID.
	 * @return array{counts:array, totals:array, broken_ids:int[], broken_ids_truncated:bool}
	 */
	public function snapshot( $job_id ) {
		$wpdb = $this->wpdb;
		$t    = array_map( 'esc_sql', $this->t() );

		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Internal tables.
		$ids = $wpdb->get_col( $wpdb->prepare( "SELECT DISTINCT u.id FROM `{$t['links']}` l INNER JOIN `{$t['urls']}` u ON u.id = l.url_id WHERE l.job_id = %d AND u.status = 'broken' AND u.ignored = 0 ORDER BY u.id LIMIT %d", $job_id, self::MAX_SNAPSHOT_IDS + 1 ) );
		$ids = array_map( 'intval', (array) $ids );

		return array(
			'counts'               => $this->counts( $job_id ),
			'totals'               => $this->totals( $job_id ),
			'broken_ids'           => array_slice( $ids, 0, self::MAX_SNAPSHOT_IDS ),
			'broken_ids_truncated' => count( $ids ) > self::MAX_SNAPSHOT_IDS,
		);
	}

	/**
	 * Stored summary of a scan.
	 *
	 * @param int $job_id Job ID.
	 * @return array|null
	 */
	public function summary( $job_id ) {
		$job  = ( new JobRepository( $this->wpdb ) )->get( $job_id );
		$data = $job && ! empty( $job->summary ) ? json_decode( (string) $job->summary, true ) : null;

		return is_array( $data ) ? $data : null;
	}

	/**
	 * Broken-link counts of the last completed scans, oldest first.
	 *
	 * @param int $limit Number of scans.
	 * @return array<int, array{job_id:int, finished_at:string, broken:int}>
	 */
	public function trend( $limit = 10 ) {
		$wpdb = $this->wpdb;
		$t    = array_map( 'esc_sql', $this->t() );

		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Internal table, indexed on status.
		$rows = $wpdb->get_results( $wpdb->prepare( "SELECT id, finished_at, summary FROM `{$t['jobs']}` WHERE status = 'completed' ORDER BY id DESC LIMIT %d", max( 1, (int) $limit ) ) );
		$out  = array();

		foreach ( array_reverse( (array) $rows ) as $row ) {
			$summary = json_decode( (string) $row->summary, true );
			$out[]   = array(
				'job_id'      => (int) $row->id,
				'finished_at' => (string) $row->finished_at,
				'broken'      => is_array( $summary ) && isset( $summary['counts']['broken'] ) ? (int) $summary['counts']['broken'] : 0,
			);
		}

		return $out;
	}

	/**
	 * Newly broken and fixed URLs between the previous completed scan and $job_id.
	 *
	 * "Fixed" = broken in the previous scan and OK now.
	 *
	 * @param int $job_id Job ID.
	 * @param int $limit  Max URLs listed per list.
	 * @return array{has_previous:bool, new_count:int, fixed_count:int, new:array, fixed:array}
	 */
	public function changes( $job_id, $limit = 10 ) {
		$out = array(
			'has_previous' => false,
			'new_count'    => 0,
			'fixed_count'  => 0,
			'new'          => array(),
			'fixed'        => array(),
		);

		$prev_id = $this->previous_job_id( $job_id );
		$current = $this->summary( $job_id );
		$prev    = $prev_id ? $this->summary( $prev_id ) : null;

		if ( null === $current || null === $prev ) {
			return $out;
		}

		$out['has_previous'] = true;

		$now_broken  = array_map( 'intval', (array) $current['broken_ids'] );
		$was_broken  = array_map( 'intval', (array) $prev['broken_ids'] );
		$new_ids     = array_values( array_diff( $now_broken, $was_broken ) );
		$maybe_fixed = array_values( array_diff( $was_broken, $now_broken ) );
		$fixed       = $this->urls_by_ids( $maybe_fixed, array( 'ok', 'redirect_ok' ) );

		$out['new_count']   = count( $new_ids );
		$out['fixed_count'] = count( $fixed );
		$out['new']         = $this->urls_by_ids( array_slice( $new_ids, 0, $limit ), null );
		$out['fixed']       = array_slice( $fixed, 0, $limit );

		return $out;
	}

	/**
	 * URL rows by ID, optionally only with given statuses.
	 *
	 * @param int[]         $ids      IDs.
	 * @param string[]|null $statuses Allowed statuses or null for any.
	 * @return array<int, array{id:int, url:string, status:string}>
	 */
	private function urls_by_ids( array $ids, $statuses ) {
		$ids = array_values( array_filter( array_map( 'intval', $ids ) ) );

		if ( array() === $ids ) {
			return array();
		}

		$wpdb = $this->wpdb;
		$t    = array_map( 'esc_sql', $this->t() );
		$in   = implode( ', ', array_fill( 0, count( $ids ), '%d' ) );

		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Internal table; one %d per ID.
		$rows = $wpdb->get_results( $wpdb->prepare( "SELECT id, url, status FROM `{$t['urls']}` WHERE id IN ({$in})", $ids ), ARRAY_A );
		$out  = array();

		foreach ( (array) $rows as $row ) {
			if ( null === $statuses || in_array( $row['status'], $statuses, true ) ) {
				$out[] = array(
					'id'     => (int) $row['id'],
					'url'    => (string) $row['url'],
					'status' => (string) $row['status'],
				);
			}
		}

		return $out;
	}

	/**
	 * Number of linked URLs due for a check now (queue length).
	 *
	 * @return int
	 */
	public function due_count() {
		$wpdb = $this->wpdb;
		$t    = array_map( 'esc_sql', $this->t() );

		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Internal tables.
		return (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM `{$t['urls']}` u WHERE u.next_check_at <= %s AND u.ignored = 0 AND EXISTS (SELECT 1 FROM `{$t['links']}` l WHERE l.url_id = u.id)", gmdate( 'Y-m-d H:i:s' ) ) );
	}

	/**
	 * Paged link rows for the results table.
	 *
	 * @param array $args job_id, tab, post_type, host, source, search, checked (checked within N days; 0 = any), url_ids (only these URLs, max 5000), statuses (several statuses, not ignored), orderby, order, per_page, page.
	 * @return array{rows:object[], total:int}
	 */
	public function results( array $args ) {
		$wpdb = $this->wpdb;
		$t    = array_map( 'esc_sql', $this->t() );
		$a    = array_merge(
			array(
				'job_id'    => 0,
				'tab'       => 'all',
				'post_type' => '',
				'host'      => '',
				'source'    => '',
				'search'    => '',
				'checked'   => 0,
				'url_ids'   => array(),
				'statuses'  => array(),
				'orderby'   => 'status',
				'order'     => 'asc',
				'per_page'  => 20,
				'page'      => 1,
			),
			$args
		);

		$tab      = in_array( $a['tab'], self::TABS, true ) ? $a['tab'] : 'all';
		$statuses = array_values( array_intersect( (array) $a['statuses'], array( 'ok', 'redirect_ok', 'broken', 'blocked', 'server_error', 'unverified', 'skipped', 'pending' ) ) );
		$url_ids  = \Linkastra\BrokenLinkScanner\Support\Ids::many( $a['url_ids'], 5000 );
		$search   = trim( (string) $a['search'] );
		$like     = '' === $search ? '' : '%' . $wpdb->esc_like( $search ) . '%';
		$since    = (int) $a['checked'] > 0 ? gmdate( 'Y-m-d H:i:s', time() - DAY_IN_SECONDS * min( 3650, (int) $a['checked'] ) ) : '';
		$type     = '' !== $a['post_type'] ? sanitize_key( $a['post_type'] ) : '';
		$host     = '' !== $a['host'] ? \Linkastra\BrokenLinkScanner\Support\Ascii::lower( (string) $a['host'] ) : '';
		$source   = in_array( $a['source'], array( 'html', 'block', 'elementor' ), true ) ? $a['source'] : '';
		$posts    = esc_sql( $wpdb->posts );

		// One fixed SQL text: every filter is "( %s = '' OR condition )" with prepared values,
		// so unused filters are constant-folded away by MySQL and nothing is concatenated.
		$params = array(
			(int) $a['job_id'],
			$tab,
			$tab,
			$tab,
			$tab,
			$type,
			$type,
			$host,
			$host,
			$source,
			$source,
			implode( ',', $statuses ),
			implode( ',', $statuses ),
			implode( ',', $url_ids ),
			implode( ',', $url_ids ),
			$since,
			// MySQL 8 strict mode rejects '' as a DATETIME even in a disabled OR branch; the flag above stays ''.
			'' === $since ? '1970-01-01 00:00:00' : $since,
			$like,
			$like,
			$like,
		);

		$column   = isset( self::ORDER_BY[ $a['orderby'] ] ) ? self::ORDER_BY[ $a['orderby'] ] : self::ORDER_BY['status'];
		$order    = 'desc' === \Linkastra\BrokenLinkScanner\Support\Ascii::lower( (string) $a['order'] ) ? 'DESC' : 'ASC';
		$order_by = sanitize_sql_orderby( $column . ' ' . $order . ', link_id ASC' );
		if ( ! $order_by ) {
			$order_by = sanitize_sql_orderby( 'status ASC, link_id ASC' );
		}
		$per_page = max( 1, min( 500, (int) $a['per_page'] ) );
		$offset   = ( max( 1, (int) $a['page'] ) - 1 ) * $per_page;
		$sql_from = "FROM `{$t['links']}` l INNER JOIN `{$t['urls']}` u ON u.id = l.url_id
			WHERE l.job_id = %d
			AND ( %s = 'all' OR ( %s = 'ignored' AND u.ignored = 1 ) OR ( %s NOT IN ( 'all', 'ignored' ) AND u.status = %s AND u.ignored = 0 ) )
			AND ( %s = '' OR EXISTS ( SELECT 1 FROM `{$posts}` p WHERE p.ID = l.post_id AND p.post_type = %s ) )
			AND ( %s = '' OR u.host = %s )
			AND ( %s = '' OR l.source = %s )
			AND ( %s = '' OR ( u.ignored = 0 AND FIND_IN_SET( u.status, %s ) > 0 ) )
			AND ( %s = '' OR FIND_IN_SET( u.id, %s ) > 0 )
			AND ( %s = '' OR u.last_checked_at >= %s )
			AND ( %s = '' OR u.url LIKE %s OR l.anchor_text LIKE %s )";

		// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Fragments are fixed strings; order/column from whitelists; values prepared.
		$total = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) {$sql_from}", $params ) );
		$rows  = $wpdb->get_results( $wpdb->prepare( "SELECT l.id AS link_id, l.post_id, l.anchor_text, l.context, l.occurrences, l.source, u.id AS url_id, u.url, u.host, u.status, u.http_code, u.final_url, u.error_code, u.checked_method, u.fail_count, u.first_failed_at, u.last_checked_at, u.next_check_at, u.ignored {$sql_from} ORDER BY {$order_by} LIMIT %d OFFSET %d", array_merge( $params, array( $per_page, $offset ) ) ) );
		// phpcs:enable

		return array(
			'rows'  => (array) $rows,
			'total' => $total,
		);
	}

	/**
	 * Hosts present in a scan (for the domain filter), most links first.
	 *
	 * @param int $job_id Job ID.
	 * @param int $limit  Max hosts.
	 * @return string[]
	 */
	public function hosts( $job_id, $limit = 200 ) {
		$wpdb = $this->wpdb;
		$t    = array_map( 'esc_sql', $this->t() );

		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Internal tables.
		return array_map( 'strval', (array) $wpdb->get_col( $wpdb->prepare( "SELECT u.host FROM `{$t['links']}` l INNER JOIN `{$t['urls']}` u ON u.id = l.url_id WHERE l.job_id = %d GROUP BY u.host ORDER BY COUNT(*) DESC LIMIT %d", $job_id, max( 1, (int) $limit ) ) ) );
	}
}
