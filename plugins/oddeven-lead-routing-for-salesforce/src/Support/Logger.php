<?php
/**
 * Structured logging.
 *
 * @package OddevenLeadRouting
 */

declare( strict_types = 1 );

namespace OddevenLeadRouting\Support;

use OddevenLeadRouting\Data\LogRepository;
use OddevenLeadRouting\Support\Redactor;

defined( 'ABSPATH' ) || exit;

/**
 * Writes structured log lines to the logs table.
 *
 * Levels follow the PSR-3 subset this plugin needs. Lines below the configured
 * minimum level are dropped before they reach the database.
 *
 * Log context is metadata, never a submission payload. Payload logging is a separate,
 * off by default feature that writes to the encrypted `payload_enc` column of the
 * submissions table. As a backstop, context keys that look like credentials are
 * redacted here before storage.
 */
final class Logger {

	/**
	 * Supported levels, ordered from least to most severe.
	 */
	public const LEVEL_DEBUG    = 'debug';
	public const LEVEL_INFO     = 'info';
	public const LEVEL_WARNING  = 'warning';
	public const LEVEL_ERROR    = 'error';
	public const LEVEL_CRITICAL = 'critical';

	/**
	 * Severity ranking used to apply the minimum level.
	 */
	private const SEVERITY = array(
		self::LEVEL_DEBUG    => 10,
		self::LEVEL_INFO     => 20,
		self::LEVEL_WARNING  => 30,
		self::LEVEL_ERROR    => 40,
		self::LEVEL_CRITICAL => 50,
	);

	/**
	 * Log store.
	 *
	 * @var LogRepository
	 */
	private $repository;

	/**
	 * Lines below this level are dropped.
	 *
	 * @var string
	 */
	private $minimum_level;

	/**
	 * Constructor.
	 *
	 * @param LogRepository $repository    Log store.
	 * @param string        $minimum_level Minimum level to record.
	 */
	public function __construct( LogRepository $repository, string $minimum_level = self::LEVEL_INFO ) {
		$this->repository    = $repository;
		$this->minimum_level = isset( self::SEVERITY[ $minimum_level ] ) ? $minimum_level : self::LEVEL_INFO;
	}

	/**
	 * Record a line.
	 *
	 * @param string               $level         One of the LEVEL_* constants.
	 * @param string               $message       Log message.
	 * @param array<string, mixed> $context       Structured metadata, never a payload.
	 * @param int|null             $submission_id Related submission, when there is one.
	 * @return void
	 */
	public function log( string $level, string $message, array $context = array(), ?int $submission_id = null ): void {
		if ( ! $this->should_log( $level ) ) {
			return;
		}

		$this->repository->insert(
			$level,
			Redactor::redact_text( $message ),
			Redactor::redact( $context ),
			$submission_id
		);
	}

	/**
	 * Record a debug line.
	 *
	 * @param string               $message       Log message.
	 * @param array<string, mixed> $context       Structured metadata.
	 * @param int|null             $submission_id Related submission.
	 * @return void
	 */
	public function debug( string $message, array $context = array(), ?int $submission_id = null ): void {
		$this->log( self::LEVEL_DEBUG, $message, $context, $submission_id );
	}

	/**
	 * Record an info line.
	 *
	 * @param string               $message       Log message.
	 * @param array<string, mixed> $context       Structured metadata.
	 * @param int|null             $submission_id Related submission.
	 * @return void
	 */
	public function info( string $message, array $context = array(), ?int $submission_id = null ): void {
		$this->log( self::LEVEL_INFO, $message, $context, $submission_id );
	}

	/**
	 * Record a warning line.
	 *
	 * @param string               $message       Log message.
	 * @param array<string, mixed> $context       Structured metadata.
	 * @param int|null             $submission_id Related submission.
	 * @return void
	 */
	public function warning( string $message, array $context = array(), ?int $submission_id = null ): void {
		$this->log( self::LEVEL_WARNING, $message, $context, $submission_id );
	}

	/**
	 * Record an error line.
	 *
	 * @param string               $message       Log message.
	 * @param array<string, mixed> $context       Structured metadata.
	 * @param int|null             $submission_id Related submission.
	 * @return void
	 */
	public function error( string $message, array $context = array(), ?int $submission_id = null ): void {
		$this->log( self::LEVEL_ERROR, $message, $context, $submission_id );
	}

	/**
	 * Record a critical line.
	 *
	 * @param string               $message       Log message.
	 * @param array<string, mixed> $context       Structured metadata.
	 * @param int|null             $submission_id Related submission.
	 * @return void
	 */
	public function critical( string $message, array $context = array(), ?int $submission_id = null ): void {
		$this->log( self::LEVEL_CRITICAL, $message, $context, $submission_id );
	}

	/**
	 * Minimum level currently applied.
	 *
	 * @return string
	 */
	public function get_minimum_level(): string {
		return $this->minimum_level;
	}

	/**
	 * Whether a line of this level is recorded.
	 *
	 * @param string $level Level to test.
	 * @return bool
	 */
	private function should_log( string $level ): bool {
		if ( ! isset( self::SEVERITY[ $level ] ) ) {
			return false;
		}

		return self::SEVERITY[ $level ] >= self::SEVERITY[ $this->minimum_level ];
	}
}
