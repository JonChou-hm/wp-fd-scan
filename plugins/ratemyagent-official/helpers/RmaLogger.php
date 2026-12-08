<?php

namespace Rma\Helpers;

use Rma\Interfaces\LoggerInterface;

/**
 * Centralized logging for RateMyAgent plugin
 * Provides consistent error logging with context and debug mode support
 *
 * Implements LoggerInterface and supports both instance-based (for dependency injection)
 * and static usage (for backwards compatibility).
 *
 * @package Rma\Helpers
 * @since 1.0.0
 */
class RmaLogger implements LoggerInterface
{
	private static ?RmaLogger $instance = null;

	/**
	 * Get singleton instance
	 *
	 * @return RmaLogger
	 * @since 1.7.0
	 */
	public static function get_instance(): RmaLogger
	{
		if (self::$instance === null) {
			self::$instance = new self();
		}
		return self::$instance;
	}

	/**
	 * Log an error message (instance method)
	 *
	 * @param string $message Error message to log
	 * @param array  $context Additional context data
	 * @return void
	 * @since 1.7.0
	 */
	public function logError(string $message, array $context = []): void
	{
		$this->log('ERROR', $message, $context);
	}

	/**
	 * Log a warning message (instance method)
	 *
	 * @param string $message Warning message to log
	 * @param array  $context Additional context data
	 * @return void
	 * @since 1.7.0
	 */
	public function logWarning(string $message, array $context = []): void
	{
		$this->log('WARNING', $message, $context);
	}

	/**
	 * Log an info message (instance method)
	 *
	 * @param string $message Info message to log
	 * @param array  $context Additional context data
	 * @return void
	 * @since 1.7.0
	 */
	public function logInfo(string $message, array $context = []): void
	{
		$this->log('INFO', $message, $context);
	}

	/**
	 * Log a debug message (only when WP_DEBUG is enabled) (instance method)
	 *
	 * @param string $message Debug message to log
	 * @param array  $context Additional context data
	 * @return void
	 * @since 1.7.0
	 */
	public function logDebug(string $message, array $context = []): void
	{
		if (defined('WP_DEBUG') && WP_DEBUG) {
			$this->log('DEBUG', $message, $context);
		}
	}

	/**
	 * Log an exception with full stack trace (instance method)
	 *
	 * @param \Exception|\Throwable $exception Exception to log
	 * @param string                $message   Optional additional message
	 * @return void
	 * @since 1.7.0
	 */
	public function logException($exception, string $message = ''): void
	{
		$context = [
			'exception' => get_class($exception),
			'message'   => $exception->getMessage(),
			'file'      => $exception->getFile(),
			'line'      => $exception->getLine(),
		];

		if (defined('WP_DEBUG') && WP_DEBUG) {
			$context['trace'] = $exception->getTraceAsString();
		}

		$log_message = $message ? $message : 'Exception caught';
		$this->log('ERROR', $log_message, $context);
	}

	/**
	 * Internal logging method
	 *
	 * @param string $level   Log level (ERROR, WARNING, INFO, DEBUG)
	 * @param string $message Log message
	 * @param array  $context Additional context data
	 * @return void
	 * @since 1.7.0
	 */
	private function log(string $level, string $message, array $context = []): void
	{
		$timestamp    = current_time('Y-m-d H:i:s');
		$version      = defined('RMA_PLUGIN_VERSION') ? RMA_PLUGIN_VERSION : 'unknown';
		$context_json = !empty($context) ? ' ' . wp_json_encode($context) : '';

		$log_entry = sprintf(
			'[%s] [RMA Plugin v%s] [%s] %s%s',
			$timestamp,
			$version,
			$level,
			$message,
			$context_json
		);

		// Use WordPress error_log function
		// phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log
		error_log($log_entry);
	}

	/**
	 * Get user-safe error message
	 * Returns detailed message for admins, generic message for regular users
	 *
	 * @param string $admin_message   Message to show to administrators
	 * @param string $public_message  Message to show to public users (optional)
	 * @return string
	 * @since 1.0.0
	 */
	public static function get_safe_message(string $admin_message, string $public_message = ''): string
	{
		if (is_user_logged_in() && current_user_can('manage_options')) {
			return $admin_message;
		}

		return $public_message ? $public_message : __('An error occurred. Please contact the site administrator.', 'ratemyagent-official');
	}

	// ========================================================================
	// Static methods for backwards compatibility
	// These delegate to the singleton instance for dependency injection support
	// while maintaining the same static API that existing code uses
	// ========================================================================

	/**
	 * Static wrapper for error logging (backwards compatible)
	 *
	 * @param string $message Error message to log
	 * @param array  $context Additional context data
	 * @return void
	 * @since 1.0.0
	 */
	public static function error(string $message, array $context = []): void
	{
		self::get_instance()->logError($message, $context);
	}

	/**
	 * Static wrapper for warning logging (backwards compatible)
	 *
	 * @param string $message Warning message to log
	 * @param array  $context Additional context data
	 * @return void
	 * @since 1.0.0
	 */
	public static function warning(string $message, array $context = []): void
	{
		self::get_instance()->logWarning($message, $context);
	}

	/**
	 * Static wrapper for info logging (backwards compatible)
	 *
	 * @param string $message Info message to log
	 * @param array  $context Additional context data
	 * @return void
	 * @since 1.0.0
	 */
	public static function info(string $message, array $context = []): void
	{
		self::get_instance()->logInfo($message, $context);
	}

	/**
	 * Static wrapper for debug logging (backwards compatible)
	 *
	 * @param string $message Debug message to log
	 * @param array  $context Additional context data
	 * @return void
	 * @since 1.0.0
	 */
	public static function debug(string $message, array $context = []): void
	{
		self::get_instance()->logDebug($message, $context);
	}

	/**
	 * Static wrapper for exception logging (backwards compatible)
	 *
	 * @param \Exception|\Throwable $exception Exception to log
	 * @param string                $message   Optional additional message
	 * @return void
	 * @since 1.0.0
	 */
	public static function exception($exception, string $message = ''): void
	{
		self::get_instance()->logException($exception, $message);
	}
}
