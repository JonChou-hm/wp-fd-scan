<?php
/**
 * WordPress privacy tool integration.
 *
 * @package OddevenLeadRouting
 */

declare( strict_types = 1 );

namespace OddevenLeadRouting\Privacy;

use OddevenLeadRouting\Data\FeedRepository;
use OddevenLeadRouting\Data\SubmissionRepository;
use OddevenLeadRouting\DTO\Submission;

defined( 'ABSPATH' ) || exit;

/**
 * Puts Oddeven Lead Routing's records into WordPress core's own export and erasure tools.
 *
 * Core already has the workflow -- a request, a confirmation email from the data
 * subject, a downloadable archive, an audit trail. Building a second one beside it
 * would give a site two places to look and one of them would be forgotten. So this
 * registers with core rather than replacing it, and a site owner who already knows
 * how to answer a subject access request does not learn anything new.
 *
 * **Finding the person at all rests on the identity hash.** Payload logging is off by
 * default, so for most rows the submitted email is simply not stored -- what is stored
 * is an HMAC of it under the identity key, precisely so that "which rows belong to
 * this address" stays answerable after the address itself is gone. That is why the
 * identity key is never rotated in normal operation: rotating it would strand every
 * existing hash and quietly make erasure impossible.
 *
 * Erasure strips personal data rather than deleting rows, and reports the difference
 * honestly through core's `items_retained`.
 */
final class PersonalData {

	/**
	 * Rows handled per page of a core privacy request.
	 */
	private const PER_PAGE = 100;

	/**
	 * Identifier core uses for our exporter and eraser.
	 */
	private const SLUG = 'oddeven-lead-routing-for-salesforce';

	/**
	 * Submission store.
	 *
	 * @var SubmissionRepository
	 */
	private $submissions;

	/**
	 * Feed store, for naming which form a submission came from.
	 *
	 * @var FeedRepository
	 */
	private $feeds;

	/**
	 * Constructor.
	 *
	 * @param SubmissionRepository $submissions Submission store.
	 * @param FeedRepository       $feeds       Feed store.
	 */
	public function __construct( SubmissionRepository $submissions, FeedRepository $feeds ) {
		$this->submissions = $submissions;
		$this->feeds       = $feeds;
	}

	/**
	 * Hook into core's privacy tools.
	 *
	 * @return void
	 */
	public function register(): void {
		add_filter( 'wp_privacy_personal_data_exporters', array( $this, 'register_exporter' ) );
		add_filter( 'wp_privacy_personal_data_erasers', array( $this, 'register_eraser' ) );
	}

	/**
	 * Add our exporter to core's list.
	 *
	 * @param array<string, mixed> $exporters Registered exporters.
	 * @return array<string, mixed>
	 */
	public function register_exporter( array $exporters ): array {
		$exporters[ self::SLUG ] = array(
			'exporter_friendly_name' => __( 'Salesforce form submissions', 'oddeven-lead-routing-for-salesforce' ),
			'callback'               => array( $this, 'export' ),
		);

		return $exporters;
	}

	/**
	 * Add our eraser to core's list.
	 *
	 * @param array<string, mixed> $erasers Registered erasers.
	 * @return array<string, mixed>
	 */
	public function register_eraser( array $erasers ): array {
		$erasers[ self::SLUG ] = array(
			'eraser_friendly_name' => __( 'Salesforce form submissions', 'oddeven-lead-routing-for-salesforce' ),
			'callback'             => array( $this, 'erase' ),
		);

		return $erasers;
	}

	/**
	 * Everything Oddeven Lead Routing holds about one email address.
	 *
	 * @param string $email_address Data subject's address.
	 * @param int    $page          One-based page number.
	 * @return array<string, mixed> Core's exporter response shape.
	 */
	public function export( string $email_address, int $page = 1 ): array {
		$rows = $this->rows_for( $email_address, $page );

		$data = array();

		foreach ( $rows as $row ) {
			$data[] = array(
				'group_id'          => 'lbsf-submissions',
				'group_label'       => __( 'Salesforce form submissions', 'oddeven-lead-routing-for-salesforce' ),
				'group_description' => __( 'Form submissions this site sent, or tried to send, to Salesforce.', 'oddeven-lead-routing-for-salesforce' ),
				'item_id'           => 'lbsf-submission-' . (string) ( $row['id'] ?? '' ),
				'data'              => $this->fields( $row ),
			);
		}

		return array(
			'data' => $data,
			'done' => count( $rows ) < self::PER_PAGE,
		);
	}

	/**
	 * Remove what identifies a person, and say what was kept.
	 *
	 * @param string $email_address Data subject's address.
	 * @param int    $page          One-based page number.
	 * @return array<string, mixed> Core's eraser response shape.
	 */
	public function erase( string $email_address, int $page = 1 ): array {
		$rows = $this->rows_for( $email_address, $page );

		$erasable = array();
		$retained = 0;

		foreach ( $rows as $row ) {
			$status = isset( $row['status'] ) ? (string) $row['status'] : '';

			// Work still in flight is left alone, for the same reason the retention
			// sweep leaves it alone: erasing a submission that has not been delivered
			// would silently destroy a lead the site owner is still owed, and the
			// request would look like it succeeded. It is retained, reported, and
			// erasable on a second request once the queue has drained.
			if ( in_array( $status, array( Submission::STATUS_PENDING, Submission::STATUS_PROCESSING, Submission::STATUS_FAILED ), true ) ) {
				++$retained;

				continue;
			}

			if ( isset( $row['id'] ) ) {
				$erasable[] = (int) $row['id'];
			}
		}

		$removed = array() === $erasable ? 0 : $this->submissions->erase_subject_data( $erasable );

		$messages = array();

		if ( $retained > 0 ) {
			$messages[] = sprintf(
				/* translators: %d: number of submissions. */
				_n(
					'%d Salesforce submission has not been delivered yet and was kept. Run the request again once the queue has cleared.',
					'%d Salesforce submissions have not been delivered yet and were kept. Run the request again once the queue has cleared.',
					$retained,
					'oddeven-lead-routing-for-salesforce'
				),
				$retained
			);
		}

		// Worth saying plainly, because it is the thing a site owner gets wrong: this
		// erases what Oddeven Lead Routing stored, and Oddeven Lead Routing cannot reach into Salesforce.
		if ( $removed > 0 ) {
			$messages[] = __( 'This removed the copies Oddeven Lead Routing held. Records already created in Salesforce are not affected and must be erased there as well.', 'oddeven-lead-routing-for-salesforce' );
		}

		return array(
			'items_removed'  => $removed > 0,
			'items_retained' => $retained > 0,
			'messages'       => $messages,
			'done'           => count( $rows ) < self::PER_PAGE,
		);
	}

	/**
	 * Submissions belonging to an address.
	 *
	 * @param string $email_address Data subject's address.
	 * @param int    $page          One-based page number.
	 * @return array<int, array<string, mixed>>
	 */
	private function rows_for( string $email_address, int $page ): array {
		$hash = $this->submissions->subject_hash_for( $email_address );

		// No hash means no identity key, or an empty address. Either way there is
		// nothing that can be matched, and returning every row would be catastrophic.
		if ( '' === $hash ) {
			return array();
		}

		return $this->submissions->find_all(
			array(
				'subject_hash' => $hash,
				'limit'        => self::PER_PAGE,
				'offset'       => ( max( 1, $page ) - 1 ) * self::PER_PAGE,
				'orderby'      => 'id',
			)
		);
	}

	/**
	 * One submission as core's name and value pairs.
	 *
	 * @param array<string, mixed> $row Submission row.
	 * @return array<int, array<string, string>>
	 */
	private function fields( array $row ): array {
		$fields = array(
			array(
				'name'  => __( 'Submitted', 'oddeven-lead-routing-for-salesforce' ),
				'value' => isset( $row['created_at'] ) ? (string) $row['created_at'] . ' UTC' : '',
			),
			array(
				'name'  => __( 'Form', 'oddeven-lead-routing-for-salesforce' ),
				'value' => $this->form_name( $row ),
			),
			array(
				'name'  => __( 'Delivery', 'oddeven-lead-routing-for-salesforce' ),
				'value' => self::delivery( $row ),
			),
		);

		$label = $this->submissions->subject_label( $row );

		if ( '' !== $label ) {
			$fields[] = array(
				'name'  => __( 'Identified as', 'oddeven-lead-routing-for-salesforce' ),
				'value' => $label,
			);
		}

		$payload = isset( $row['id'] ) ? $this->submissions->get_payload( (int) $row['id'] ) : null;

		// The payload is the actual form content and is the part a data subject is
		// most likely to want. It is usually absent -- payload logging is off by
		// default and retention clears it -- and an honest export says so rather than
		// leaving the reader to wonder whether the field was empty or not kept.
		if ( null !== $payload && $payload->is_ok() && is_string( $payload->get_value() ) && '' !== $payload->get_value() ) {
			$fields[] = array(
				'name'  => __( 'What was submitted', 'oddeven-lead-routing-for-salesforce' ),
				'value' => (string) $payload->get_value(),
			);
		} else {
			$fields[] = array(
				'name'  => __( 'What was submitted', 'oddeven-lead-routing-for-salesforce' ),
				'value' => __( 'Not retained. This site does not keep a copy of form content, or the retention window has passed.', 'oddeven-lead-routing-for-salesforce' ),
			);
		}

		return $fields;
	}

	/**
	 * The name of the form a submission came from.
	 *
	 * @param array<string, mixed> $row Submission row.
	 * @return string
	 */
	private function form_name( array $row ): string {
		if ( ! isset( $row['feed_id'] ) ) {
			return __( 'Unknown', 'oddeven-lead-routing-for-salesforce' );
		}

		$feed = $this->feeds->find( (int) $row['feed_id'] );

		return null === $feed ? __( 'A form that has since been removed', 'oddeven-lead-routing-for-salesforce' ) : $feed->get_name();
	}

	/**
	 * What happened to a submission, in words rather than in our status column.
	 *
	 * @param array<string, mixed> $row Submission row.
	 * @return string
	 */
	private static function delivery( array $row ): string {
		$status = isset( $row['status'] ) ? (string) $row['status'] : '';

		$words = array(
			Submission::STATUS_SUCCESS    => __( 'Sent to Salesforce', 'oddeven-lead-routing-for-salesforce' ),
			Submission::STATUS_PENDING    => __( 'Waiting to be sent', 'oddeven-lead-routing-for-salesforce' ),
			Submission::STATUS_PROCESSING => __( 'Being sent', 'oddeven-lead-routing-for-salesforce' ),
			Submission::STATUS_FAILED     => __( 'Not sent yet; being retried', 'oddeven-lead-routing-for-salesforce' ),
			Submission::STATUS_DEAD       => __( 'Never sent; delivery was abandoned', 'oddeven-lead-routing-for-salesforce' ),
			Submission::STATUS_TEST       => __( 'Not sent; the form was in test mode', 'oddeven-lead-routing-for-salesforce' ),
		);

		return $words[ $status ] ?? __( 'Unknown', 'oddeven-lead-routing-for-salesforce' );
	}
}
