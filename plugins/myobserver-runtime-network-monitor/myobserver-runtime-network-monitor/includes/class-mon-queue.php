<?php
/**
 * JSONL queue for async indexing.
 *
 * @package MyObserverNetwork
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class MyObserver_Network_Queue {
	/**
	 * Max archive size before compaction (bytes).
	 *
	 * @var int
	 */
	private const ARCHIVE_MAX_BYTES = 52428800; // 50 MB.
	/**
	 * Number of archive lines to retain after compaction.
	 *
	 * @var int
	 */
	private const ARCHIVE_KEEP_LINES = 20000;
	/**
	 * Max analyzed rows to retain in metadata index.
	 *
	 * @var int
	 */
	private const ANALYSIS_KEEP_ROWS = 5000;
	/**
	 * Max embedded rows to retain in metadata index.
	 *
	 * @var int
	 */
	private const EMBEDDING_KEEP_ROWS = 50000;

	/**
	 * Append one row to JSONL queue.
	 *
	 * @param array $payload Queue row.
	 * @return void
	 */
	public static function append( $payload ) {
		$payload = self::normalize_payload( $payload );
		$line    = wp_json_encode( $payload );
		if ( ! $line ) {
			return;
		}

		$queue_file = self::queue_file();
		if ( $queue_file ) {
			file_put_contents( $queue_file, $line . PHP_EOL, FILE_APPEND | LOCK_EX );
		}

		$archive_file = self::archive_file();
		if ( $archive_file ) {
			file_put_contents( $archive_file, $line . PHP_EOL, FILE_APPEND | LOCK_EX );
			self::maybe_compact_archive( $archive_file );
		}
	}

	/**
	 * Take N rows from queue and rewrite file with remainder.
	 *
	 * @param int $batch_size Max rows to pop.
	 * @return array
	 */
	public static function pop_batch( $batch_size ) {
		$file = self::queue_file();
		if ( ! $file || ! file_exists( $file ) ) {
			return array();
		}

		$batch_size = max( 1, intval( $batch_size ) );
		$content    = file_get_contents( $file );
		if ( false === $content || '' === $content ) {
			return array();
		}

		$lines    = preg_split( "/\r\n|\n|\r/", trim( $content ) );
		$head     = array_slice( $lines, 0, $batch_size );
		$tail     = array_slice( $lines, $batch_size );
		$decoded  = array();

		foreach ( $head as $line ) {
			$item = json_decode( $line, true );
			if ( is_array( $item ) ) {
				$decoded[] = $item;
			}
		}

		$new_content = '';
		if ( ! empty( $tail ) ) {
			$new_content = implode( PHP_EOL, $tail ) . PHP_EOL;
		}

		file_put_contents( $file, $new_content, LOCK_EX );

		return $decoded;
	}

	/**
	 * Count queued rows.
	 *
	 * @return int
	 */
	public static function count() {
		$file = self::queue_file();
		if ( ! $file || ! file_exists( $file ) ) {
			return 0;
		}

		$content = file_get_contents( $file );
		if ( false === $content || '' === trim( $content ) ) {
			return 0;
		}

		return count( preg_split( "/\r\n|\n|\r/", trim( $content ) ) );
	}

	/**
	 * Read recent network logs from archive storage.
	 *
	 * @param int    $limit     Max rows.
	 * @param string $date_from Optional YYYY-MM-DD.
	 * @param string $date_to   Optional YYYY-MM-DD.
	 * @return array
	 */
	public static function archive_logs( $limit = 200, $date_from = '', $date_to = '' ) {
		$file = self::archive_file();
		if ( ! $file || ! file_exists( $file ) ) {
			return array();
		}

		$limit      = max( 1, min( intval( $limit ), 1000 ) );
		$start_time = self::date_start_ts( $date_from );
		$end_time   = self::date_end_ts( $date_to );

		// Read only the tail of the archive to avoid loading large files into memory.
		$scan_lines = max( 2000, $limit * 30 );
		$scan_lines = min( 50000, $scan_lines );
		$lines      = self::tail_file_lines( $file, $scan_lines, 8 * 1024 * 1024 );
		if ( ! is_array( $lines ) || empty( $lines ) ) {
			return array();
		}

		$rows = array();
		for ( $i = count( $lines ) - 1; $i >= 0; $i-- ) {
			$line = trim( (string) $lines[ $i ] );
			if ( '' === $line ) {
				continue;
			}

			$item = json_decode( $line, true );
			if ( ! is_array( $item ) ) {
				continue;
			}

			if ( ! self::in_date_range( (string) ( $item['time'] ?? '' ), $start_time, $end_time ) ) {
				continue;
			}

			$rows[] = $item;
			if ( count( $rows ) >= $limit ) {
				break;
			}
		}

		return $rows;
	}

	/**
	 * Ensure queue path and return queue file path.
	 *
	 * @return string
	 */
	public static function queue_file() {
		$upload = wp_upload_dir();
		if ( empty( $upload['basedir'] ) ) {
			return '';
		}

		$dir = trailingslashit( $upload['basedir'] ) . 'myobserver-network';
		if ( ! file_exists( $dir ) ) {
			wp_mkdir_p( $dir );
		}

		return trailingslashit( $dir ) . 'log-buffer.jsonl';
	}

	/**
	 * Return archive file for recent logs.
	 *
	 * @return string
	 */
	public static function archive_file() {
		$upload = wp_upload_dir();
		if ( empty( $upload['basedir'] ) ) {
			return '';
		}

		$dir = trailingslashit( $upload['basedir'] ) . 'myobserver-network';
		if ( ! file_exists( $dir ) ) {
			wp_mkdir_p( $dir );
		}

		return trailingslashit( $dir ) . 'network-archive.jsonl';
	}

	/**
	 * Persist AI analysis metadata for one row.
	 *
	 * @param string $row_id Row id.
	 * @param array  $meta   Analysis metadata.
	 * @return void
	 */
	public static function mark_analyzed( $row_id, $meta ) {
		$row_id = sanitize_text_field( (string) $row_id );
		if ( '' === $row_id || ! is_array( $meta ) ) {
			return;
		}

		$file = self::analysis_file();
		if ( '' === $file ) {
			return;
		}

		$index = self::load_analysis_index( $file );
		$index[ $row_id ] = array(
			'analyzed'          => true,
			'analyzed_group'    => sanitize_text_field( (string) ( $meta['group_key'] ?? '' ) ),
			'analyzed_cached'   => ! empty( $meta['cache_hit'] ),
			'analyzed_by_agent' => sanitize_text_field( (string) ( $meta['agent'] ?? 'llm-agent' ) ),
			'analyzed_model'    => sanitize_text_field( (string) ( $meta['model'] ?? '' ) ),
			'analyzed_summary'  => sanitize_text_field( (string) ( $meta['summary'] ?? '' ) ),
			'analyzed_severity' => sanitize_key( (string) ( $meta['severity'] ?? 'info' ) ),
			'analyzed_reason'   => sanitize_text_field( (string) ( $meta['reason'] ?? '' ) ),
			'analyzed_at'       => gmdate( 'c' ),
		);

		if ( count( $index ) > self::ANALYSIS_KEEP_ROWS ) {
			uasort(
				$index,
				function ( $a, $b ) {
					$at = strtotime( (string) ( $a['analyzed_at'] ?? '' ) );
					$bt = strtotime( (string) ( $b['analyzed_at'] ?? '' ) );
					return $at <=> $bt;
				}
			);
			$index = array_slice( $index, -1 * self::ANALYSIS_KEEP_ROWS, null, true );
		}

		file_put_contents( $file, wp_json_encode( $index ), LOCK_EX );
	}

	/**
	 * Enrich network rows with analysis metadata.
	 *
	 * @param array $rows Rows.
	 * @return array
	 */
	public static function attach_analysis_meta( $rows ) {
		if ( ! is_array( $rows ) || empty( $rows ) ) {
			return array();
		}

		$file = self::analysis_file();
		if ( '' === $file || ! file_exists( $file ) ) {
			return $rows;
		}

		$index = self::load_analysis_index( $file );
		if ( empty( $index ) ) {
			return $rows;
		}

		foreach ( $rows as $i => $row ) {
			if ( ! is_array( $row ) ) {
				continue;
			}
			$row_id = sanitize_text_field( (string) ( $row['id'] ?? '' ) );
			if ( '' !== $row_id && isset( $index[ $row_id ] ) && is_array( $index[ $row_id ] ) ) {
				$rows[ $i ] = array_merge( $row, $index[ $row_id ] );
			}
		}

		return $rows;
	}

	/**
	 * Mark one row as embedded/indexed in Vektor.
	 *
	 * @param string $row_id Row id.
	 * @return void
	 */
	public static function mark_embedded( $row_id ) {
		$row_id = sanitize_text_field( (string) $row_id );
		if ( '' === $row_id ) {
			return;
		}

		$file = self::embedding_index_file();
		if ( '' === $file ) {
			return;
		}

		$index = self::load_json_index( $file );
		$index[ $row_id ] = gmdate( 'c' );
		if ( count( $index ) > self::EMBEDDING_KEEP_ROWS ) {
			asort( $index );
			$index = array_slice( $index, -1 * self::EMBEDDING_KEEP_ROWS, null, true );
		}

		file_put_contents( $file, wp_json_encode( $index ), LOCK_EX );
	}

	/**
	 * Get embedding coverage status.
	 *
	 * @return array
	 */
	public static function embedding_status() {
		$rows       = self::read_archive_rows( 0 );
		$total_ids  = array();
		foreach ( $rows as $row ) {
			if ( ! is_array( $row ) ) {
				continue;
			}
			$id = self::row_embedding_key( $row );
			$total_ids[ $id ] = true;
		}

		$indexed_map = self::load_json_index( self::embedding_index_file() );
		$indexed     = 0;
		foreach ( array_keys( $total_ids ) as $id ) {
			if ( isset( $indexed_map[ $id ] ) ) {
				$indexed++;
			}
		}

		$total   = count( $total_ids );
		$missing = max( 0, $total - $indexed );

		return array(
			'total'   => $total,
			'indexed' => $indexed,
			'missing' => $missing,
		);
	}

	/**
	 * Get missing embedding rows from archive.
	 *
	 * @param int $limit Max rows to return.
	 * @return array
	 */
	public static function missing_embedding_rows( $limit = 200 ) {
		$limit      = max( 1, min( intval( $limit ), 2000 ) );
		$rows       = self::read_archive_rows( 0 );
		$indexed    = self::load_json_index( self::embedding_index_file() );
		$missing    = array();
		$seen       = array();

		for ( $i = count( $rows ) - 1; $i >= 0; $i-- ) {
			$row = $rows[ $i ];
			if ( ! is_array( $row ) ) {
				continue;
			}
			$id = self::row_embedding_key( $row );
			if ( isset( $seen[ $id ] ) ) {
				continue;
			}
			$seen[ $id ] = true;
			if ( isset( $indexed[ $id ] ) ) {
				continue;
			}
			if ( empty( $row['id'] ) ) {
				$row['id'] = $id;
			}
			$missing[] = $row;
			if ( count( $missing ) >= $limit ) {
				break;
			}
		}

		return $missing;
	}

	/**
	 * Ensure payload has stable id/time for non-DB storage.
	 *
	 * @param array $payload Raw payload.
	 * @return array
	 */
	private static function normalize_payload( $payload ) {
		$row = is_array( $payload ) ? $payload : array();
		if ( empty( $row['time'] ) ) {
			$row['time'] = gmdate( 'c' );
		}
		if ( empty( $row['id'] ) ) {
			$row['id'] = wp_generate_uuid4();
		}

		return $row;
	}

	/**
	 * Return analysis index file path.
	 *
	 * @return string
	 */
	private static function analysis_file() {
		$upload = wp_upload_dir();
		if ( empty( $upload['basedir'] ) ) {
			return '';
		}

		$dir = trailingslashit( $upload['basedir'] ) . 'myobserver-network';
		if ( ! file_exists( $dir ) ) {
			wp_mkdir_p( $dir );
		}

		return trailingslashit( $dir ) . 'analysis-index.json';
	}

	/**
	 * Return embedding index file path.
	 *
	 * @return string
	 */
	private static function embedding_index_file() {
		$upload = wp_upload_dir();
		if ( empty( $upload['basedir'] ) ) {
			return '';
		}

		$dir = trailingslashit( $upload['basedir'] ) . 'myobserver-network';
		if ( ! file_exists( $dir ) ) {
			wp_mkdir_p( $dir );
		}

		return trailingslashit( $dir ) . 'embedding-index.json';
	}

	/**
	 * Load analysis index from disk.
	 *
	 * @param string $file File path.
	 * @return array
	 */
	private static function load_analysis_index( $file ) {
		return self::load_json_index( $file );
	}

	/**
	 * Load JSON index map from disk.
	 *
	 * @param string $file File path.
	 * @return array
	 */
	private static function load_json_index( $file ) {
		if ( ! file_exists( $file ) ) {
			return array();
		}

		$raw = file_get_contents( $file );
		if ( ! is_string( $raw ) || '' === trim( $raw ) ) {
			return array();
		}

		$decoded = json_decode( $raw, true );
		return is_array( $decoded ) ? $decoded : array();
	}

	/**
	 * Read archive rows. Limit 0 means all.
	 *
	 * @param int $limit Max rows; 0 for all.
	 * @return array
	 */
	private static function read_archive_rows( $limit = 0 ) {
		$file = self::archive_file();
		if ( ! $file || ! file_exists( $file ) ) {
			return array();
		}

		$content = file_get_contents( $file );
		if ( false === $content || '' === trim( $content ) ) {
			return array();
		}

		$lines = preg_split( "/\r\n|\n|\r/", trim( $content ) );
		if ( ! is_array( $lines ) || empty( $lines ) ) {
			return array();
		}

		$rows = array();
		foreach ( $lines as $line ) {
			$item = json_decode( (string) $line, true );
			if ( is_array( $item ) ) {
				$rows[] = $item;
			}
		}

		if ( $limit > 0 && count( $rows ) > $limit ) {
			return array_slice( $rows, -1 * $limit );
		}

		return $rows;
	}

	/**
	 * Build stable embedding key for row; uses native id when present.
	 *
	 * @param array $row Log row.
	 * @return string
	 */
	private static function row_embedding_key( $row ) {
		$id = sanitize_text_field( (string) ( $row['id'] ?? '' ) );
		if ( '' !== $id ) {
			return $id;
		}

		$fingerprint = array(
			'time'          => sanitize_text_field( (string) ( $row['time'] ?? '' ) ),
			'direction'     => sanitize_text_field( (string) ( $row['direction'] ?? '' ) ),
			'url'           => esc_url_raw( (string) ( $row['url'] ?? '' ) ),
			'endpoint_path' => sanitize_text_field( (string) ( $row['endpoint_path'] ?? '' ) ),
			'method'        => sanitize_text_field( (string) ( $row['method'] ?? '' ) ),
			'status_code'   => sanitize_text_field( (string) ( $row['status_code'] ?? '' ) ),
			'ip_address'    => sanitize_text_field( (string) ( $row['ip_address'] ?? '' ) ),
			'request_body'  => (string) ( $row['request_body'] ?? '' ),
			'response_body' => (string) ( $row['response_body'] ?? '' ),
			'error_message' => sanitize_text_field( (string) ( $row['error_message'] ?? '' ) ),
		);

		return 'row_' . md5( wp_json_encode( $fingerprint ) );
	}

	/**
	 * Compact archive when file grows beyond threshold.
	 *
	 * @param string $file Archive file.
	 * @return void
	 */
	private static function maybe_compact_archive( $file ) {
		static $write_count = 0;
		$write_count++;
		if ( $write_count % 100 !== 0 ) {
			return;
		}

		$size = @filesize( $file );
		if ( false === $size || $size <= self::ARCHIVE_MAX_BYTES ) {
			return;
		}

		$keep = self::tail_file_lines( $file, self::ARCHIVE_KEEP_LINES, 16 * 1024 * 1024 );
		$data = '';
		if ( ! empty( $keep ) ) {
			$data = implode( PHP_EOL, $keep ) . PHP_EOL;
		}

		file_put_contents( $file, $data, LOCK_EX );
	}

	/**
	 * Read last N non-empty lines from a file without loading the full file.
	 *
	 * @param string $file      File path.
	 * @param int    $max_lines Max lines to return.
	 * @param int    $max_bytes Max bytes to scan backwards.
	 * @return array<int, string>
	 */
	private static function tail_file_lines( $file, $max_lines, $max_bytes = 8388608 ) {
		$file = (string) $file;
		if ( '' === $file || ! file_exists( $file ) ) {
			return array();
		}

		$max_lines = max( 1, intval( $max_lines ) );
		$max_bytes = max( 1024, intval( $max_bytes ) );

		$lines = array();
		$buffer = '';
		$read   = 0;
		$pos    = @filesize( $file );
		if ( false === $pos || $pos < 1 ) {
			return array();
		}

		$chunk_size = 65536; // 64 KB.
		while ( $pos > 0 && $read < $max_bytes && count( $lines ) < ( $max_lines + 50 ) ) {
			$seek = max( 0, $pos - $chunk_size );
			$len  = $pos - $seek;

			$chunk = @file_get_contents( $file, false, null, $seek, $len );
			if ( ! is_string( $chunk ) || '' === $chunk ) {
				break;
			}

			$read += strlen( $chunk );
			$buffer = $chunk . $buffer;
			$pos    = $seek;

			$parts = preg_split( "/\r\n|\n|\r/", $buffer );
			if ( ! is_array( $parts ) || count( $parts ) < 2 ) {
				continue;
			}

			// Keep the first part as carryover (may be incomplete line).
			$buffer = array_shift( $parts );
			foreach ( array_reverse( $parts ) as $line ) {
				$line = trim( (string) $line );
				if ( '' === $line ) {
					continue;
				}
				$lines[] = $line;
				if ( count( $lines ) >= $max_lines ) {
					break 2;
				}
			}
		}

		// Flush remaining carryover as a line if needed.
		if ( count( $lines ) < $max_lines ) {
			$carry = trim( (string) $buffer );
			if ( '' !== $carry ) {
				$lines[] = $carry;
			}
		}

		$lines = array_reverse( $lines );
		if ( count( $lines ) > $max_lines ) {
			$lines = array_slice( $lines, -1 * $max_lines );
		}

		return array_values( $lines );
	}

	/**
	 * Parse YYYY-MM-DD as start timestamp.
	 *
	 * @param string $date Date.
	 * @return int
	 */
	private static function date_start_ts( $date ) {
		$date = sanitize_text_field( (string) $date );
		if ( ! preg_match( '/^\d{4}-\d{2}-\d{2}$/', $date ) ) {
			return 0;
		}
		$ts = strtotime( $date . ' 00:00:00' );
		return false === $ts ? 0 : intval( $ts );
	}

	/**
	 * Parse YYYY-MM-DD as end timestamp.
	 *
	 * @param string $date Date.
	 * @return int
	 */
	private static function date_end_ts( $date ) {
		$date = sanitize_text_field( (string) $date );
		if ( ! preg_match( '/^\d{4}-\d{2}-\d{2}$/', $date ) ) {
			return 0;
		}
		$ts = strtotime( $date . ' 23:59:59' );
		return false === $ts ? 0 : intval( $ts );
	}

	/**
	 * Check whether log time is inside selected date range.
	 *
	 * @param string $time  Log time.
	 * @param int    $start Start timestamp.
	 * @param int    $end   End timestamp.
	 * @return bool
	 */
	private static function in_date_range( $time, $start, $end ) {
		$ts = strtotime( (string) $time );
		if ( false === $ts ) {
			return 0 === $start && 0 === $end;
		}

		if ( $start > 0 && $ts < $start ) {
			return false;
		}
		if ( $end > 0 && $ts > $end ) {
			return false;
		}

		return true;
	}
}
