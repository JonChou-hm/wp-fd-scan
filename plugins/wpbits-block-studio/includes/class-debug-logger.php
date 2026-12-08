<?php
/**
 * Centralized debug logging helper.
 *
 * Wraps error_log() behind a WP_DEBUG check with phpcs:ignore annotation
 * to satisfy WordPress Plugin Check requirements.
 *
 * @package WPBitsBlockStudio
 */

namespace WPBitsBlockStudio;

// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Debug_Logger class.
 *
 * Provides a static log() method that wraps error_log() behind a WP_DEBUG check.
 *
 * @since 1.0.0
 */
class Debug_Logger {

	/**
	 * Log a debug message via error_log() when WP_DEBUG is enabled.
	 *
	 * @param string $message The message to log.
	 * @param bool   $force   If true, bypass the WP_DEBUG check (for audit/critical logging).
	 */
	public static function log( $message, $force = false ) {
		if ( $force || ( defined( 'WP_DEBUG' ) && WP_DEBUG ) ) {
			// phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log -- Intentional debug logging behind WP_DEBUG check.
			error_log( $message );
		}
	}
}
