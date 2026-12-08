<?php
/**
 * Queue worker.
 *
 * @package OddevenLeadRouting
 */

declare( strict_types = 1 );

namespace OddevenLeadRouting\Queue;

use OddevenLeadRouting\Data\ConnectionRepository;
use OddevenLeadRouting\Data\FeedRepository;
use OddevenLeadRouting\Data\SubmissionRepository;
use OddevenLeadRouting\DTO\Submission;
use OddevenLeadRouting\Salesforce\TransportRegistry;
use OddevenLeadRouting\Support\Logger;
use OddevenLeadRouting\Support\Result;

defined( 'ABSPATH' ) || exit;

/**
 * Delivers one queued submission, and decides what happens when it fails.
 *
 * This runs in an Action Scheduler worker, minutes or hours after the visitor left.
 * Everything it needs is on the row, because nothing else survives that long.
 *
 * The order of operations matters:
 *
 * 1. **Claim first.** The status guard in the UPDATE means exactly one worker owns a
 *    submission, even if the action was queued twice or a sweeper raced a retry.
 * 2. **Check for an existing success.** Cheap insurance against sending a record
 *    Salesforce already has.
 * 3. **Send.** The transport never throws; failure is a Result with a stable code.
 * 4. **Classify.** Retryable failures get a backoff and a new scheduled action;
 *    terminal ones are dead-lettered immediately with the reason surfaced, because
 *    retrying a missing required field five times helps nobody.
 */
final class Dispatcher {

	/**
	 * Submission store.
	 *
	 * @var SubmissionRepository
	 */
	private $submissions;

	/**
	 * Feed store.
	 *
	 * @var FeedRepository
	 */
	private $feeds;

	/**
	 * Connection store, used to discard a rejected token.
	 *
	 * @var ConnectionRepository
	 */
	private $connections;

	/**
	 * Transports, keyed by protocol.
	 *
	 * @var TransportRegistry
	 */
	private $transports;

	/**
	 * Queue.
	 *
	 * @var Scheduler
	 */
	private $scheduler;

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
	 * @param FeedRepository       $feeds       Feed store.
	 * @param ConnectionRepository $connections Connection store.
	 * @param TransportRegistry    $transports  Transport registry.
	 * @param Scheduler            $scheduler   Queue.
	 * @param Logger               $logger      Logger.
	 */
	public function __construct(
		SubmissionRepository $submissions,
		FeedRepository $feeds,
		ConnectionRepository $connections,
		TransportRegistry $transports,
		Scheduler $scheduler,
		Logger $logger
	) {
		$this->submissions = $submissions;
		$this->feeds       = $feeds;
		$this->connections = $connections;
		$this->transports  = $transports;
		$this->scheduler   = $scheduler;
		$this->logger      = $logger;
	}

	/**
	 * Hook the worker onto the dispatch action.
	 *
	 * @return void
	 */
	public function register(): void {
		add_action( Scheduler::HOOK_DISPATCH, array( $this, 'handle' ) );
	}

	/**
	 * Deliver one submission.
	 *
	 * @param string $uuid Submission uuid, as passed to the scheduled action.
	 * @return void
	 */
	public function handle( $uuid ): void {
		$row = $this->submissions->find_by_uuid( (string) $uuid );

		if ( null === $row ) {
			$this->logger->warning( 'A queued submission no longer exists.', array( 'uuid' => (string) $uuid ) );

			return;
		}

		$id = isset( $row['id'] ) && is_numeric( $row['id'] ) ? (int) $row['id'] : 0;

		if ( 0 === $id ) {
			return;
		}

		// Whoever wins this claim owns the attempt. A worker that loses simply stops,
		// which is what makes a doubly queued action harmless.
		if ( ! $this->submissions->claim( $id ) ) {
			return;
		}

		$key = isset( $row['idempotency_key'] ) && is_string( $row['idempotency_key'] ) ? $row['idempotency_key'] : '';

		if ( '' !== $key && $this->submissions->has_successful_duplicate( $key, $id ) ) {
			$this->submissions->mark_success( $id, null, null );
			$this->logger->info( 'Skipped a submission Salesforce already has.', array(), $id );
			$this->finish( $id );

			return;
		}

		$feed_id = isset( $row['feed_id'] ) && is_numeric( $row['feed_id'] ) ? (int) $row['feed_id'] : 0;
		$feed    = $this->feeds->find( $feed_id );

		if ( null === $feed ) {
			$this->fail_terminally( $id, 'feed_missing', __( 'The feed this submission belongs to has been deleted.', 'oddeven-lead-routing-for-salesforce' ) );

			return;
		}

		$payload = $this->submissions->get_payload( $id );

		if ( $payload->is_error() ) {
			$this->fail_terminally( $id, $payload->get_error_code(), $payload->get_error_message() );

			return;
		}

		$decoded = json_decode( (string) $payload->get_value(), true );

		if ( ! is_array( $decoded ) ) {
			$this->fail_terminally( $id, 'payload_corrupt', __( 'The stored submission could not be read.', 'oddeven-lead-routing-for-salesforce' ) );

			return;
		}

		$transport = $this->transports->for_feed( $feed );

		if ( null === $transport ) {
			$this->fail_terminally(
				$id,
				'transport_unsupported',
				__( 'This feed uses a delivery method Oddeven Lead Routing does not implement.', 'oddeven-lead-routing-for-salesforce' )
			);

			return;
		}

		$submission = Submission::from_array( $decoded );

		// Test Mode. The whole pipeline runs -- feed resolution, conditions, mapping,
		// transport selection, and whatever validation the transport performs before
		// its first request -- and then stops one line short of the network. This is
		// what makes it safe to point a live production form at a new integration:
		// mappings are validated against real traffic while the outbound call cannot
		// happen, because there is no code path from here that reaches it.
		if ( $feed->is_test_mode() ) {
			$preview = $transport->preview( $submission, $feed );

			if ( $preview->is_error() ) {
				// A configuration error found in Test Mode is the point of Test Mode,
				// so it dead-letters exactly as it would live. Discovering it now is
				// the difference between fixing a mapping and losing a lead.
				$this->handle_failure( $id, (string) $uuid, $feed->get_connection_external_id(), $preview, $row );

				return;
			}

			$this->submissions->mark_test( $id, (array) $preview->get_value() );
			$this->logger->info(
				'Test Mode: processed and deliberately not sent.',
				array(
					'feed_id' => $feed->get_id(),
					'fields'  => count( (array) $preview->get_value() ),
				),
				$id
			);

			/**
			 * Fires when a submission completes in Test Mode without being sent.
			 *
			 * @param int                  $id      Submission row id.
			 * @param array<string, mixed> $preview Payload that would have been sent.
			 */
			do_action( 'lbsf_submission_tested', $id, (array) $preview->get_value() );

			return;
		}

		$result = $transport->send( $submission, $feed );

		if ( $result->is_ok() ) {
			$record_id = is_string( $result->get_value() ) ? $result->get_value() : null;

			$this->submissions->mark_success( $id, $record_id, (string) wp_json_encode( $result->get_context() ) );
			$this->logger->info( 'Delivered to Salesforce.', array( 'record_id' => $record_id ), $id );

			// A delivery that authenticated is the earliest proof a broken connection
			// works again, and it arrives without anybody visiting the admin. Leaving
			// the error standing would nag about a connection that is already fixed.
			$connection_external_id = $feed->get_connection_external_id();

			if ( null !== $connection_external_id ) {
				$this->connections->clear_broken( $connection_external_id );
			}

			$this->finish( $id );

			/**
			 * Fires after a submission reaches Salesforce.
			 *
			 * @param int         $id        Submission row id.
			 * @param string|null $record_id Salesforce record id.
			 */
			do_action( 'lbsf_submission_delivered', $id, $record_id );

			return;
		}

		$this->handle_failure( $id, (string) $uuid, $feed->get_connection_external_id(), $result, $row );
	}

	/**
	 * Merge a failed result's own diagnostics into a log context.
	 *
	 * A transport records why Salesforce refused -- the HTTP status, its error code,
	 * its description -- in the Result it returns. Logging only our own summary throws
	 * away exactly the evidence needed to tell a revoked grant from an org policy that
	 * expires tokens as it issues them, and both reach here as the same error code.
	 *
	 * Our keys win, so a transport cannot overwrite the attempt count. The Logger
	 * redacts every context it is given, so nothing a transport collected leaks.
	 *
	 * @param Result               $result Failed delivery result.
	 * @param array<string, mixed> $ours   Context this class assembled.
	 * @return array<string, mixed>
	 */
	private static function with_diagnostics( Result $result, array $ours ): array {
		return array_merge( $result->get_context(), $ours );
	}

	/**
	 * Decide what a failed attempt means.
	 *
	 * @param int                  $id                     Submission id.
	 * @param string               $uuid                   Submission uuid.
	 * @param string|null          $connection_external_id Connection the feed uses.
	 * @param Result               $result                 Failed delivery result.
	 * @param array<string, mixed> $row                    Submission row as claimed.
	 * @return void
	 */
	private function handle_failure( int $id, string $uuid, ?string $connection_external_id, Result $result, array $row ): void {
		// A rejected token is worth discarding immediately: the next attempt then
		// mints a fresh one instead of presenting the same rejected credential.
		if ( ErrorClassifier::invalidates_token( $result ) && null !== $connection_external_id ) {
			$this->connections->invalidate_token( $connection_external_id );
		}

		// Credentials that will not authenticate again until somebody acts. Recording
		// it on the connection is what lets the Dashboard name the cause instead of
		// only counting the submissions it lost -- the difference between "6 failed"
		// and "this connection needs reconnecting", which is the only version an
		// administrator can act on.
		if ( ErrorClassifier::breaks_connection( $result ) && null !== $connection_external_id ) {
			$this->connections->mark_broken( $connection_external_id );
		}

		$attempts = isset( $row['attempts'] ) && is_numeric( $row['attempts'] ) ? (int) $row['attempts'] + 1 : 1;
		$terminal = ! ErrorClassifier::is_retryable( $result );
		$spent    = RetryPolicy::is_exhausted( $attempts );

		if ( $terminal || $spent ) {
			$this->submissions->mark_dead( $id, $result->get_error_code(), $result->get_error_message() );
			$this->logger->error(
				$terminal ? 'Delivery failed permanently.' : 'Delivery failed after the final attempt.',
				self::with_diagnostics(
					$result,
					array(
						'code'     => $result->get_error_code(),
						'attempts' => $attempts,
					)
				),
				$id
			);
			/**
			 * Fires when a submission is dead-lettered.
			 *
			 * @param int    $id   Submission row id.
			 * @param string $code Stable error code.
			 */
			do_action( 'lbsf_submission_dead', $id, $result->get_error_code() );

			return;
		}

		$retry_after = ErrorClassifier::retry_after( $result );
		$timestamp   = RetryPolicy::next_attempt_timestamp( $attempts, $retry_after );

		$this->submissions->mark_failed(
			$id,
			$result->get_error_code(),
			$result->get_error_message(),
			gmdate( 'Y-m-d H:i:s', $timestamp )
		);

		$this->logger->warning(
			'Delivery failed, retrying.',
			self::with_diagnostics(
				$result,
				array(
					'code'     => $result->get_error_code(),
					'attempts' => $attempts,
					'retry_in' => $timestamp - time(),
				)
			),
			$id
		);

		$this->scheduler->schedule_at( $uuid, $timestamp );
	}

	/**
	 * Dead-letter a submission that cannot be delivered at all.
	 *
	 * @param int    $id      Submission id.
	 * @param string $code    Stable error code.
	 * @param string $message Human readable reason.
	 * @return void
	 */
	private function fail_terminally( int $id, string $code, string $message ): void {
		$this->submissions->mark_dead( $id, $code, $message );
		$this->logger->error( $message, array( 'code' => $code ), $id );
	}

	/**
	 * Tidy up after a submission has been delivered.
	 *
	 * The payload is the working copy needed to deliver, not a diagnostic record. Once
	 * it has arrived there is nothing left to send, so it goes, unless the site has
	 * explicitly opted in to retaining payloads.
	 *
	 * Dead-lettered rows are deliberately *not* cleared here. A dead row is the one
	 * terminal state that is not final: replay exists precisely to send it again once
	 * the mapping or the org is fixed, and replaying a row whose payload has been
	 * discarded would send nothing. Those payloads are cleared instead by the
	 * retention sweep, which is what bounds how long personal data survives.
	 *
	 * @param int $id Submission id.
	 * @return void
	 */
	private function finish( int $id ): void {
		if ( ! self::payload_logging_enabled() ) {
			$this->submissions->clear_payload( $id );
		}
	}

	/**
	 * Whether the site retains payloads after delivery.
	 *
	 * @return bool
	 */
	private static function payload_logging_enabled(): bool {
		return (bool) get_option( 'lbsf_log_payloads', 0 );
	}
}
