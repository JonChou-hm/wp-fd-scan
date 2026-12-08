<?php
/**
 * Group-level AI analysis cache to reduce token usage.
 *
 * @package MyObserverNetwork
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class MyObserver_Network_Analysis_Cache {
	/**
	 * Max cached groups to retain.
	 *
	 * @var int
	 */
	private const KEEP_ROWS = 5000;

	/**
	 * Default TTL for group cache in seconds.
	 *
	 * @var int
	 */
	private const DEFAULT_TTL = 604800; // 7 days.

	/**
	 * Return cache file path.
	 *
	 * @return string
	 */
	public static function file() {
		$upload = wp_upload_dir();
		if ( empty( $upload['basedir'] ) ) {
			return '';
		}

		$dir = trailingslashit( $upload['basedir'] ) . 'myobserver-network';
		if ( ! file_exists( $dir ) ) {
			wp_mkdir_p( $dir );
		}

		return trailingslashit( $dir ) . 'analysis-group-index.json';
	}

	/**
	 * Build a stable group key for a network log row.
	 *
	 * @param array $row Network row.
	 * @return string
	 */
	public static function key_for_network_row( $row ) {
		$row = is_array( $row ) ? $row : array();
		$url = esc_url_raw( (string) ( $row['url'] ?? '' ) );
		$parsed = wp_parse_url( $url );
		$host = sanitize_text_field( (string) ( $parsed['host'] ?? '' ) );

		$direction = sanitize_key( (string) ( $row['direction'] ?? '' ) );
		$method    = sanitize_text_field( (string) ( $row['method'] ?? '' ) );
		$status    = sanitize_text_field( (string) ( $row['status_code'] ?? '' ) );

		$path = sanitize_text_field( (string) ( $row['endpoint_path'] ?? '' ) );
		if ( '' === $path && ! empty( $parsed['path'] ) ) {
			$path = sanitize_text_field( (string) $parsed['path'] );
		}

		$error = sanitize_text_field( (string) ( $row['error_message'] ?? '' ) );
		if ( strlen( $error ) > 200 ) {
			$error = substr( $error, 0, 200 );
		}

		$parts = array(
			'v1',
			$direction,
			strtoupper( $method ),
			$host,
			$path,
			$status,
			$error ? 'err:' . $error : '',
		);

		return 'net_' . md5( implode( '|', $parts ) );
	}

	/**
	 * Get cached analysis meta for a group key.
	 *
	 * @param string $group_key Group key.
	 * @param int    $ttl       TTL seconds (0 disables TTL check).
	 * @return array
	 */
	public static function get( $group_key, $ttl = self::DEFAULT_TTL ) {
		$group_key = sanitize_text_field( (string) $group_key );
		if ( '' === $group_key ) {
			return array();
		}

		$file = self::file();
		if ( '' === $file || ! file_exists( $file ) ) {
			return array();
		}

		$raw = file_get_contents( $file );
		if ( ! is_string( $raw ) || '' === trim( $raw ) ) {
			return array();
		}

		$decoded = json_decode( $raw, true );
		if ( ! is_array( $decoded ) || empty( $decoded[ $group_key ] ) || ! is_array( $decoded[ $group_key ] ) ) {
			return array();
		}

		$meta = $decoded[ $group_key ];
		if ( $ttl > 0 ) {
			$at = strtotime( (string) ( $meta['analyzed_at'] ?? '' ) );
			if ( false !== $at && ( time() - $at ) > $ttl ) {
				return array();
			}
		}

		return $meta;
	}

	/**
	 * Store analysis meta for a group key.
	 *
	 * @param string $group_key Group key.
	 * @param array  $meta      Analysis meta.
	 * @return void
	 */
	public static function put( $group_key, $meta ) {
		$group_key = sanitize_text_field( (string) $group_key );
		if ( '' === $group_key || ! is_array( $meta ) ) {
			return;
		}

		$file = self::file();
		if ( '' === $file ) {
			return;
		}

		$index = array();
		if ( file_exists( $file ) ) {
			$raw = file_get_contents( $file );
			$decoded = json_decode( (string) $raw, true );
			if ( is_array( $decoded ) ) {
				$index = $decoded;
			}
		}

		$index[ $group_key ] = array(
			'analyzed'          => true,
			'analyzed_by_agent' => sanitize_text_field( (string) ( $meta['agent'] ?? 'llm-agent' ) ),
			'analyzed_model'    => sanitize_text_field( (string) ( $meta['model'] ?? '' ) ),
			'analyzed_summary'  => sanitize_text_field( (string) ( $meta['summary'] ?? '' ) ),
			'analyzed_severity' => sanitize_key( (string) ( $meta['severity'] ?? 'info' ) ),
			'analyzed_reason'   => sanitize_text_field( (string) ( $meta['reason'] ?? '' ) ),
			'analyzed_at'       => gmdate( 'c' ),
		);

		if ( count( $index ) > self::KEEP_ROWS ) {
			uasort(
				$index,
				function ( $a, $b ) {
					$at = strtotime( (string) ( $a['analyzed_at'] ?? '' ) );
					$bt = strtotime( (string) ( $b['analyzed_at'] ?? '' ) );
					return $at <=> $bt;
				}
			);
			$index = array_slice( $index, -1 * self::KEEP_ROWS, null, true );
		}

		file_put_contents( $file, wp_json_encode( $index ), LOCK_EX );
	}
}

