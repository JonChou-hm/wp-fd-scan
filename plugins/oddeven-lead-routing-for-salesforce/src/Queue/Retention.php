<?php
/**
 * Retention sweep.
 *
 * @package OddevenLeadRouting
 */

declare( strict_types = 1 );

namespace OddevenLeadRouting\Queue;

use OddevenLeadRouting\Data\LogRepository;
use OddevenLeadRouting\Data\SubmissionRepository;
use OddevenLeadRouting\Support\Logger;

defined( 'ABSPATH' ) || exit;

/**
 * Enforces the retention policy on the daily sweep.
 *
 * {@see Scheduler::ensure_retention_sweep()} schedules `lbsf_retention_sweep`; this is
 * what listens for it. The two halves are deliberately separate, because scheduling
 * belongs to the Action Scheduler wrapper and policy does not.
 *
 * Three things age out, on two different clocks:
 *
 * - **Payloads**, after `lbsf_payload_retention_days`. This is the one that matters
 *   for personal data: a payload is the visitor's name, email and free text. It is
 *   cleared while the row survives, so delivery history is not rewritten.
 * - **Terminal rows**, after `lbsf_retention_days`. Only `success` and `dead` are
 *   removed; anything still trying to reach Salesforce is a lead that has not
 *   arrived, and deleting it would lose the record retention is meant to protect.
 * - **Log lines**, on the same window as rows.
 *
 * Every sweep is bounded, so a site that has accumulated a large backlog trims it over
 * several days rather than issuing one unbounded DELETE against a live table.
 */
final class Retention {

	/**
	 * Submission store.
	 *
	 * @var SubmissionRepository
	 */
	private $submissions;

	/**
	 * Log store.
	 *
	 * @var LogRepository
	 */
	private $logs;

	/**
	 * Logger.
	 *
	 * @var Logger
	 */
	private $logger;

	/**
	 * Constructor.
	 *
	 * @param SubmissionRepository $submissions Submission store.
	 * @param LogRepository        $logs        Log store.
	 * @param Logger               $logger      Logger.
	 */
	public function __construct( SubmissionRepository $submissions, LogRepository $logs, Logger $logger ) {
		$this->submissions = $submissions;
		$this->logs        = $logs;
		$this->logger      = $logger;
	}

	/**
	 * Listen for the scheduled sweep.
	 *
	 * @return void
	 */
	public function register(): void {
		add_action( Scheduler::HOOK_RETENTION, array( $this, 'sweep' ) );
	}

	/**
	 * Apply the retention policy once.
	 *
	 * @return void
	 */
	public function sweep(): void {
		if ( ! (bool) get_option( 'lbsf_purge_enabled', 1 ) ) {
			return;
		}

		$payload_days = self::days( 'lbsf_payload_retention_days' );
		$row_days     = self::days( 'lbsf_retention_days' );

		$payloads = $this->submissions->purge_payloads_before( self::cutoff( $payload_days ) );
		$rows     = $this->submissions->delete_completed_before( self::cutoff( $row_days ) );
		$lines    = $this->logs->purge_before( self::cutoff( $row_days ) );

		if ( 0 === $payloads && 0 === $rows && 0 === $lines ) {
			return;
		}

		// Logged at info because a purge is a normal event, but a silent one: without
		// this there is no evidence that retention ran at all.
		$this->logger->info(
			'Retention sweep completed.',
			array(
				'payloads_cleared' => $payloads,
				'rows_deleted'     => $rows,
				'log_lines_purged' => $lines,
			)
		);
	}

	/**
	 * Retention window for an option, in days.
	 *
	 * A zero or negative window would mean "purge everything immediately", which is
	 * never what a misconfigured option should be allowed to express, so the documented
	 * default stands in.
	 *
	 * @param string $option Option name.
	 * @return int
	 */
	private static function days( string $option ): int {
		$days = (int) get_option( $option, 30 );

		return $days > 0 ? $days : 30;
	}

	/**
	 * Cut off timestamp, in UTC, for a window in days.
	 *
	 * @param int $days Window length.
	 * @return string
	 */
	private static function cutoff( int $days ): string {
		return gmdate( 'Y-m-d H:i:s', time() - ( $days * DAY_IN_SECONDS ) );
	}
}
