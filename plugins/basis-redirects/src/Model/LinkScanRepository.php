<?php
namespace BasisRedirects\Model;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}



/*
 * PHPCS: We intentionally use dynamic table names derived from $wpdb->prefix.
 * WordPress' $wpdb->prepare() cannot parameterize identifiers, only values.
 * Queries are prepared for values and many are cached. Remaining direct writes
 * are documented and safe in this context.
 */
/* phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare */

use function wp_parse_url;
use function esc_url_raw;
use function current_time;
use function wp_cache_get;
use function wp_cache_set;




class LinkScanRepository {

	private string $table_scans;
	private string $table_queue;
	private string $table_broken;

	public function __construct() {
		global $wpdb;
		$this->table_scans  = $wpdb->prefix . 'basis_link_scans';
		$this->table_queue  = $wpdb->prefix . 'basis_link_scan_queue';
		$this->table_broken = $wpdb->prefix . 'basis_broken_links';
	}

	public function start_scan( ?string $scope_host = null, ?string $scope_paths = null, bool $respect_robots = true, bool $include_sitemap = true ): int {
		global $wpdb;
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery
		$wpdb->insert(
			$this->table_scans,
			array(
				'status'          => 'running',
				'scope_host'      => $scope_host,
				'scope_paths'     => $scope_paths,
				'respect_robots'  => $respect_robots ? 1 : 0,
				'include_sitemap' => $include_sitemap ? 1 : 0,
				'total'           => 0,
				'processed'       => 0,
				'found_broken'    => 0,
				'created_at'      => \current_time( 'mysql' ),
				'updated_at'      => \current_time( 'mysql' ),
			)
		);
		return (int) $wpdb->insert_id;
	}

	public function get_scan( int $scan_id ): ?array {
		global $wpdb;
		$row = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$this->table_scans} WHERE id=%d", $scan_id ), \ARRAY_A );
		return $row ?: null;
	}

	private function path_in_scope( ?string $scope_paths_csv, string $url ): bool {
		if ( ! $scope_paths_csv ) {
			return true;
		}
		$path = (string) ( \wp_parse_url( $url, PHP_URL_PATH ) ?: '/' );
		foreach ( array_filter( array_map( 'trim', explode( ',', $scope_paths_csv ) ) ) as $prefix ) {
			if ( $prefix === '' ) {
				continue;
			}
			$prefix = '/' . ltrim( $prefix, '/' );
			if ( strpos( $path, $prefix ) === 0 ) {
				return true;
			}
		}
		return false;
	}

	public function count_pending( int $scan_id ): int {
		global $wpdb;
		return (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$this->table_queue} WHERE scan_id=%d AND status='pending'", $scan_id ) );
	}

	public function mark_finished( int $scan_id ): void {
		global $wpdb;
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery
		$wpdb->update(
			$this->table_scans,
			array(
				'status'     => 'finished',
				'updated_at' => \current_time( 'mysql' ),
			),
			array( 'id' => $scan_id )
		);
	}

	private function normalize_url( string $url ): string {
		$url = trim( $url );
		if ( $url === '' ) {
			return '';
		}
		// Remove fragments
		$hashPos = strpos( $url, '#' );
		if ( $hashPos !== false ) {
			$url = substr( $url, 0, $hashPos );
		}
		// Basic validation and cleanup
		$url = \esc_url_raw( $url );
		if ( $url === '' ) {
			return '';
		}
		$scheme = \wp_parse_url( $url, PHP_URL_SCHEME );
		if ( $scheme && ! in_array( strtolower( $scheme ), array( 'http', 'https' ), true ) ) {
			return '';
		}
		return $url;
	}

	private function is_same_host( string $url, string $scope_host ): bool {
		$h = \wp_parse_url( $url, PHP_URL_HOST );
		if ( ! $h ) {
			return false;
		}
		return strtolower( $h ) === strtolower( $scope_host );
	}

	public function enqueue_urls( int $scan_id, array $urls, ?string $referrer = null, int $depth = 0 ): int {
		global $wpdb;
		$scan        = $this->get_scan( $scan_id );
		$scope_host  = $scan['scope_host'] ?? '';
		$scope_paths = $scan['scope_paths'] ?? null;
		$count       = 0;
		foreach ( array_unique( $urls ) as $url ) {
			$url = $this->normalize_url( $url );
			if ( $url === '' ) {
				continue;
			}
			if ( $scope_host && ! $this->is_same_host( $url, $scope_host ) ) {
				continue;
			}
			if ( ! $this->path_in_scope( $scope_paths, $url ) ) {
				continue;
			}
			// Avoid duplicates in queue for this scan
			$exists = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$this->table_queue} WHERE scan_id=%d AND url=%s", $scan_id, $url ) );
			if ( $exists > 0 ) {
				continue;
			}
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery
			$wpdb->insert(
				$this->table_queue,
				array(
					'scan_id'      => $scan_id,
					'url'          => $url,
					'referrer_url' => $referrer,
					'depth'        => max( 0, (int) $depth ),
					'status'       => 'pending',
					'tries'        => 0,
					'created_at'   => \current_time( 'mysql' ),
					'updated_at'   => \current_time( 'mysql' ),
				)
			);
			++$count;
		}
		// Update total
		if ( $count > 0 ) {
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
			$wpdb->query( $wpdb->prepare( "UPDATE {$this->table_scans} SET total=total+%d, updated_at=%s WHERE id=%d", $count, \current_time( 'mysql' ), $scan_id ) );
		}
		return $count;
	}

	public function get_pending_batch( int $scan_id, int $limit = 10 ): array {
		global $wpdb;
		$limit = max( 1, $limit );
		return $wpdb->get_results(
			$wpdb->prepare( "SELECT * FROM {$this->table_queue} WHERE scan_id=%d AND status='pending' ORDER BY id ASC LIMIT %d", $scan_id, $limit ),
			\ARRAY_A
		) ?: array();
	}

	public function mark_done( int $queue_id ): void {
		global $wpdb;
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery
		$wpdb->update(
			$this->table_queue,
			array(
				'status'     => 'done',
				'updated_at' => \current_time( 'mysql' ),
			),
			array( 'id' => $queue_id )
		);
	}

	public function increment_processed( int $scan_id, int $by = 1 ): void {
		global $wpdb;
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
		$wpdb->query( $wpdb->prepare( "UPDATE {$this->table_scans} SET processed=processed+%d, updated_at=%s WHERE id=%d", $by, \current_time( 'mysql' ), $scan_id ) );
	}

	public function save_broken( int $scan_id, string $url, int $status_code, string $referrer = '' ): void {
		global $wpdb;
		$row = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$this->table_broken} WHERE scan_id=%d AND url=%s", $scan_id, $url ), \ARRAY_A );
		if ( $row ) {
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery
			$wpdb->update(
				$this->table_broken,
				array(
					'status_code'  => $status_code,
					'referrer_url' => $referrer,
					'last_checked' => \current_time( 'mysql' ),
				),
				array( 'id' => (int) $row['id'] )
			);
		} else {
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery
			$wpdb->insert(
				$this->table_broken,
				array(
					'scan_id'      => $scan_id,
					'url'          => $url,
					'status_code'  => $status_code,
					'referrer_url' => $referrer,
					'first_seen'   => \current_time( 'mysql' ),
					'last_checked' => \current_time( 'mysql' ),
				)
			);
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
			$wpdb->query( $wpdb->prepare( "UPDATE {$this->table_scans} SET found_broken=found_broken+1 WHERE id=%d", $scan_id ) );
		}
	}

	public function get_broken_links_filtered( int $scan_id, array $filters, int $per_page = 50, int $page = 1 ): array {
		$key    = 'ls:blf:' . (int) $scan_id . ':' . md5( \wp_json_encode( array( $filters, $per_page, $page ) ) );
		$cached = \wp_cache_get( $key, 'basis_redirects' );
		if ( is_array( $cached ) ) {
			return $cached;
		}
		global $wpdb;
		$offset       = max( 0, ( $page - 1 ) * $per_page );
		$where_tpl    = 'WHERE scan_id=%d';
		$where_params = array( $scan_id );
		if ( ! empty( $filters['status_code'] ) ) {
			$where_tpl     .= ' AND status_code=%d';
			$where_params[] = (int) $filters['status_code'];
		} elseif ( ! empty( $filters['status_range'] ) ) {
			if ( $filters['status_range'] === '4xx' ) {
				$where_tpl .= ' AND status_code BETWEEN 400 AND 499'; }
			if ( $filters['status_range'] === '5xx' ) {
				$where_tpl .= ' AND status_code BETWEEN 500 AND 599'; }
		}
		if ( ! empty( $filters['q'] ) ) {
			$like           = '%' . $wpdb->esc_like( $filters['q'] ) . '%';
			$where_tpl     .= ' AND (url LIKE %s OR referrer_url LIKE %s)';
			$where_params[] = $like;
			$where_params[] = $like;
		}
		$where_sql = $wpdb->prepare( $where_tpl, ...$where_params ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- $where_tpl contains only placeholders and is prepared here
		$rows      = $wpdb->get_results(
			$wpdb->prepare( "SELECT * FROM {$this->table_broken} {$where_sql} ORDER BY id DESC LIMIT %d OFFSET %d", $per_page, $offset ),
			\ARRAY_A
		) ?: array();
		\wp_cache_set( $key, $rows, 'basis_redirects', 60 );
		return $rows;
	}

	public function count_broken_links_filtered( int $scan_id, array $filters ): int {
		$key    = 'ls:blf_count:' . (int) $scan_id . ':' . md5( \wp_json_encode( $filters ) );
		$cached = \wp_cache_get( $key, 'basis_redirects' );
		if ( false !== $cached ) {
			return (int) $cached;
		}
		global $wpdb;
		$where_tpl    = 'WHERE scan_id=%d';
		$where_params = array( $scan_id );
		if ( ! empty( $filters['status_code'] ) ) {
			$where_tpl     .= ' AND status_code=%d';
			$where_params[] = (int) $filters['status_code'];
		} elseif ( ! empty( $filters['status_range'] ) ) {
			if ( $filters['status_range'] === '4xx' ) {
				$where_tpl .= ' AND status_code BETWEEN 400 AND 499'; }
			if ( $filters['status_range'] === '5xx' ) {
				$where_tpl .= ' AND status_code BETWEEN 500 AND 599'; }
		}
		if ( ! empty( $filters['q'] ) ) {
			$like           = '%' . $wpdb->esc_like( $filters['q'] ) . '%';
			$where_tpl     .= ' AND (url LIKE %s OR referrer_url LIKE %s)';
			$where_params[] = $like;
			$where_params[] = $like;
		}
		$where_sql = $wpdb->prepare( $where_tpl, ...$where_params ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- $where_tpl contains only placeholders and is prepared here
		$val       = (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$this->table_broken} {$where_sql}" );
		\wp_cache_set( $key, $val, 'basis_redirects', 60 );
		return $val;
	}


	public function get_latest_scan(): ?array {
		$key    = 'ls:latest';
		$cached = \wp_cache_get( $key, 'basis_redirects' );
		if ( is_array( $cached ) ) {
			return $cached;
		}
		global $wpdb;
		$row = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$this->table_scans} ORDER BY id DESC LIMIT %d", 1 ), \ARRAY_A );
		if ( $row ) {
			\wp_cache_set( $key, $row, 'basis_redirects', 60 ); }
		return $row ?: null;
	}

	public function get_broken_links( int $scan_id, int $per_page = 50, int $page = 1 ): array {
		global $wpdb;
		$offset = max( 0, ( $page - 1 ) * $per_page );
		$key    = 'ls:bl:' . (int) $scan_id . ':' . (int) $per_page . ':' . (int) $page;
		$cached = \wp_cache_get( $key, 'basis_redirects' );
		if ( is_array( $cached ) ) {
			return $cached;
		}
		$rows = $wpdb->get_results(
			$wpdb->prepare( "SELECT * FROM {$this->table_broken} WHERE scan_id=%d ORDER BY id DESC LIMIT %d OFFSET %d", $scan_id, $per_page, $offset ),
			\ARRAY_A
		) ?: array();
		\wp_cache_set( $key, $rows, 'basis_redirects', 60 );
		return $rows;
	}

	public function count_broken_links( int $scan_id ): int {
		$key    = 'ls:bl_count:' . (int) $scan_id;
		$cached = \wp_cache_get( $key, 'basis_redirects' );
		if ( false !== $cached ) {
			return (int) $cached;
		}
		global $wpdb;
		$val = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$this->table_broken} WHERE scan_id=%d", $scan_id ) );
		\wp_cache_set( $key, $val, 'basis_redirects', 60 );
		return $val;
	}
}
