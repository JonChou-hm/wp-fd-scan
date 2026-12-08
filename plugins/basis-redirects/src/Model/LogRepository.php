<?php
namespace BasisRedirects\Model;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}


/*
 * PHPCS: We intentionally use dynamic table names derived from $wpdb->prefix.
 * WordPress' $wpdb->prepare() cannot parameterize identifiers, only values.
 * Queries are prepared for values and many are cached. Remaining direct reads
 * are cached and safe in this context.
 */
/* phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare */

use function get_option;
use function sanitize_text_field;
use function wp_unslash;
use function wp_cache_get;
use function wp_cache_set;



class LogRepository {

	private string $table;
	public function __construct() {
		global $wpdb;
		$this->table = $wpdb->prefix . 'basis_redirect_logs';
	}

	public function logging_enabled(): bool {
		$opts = \get_option( 'basis_redirects_options' );
		return isset( $opts['logging_enabled'] ) ? (bool) $opts['logging_enabled'] : true;
	}

	public function log_redirect( ?int $redirect_id, string $source_url, string $dest_url, int $status_code ): void {
		if ( ! $this->logging_enabled() ) {
			return;
		}
		global $wpdb;
		$ip                               = $this->get_ip_binary();
		$ua                               = isset( $_SERVER['HTTP_USER_AGENT'] ) ? \sanitize_text_field( \wp_unslash( $_SERVER['HTTP_USER_AGENT'] ) ) : '';
		[$ua_browser, $ua_os, $ua_device] = $this->parse_user_agent( $ua );
		$geo                              = $this->get_geo() ?: array(
			'country' => null,
			'region'  => null,
			'city'    => null,
		);
		$conversion                       = $this->is_conversion( $dest_url ) ? 1 : 0;

        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery
		$wpdb->insert(
			$this->table,
			array(
				'redirect_id' => $redirect_id,
				'source_url'  => $source_url,
				'dest_url'    => $dest_url,
				'status_code' => $status_code,
				'referrer'    => isset( $_SERVER['HTTP_REFERER'] ) ? \sanitize_text_field( \wp_unslash( $_SERVER['HTTP_REFERER'] ) ) : null,
				'user_agent'  => $ua ?: null,
				'ua_browser'  => $ua_browser ?: null,
				'ua_os'       => $ua_os ?: null,
				'ua_device'   => $ua_device ?: null,
				'country'     => $geo['country'],
				'region'      => $geo['region'],
				'city'        => $geo['city'],
				'conversion'  => $conversion,
				'ip'          => $ip,
				'created_at'  => \current_time( 'mysql' ),
			)
		);
	}

	private function get_ip_binary(): ?string {
		$ip = isset( $_SERVER['REMOTE_ADDR'] ) ? \sanitize_text_field( \wp_unslash( $_SERVER['REMOTE_ADDR'] ) ) : '';
		if ( $ip === '' ) {
			return null;
		}
		// Validate IP format before packing
		if ( ! filter_var( $ip, FILTER_VALIDATE_IP ) ) {
			return null;
		}
		$packed = inet_pton( $ip );
		return $packed !== false ? $packed : null;
	}

	public function recent( array $args = array(), int $per_page = 50, int $page = 1, string $orderby = 'created_at', string $order = 'DESC' ): array {
		global $wpdb;
		$offset      = max( 0, ( $page - 1 ) * $per_page );
		$status_code = ! empty( $args['status_code'] ) ? (int) $args['status_code'] : 0;
		$like        = ! empty( $args['q'] ) ? ( '%' . $wpdb->esc_like( $args['q'] ) . '%' ) : '';
		$allowed     = array( 'created_at', 'status_code', 'id' );
		$orderby     = in_array( $orderby, $allowed, true ) ? $orderby : 'created_at';
		$order       = strtoupper( $order ) === 'ASC' ? 'ASC' : 'DESC';
		return $wpdb->get_results(
			$wpdb->prepare(
				"SELECT * FROM {$this->table} WHERE 1=1
                 AND (%d = 0 OR status_code = %d)
                 AND (%s = '' OR source_url LIKE %s OR dest_url LIKE %s)
                 ORDER BY {$orderby} {$order} LIMIT %d OFFSET %d",
				( $status_code > 0 ? 1 : 0 ),
				$status_code,
				$like,
				$like,
				$like,
				$per_page,
				$offset
			),
			\ARRAY_A
		) ?: array();
	}

	public function count( array $args = array() ): int {
		global $wpdb;
		$status_code = ! empty( $args['status_code'] ) ? (int) $args['status_code'] : 0;
		$like        = ! empty( $args['q'] ) ? ( '%' . $wpdb->esc_like( $args['q'] ) . '%' ) : '';
		return (int) $wpdb->get_var(
			$wpdb->prepare(
				"SELECT COUNT(*) FROM {$this->table} WHERE 1=1
                 AND (%d = 0 OR status_code = %d)
                 AND (%s = '' OR source_url LIKE %s OR dest_url LIKE %s)",
				( $status_code > 0 ? 1 : 0 ),
				$status_code,
				$like,
				$like,
				$like
			)
		);
	}

	public function top_redirects( int $limit = 10, int $days = 30 ): array {
		$key    = 'logs:top_redirects:' . (int) $days . ':' . (int) $limit;
		$cached = \wp_cache_get( $key, 'basis_redirects' );
		if ( is_array( $cached ) ) {
			return $cached;
		}
		global $wpdb;
		$rows = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT redirect_id, COUNT(*) hits FROM {$this->table} WHERE created_at >= DATE_SUB(NOW(), INTERVAL %d DAY) AND redirect_id IS NOT NULL GROUP BY redirect_id ORDER BY hits DESC LIMIT %d",
				$days,
				$limit
			),
			\ARRAY_A
		) ?: array();
		\wp_cache_set( $key, $rows, 'basis_redirects', 300 );
		return $rows;
	}

	public function hits_by_day( int $days = 14 ): array {
		$key    = 'logs:hits_by_day:' . (int) $days;
		$cached = \wp_cache_get( $key, 'basis_redirects' );
		if ( is_array( $cached ) ) {
			return $cached;
		}
		global $wpdb;
		$rows = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT DATE(created_at) day, COUNT(*) hits FROM {$this->table} WHERE created_at >= DATE_SUB(NOW(), INTERVAL %d DAY) GROUP BY DATE(created_at) ORDER BY day ASC",
				$days
			),
			\ARRAY_A
		) ?: array();
		\wp_cache_set( $key, $rows, 'basis_redirects', 300 );
		return $rows;
	}

	public function top_referrers( int $limit = 10, int $days = 30 ): array {
		$key    = 'logs:top_referrers:' . (int) $days . ':' . (int) $limit;
		$cached = \wp_cache_get( $key, 'basis_redirects' );
		if ( is_array( $cached ) ) {
			return $cached;
		}
		global $wpdb;
		$rows = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT referrer, COUNT(*) hits FROM {$this->table} WHERE created_at >= DATE_SUB(NOW(), INTERVAL %d DAY) AND referrer IS NOT NULL AND referrer <> '' GROUP BY referrer ORDER BY hits DESC LIMIT %d",
				$days,
				$limit
			),
			\ARRAY_A
		) ?: array();
		\wp_cache_set( $key, $rows, 'basis_redirects', 300 );
		return $rows;
	}

	public function breakdown_browser( int $days = 30 ): array {
		$key    = 'logs:browser:' . (int) $days;
		$cached = \wp_cache_get( $key, 'basis_redirects' );
		if ( is_array( $cached ) ) {
			return $cached;
		}
		global $wpdb;
		$rows = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT COALESCE(ua_browser,'Unknown') label, COUNT(*) hits FROM {$this->table} WHERE created_at >= DATE_SUB(NOW(), INTERVAL %d DAY) GROUP BY ua_browser ORDER BY hits DESC",
				$days
			),
			\ARRAY_A
		) ?: array();
		\wp_cache_set( $key, $rows, 'basis_redirects', 300 );
		return $rows;
	}

	public function breakdown_os( int $days = 30 ): array {
		$key    = 'logs:os:' . (int) $days;
		$cached = \wp_cache_get( $key, 'basis_redirects' );
		if ( is_array( $cached ) ) {
			return $cached;
		}
		global $wpdb;
		$rows = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT COALESCE(ua_os,'Unknown') label, COUNT(*) hits FROM {$this->table} WHERE created_at >= DATE_SUB(NOW(), INTERVAL %d DAY) GROUP BY ua_os ORDER BY hits DESC",
				$days
			),
			\ARRAY_A
		) ?: array();
		\wp_cache_set( $key, $rows, 'basis_redirects', 300 );
		return $rows;
	}

	public function breakdown_device( int $days = 30 ): array {
		$key    = 'logs:device:' . (int) $days;
		$cached = \wp_cache_get( $key, 'basis_redirects' );
		if ( is_array( $cached ) ) {
			return $cached;
		}
		global $wpdb;
		$rows = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT COALESCE(ua_device,'Unknown') label, COUNT(*) hits FROM {$this->table} WHERE created_at >= DATE_SUB(NOW(), INTERVAL %d DAY) GROUP BY ua_device ORDER BY hits DESC",
				$days
			),
			\ARRAY_A
		) ?: array();
		\wp_cache_set( $key, $rows, 'basis_redirects', 300 );
		return $rows;
	}

	public function conversions_count( int $days = 30 ): int {
		$key    = 'logs:conversions:' . (int) $days;
		$cached = \wp_cache_get( $key, 'basis_redirects' );
		if ( false !== $cached ) {
			return (int) $cached;
		}
		global $wpdb;
		$val = (int) $wpdb->get_var(
			$wpdb->prepare(
				"SELECT COUNT(*) FROM {$this->table} WHERE created_at >= DATE_SUB(NOW(), INTERVAL %d DAY) AND conversion=1",
				$days
			)
		);
		\wp_cache_set( $key, $val, 'basis_redirects', 300 );
		return $val;
	}

	private function parse_user_agent( string $ua ): array {
		$ua      = strtolower( $ua );
		$browser = ( strpos( $ua, 'chrome' ) !== false && strpos( $ua, 'edge' ) === false ) ? 'Chrome' : ( strpos( $ua, 'safari' ) !== false && strpos( $ua, 'chrome' ) === false ? 'Safari' : ( strpos( $ua, 'firefox' ) !== false ? 'Firefox' : ( strpos( $ua, 'edge' ) !== false ? 'Edge' : ( strpos( $ua, 'msie' ) !== false || strpos( $ua, 'trident' ) !== false ? 'IE' : 'Other' ) ) ) );
		$os      = ( strpos( $ua, 'windows' ) !== false ? 'Windows' : ( strpos( $ua, 'mac os x' ) !== false ? 'macOS' : ( strpos( $ua, 'android' ) !== false ? 'Android' : ( strpos( $ua, 'iphone' ) !== false || strpos( $ua, 'ipad' ) !== false ? 'iOS' : ( strpos( $ua, 'linux' ) !== false ? 'Linux' : 'Other' ) ) ) ) );
		$device  = ( strpos( $ua, 'mobile' ) !== false || strpos( $ua, 'iphone' ) !== false || strpos( $ua, 'android' ) !== false ) ? 'Mobile' : 'Desktop';
		return array( $browser, $os, $device );
	}

	private function get_geo(): ?array {
		$opts = \get_option( 'basis_redirects_options' );
		if ( empty( $opts['analytics_geo_enabled'] ) ) {
			return null;
		}
		// Placeholder: No external API calls here. Integrate provider later.
		return null;
	}

	private function is_conversion( string $dest_url ): bool {
		$opts  = \get_option( 'basis_redirects_options' );
		$param = isset( $opts['analytics_conversion_param'] ) ? trim( (string) $opts['analytics_conversion_param'] ) : '';
		if ( $param === '' ) {
			return false;
		}
		$parts = \wp_parse_url( $dest_url );
		if ( empty( $parts['query'] ) ) {
			return false;
		}
		\parse_str( $parts['query'], $q );
		return isset( $q[ $param ] );
	}
}
