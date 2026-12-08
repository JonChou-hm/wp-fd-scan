<?php
/**
 * Submission intake.
 *
 * @package OddevenLeadRouting
 */

declare( strict_types = 1 );

namespace OddevenLeadRouting\Pipeline;

use OddevenLeadRouting\Contracts\EncryptionInterface;
use OddevenLeadRouting\Data\FeedRepository;
use OddevenLeadRouting\Data\SubmissionRepository;
use OddevenLeadRouting\DTO\Submission;
use OddevenLeadRouting\Mapping\MappingEngine;
use OddevenLeadRouting\Queue\Scheduler;
use OddevenLeadRouting\Security\EncryptionException;
use OddevenLeadRouting\Security\IdentityKey;
use OddevenLeadRouting\Support\Logger;

defined( 'ABSPATH' ) || exit;

/**
 * Where a captured submission enters the pipeline, and where it stops being the
 * visitor's problem.
 *
 * Called from the form request, so everything here is bounded and local: resolve the
 * feeds, evaluate their conditions, write a row per match, queue an action, return.
 * **No Salesforce call happens on this path**, which is the plugin's central
 * invariant and the reason a slow org cannot break somebody's contact form.
 *
 * If Action Scheduler cannot be reached, the row still exists as `pending` with a
 * `next_attempt_at`, and the sweeper picks it up later. Losing the schedule delays a
 * lead; losing the row loses it.
 */
final class Intake {

	/**
	 * Default idempotency window in seconds.
	 */
	public const DEFAULT_WINDOW = 300;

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
	 * Condition evaluator.
	 *
	 * @var MappingEngine
	 */
	private $mapper;

	/**
	 * Encryption service, used to key the idempotency HMAC.
	 *
	 * @var EncryptionInterface
	 */
	private $encryption;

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
	 * @param MappingEngine        $mapper      Condition evaluator.
	 * @param EncryptionInterface  $encryption  Encryption service.
	 * @param Scheduler            $scheduler   Queue.
	 * @param Logger               $logger      Logger.
	 */
	public function __construct(
		SubmissionRepository $submissions,
		FeedRepository $feeds,
		MappingEngine $mapper,
		EncryptionInterface $encryption,
		Scheduler $scheduler,
		Logger $logger
	) {
		$this->submissions = $submissions;
		$this->feeds       = $feeds;
		$this->mapper      = $mapper;
		$this->encryption  = $encryption;
		$this->scheduler   = $scheduler;
		$this->logger      = $logger;
	}

	/**
	 * Accept a captured submission and queue it for every feed that matches.
	 *
	 * @param Submission $submission Captured submission.
	 * @return array<int, int> Ids of the rows written.
	 */
	public function capture( Submission $submission ): array {
		$feeds = $this->feeds->find_active_for_form( $submission->get_source(), $submission->get_source_form_id() );

		if ( array() === $feeds ) {
			return array();
		}

		$payload = (string) wp_json_encode( $submission->to_array() );
		$ids     = array();

		foreach ( $feeds as $feed ) {
			$feed_id = $feed->get_id();

			if ( null === $feed_id ) {
				continue;
			}

			if ( ! $this->mapper->matches( $submission, $feed ) ) {
				continue;
			}

			$queued = $this->submissions->enqueue(
				$submission,
				$feed_id,
				$payload,
				$this->idempotency_key( $feed_id, $submission )
			);

			if ( $queued->is_error() ) {
				$this->logger->error(
					'Could not queue a submission.',
					array(
						'feed_id' => $feed_id,
						'code'    => $queued->get_error_code(),
					)
				);

				continue;
			}

			$id      = (int) $queued->get_value();
			$context = $queued->get_context();

			if ( isset( $context['duplicate'] ) && true === $context['duplicate'] ) {
				// Never silent. A dropped submission that nobody can see is the exact
				// failure this plugin exists to avoid, so the suppression is recorded
				// against the row it collapsed into.
				$this->logger->info(
					'Duplicate submission suppressed within the idempotency window.',
					array(
						'feed_id'  => $feed_id,
						'original' => $id,
					),
					$id
				);

				continue;
			}

			$ids[] = $id;

			// The row's uuid, not the submission's. A submission matching two feeds is
			// two deliveries, and scheduling the submission uuid twice would dispatch
			// one row twice and the other never.
			$row_uuid = isset( $context['uuid'] ) && is_string( $context['uuid'] )
				? $context['uuid']
				: $submission->get_uuid();

			$this->scheduler->enqueue( $row_uuid );

			/**
			 * Fires once a submission has been persisted and queued.
			 *
			 * @param int        $id         Submission row id.
			 * @param Submission $submission Captured submission.
			 */
			do_action( 'lbsf_submission_queued', $id, $submission );
		}

		return $ids;
	}

	/**
	 * Derive the idempotency key for one submission event.
	 *
	 * The key covers the feed, the canonical payload, and a time bucket. That last
	 * part is what makes it an *event* key rather than a content key: a double-clicked
	 * submit button lands in the same bucket and collapses to one row, while the same
	 * visitor sending the same message next month lands in a different bucket and goes
	 * through. Hashing content alone would swallow the second one forever.
	 *
	 * Keyed with the identity key, which survives encryption key rotation, so a
	 * rotation cannot make yesterday's keys unreproducible.
	 *
	 * @param int        $feed_id    Feed the submission is queued for.
	 * @param Submission $submission Captured submission.
	 * @return string
	 */
	public function idempotency_key( int $feed_id, Submission $submission ): string {
		/**
		 * Filters the idempotency window, in seconds.
		 *
		 * Submissions with identical content inside one window collapse to a single
		 * row. Widen it for forms that are double-submitted often; shorten it for forms
		 * a visitor legitimately repeats.
		 *
		 * @param int $seconds Window length.
		 */
		$window = (int) apply_filters( 'lbsf_idempotency_window', self::DEFAULT_WINDOW );
		$window = max( 1, $window );
		$bucket = (int) floor( time() / $window );

		$material = $feed_id . '|' . self::canonical_json( $submission ) . '|' . $bucket;

		try {
			return hash_hmac( 'sha256', $material, IdentityKey::get( $this->encryption ) );
		} catch ( EncryptionException $exception ) {
			// Without a key the HMAC cannot be keyed, but a submission must still be
			// queued. An unkeyed digest is weaker as an identifier and no weaker as a
			// duplicate check, which is all it is used for here.
			return hash( 'sha256', $material );
		}
	}

	/**
	 * Canonical JSON for a submission's content.
	 *
	 * Keys are sorted and values trimmed so that two posts of the same form produce
	 * byte-identical output regardless of field order or stray whitespace. Without
	 * that, a reordered POST would look like a different submission.
	 *
	 * @param Submission $submission Captured submission.
	 * @return string
	 */
	private static function canonical_json( Submission $submission ): string {
		$values = array();

		foreach ( $submission->get_fields() as $key => $field ) {
			$values[ (string) $key ] = trim( preg_replace( '/\s+/', ' ', $field->to_string() ) ?? '' );
		}

		ksort( $values );

		return (string) wp_json_encode( $values );
	}
}
