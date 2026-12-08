<?php
/**
 * Small capped error log plus WooCommerce logger passthrough.
 *
 * @package DisputeGuard\WooCommerce
 */

namespace DisputeGuard\WooCommerce;

defined( 'ABSPATH' ) || exit;

/**
 * Logs to WooCommerce → Status → Logs (source "disputeguard") and keeps the most recent
 * warnings/errors in a non-autoloaded option for display on the settings page.
 */
class Logger {

	const OPTION      = 'disputeguard_log';
	const MAX_ENTRIES = 50;

	/**
	 * Log an error (shown on the settings page).
	 *
	 * @param string               $message Message.
	 * @param array<string, mixed> $context Context (secrets are redacted).
	 */
	public function error( string $message, array $context = array() ): void {
		$this->log( 'error', $message, $context );
	}

	/**
	 * Log a warning (shown on the settings page).
	 *
	 * @param string               $message Message.
	 * @param array<string, mixed> $context Context.
	 */
	public function warning( string $message, array $context = array() ): void {
		$this->log( 'warning', $message, $context );
	}

	/**
	 * Log a warning to the WooCommerce log only (not the settings page option).
	 *
	 * @param string               $message Message.
	 * @param array<string, mixed> $context Context.
	 */
	public function warning_wc_only( string $message, array $context = array() ): void {
		if ( function_exists( 'wc_get_logger' ) ) {
			$context           = self::redact( $context );
			$context['source'] = Config::LOG_SOURCE;
			wc_get_logger()->log( 'warning', $message, $context );
		}
	}

	/**
	 * Log an informational message (WooCommerce log only).
	 *
	 * @param string               $message Message.
	 * @param array<string, mixed> $context Context.
	 */
	public function info( string $message, array $context = array() ): void {
		$this->log( 'info', $message, $context );
	}

	/**
	 * Write a log entry.
	 *
	 * @param string               $level   error|warning|info.
	 * @param string               $message Message.
	 * @param array<string, mixed> $context Context.
	 */
	public function log( string $level, string $message, array $context = array() ): void {
		$context = self::redact( $context );

		if ( function_exists( 'wc_get_logger' ) ) {
			$wc_context           = $context;
			$wc_context['source'] = Config::LOG_SOURCE;
			wc_get_logger()->log( $level, $message, $wc_context );
		}

		if ( 'info' === $level ) {
			return;
		}

		$entries = $this->entries();
		array_unshift(
			$entries,
			array(
				'time'    => time(),
				'level'   => $level,
				'message' => $message,
				'context' => $context,
			)
		);

		Settings::update_private_option( self::OPTION, array_slice( $entries, 0, self::MAX_ENTRIES ) );
	}

	/**
	 * Recent warnings/errors, newest first.
	 *
	 * @return array<int, array<string, mixed>>
	 */
	public function entries(): array {
		$entries = get_option( self::OPTION, array() );
		return is_array( $entries ) ? array_values( $entries ) : array();
	}

	/**
	 * Clear the capped log.
	 */
	public function clear(): void {
		delete_option( self::OPTION );
	}

	/**
	 * Remove anything that looks like a credential from log context.
	 *
	 * @param array<string, mixed> $context Context.
	 * @return array<string, mixed>
	 */
	public static function redact( array $context ): array {
		foreach ( $context as $key => $value ) {
			if ( is_array( $value ) ) {
				$context[ $key ] = self::redact( $value );
				continue;
			}
			if ( is_string( $key ) && preg_match( '/token|secret|authorization|password|signature/i', $key ) ) {
				$context[ $key ] = '[redacted]';
				continue;
			}
			if ( is_string( $value ) ) {
				$context[ $key ] = preg_replace( '/\b(dg_(?:live|test)_|whsec_)[A-Za-z0-9]+/', '$1[redacted]', $value );
			}
		}
		return $context;
	}
}
