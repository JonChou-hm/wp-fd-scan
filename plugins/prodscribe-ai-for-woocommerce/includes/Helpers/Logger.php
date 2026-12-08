<?php
namespace ProdScribe_AI\Helpers;

/**
 * Class Logger
 *
 * Helper class for logging.
 */
class Logger {

	/**
	 * Log message.
	 *
	 * @param string $message Message to log.
	 * @param string $level   Log level (info, error, debug).
	 */
	public static function log( $message, $level = 'info' ) {
		if ( defined( 'WP_DEBUG' ) && WP_DEBUG ) {
			// error_log( sprintf( '[AI Product Des Generator] [%s]: %s', strtoupper( $level ), $message ) );
		}
	}
}
