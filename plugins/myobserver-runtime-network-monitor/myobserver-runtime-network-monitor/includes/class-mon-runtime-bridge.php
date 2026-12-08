<?php
/**
 * Optional bridge to MyObserver Runtime Error Monitor plugin (no direct DB access).
 *
 * This keeps MyObserver Network production-safe and plugin-check friendly while still
 * enriching AI when the Runtime plugin is installed and exposes helper functions.
 *
 * @package MyObserverNetwork
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class MyObserver_Network_Runtime_Bridge {
	/**
	 * Whether runtime bridge functions are available.
	 *
	 * @return bool
	 */
	public static function available() {
		return function_exists( 'myobrm_runtime_errors_for_trace' ) || function_exists( 'myobrm_apply_ai_explanation_group' ) || function_exists( 'myobrm_runtime_pending_errors' );
	}

	/**
	 * Get recent runtime errors for a trace id.
	 *
	 * @param string $trace_id Trace id.
	 * @param int    $limit    Max rows.
	 * @return array<int, array<string, mixed>>
	 */
	public static function errors_for_trace( $trace_id, $limit = 3 ) {
		$trace_id = sanitize_text_field( (string) $trace_id );
		$limit    = max( 1, min( 10, intval( $limit ) ) );

		if ( '' === $trace_id || ! function_exists( 'myobrm_runtime_errors_for_trace' ) ) {
			return array();
		}

		$rows = myobrm_runtime_errors_for_trace( $trace_id, $limit );
		if ( ! is_array( $rows ) ) {
			return array();
		}

		$out = array();
		foreach ( $rows as $row ) {
			if ( ! is_array( $row ) ) {
				continue;
			}

			$out[] = array(
				'time'        => sanitize_text_field( (string) ( $row['time'] ?? '' ) ),
				'level'       => sanitize_text_field( (string) ( $row['level'] ?? '' ) ),
				'message'     => sanitize_text_field( (string) ( $row['message'] ?? '' ) ),
				'file'        => sanitize_text_field( (string) ( $row['file'] ?? '' ) ),
				'line'        => intval( $row['line'] ?? 0 ),
				'request_uri' => sanitize_text_field( (string) ( $row['request_uri'] ?? '' ) ),
			);
		}

		return $out;
	}

	/**
	 * Apply AI explanation text to all matching runtime errors.
	 *
	 * @param string $message Error message.
	 * @param string $file    Error file.
	 * @param int    $line    Error line.
	 * @param string $text    Explanation text.
	 * @return int Rows updated.
	 */
	public static function apply_ai_explanation_group( $message, $file, $line, $text ) {
		if ( ! function_exists( 'myobrm_apply_ai_explanation_group' ) ) {
			return 0;
		}

		return intval(
			myobrm_apply_ai_explanation_group(
				(string) $message,
				(string) $file,
				intval( $line ),
				(string) $text
			)
		);
	}
}

