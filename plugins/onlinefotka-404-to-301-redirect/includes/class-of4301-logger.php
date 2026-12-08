<?php
defined( 'ABSPATH' ) || exit;

class OF4301_Logger {

	public static function log( string $url ): void {
		global $wpdb;
		$table = $wpdb->prefix . 'of4301_logs';

		// Truncate long URLs.
		$url        = substr( $url, 0, 2000 );
		$referrer   = substr( sanitize_text_field( $_SERVER['HTTP_REFERER'] ?? '' ), 0, 2000 );
		$user_agent = substr( sanitize_text_field( $_SERVER['HTTP_USER_AGENT'] ?? '' ), 0, 500 );
		$ip         = self::get_ip();

		// Feature #1: compute smart URL suggestion.
		$suggestion = substr( OF4301_Suggestions::find( $url ), 0, 2000 );

		// Upsert: increment hit_count if same URL already logged today.
		$existing = $wpdb->get_var(
			$wpdb->prepare(
				"SELECT id FROM $table WHERE url = %s AND DATE(created_at) = CURDATE() LIMIT 1",
				$url
			)
		);

		if ( $existing ) {
			$wpdb->query(
				$wpdb->prepare( "UPDATE $table SET hit_count = hit_count + 1 WHERE id = %d", $existing )
			);
		} else {
			$wpdb->insert(
				$table,
				compact( 'url', 'referrer', 'user_agent', 'ip', 'suggestion' ),
				[ '%s', '%s', '%s', '%s', '%s' ]
			);
		}
	}

	public static function get_logs( array $args = [] ): array {
		global $wpdb;
		$table   = $wpdb->prefix . 'of4301_logs';
		$limit   = max( 1, min( 500, (int) ( $args['per_page'] ?? 20 ) ) );
		$offset  = max( 0, (int) ( $args['offset'] ?? 0 ) );
		$search  = $args['search'] ?? '';
		$where   = '';

		if ( $search ) {
			$like  = '%' . $wpdb->esc_like( $search ) . '%';
			$where = $wpdb->prepare( ' WHERE url LIKE %s OR referrer LIKE %s', $like, $like );
		}

		$order = in_array( $args['orderby'] ?? '', [ 'url', 'hit_count', 'created_at', 'ip' ], true )
			? sanitize_key( $args['orderby'] )
			: 'created_at';
		$dir   = ( strtoupper( $args['order'] ?? 'DESC' ) === 'ASC' ) ? 'ASC' : 'DESC';

		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		return $wpdb->get_results(
			"SELECT * FROM $table $where ORDER BY $order $dir LIMIT $limit OFFSET $offset",
			ARRAY_A
		) ?: [];
	}

	public static function count( string $search = '' ): int {
		global $wpdb;
		$table = $wpdb->prefix . 'of4301_logs';
		if ( $search ) {
			$like = '%' . $wpdb->esc_like( $search ) . '%';
			return (int) $wpdb->get_var(
				$wpdb->prepare( "SELECT COUNT(*) FROM $table WHERE url LIKE %s OR referrer LIKE %s", $like, $like )
			);
		}
		return (int) $wpdb->get_var( "SELECT COUNT(*) FROM $table" ); // phpcs:ignore
	}

	public static function delete( int $id ): bool {
		global $wpdb;
		return (bool) $wpdb->delete( $wpdb->prefix . 'of4301_logs', [ 'id' => $id ], [ '%d' ] );
	}

	public static function delete_bulk( array $ids ): int {
		global $wpdb;
		$ids          = array_map( 'absint', $ids );
		$placeholders = implode( ',', array_fill( 0, count( $ids ), '%d' ) );
		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		return (int) $wpdb->query( $wpdb->prepare( "DELETE FROM {$wpdb->prefix}of4301_logs WHERE id IN ($placeholders)", ...$ids ) );
	}

	public static function clear_all(): int {
		global $wpdb;
		return (int) $wpdb->query( "TRUNCATE TABLE {$wpdb->prefix}of4301_logs" ); // phpcs:ignore
	}

	public static function auto_clean(): void {
		$days = (int) get_option( 'of4301_log_retention_days', 90 );
		if ( $days <= 0 ) {
			return;
		}
		global $wpdb;
		$wpdb->query(
			$wpdb->prepare(
				"DELETE FROM {$wpdb->prefix}of4301_logs WHERE created_at < DATE_SUB(NOW(), INTERVAL %d DAY)",
				$days
			)
		);
	}

	public static function get_stats(): array {
		global $wpdb;
		$table = $wpdb->prefix . 'of4301_logs';

		$total    = (int) $wpdb->get_var( "SELECT SUM(hit_count) FROM $table" ); // phpcs:ignore
		$today    = (int) $wpdb->get_var( "SELECT SUM(hit_count) FROM $table WHERE DATE(created_at) = CURDATE()" ); // phpcs:ignore
		$this_week = (int) $wpdb->get_var( "SELECT SUM(hit_count) FROM $table WHERE created_at >= DATE_SUB(NOW(), INTERVAL 7 DAY)" ); // phpcs:ignore

		$top_urls = $wpdb->get_results(
			"SELECT url, SUM(hit_count) AS hits FROM $table GROUP BY url ORDER BY hits DESC LIMIT 10",
			ARRAY_A
		) ?: [];

		$top_referrers = $wpdb->get_results(
			"SELECT referrer, COUNT(*) AS cnt FROM $table WHERE referrer != '' GROUP BY referrer ORDER BY cnt DESC LIMIT 5",
			ARRAY_A
		) ?: [];

		// Last 30 days chart data.
		$chart = $wpdb->get_results(
			"SELECT DATE(created_at) AS day, SUM(hit_count) AS hits
			 FROM $table
			 WHERE created_at >= DATE_SUB(NOW(), INTERVAL 30 DAY)
			 GROUP BY DATE(created_at)
			 ORDER BY day ASC",
			ARRAY_A
		) ?: [];

		return compact( 'total', 'today', 'this_week', 'top_urls', 'top_referrers', 'chart' );
	}

	public static function export_csv(): string {
		global $wpdb;
		$rows = $wpdb->get_results( "SELECT * FROM {$wpdb->prefix}of4301_logs ORDER BY created_at DESC", ARRAY_A ) ?: []; // phpcs:ignore
		$out  = "id,url,referrer,user_agent,ip,created_at,hit_count\n";
		foreach ( $rows as $r ) {
			$out .= implode( ',', array_map( static fn( $v ) => '"' . addslashes( $v ) . '"', $r ) ) . "\n";
		}
		return $out;
	}

	private static function get_ip(): string {
		foreach ( [ 'HTTP_CF_CONNECTING_IP', 'HTTP_X_FORWARDED_FOR', 'REMOTE_ADDR' ] as $key ) {
			if ( ! empty( $_SERVER[ $key ] ) ) {
				$ip = trim( explode( ',', sanitize_text_field( $_SERVER[ $key ] ) )[0] );
				if ( filter_var( $ip, FILTER_VALIDATE_IP ) ) {
					return $ip;
				}
			}
		}
		return '';
	}
}
