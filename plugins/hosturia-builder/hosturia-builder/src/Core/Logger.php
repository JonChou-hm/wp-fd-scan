<?php
/**
 * The shared logger.
 *
 * @package Hosturia\Builder
 */

declare(strict_types=1);

namespace Hosturia\Builder\Core;

use Hosturia\Builder\Contracts\LoggerInterface;
use Hosturia\Builder\Data\SettingsRepository;

defined( 'ABSPATH' ) || exit;

/**
 * One logger for the whole plugin. In debug mode (setting or the
 * HOSTURIA_BUILDER_DEBUG constant, off by default) every message goes to PHP's
 * error log (WordPress's debug.log when WP_DEBUG_LOG is on). Outside debug
 * mode only errors are recorded, as one short line without context, and only
 * when WordPress debugging (WP_DEBUG) is on. The plugin writes no log files.
 */
final class Logger implements LoggerInterface {

	/**
	 * Option of the log file name used by versions before 1.5.0 (removed on uninstall).
	 */
	public const OPTION_FILE_KEY = 'hosturia_builder_log_key';

	/**
	 * Constructor.
	 *
	 * @param SettingsRepository $settings Settings (for the debug flag).
	 */
	public function __construct(
		private readonly SettingsRepository $settings
	) {}

	/**
	 * Whether debug mode is on (setting or HOSTURIA_BUILDER_DEBUG constant).
	 */
	public function is_debug(): bool {
		return HOSTURIA_BUILDER_DEBUG || (bool) $this->settings->get( 'debug' );
	}

	/**
	 * {@inheritDoc}
	 *
	 * @param string               $message Message.
	 * @param array<string, mixed> $context Context.
	 */
	public function error( string $message, array $context = array() ): void {
		if ( $this->is_debug() ) {
			$this->write( 'ERROR', $message, $context );
			return;
		}

		if ( defined( 'WP_DEBUG' ) && WP_DEBUG ) {
			$this->write( 'ERROR', $message, array() );
		}
	}

	/**
	 * {@inheritDoc}
	 *
	 * @param string               $message Message.
	 * @param array<string, mixed> $context Context.
	 */
	public function warning( string $message, array $context = array() ): void {
		if ( $this->is_debug() ) {
			$this->write( 'WARNING', $message, $context );
		}
	}

	/**
	 * {@inheritDoc}
	 *
	 * @param string               $message Message.
	 * @param array<string, mixed> $context Context.
	 */
	public function info( string $message, array $context = array() ): void {
		if ( $this->is_debug() ) {
			$this->write( 'INFO', $message, $context );
		}
	}

	/**
	 * One line in PHP's error log.
	 *
	 * @param string               $level   Level label.
	 * @param string               $message Message.
	 * @param array<string, mixed> $context Extra data.
	 */
	private function write( string $level, string $message, array $context ): void {
		// phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log -- Debug mode or WP_DEBUG only.
		error_log( '[Hosturia Builder] ' . $level . ': ' . $message . ( array() === $context ? '' : ' ' . wp_json_encode( $context ) ) );
	}
}
