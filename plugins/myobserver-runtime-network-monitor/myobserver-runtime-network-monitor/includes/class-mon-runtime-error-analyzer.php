<?php
/**
 * Optional runtime error group analyzer (bridges to MyObserver Runtime when installed).
 *
 * @package MyObserverNetwork
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class MyObserver_Network_Runtime_Error_Analyzer {
	/**
	 * Cache file name.
	 *
	 * @var string
	 */
	private const CACHE_FILE = 'runtime-error-group-index.json';

	/**
	 * Max cached groups.
	 *
	 * @var int
	 */
	private const KEEP_ROWS = 5000;

	/**
	 * Process a small batch of un-explained runtime errors and fill ai_explanation.
	 *
	 * @param int $group_limit Max groups to analyze per run.
	 * @return int Groups analyzed or applied.
	 */
	public static function process( $group_limit = 5 ) {
		if ( ! class_exists( 'MyObserver_Network_Runtime_Bridge' ) || ! MyObserver_Network_Runtime_Bridge::available() ) {
			return 0;
		}

		$group_limit = max( 1, min( 25, intval( $group_limit ) ) );
		$rows = self::fetch_pending( 250 );
		if ( empty( $rows ) ) {
			return 0;
		}

		$groups = self::group_rows( $rows );
		if ( empty( $groups ) ) {
			return 0;
		}

		$cache = self::load_cache();
		$applied = 0;

		foreach ( $groups as $group_key => $group ) {
			if ( $applied >= $group_limit ) {
				break;
			}

			$message = (string) ( $group['message'] ?? '' );
			$file    = (string) ( $group['file'] ?? '' );
			$line    = intval( $group['line'] ?? 0 );
			$example = isset( $group['example'] ) && is_array( $group['example'] ) ? $group['example'] : array();

			if ( '' === trim( $message ) || '' === trim( $file ) || $line < 1 ) {
				continue;
			}

			$meta = isset( $cache[ $group_key ] ) && is_array( $cache[ $group_key ] ) ? $cache[ $group_key ] : array();
			$text = (string) ( $meta['text'] ?? '' );

			if ( '' === $text ) {
				$analysis = class_exists( 'MyObserver_Network_Agent' ) ? MyObserver_Network_Agent::analyze_runtime_error( array(
					'message'     => $message,
					'file'        => self::file_for_prompt( $file ),
					'line'        => $line,
					'level'       => (string) ( $example['level'] ?? '' ),
					'request_uri' => (string) ( $example['request_uri'] ?? '' ),
					'code_frame'  => self::code_frame_for_prompt( $file, $line ),
				) ) : array();

				if ( empty( $analysis['ok'] ) ) {
					continue;
				}

				$text = self::analysis_to_text( $analysis );
				if ( '' === trim( $text ) ) {
					continue;
				}

				$cache[ $group_key ] = array(
					'text'        => $text,
					'agent'       => sanitize_text_field( (string) ( $analysis['agent'] ?? '' ) ),
					'model'       => sanitize_text_field( (string) ( $analysis['model'] ?? '' ) ),
					'severity'    => sanitize_key( (string) ( $analysis['severity'] ?? '' ) ),
					'analyzed_at' => gmdate( 'c' ),
				);
				self::trim_cache( $cache );
				self::save_cache( $cache );
			}

			$updated = MyObserver_Network_Runtime_Bridge::apply_ai_explanation_group( $message, $file, $line, $text );
			if ( $updated > 0 ) {
				$applied++;
			}
		}

		return $applied;
	}

	/**
	 * Convert absolute file path to a safe prompt representation.
	 *
	 * @param string $file Absolute file path.
	 * @return string
	 */
	private static function file_for_prompt( $file ) {
		$file = (string) $file;
		$real = realpath( $file );
		if ( false === $real ) {
			return sanitize_text_field( $file );
		}

		$root = defined( 'ABSPATH' ) ? (string) ABSPATH : '';
		$root_real = $root ? realpath( $root ) : false;
		if ( false !== $root_real ) {
			$root_real = rtrim( str_replace( '\\', '/', (string) $root_real ), '/' ) . '/';
			$real_norm = str_replace( '\\', '/', (string) $real );
			if ( 0 === strpos( $real_norm, $root_real ) ) {
				return sanitize_text_field( ltrim( substr( $real_norm, strlen( $root_real ) ), '/' ) );
			}
		}

		return sanitize_text_field( basename( (string) $real ) );
	}

	/**
	 * Build a code frame around an error line for AI prompts.
	 *
	 * @param string $file Absolute file path.
	 * @param int    $line 1-based line number.
	 * @return string
	 */
	private static function code_frame_for_prompt( $file, $line ) {
		$line = intval( $line );
		if ( $line < 1 ) {
			return '';
		}

		$real = realpath( (string) $file );
		if ( false === $real ) {
			return '';
		}

		$root = defined( 'ABSPATH' ) ? (string) ABSPATH : '';
		$root_real = $root ? realpath( $root ) : false;
		if ( false === $root_real ) {
			return '';
		}

		$root_norm = rtrim( str_replace( '\\', '/', (string) $root_real ), '/' ) . '/';
		$real_norm = str_replace( '\\', '/', (string) $real );
		if ( 0 !== strpos( $real_norm, $root_norm ) ) {
			return '';
		}

		$rel = ltrim( substr( $real_norm, strlen( $root_norm ) ), '/' );
		if ( '' === $rel ) {
			return '';
		}

		// Avoid sensitive/config files and non-source directories.
		$deny_patterns = array(
			'/(^|\/)wp-config\.php$/i',
			'/(^|\/)\.env$/i',
			'/(^|\/)uploads\//i',
			'/(^|\/)wp-content\/cache\//i',
			'/(^|\/)vendor\//i',
		);
		foreach ( $deny_patterns as $pattern ) {
			if ( preg_match( $pattern, $rel ) ) {
				return '';
			}
		}

		$ext = strtolower( pathinfo( $rel, PATHINFO_EXTENSION ) );
		$allow_ext = array( 'php', 'inc', 'phtml', 'js', 'ts', 'tsx', 'jsx', 'css', 'scss', 'html', 'htm' );
		if ( '' !== $ext && ! in_array( $ext, $allow_ext, true ) ) {
			return '';
		}

		$before = 20;
		$after  = 20;
		$start_line = max( 1, $line - $before );
		$end_line   = $line + $after;
		$max_chars  = 4000;

		try {
			$file_obj = new SplFileObject( (string) $real );
		} catch ( Exception $e ) {
			unset( $e );
			return '';
		}

		$out_lines = array();
		$current = $start_line;
		$file_obj->seek( $start_line - 1 );
		while ( ! $file_obj->eof() && $current <= $end_line ) {
			$text = (string) $file_obj->current();
			$text = rtrim( $text, "\r\n" );
			$prefix = ( $current === $line ) ? '>>' : '  ';
			$out_lines[] = sprintf( '%s %5d | %s', $prefix, $current, $text );
			$file_obj->next();
			$current++;
		}

		$frame = self::redact_frame( implode( "\n", $out_lines ) );
		if ( strlen( $frame ) > $max_chars ) {
			$frame = substr( $frame, 0, $max_chars ) . "\n...[truncated]";
		}

		return "File: {$rel}\n" . $frame;
	}

	/**
	 * Redact likely secrets from code frames.
	 *
	 * @param string $text Code frame.
	 * @return string
	 */
	private static function redact_frame( $text ) {
		$text = (string) $text;

		$patterns = array(
			'/(password|passwd|pwd|token|api[_-]?key|secret)\s*[:=]\s*([\'"])[^\'"]*\\2/i' => '$1: "$2[REDACTED]$2"',
			'/(authorization|cookie)\s*[:=]\s*([\'"])[^\'"]*\\2/i' => '$1: "$2[REDACTED]$2"',
			'/(Bearer)\s+[A-Za-z0-9\\-\\._~\\+\\/]+=*/i' => '$1 [REDACTED]',
		);

		foreach ( $patterns as $pattern => $replace ) {
			$text = preg_replace( $pattern, $replace, $text );
		}

		return $text;
	}

	/**
	 * Fetch runtime error rows that need explanation.
	 *
	 * @param int $limit Rows to fetch.
	 * @return array<int, array<string, mixed>>
	 */
	private static function fetch_pending( $limit ) {
		if ( ! class_exists( 'MyObserver_Network_Runtime_Bridge' ) || ! MyObserver_Network_Runtime_Bridge::available() ) {
			return array();
		}

		if ( ! function_exists( 'myobrm_runtime_pending_errors' ) ) {
			return array();
		}

		$limit = max( 1, min( 500, intval( $limit ) ) );
		$rows  = myobrm_runtime_pending_errors( $limit );
		return is_array( $rows ) ? $rows : array();
	}

	/**
	 * Group rows by message+file+line signature.
	 *
	 * @param array $rows Rows.
	 * @return array<string, array<string, mixed>>
	 */
	private static function group_rows( $rows ) {
		$out = array();
		if ( ! is_array( $rows ) ) {
			return $out;
		}

		foreach ( $rows as $row ) {
			if ( ! is_array( $row ) ) {
				continue;
			}

			$message = (string) ( $row['message'] ?? '' );
			$file    = (string) ( $row['file'] ?? '' );
			$line    = intval( $row['line'] ?? 0 );
			if ( '' === trim( $message ) || '' === trim( $file ) || $line < 1 ) {
				continue;
			}

			$key = 'err_' . md5( $message . '|' . $file . '|' . $line );
			if ( ! isset( $out[ $key ] ) ) {
				$out[ $key ] = array(
					'message' => $message,
					'file'    => $file,
					'line'    => $line,
					'example' => $row,
				);
			}
		}

		return $out;
	}

	/**
	 * Convert structured analysis to runtime ai_explanation text.
	 *
	 * @param array $analysis Analysis meta.
	 * @return string
	 */
	private static function analysis_to_text( $analysis ) {
		if ( ! is_array( $analysis ) ) {
			return '';
		}

		$agent = sanitize_text_field( (string) ( $analysis['agent'] ?? '' ) );
		$model = sanitize_text_field( (string) ( $analysis['model'] ?? '' ) );
		$summary = sanitize_text_field( (string) ( $analysis['summary'] ?? '' ) );
		$reason  = sanitize_text_field( (string) ( $analysis['reason'] ?? '' ) );
		$severity = sanitize_key( (string) ( $analysis['severity'] ?? '' ) );

		$parts = array();
		if ( '' !== $agent || '' !== $model ) {
			$label = trim( implode( ' ', array_filter( array( $agent ? 'Agent: ' . $agent : '', $model ? 'Model: ' . $model : '' ) ) ) );
			if ( '' !== $label ) {
				$parts[] = $label;
			}
		}
		if ( '' !== $summary ) {
			$parts[] = $summary;
		}
		if ( '' !== $reason ) {
			$parts[] = $reason;
		}
		if ( '' !== $severity ) {
			$parts[] = 'Severity: ' . $severity;
		}

		$text = trim( implode( "\n\n", $parts ) );
		return $text;
	}

	/**
	 * Load runtime error cache map.
	 *
	 * @return array
	 */
	private static function load_cache() {
		$file = self::cache_file();
		if ( '' === $file || ! file_exists( $file ) ) {
			return array();
		}

		$raw = file_get_contents( $file );
		$decoded = json_decode( (string) $raw, true );
		return is_array( $decoded ) ? $decoded : array();
	}

	/**
	 * Save runtime error cache map.
	 *
	 * @param array $cache Cache.
	 * @return void
	 */
	private static function save_cache( $cache ) {
		$file = self::cache_file();
		if ( '' === $file ) {
			return;
		}

		file_put_contents( $file, wp_json_encode( $cache ), LOCK_EX );
	}

	/**
	 * Cache file path.
	 *
	 * @return string
	 */
	private static function cache_file() {
		$upload = wp_upload_dir();
		if ( empty( $upload['basedir'] ) ) {
			return '';
		}

		$dir = trailingslashit( $upload['basedir'] ) . 'myobserver-network';
		if ( ! file_exists( $dir ) ) {
			wp_mkdir_p( $dir );
		}

		return trailingslashit( $dir ) . self::CACHE_FILE;
	}

	/**
	 * Trim cache to size.
	 *
	 * @param array $cache Cache map (by reference).
	 * @return void
	 */
	private static function trim_cache( &$cache ) {
		if ( ! is_array( $cache ) ) {
			$cache = array();
			return;
		}
		if ( count( $cache ) <= self::KEEP_ROWS ) {
			return;
		}

		uasort(
			$cache,
			function ( $a, $b ) {
				$at = strtotime( (string) ( is_array( $a ) ? ( $a['analyzed_at'] ?? '' ) : '' ) );
				$bt = strtotime( (string) ( is_array( $b ) ? ( $b['analyzed_at'] ?? '' ) : '' ) );
				return $at <=> $bt;
			}
		);
		$cache = array_slice( $cache, -1 * self::KEEP_ROWS, null, true );
	}
}
