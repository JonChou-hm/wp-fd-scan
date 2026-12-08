<?php
/**
 * Logger contract.
 *
 * @package Hosturia\Builder
 */

declare(strict_types=1);

namespace Hosturia\Builder\Contracts;

defined( 'ABSPATH' ) || exit;

/**
 * The one shared logger used by every class.
 */
interface LoggerInterface {

	/**
	 * Something failed. Always recorded.
	 *
	 * @param string               $message Message without secrets or paths.
	 * @param array<string, mixed> $context Extra data (written only in debug mode).
	 */
	public function error( string $message, array $context = array() ): void;

	/**
	 * Something unexpected that did not fail. Recorded in debug mode.
	 *
	 * @param string               $message Message.
	 * @param array<string, mixed> $context Extra data.
	 */
	public function warning( string $message, array $context = array() ): void;

	/**
	 * Important action, for example a document save. Recorded in debug mode.
	 *
	 * @param string               $message Message.
	 * @param array<string, mixed> $context Extra data.
	 */
	public function info( string $message, array $context = array() ): void;
}
