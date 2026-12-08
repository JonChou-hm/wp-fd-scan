<?php
/**
 * PHP Error log repository.
 *
 * @link       https://clicks.com.pk/clicks-site-monitoring-audit-logs
 * @since      1.0.0
 * @package    Clicks_Site_Monitoring_And_Audit_Logs\Modules\Error_Logger
 */

// If this file is called directly, abort.
if ( ! defined( 'WPINC' ) ) {
	die;
}

/**
 * Class CLSM_Error_Logger
 *
 * Persists, deduplicates, and attributes errors.
 */
class CLSM_Error_Logger {

	/**
	 * Log a PHP error/exception.
	 *
	 * @param string $level            notice, warning, deprecated, fatal, exception
	 * @param string $message          Error message.
	 * @param string $file             File path where the error occurred.
	 * @param int    $line             Line number.
	 * @param string $stack_trace      Optional stack trace.
	 * @return int|bool Log ID or false on failure.
	 */
	public static function log( $level, $message, $file, $line, $stack_trace = '' ) {
		global $wpdb;

		$table_name = $wpdb->prefix . 'clsm_error_log';

		// Clean up stack trace if not provided
		if ( empty( $stack_trace ) && function_exists( 'wp_debug_backtrace_summary' ) ) {
			// Basic summary of trace if possible, or leave it empty for light errors.
			if ( in_array( $level, array( 'fatal', 'exception' ), true ) ) {
				$stack_trace = self::generate_backtrace();
			}
		}

		$source_component = self::attribute_component( $file );
		$now              = current_time( 'mysql', 1 ); // UTC mysql time

		// Truncate long messages/files to fit table sizes
		$message = substr( $message, 0, 5000 );
		$file    = substr( $file, 0, 500 );

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$existing_row = $wpdb->get_row(
			// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter
			$wpdb->prepare(
				"SELECT id, occurrence_count FROM " . esc_sql( $table_name ) . " WHERE level = %s AND file = %s AND line = %d AND message = %s LIMIT 1",
				$level,
				$file,
				$line,
				$message
			)
		);

		if ( $existing_row ) {
			// Update count and last_seen
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
			$updated = $wpdb->update(
				$table_name,
				array(
					'occurrence_count' => $existing_row->occurrence_count + 1,
					'last_seen'        => $now,
				),
				array( 'id' => $existing_row->id ),
				array( '%d', '%s' ),
				array( '%d' )
			);

			if ( $updated !== false ) {
				return $existing_row->id;
			}
		} else {
			// Insert new record
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
			$inserted = $wpdb->insert(
				$table_name,
				array(
					'level'            => $level,
					'message'          => $message,
					'file'             => $file,
					'line'             => $line,
					'source_component' => $source_component,
					'stack_trace'      => $stack_trace ? $stack_trace : null,
					'occurrence_count' => 1,
					'first_seen'       => $now,
					'last_seen'        => $now,
				),
				array( '%s', '%s', '%s', '%d', '%s', '%s', '%d', '%s', '%s' )
			);

			if ( $inserted ) {
				return $wpdb->insert_id;
			}
		}

		return false;
	}

	/**
	 * Attribute error source component.
	 *
	 * @param string $file File path.
	 * @return string core, plugin:slug, theme:slug, or unknown.
	 */
	public static function attribute_component( $file ) {
		$normalized_file = wp_normalize_path( $file );
		$plugins_dir     = wp_normalize_path( WP_PLUGIN_DIR );
		$themes_dir      = wp_normalize_path( get_theme_root() );
		$abspath         = wp_normalize_path( ABSPATH );

		if ( strpos( $normalized_file, $plugins_dir ) === 0 ) {
			$relative = str_replace( $plugins_dir . '/', '', $normalized_file );
			$parts    = explode( '/', $relative );
			$slug     = isset( $parts[0] ) ? $parts[0] : 'unknown';
			return 'plugin:' . $slug;
		}

		if ( strpos( $normalized_file, $themes_dir ) === 0 ) {
			$relative = str_replace( $themes_dir . '/', '', $normalized_file );
			$parts    = explode( '/', $relative );
			$slug     = isset( $parts[0] ) ? $parts[0] : 'unknown';
			return 'theme:' . $slug;
		}

		if ( strpos( $normalized_file, $abspath ) === 0 ) {
			return 'core';
		}

		return 'unknown';
	}

	/**
	 * Generate simple stack trace for fatal errors.
	 *
	 * @return string
	 */
	private static function generate_backtrace() {
		$trace  = debug_backtrace( DEBUG_BACKTRACE_IGNORE_ARGS ); // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_debug_backtrace
		$output = '';
		$index  = 0;

		foreach ( $trace as $step ) {
			// Skip the error handler steps in stack trace
			if ( isset( $step['class'] ) && in_array( $step['class'], array( 'CLSM_Error_Handler', 'CLSM_Error_Logger' ), true ) ) {
				continue;
			}

			$file = isset( $step['file'] ) ? $step['file'] : 'unknown_file';
			$line = isset( $step['line'] ) ? $step['line'] : '0';
			$func = isset( $step['function'] ) ? $step['function'] : 'unknown_function';
			$class = isset( $step['class'] ) ? $step['class'] : '';
			$type = isset( $step['type'] ) ? $step['type'] : '';

			$output .= sprintf( "#%d %s on line %s: %s%s%s()\n", $index, $file, $line, $class, $type, $func );
			$index++;
		}

		return $output;
	}
}



