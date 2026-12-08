<?php
/**
 * Logger Interface
 *
 * Defines the logging contract.
 *
 * @package JetpackSocialPostCustomizer
 * @since   3.0.0
 */

declare(strict_types=1);

namespace JetpackSocialPostCustomizer\Contracts;

defined( 'ABSPATH' ) || exit;

/**
 * Logger Interface.
 */
interface LoggerInterface {
  
  /**
     * Emergency level.
     */
  public const EMERGENCY = 'emergency';
  
  /**
     * Alert level.
     */
  public const ALERT = 'alert';
  
  /**
     * Critical level.
     */
  public const CRITICAL = 'critical';
  
  /**
     * Error level.
     */
  public const ERROR = 'error';
  
  /**
     * Warning level.
     */
  public const WARNING = 'warning';
  
  /**
     * Notice level.
     */
  public const NOTICE = 'notice';
  
  /**
     * Info level.
     */
  public const INFO = 'info';
  
  /**
     * Debug level.
     */
  public const DEBUG = 'debug';
  
  /**
     * Write a log entry.
     *
     * @param string              $level   Log level.
     * @param string              $message Log message.
     * @param array<string,mixed> $context Context data.
     *
     * @return bool
     */
  public function log(
  string $level,
  string $message,
  array $context = array()
  ): bool;
  
  /**
     * Get log entries.
     *
     * @param int $limit Maximum number of logs.
     *
     * @return array<int,array<string,mixed>>
     */
  public function getLogs(
  int $limit = 100
  ): array;
  
  /**
     * Get logs by level.
     *
     * @param string $level Log level.
     *
     * @return array<int,array<string,mixed>>
     */
  public function getLogsByLevel(
  string $level
  ): array;
  
  /**
     * Clear all logs.
     *
     * @return bool
     */
  public function clear(): bool;
  
  /**
     * Export logs.
     *
     * @param string $format Export format.
     *
     * @return string
     */
  public function export(
  string $format = 'json'
  ): string;
  
  /**
     * Get current log count.
     *
     * @return int
     */
  public function count(): int;
  
  /**
     * Determine whether logging is enabled.
     *
     * @return bool
     */
  public function isEnabled(): bool;
  
  /**
     * Enable logging.
     *
     * @return void
     */
  public function enable(): void;
  
  /**
     * Disable logging.
     *
     * @return void
     */
  public function disable(): void;
}