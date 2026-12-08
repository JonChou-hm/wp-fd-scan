<?php
/**
 * Plugin logger.
 *
 * @package Revenuza\RevenueAutomation
 */

namespace Revenuza\RevenueAutomation\Support;

defined( 'ABSPATH' ) || exit;

/**
 * Class Logger
 */
final class Logger {

	/**
	 * Log levels ordered by verbosity.
	 *
	 * @var array<string, int>
	 */
	private const LEVELS = array(
		'off'      => 0,
		'errors'   => 1,
		'standard' => 2,
		'debug'    => 3,
	);

	/**
	 * Write a log message when logging is enabled.
	 *
	 * @param string               $level   Log level.
	 * @param string               $message Message.
	 * @param array<string, mixed> $context Optional context.
	 * @return void
	 */
	public static function log( string $level, string $message, array $context = array() ): void {
		$configured_level = get_option( 'revenuza_logging_level', 'errors' );
		$configured_level = Helpers::sanitize_logging_level( $configured_level );

		if ( ! isset( self::LEVELS[ $level ], self::LEVELS[ $configured_level ] ) ) {
			return;
		}

		if ( self::LEVELS[ $level ] > self::LEVELS[ $configured_level ] ) {
			return;
		}

		$context = self::sanitize_context( $context );

		if ( ! empty( $context ) ) {
			$message .= ' ' . wp_json_encode( $context );
		}

		if ( function_exists( 'wc_get_logger' ) ) {
			$logger = wc_get_logger();
			$logger->log( $level, $message, array( 'source' => 'revenuza' ) );
			return;
		}

		// phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log -- fallback when WooCommerce logger is unavailable.
		error_log( '[Revenuza][' . strtoupper( $level ) . '] ' . $message );
	}

	/**
	 * Remove sensitive values from log context.
	 *
	 * @param array<string, mixed> $context Log context.
	 * @return array<string, mixed>
	 */
	private static function sanitize_context( array $context ): array {
		$sensitive_keys = array(
			'access_token',
			'token',
			'api_key',
			'secret',
			'password',
			'authorization',
		);

		foreach ( $context as $key => $value ) {
			$key_lower = strtolower( (string) $key );

			foreach ( $sensitive_keys as $sensitive_key ) {
				if ( false !== strpos( $key_lower, $sensitive_key ) ) {
					unset( $context[ $key ] );
					continue 2;
				}
			}
		}

		return $context;
	}
}
