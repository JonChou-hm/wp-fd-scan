<?php
/**
 * Writes plugin messages to the PHP error log.
 *
 * @package ADAComply_PDF_Connector
 */

defined( 'ABSPATH' ) || exit;

/**
 * Small logger. Never logs secrets, API keys, or PDF content.
 */
final class ADAComply_Logger {

	/**
	 * Log an expected fallback. Written only when WP_DEBUG is on.
	 *
	 * @param string $message Message.
	 */
	public static function debug( $message ) {
		if ( defined( 'WP_DEBUG' ) && WP_DEBUG ) {
			self::write( 'debug', $message );
		}
	}

	/**
	 * Log a normal event.
	 *
	 * @param string $message Message.
	 */
	public static function info( $message ) {
		self::write( 'info', $message );
	}

	/**
	 * Log a recoverable problem.
	 *
	 * @param string $message Message.
	 */
	public static function warning( $message ) {
		self::write( 'warning', $message );
	}

	/**
	 * Log a real failure.
	 *
	 * @param string $message Message.
	 */
	public static function error( $message ) {
		self::write( 'error', $message );
	}

	/**
	 * Write one line.
	 *
	 * @param string $level   Level name.
	 * @param string $message Message.
	 */
	private static function write( $level, $message ) {
		// phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log
		error_log( sprintf( '[ADAComply %s] %s', strtoupper( $level ), $message ) );
	}
}
