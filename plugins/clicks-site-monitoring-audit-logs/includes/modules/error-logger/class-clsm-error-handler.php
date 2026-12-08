<?php
/**
 * PHP Error and Exception Handler.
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
 * Class CLSM_Error_Handler
 *
 * Catches errors, warnings, notices, fatals, and uncaught exceptions.
 */
class CLSM_Error_Handler {

	/**
	 * Singleton instance.
	 *
	 * @var CLSM_Error_Handler|null
	 */
	private static $instance = null;

	/**
	 * Get the singleton instance and register handlers.
	 *
	 * @return CLSM_Error_Handler
	 */
	public static function get_instance() {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}
		return self::$instance;
	}

	/**
	 * Constructor. Registers PHP error/exception handlers.
	 */
	private function __construct() {
		// phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_set_error_handler
		set_error_handler( array( $this, 'handle_error' ) );
		set_exception_handler( array( $this, 'handle_exception' ) );
		register_shutdown_function( array( $this, 'handle_shutdown' ) );
	}

	/**
	 * Standard PHP Error Handler.
	 *
	 * @param int    $errno
	 * @param string $errstr
	 * @param string $errfile
	 * @param int    $errline
	 * @return bool Always returns false to allow standard PHP handler/logs to continue.
	 */
	public function handle_error( $errno, $errstr, $errfile, $errline ) {
		// Respect current error reporting bitmask (e.g. when silenced by @ operator)
		$current_error_mask = (int) ini_get( 'error_reporting' );
		if ( ! ( $current_error_mask & $errno ) ) {
			return false;
		}

		$level = $this->map_error_level( $errno );

		// Skip minor deprecation notices or notices if not desired?
		// We'll log them all, but let deduplication handle it.
		CLSM_Error_Logger::log( $level, $errstr, $errfile, $errline );

		return false;
	}

	/**
	 * Uncaught Exception Handler.
	 *
	 * @param Throwable|Exception $exception
	 */
	public function handle_exception( $exception ) {
		$message = $exception->getMessage();
		$file    = $exception->getFile();
		$line    = $exception->getLine();
		$trace   = $exception->getTraceAsString();

		CLSM_Error_Logger::log( 'exception', $message, $file, $line, $trace );

		// Trigger alert for exceptions
		CLSM_Alert_Manager::trigger_alert(
			'php_fatal',
			sprintf(
				/* translators: 1: Exception message, 2: File path, 3: Line number */
				__( 'Uncaught Exception: %1$s in %2$s on line %3$s', 'clicks-site-monitoring-audit-logs' ),
				$message,
				$file,
				$line
			),
			array(
				'level'   => 'exception',
				'message' => $message,
				'file'    => $file,
				'line'    => $line,
			)
		);
	}

	/**
	 * Shutdown handler to catch Fatal Errors and correlate them to running crons.
	 */
	public function handle_shutdown() {
		$error = error_get_last();
		if ( $error && $this->is_fatal( $error['type'] ) ) {
			$message = $error['message'];
			$file    = $error['file'];
			$line    = $error['line'];

			CLSM_Error_Logger::log( 'fatal', $message, $file, $line );

			// 1. Mark any active cron runs as failed
			if ( ! empty( CLSM_Cron_Monitor::$active_runs ) ) {
				foreach ( CLSM_Cron_Monitor::$active_runs as $hook => $log_id ) {
					CLSM_Cron_Logger::log_finish(
						$log_id,
						0, // Can't easily compute exact duration now
						'failed',
						sprintf(
							/* translators: 1: Fatal message, 2: File path, 3: Line number */
							__( 'Terminated due to PHP Fatal Error: %1$s in %2$s on line %3$s', 'clicks-site-monitoring-audit-logs' ),
							$message,
							$file,
							$line
						)
					);

					// Trigger cron failure alert
					CLSM_Alert_Manager::trigger_alert(
						'cron_failed',
						sprintf(
							/* translators: 1: Cron hook, 2: Fatal message */
							__( 'Cron job "%1$s" failed due to fatal error: %2$s', 'clicks-site-monitoring-audit-logs' ),
							$hook,
							$message
						),
						array(
							'hook_name'     => $hook,
							'error_message' => $message,
						)
					);
				}
				// Clear active runs
				CLSM_Cron_Monitor::$active_runs = array();
			}

			// 2. Trigger PHP Fatal alert
			CLSM_Alert_Manager::trigger_alert(
				'php_fatal',
				sprintf(
					/* translators: 1: Fatal message, 2: File path, 3: Line number */
					__( 'PHP Fatal Error: %1$s in %2$s on line %3$s', 'clicks-site-monitoring-audit-logs' ),
					$message,
					$file,
					$line
				),
				array(
					'level'   => 'fatal',
					'message' => $message,
					'file'    => $file,
					'line'    => $line,
				)
			);
		}
	}

	/**
	 * Map E_* error integers to string levels.
	 *
	 * @param int $errno
	 * @return string
	 */
	private function map_error_level( $errno ) {
		switch ( $errno ) {
			case E_ERROR:
			case E_CORE_ERROR:
			case E_COMPILE_ERROR:
			case E_USER_ERROR:
				return 'fatal';
			case E_WARNING:
			case E_CORE_WARNING:
			case E_COMPILE_WARNING:
			case E_USER_WARNING:
				return 'warning';
			case E_NOTICE:
			case E_USER_NOTICE:
				return 'notice';
			case E_DEPRECATED:
			case E_USER_DEPRECATED:
				return 'deprecated';
			default:
				return 'warning';
		}
	}

	/**
	 * Check if error type is fatal.
	 *
	 * @param int $type
	 * @return bool
	 */
	private function is_fatal( $type ) {
		return in_array(
			$type,
			array(
				E_ERROR,
				E_PARSE,
				E_CORE_ERROR,
				E_COMPILE_ERROR,
				E_USER_ERROR,
				E_RECOVERABLE_ERROR,
			),
			true
		);
	}
}



