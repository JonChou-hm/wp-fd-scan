<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Neuroon_Conversion_Logger {

	public static function log( $message, $context = array(), $level = 'info' ) {
		if ( ! in_array( $level, array( 'error', 'warning', 'info', 'debug' ), true ) ) {
			$level = 'info';
		}

		$entries   = get_option( Neuroon_Conversion_Tracking::OPTION_LOG, array() );
		$entries[] = array(
			'time' => current_time( 'mysql', true ),
			'msg'  => $message,
			'ctx'  => $context,
		);

		if ( count( $entries ) > Neuroon_Conversion_Tracking::LOG_MAX_ENTRIES ) {
			$entries = array_slice( $entries, -Neuroon_Conversion_Tracking::LOG_MAX_ENTRIES );
		}

		update_option( Neuroon_Conversion_Tracking::OPTION_LOG, $entries, false );

		if ( function_exists( 'wc_get_logger' ) ) {
			$log_message = $message;
			if ( ! empty( $context ) ) {
				$log_message .= ' | ' . wp_json_encode( $context );
			}
			wc_get_logger()->{$level}( $log_message, array( 'source' => 'neuroon-conversions' ) );
		}

		if ( defined( 'WP_DEBUG' ) && WP_DEBUG ) {
			// phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log -- Guarded by WP_DEBUG, used by debug-only logger
			error_log( sprintf( 'Neuroon Conversion Tracking: %s %s', $message, wp_json_encode( $context ) ) );
		}
	}

	public static function debug( $message, $context = array() ) {
		if ( ! get_option( 'neuroon_debug_mode', false ) ) {
			return;
		}
		$entries   = get_option( Neuroon_Conversion_Tracking::OPTION_LOG, array() );
		$entries[] = array(
			'time' => current_time( 'mysql', true ),
			'msg'  => '[DEBUG] ' . $message,
			'ctx'  => $context,
		);
		if ( count( $entries ) > Neuroon_Conversion_Tracking::LOG_MAX_ENTRIES ) {
			$entries = array_slice( $entries, -Neuroon_Conversion_Tracking::LOG_MAX_ENTRIES );
		}
		update_option( Neuroon_Conversion_Tracking::OPTION_LOG, $entries, false );

		if ( function_exists( 'wc_get_logger' ) ) {
			$log_message = $message;
			if ( ! empty( $context ) ) {
				$log_message .= ' | ' . wp_json_encode( $context );
			}
			wc_get_logger()->debug( $log_message, array( 'source' => 'neuroon-conversions' ) );
		}
	}

	public static function activity( $event_type, $message, $context, $level ) {
		if ( file_exists( NEUROON_PLUGIN_DIR . 'includes/class-neuroon-activity-logger.php' ) ) {
			require_once NEUROON_PLUGIN_DIR . 'includes/class-neuroon-activity-logger.php';
			Neuroon_Activity_Logger::log( $event_type, $message, $context, $level );
		}
	}
}
