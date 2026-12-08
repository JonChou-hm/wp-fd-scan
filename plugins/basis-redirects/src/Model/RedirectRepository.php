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

use function wp_cache_get;
use function wp_cache_set;
use function wp_cache_delete;
use function current_time;



class RedirectRepository {

	private string $table;
	public function __construct() {
		global $wpdb;
		$this->table = $wpdb->prefix . 'basis_redirects';
	}

	// -------- Matching for front-end --------
	public function find_match( string $path ): ?array {
		$ctx   = $this->build_request_context();
		$exact = $this->find_exact( $path, $ctx );
		if ( $exact ) {
			return $exact;
		}

		$wild = $this->find_wildcard( $path, $ctx );
		if ( $wild ) {
			return $wild;
		}

		$regex = $this->find_regex( $path, $ctx );
		if ( $regex ) {
			return $regex;
		}

		return null;
	}

	private function find_exact( string $path, array $ctx = array() ): ?array {
		// Cache exact match lookups as they are hot-path and expensive without caching
		$cache_key = 'redir:exact:' . md5( $path );
		$cached    = \wp_cache_get( $cache_key, 'basis_redirects' );
		if ( is_array( $cached ) ) {
			// Validate conditions at runtime (UA/device/country) even when using cached row
			return ( $this->is_active_now( $cached ) && $this->match_conditions( $cached, $ctx ) ) ? $cached : null;
		}
		global $wpdb;
		$row = $wpdb->get_row(
			$wpdb->prepare(
				"SELECT * FROM {$this->table} WHERE enabled=1 AND match_type=%s AND source=%s ORDER BY priority ASC, id DESC LIMIT %d",
				'exact',
				$path,
				1
			),
			\ARRAY_A
		);
		// Store raw row (or null) – condition checks happen per-request
		\wp_cache_set( $cache_key, $row ?: null, 'basis_redirects', 300 );
		if ( $row && ( ! $this->is_active_now( $row ) || ! $this->match_conditions( $row, $ctx ) ) ) {
			return null;
		}
		return $row ?: null;
	}

	private function find_wildcard( string $path, array $ctx = array() ): ?array {
		$rows = $this->get_wildcards_cached();
		if ( ! $rows ) {
			return null;
		}

		foreach ( $rows as $row ) {
			if ( ! $this->is_active_now( $row ) || ! $this->match_conditions( $row, $ctx ) ) {
				continue;
			}
			$quoted  = preg_quote( $row['source'], '/' );
			$pattern = str_replace( array( '\\*', '/' ), array( '.*', '\/' ), $quoted );
			$pattern = '/^' . $pattern . '$/i';
			if ( preg_match( $pattern, $path ) ) {
				return $row;
			}
		}
		return null;
	}

	private function get_wildcards_cached(): array {
		$cache_key = 'wildcards:v1';
		$group     = 'basis_redirects';
		$cached    = \wp_cache_get( $cache_key, $group );
		if ( is_array( $cached ) ) {
			return $cached;
		}
		global $wpdb;
		$rows = $wpdb->get_results(
			$wpdb->prepare( "SELECT * FROM {$this->table} WHERE enabled=1 AND match_type=%s ORDER BY priority ASC, id DESC", 'wildcard' ),
			\ARRAY_A
		) ?: array();
		// Short TTL-like behavior via object cache semantics: if using non-persistent cache, it's per-request; OK.
		\wp_cache_set( $cache_key, $rows, $group );
		return $rows;
	}

	private function invalidate_cache(): void {
		\wp_cache_delete( 'wildcards:v1', 'basis_redirects' );
		\wp_cache_delete( 'regex:v1', 'basis_redirects' );
	}
	private function get_regex_cached(): array {
		$cache_key = 'regex:v1';
		$group     = 'basis_redirects';
		$cached    = \wp_cache_get( $cache_key, $group );
		if ( is_array( $cached ) ) {
			return $cached;
		}
		global $wpdb;
		$rows = $wpdb->get_results(
			$wpdb->prepare( "SELECT * FROM {$this->table} WHERE enabled=1 AND match_type=%s ORDER BY priority ASC, id DESC", 'regex' ),
			\ARRAY_A
		) ?: array();
		\wp_cache_set( $cache_key, $rows, $group );
		return $rows;
	}

	private function find_regex( string $path, array $ctx = array() ): ?array {
		$rows = $this->get_regex_cached();
		if ( ! $rows ) {
			return null;
		}
		foreach ( $rows as $row ) {
			if ( ! $this->is_active_now( $row ) || ! $this->match_conditions( $row, $ctx ) ) {
				continue;
			}
			$pattern = (string) ( $row['regex_pattern'] ?? '' );
			if ( $pattern === '' ) {
				continue;
			}
			if ( false === \filter_var( '', \FILTER_VALIDATE_REGEXP, array( 'options' => array( 'regexp' => $pattern ) ) ) ) {
				continue;
			}
			if ( preg_match( $pattern, $path ) === 1 ) {
				return $row;
			}
		}
		return null;
	}



	private function build_request_context(): array {
		$ua      = isset( $_SERVER['HTTP_USER_AGENT'] ) ? \sanitize_text_field( \wp_unslash( $_SERVER['HTTP_USER_AGENT'] ) ) : '';
		$device  = function_exists( 'wp_is_mobile' ) ? ( \wp_is_mobile() ? 'mobile' : 'desktop' ) : ( $this->ua_is_mobile( $ua ) ? 'mobile' : 'desktop' );
		$country = '';
		if ( ! empty( $_SERVER['HTTP_CF_IPCOUNTRY'] ) ) {
			$country = strtoupper( substr( \sanitize_text_field( \wp_unslash( $_SERVER['HTTP_CF_IPCOUNTRY'] ) ), 0, 2 ) );
		} elseif ( ! empty( $_SERVER['HTTP_X_APPENGINE_COUNTRY'] ) ) {
			$country = strtoupper( substr( \sanitize_text_field( \wp_unslash( $_SERVER['HTTP_X_APPENGINE_COUNTRY'] ) ), 0, 2 ) );
		} elseif ( ! empty( $_SERVER['HTTP_GEOIP_COUNTRY_CODE'] ) ) {
			$country = strtoupper( substr( \sanitize_text_field( \wp_unslash( $_SERVER['HTTP_GEOIP_COUNTRY_CODE'] ) ), 0, 2 ) );
		}
		return array(
			'ua'      => $ua,
			'device'  => $device,
			'country' => $country,
		);
	}

	private function ua_is_mobile( string $ua ): bool {
		$ua = strtolower( $ua );
		foreach ( array( 'iphone', 'ipod', 'android', 'blackberry', 'opera mini', 'windows phone', 'mobile', 'iemobile' ) as $needle ) {
			if ( $ua !== '' && strpos( $ua, $needle ) !== false ) {
				return true;
			}
		}
		return false;
	}

	private function match_conditions( array $row, array $ctx ): bool {
		if ( ! empty( $row['cond_device'] ) ) {
			$need = strtolower( (string) $row['cond_device'] );
			if ( ! in_array( $need, array( 'mobile', 'desktop' ), true ) ) {
				return false;
			}
			if ( ( $ctx['device'] ?? '' ) !== $need ) {
				return false;
			}
		}
		if ( ! empty( $row['cond_ua_regex'] ) ) {
			$pattern = (string) $row['cond_ua_regex'];
			if ( false === \filter_var( '', \FILTER_VALIDATE_REGEXP, array( 'options' => array( 'regexp' => $pattern ) ) ) ) {
				return false;
			}
			$ok = ( preg_match( $pattern, $ctx['ua'] ?? '' ) === 1 );
			if ( ! $ok ) {
				return false;
			}
		}
		if ( ! empty( $row['cond_countries'] ) ) {
			$list = array_filter( array_map( 'trim', explode( ',', strtoupper( (string) $row['cond_countries'] ) ) ) );
			$list = array_values(
				array_filter(
					$list,
					function ( $c ) {
						return preg_match( '/^[A-Z]{2}$/', $c ) === 1;
					}
				)
			);
			if ( ! empty( $list ) ) {
				$cc = strtoupper( (string) ( $ctx['country'] ?? '' ) );
				if ( $cc === '' || ! in_array( $cc, $list, true ) ) {
					return false;
				}
			}
		}
		return true;
	}

	public function is_active_now( array $row ): bool {
		// Use UTC timestamp and parse stored UTC datetimes explicitly.
		$now_ts = time();
		// Start/end window
		if ( ! empty( $row['start_at'] ) ) {
			$start_ts = strtotime( $row['start_at'] . ' UTC' );
			if ( $start_ts && $now_ts < $start_ts ) {
				return false;
			}
		}
		if ( ! empty( $row['end_at'] ) ) {
			$end_ts = strtotime( $row['end_at'] . ' UTC' );
			if ( $end_ts && $now_ts > $end_ts ) {
				return false;
			}
		}
		// Recurrence by day/time window
		$days = ! empty( $row['recurrence_days'] ) ? explode( ',', strtolower( (string) $row['recurrence_days'] ) ) : array();
		if ( ! empty( $days ) ) {
			// normalize to mon,tue,...
			$map  = array(
				'Mon' => 'mon',
				'Tue' => 'tue',
				'Wed' => 'wed',
				'Thu' => 'thu',
				'Fri' => 'fri',
				'Sat' => 'sat',
				'Sun' => 'sun',
			);
			$norm = $map[ gmdate( 'D', $now_ts ) ] ?? strtolower( gmdate( 'D', $now_ts ) );
			if ( ! in_array( $norm, $days, true ) ) {
				return false;
			}
		}
		if ( ! empty( $row['recurrence_start'] ) || ! empty( $row['recurrence_end'] ) ) {
			$tod       = (int) gmdate( 'H', $now_ts ) * 3600 + (int) gmdate( 'i', $now_ts ) * 60 + (int) gmdate( 's', $now_ts );
			$start_tod = 0;
			if ( ! empty( $row['recurrence_start'] ) ) {
				[$hh, $mm, $ss] = array_pad( explode( ':', $row['recurrence_start'] ), 3, '0' );
				$start_tod      = ( (int) $hh ) * 3600 + ( (int) $mm ) * 60 + ( (int) $ss );
			}
			$end_tod = 24 * 3600 - 1;
			if ( ! empty( $row['recurrence_end'] ) ) {
				[$hh, $mm, $ss] = array_pad( explode( ':', $row['recurrence_end'] ), 3, '0' );
				$end_tod        = ( (int) $hh ) * 3600 + ( (int) $mm ) * 60 + ( (int) $ss );
			}
			if ( $tod < $start_tod || $tod > $end_tod ) {
				return false;
			}
		}
		return true;
	}

	public function increment_hit( int $id ): void {
		global $wpdb;
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
		$wpdb->query( $wpdb->prepare( "UPDATE {$this->table} SET hits=hits+1, last_hit=NOW() WHERE id=%d", $id ) );
	}

	// -------- CRUD for admin --------
	public function get_by_id( int $id ): ?array {
		$cache_key = 'redir:id:' . (int) $id;
		$cached    = \wp_cache_get( $cache_key, 'basis_redirects' );
		if ( is_array( $cached ) ) {
			return $cached;
		}
		global $wpdb;
		$row = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$this->table} WHERE id=%d", $id ), \ARRAY_A );
		if ( $row ) {
			\wp_cache_set( $cache_key, $row, 'basis_redirects', 300 ); }
		return $row ?: null;
	}

	public function list( array $args, int $per_page, int $page ): array {
		$cache_key = 'redir:list:' . md5( \wp_json_encode( array( $args, (int) $per_page, (int) $page ) ) );
		$cached    = \wp_cache_get( $cache_key, 'basis_redirects' );
		if ( is_array( $cached ) ) {
			return $cached;
		}
		global $wpdb;
		$offset      = max( 0, ( $page - 1 ) * $per_page );
		$search      = isset( $args['s'] ) ? (string) $args['s'] : '';
		$like        = $search !== '' ? ( '%' . $wpdb->esc_like( $search ) . '%' ) : '';
		$enabled     = ( isset( $args['enabled'] ) && $args['enabled'] !== '' ) ? (int) $args['enabled'] : -1;
		$match_type  = ! empty( $args['match_type'] ) ? (string) $args['match_type'] : '';
		$status_code = ! empty( $args['status_code'] ) ? (int) $args['status_code'] : 0;
		$from        = ! empty( $args['active_from'] ) ? ( $args['active_from'] . ' 00:00:00' ) : '';
		$to          = ! empty( $args['active_to'] ) ? ( $args['active_to'] . ' 23:59:59' ) : '';

		$orderby  = in_array( $args['orderby'] ?? '', array( 'source', 'target', 'status_code', 'priority', 'hits', 'last_hit', 'start_at', 'end_at' ), true ) ? $args['orderby'] : 'id';
		$order    = strtoupper( $args['order'] ?? 'DESC' );
		$order    = $order === 'ASC' ? 'ASC' : 'DESC';
		$order_by = "ORDER BY {$orderby} {$order}";

		$rows = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT * FROM {$this->table} WHERE 1=1
                 AND (%s = '' OR source LIKE %s OR target LIKE %s)
                 AND (%d = -1 OR enabled = %d)
                 AND (%s = '' OR match_type = %s)
                 AND (%d = 0 OR status_code = %d)
                 AND (%s = '' OR (start_at IS NULL OR start_at <= STR_TO_DATE(%s, '%%Y-%%m-%%d %%H:%%i:%%s')))
                 AND (%s = '' OR (end_at IS NULL OR end_at >= STR_TO_DATE(%s, '%%Y-%%m-%%d %%H:%%i:%%s')))
                 {$order_by} LIMIT %d OFFSET %d",
				$like,
				$like,
				$like,
				$enabled,
				$enabled,
				$match_type,
				$match_type,
				$status_code,
				$status_code,
				$to,
				$to,
				$from,
				$from,
				$per_page,
				$offset
			),
			\ARRAY_A
		) ?: array();
		wp_cache_set( $cache_key, $rows, 'basis_redirects', 60 );
		return $rows;
	}

	public function count( array $args ): int {
		$cache_key = 'redir:count:' . md5( \wp_json_encode( $args ) );
		$cached    = \wp_cache_get( $cache_key, 'basis_redirects' );
		if ( false !== $cached ) {
			return (int) $cached;
		}
		global $wpdb;
		$search      = isset( $args['s'] ) ? (string) $args['s'] : '';
		$like        = $search !== '' ? ( '%' . $wpdb->esc_like( $search ) . '%' ) : '';
		$enabled     = ( isset( $args['enabled'] ) && $args['enabled'] !== '' ) ? (int) $args['enabled'] : -1;
		$match_type  = ! empty( $args['match_type'] ) ? (string) $args['match_type'] : '';
		$status_code = ! empty( $args['status_code'] ) ? (int) $args['status_code'] : 0;
		$from        = ! empty( $args['active_from'] ) ? ( $args['active_from'] . ' 00:00:00' ) : '';
		$to          = ! empty( $args['active_to'] ) ? ( $args['active_to'] . ' 23:59:59' ) : '';

		$val = (int) $wpdb->get_var(
			$wpdb->prepare(
				"SELECT COUNT(*) FROM {$this->table} WHERE 1=1
                 AND (%s = '' OR source LIKE %s OR target LIKE %s)
                 AND (%d = -1 OR enabled = %d)
                 AND (%s = '' OR match_type = %s)
                 AND (%d = 0 OR status_code = %d)
                 AND (%s = '' OR (start_at IS NULL OR start_at <= STR_TO_DATE(%s, '%%Y-%%m-%%d %%H:%%i:%%s')))
                 AND (%s = '' OR (end_at IS NULL OR end_at >= STR_TO_DATE(%s, '%%Y-%%m-%%d %%H:%%i:%%s')))",
				$like,
				$like,
				$like,
				$enabled,
				$enabled,
				$match_type,
				$match_type,
				$status_code,
				$status_code,
				$to,
				$to,
				$from,
				$from
			)
		);
		wp_cache_set( $cache_key, $val, 'basis_redirects', 60 );
		return $val;
	}

	public function insert( array $data ): int {
		global $wpdb;
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery
		$wpdb->insert(
			$this->table,
			array(
				'source'           => $data['source'],
				'target'           => $data['target'],
				'match_type'       => $data['match_type'],
				'regex_pattern'    => $data['regex_pattern'] ?? null,
				'status_code'      => (int) $data['status_code'],
				'priority'         => isset( $data['priority'] ) ? (int) $data['priority'] : 10,
				'notes'            => $data['notes'] ?? null,
				'enabled'          => array_key_exists( 'enabled', $data ) ? ( ! empty( $data['enabled'] ) ? 1 : 0 ) : 1,
				'start_at'         => $data['start_at'] ?? null,
				'end_at'           => $data['end_at'] ?? null,
				'recurrence_days'  => $data['recurrence_days'] ?? null,
				'recurrence_start' => $data['recurrence_start'] ?? null,
				'recurrence_end'   => $data['recurrence_end'] ?? null,
				'cond_device'      => $data['cond_device'] ?? null,
				'cond_ua_regex'    => $data['cond_ua_regex'] ?? null,
				'cond_countries'   => $data['cond_countries'] ?? null,
				'created_at'       => \current_time( 'mysql' ),
				'updated_at'       => \current_time( 'mysql' ),
			)
		);
		$this->invalidate_cache();
		return (int) $wpdb->insert_id;
	}

	public function update( int $id, array $data ): bool {
		global $wpdb;
		$this->invalidate_cache();
		\wp_cache_delete( 'redir:id:' . (int) $id, 'basis_redirects' );
		$updated = $wpdb->update(
			$this->table,
			array(
				'source'           => $data['source'],
				'target'           => $data['target'],
				'match_type'       => $data['match_type'],
				'regex_pattern'    => $data['regex_pattern'] ?? null,
				'status_code'      => (int) $data['status_code'],
				'priority'         => isset( $data['priority'] ) ? (int) $data['priority'] : 10,
				'notes'            => $data['notes'] ?? null,
				'enabled'          => ! empty( $data['enabled'] ) ? 1 : 0,
				'start_at'         => $data['start_at'] ?? null,
				'end_at'           => $data['end_at'] ?? null,
				'recurrence_days'  => $data['recurrence_days'] ?? null,
				'recurrence_start' => $data['recurrence_start'] ?? null,
				'recurrence_end'   => $data['recurrence_end'] ?? null,
				'cond_device'      => $data['cond_device'] ?? null,
				'cond_ua_regex'    => $data['cond_ua_regex'] ?? null,
				'cond_countries'   => $data['cond_countries'] ?? null,
				'updated_at'       => \current_time( 'mysql' ),
			),
			array( 'id' => $id ),
			null,
			array( '%d' )
		);
		return $updated !== false;
	}

	public function delete( int $id ): bool {
		global $wpdb;
		$this->invalidate_cache();
		\wp_cache_delete( 'redir:id:' . (int) $id, 'basis_redirects' );
		return false !== $wpdb->delete( $this->table, array( 'id' => $id ), array( '%d' ) );
	}

	public function bulk_set_enabled( array $ids, int $enabled ): int {
		if ( empty( $ids ) ) {
			return 0;
		}
		global $wpdb;
		$ids          = array_map( 'intval', $ids );
		$placeholders = implode( ',', array_fill( 0, count( $ids ), '%d' ) );
		$this->invalidate_cache();
		return (int) $wpdb->query( $wpdb->prepare( "UPDATE {$this->table} SET enabled=%d WHERE id IN ($placeholders)", array_merge( array( $enabled ), $ids ) ) );
	}

	public function bulk_delete( array $ids ): int {
		if ( empty( $ids ) ) {
			return 0;
		}
		global $wpdb;
		$ids          = array_map( 'intval', $ids );
		$placeholders = implode( ',', array_fill( 0, count( $ids ), '%d' ) );
		$this->invalidate_cache();
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery
		return (int) $wpdb->query( $wpdb->prepare( "DELETE FROM {$this->table} WHERE id IN ($placeholders)", $ids ) );
	}

	public function update_fields( int $id, array $fields ): bool {
		if ( empty( $fields ) ) {
			return false;
		}
		global $wpdb;
		// Only allow known columns
		$allowed = array( 'source', 'target', 'match_type', 'regex_pattern', 'status_code', 'priority', 'notes', 'enabled', 'updated_at', 'start_at', 'end_at', 'recurrence_days', 'recurrence_start', 'recurrence_end' );
		$data    = array();
		foreach ( $fields as $k => $v ) {
			if ( in_array( $k, $allowed, true ) ) {
				$data[ $k ] = $v;
			}
		}
		if ( empty( $data ) ) {
			return false;
		}
		$data['updated_at'] = \current_time( 'mysql' );
		$this->invalidate_cache();
		$updated = $wpdb->update( $this->table, $data, array( 'id' => $id ), null, array( '%d' ) );
		return $updated !== false;
	}

	public function find_by_source_match_type( string $source, string $match_type ): ?array {
		global $wpdb;
		$row = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$this->table} WHERE source=%s AND match_type=%s LIMIT 1", $source, $match_type ), \ARRAY_A );
		return $row ?: null;
	}

	public function scheduled_toggle(): int {
		// Optionally make rules physically enable/disable by schedule bounds.
		// Runtime already excludes inactive rules; this is a safety sync for admins.
		global $wpdb;
		$now   = \current_time( 'mysql' );
		$count = 0;
		// Enable rules that should have started
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
		$count += (int) $wpdb->query( $wpdb->prepare( "UPDATE {$this->table} SET enabled=1 WHERE start_at IS NOT NULL AND start_at <= %s", $now ) );
		// Disable rules that have ended
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
		$count += (int) $wpdb->query( $wpdb->prepare( "UPDATE {$this->table} SET enabled=0 WHERE end_at IS NOT NULL AND end_at < %s", $now ) );
		return $count;
	}
}
