<?php
/**
 * Debug logger for Batimo Connector.
 *
 * @package Batimo_Connector
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class Batimo_Logger
 */
class Batimo_Logger {

	/**
	 * Log file path.
	 *
	 * @var string
	 */
	private static $log_file = '';

	/**
	 * Max log file size in bytes (2 MB).
	 *
	 * @var int
	 */
	private static $max_size = 2097152;

	/**
	 * Check if debug mode is enabled.
	 *
	 * @return bool
	 */
	public static function is_enabled() {
		return '1' === get_option( 'batimo_debug_enabled', '0' );
	}

	/**
	 * Get the log file path.
	 *
	 * @return string
	 */
	public static function get_log_file() {
		if ( empty( self::$log_file ) ) {
			$upload_dir    = wp_upload_dir();
			$log_dir       = $upload_dir['basedir'] . '/batimo-logs';
			self::$log_file = $log_dir . '/debug.log';

			if ( ! file_exists( $log_dir ) ) {
				wp_mkdir_p( $log_dir );

				// Protect logs from public access.
				$htaccess = $log_dir . '/.htaccess';
				if ( ! file_exists( $htaccess ) ) {
					// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents
					file_put_contents( $htaccess, "Deny from all\n" );
				}

				$index = $log_dir . '/index.php';
				if ( ! file_exists( $index ) ) {
					// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents
					file_put_contents( $index, "<?php\n// Silence is golden.\n" );
				}
			}
		}

		return self::$log_file;
	}

	/**
	 * Write a log entry.
	 *
	 * @param string $level   Log level: info, warning, error, debug.
	 * @param string $context Source context (e.g. 'REST', 'API', 'Auth').
	 * @param string $message The log message.
	 * @param array  $data    Optional extra data to log.
	 */
	public static function log( $level, $context, $message, $data = array() ) {
		if ( ! self::is_enabled() ) {
			return;
		}

		$file = self::get_log_file();

		// Rotate if file exceeds max size.
		if ( file_exists( $file ) && filesize( $file ) > self::$max_size ) {
			$old = $file . '.old';
			if ( file_exists( $old ) ) {
				// phpcs:ignore WordPress.WP.AlternativeFunctions.unlink_unlink
				unlink( $old );
			}
			// phpcs:ignore WordPress.WP.AlternativeFunctions.rename_rename
			rename( $file, $old );
		}

		$timestamp = current_time( 'Y-m-d H:i:s' );
		$level     = strtoupper( $level );
		$context   = strtoupper( $context );

		$entry = "[{$timestamp}] [{$level}] [{$context}] {$message}";

		if ( ! empty( $data ) ) {
			$entry .= ' | ' . wp_json_encode( $data, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE );
		}

		$entry .= "\n";

		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents
		file_put_contents( $file, $entry, FILE_APPEND | LOCK_EX );
	}

	/**
	 * Shorthand: info level.
	 *
	 * @param string $context Source context.
	 * @param string $message The message.
	 * @param array  $data    Optional data.
	 */
	public static function info( $context, $message, $data = array() ) {
		self::log( 'info', $context, $message, $data );
	}

	/**
	 * Shorthand: error level.
	 *
	 * @param string $context Source context.
	 * @param string $message The message.
	 * @param array  $data    Optional data.
	 */
	public static function error( $context, $message, $data = array() ) {
		self::log( 'error', $context, $message, $data );
	}

	/**
	 * Shorthand: debug level.
	 *
	 * @param string $context Source context.
	 * @param string $message The message.
	 * @param array  $data    Optional data.
	 */
	public static function debug( $context, $message, $data = array() ) {
		self::log( 'debug', $context, $message, $data );
	}

	/**
	 * Shorthand: warning level.
	 *
	 * @param string $context Source context.
	 * @param string $message The message.
	 * @param array  $data    Optional data.
	 */
	public static function warning( $context, $message, $data = array() ) {
		self::log( 'warning', $context, $message, $data );
	}

	/**
	 * Read the log file contents (last N lines).
	 *
	 * @param int $lines Number of lines to return.
	 * @return string
	 */
	public static function read_log( $lines = 200 ) {
		$file = self::get_log_file();

		if ( ! file_exists( $file ) ) {
			return '';
		}

		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents
		$content = file_get_contents( $file );

		if ( empty( $content ) ) {
			return '';
		}

		$all_lines = explode( "\n", rtrim( $content, "\n" ) );
		$total     = count( $all_lines );

		if ( $total <= $lines ) {
			return $content;
		}

		return implode( "\n", array_slice( $all_lines, -$lines ) );
	}

	/**
	 * Clear the log file.
	 *
	 * @return bool
	 */
	public static function clear_log() {
		$file = self::get_log_file();

		if ( file_exists( $file ) ) {
			// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents
			file_put_contents( $file, '' );
		}

		// Also remove old rotated file.
		$old = $file . '.old';
		if ( file_exists( $old ) ) {
			// phpcs:ignore WordPress.WP.AlternativeFunctions.unlink_unlink
			unlink( $old );
		}

		return true;
	}

	/**
	 * Get log file size in human-readable format.
	 *
	 * @return string
	 */
	public static function get_log_size() {
		$file = self::get_log_file();

		if ( ! file_exists( $file ) ) {
			return '0 B';
		}

		return size_format( filesize( $file ) );
	}
}
