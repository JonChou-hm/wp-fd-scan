<?php
/**
 * Human names for the values the data model stores as identifiers.
 *
 * @package OddevenLeadRouting
 */

declare( strict_types = 1 );

namespace OddevenLeadRouting\Admin;

use OddevenLeadRouting\DTO\Connection;
use OddevenLeadRouting\DTO\Feed;
use OddevenLeadRouting\DTO\Submission;

defined( 'ABSPATH' ) || exit;

/**
 * The vocabulary the admin speaks, in one place.
 *
 * **Labels describe outcomes, not internals.** The database stores `web_server` and
 * `rest` because a database should; a screen that prints them is asking a marketer to
 * learn our nouns before they can read their own status. The wizard already names
 * every method by what it does, and this class exists so the rest of the admin can say
 * the same words rather than inventing a second vocabulary beside it.
 *
 * Unknown identifiers fall back to themselves. A third party registering a transport
 * gets its id shown rather than an empty cell, which is ugly but honest -- and better
 * than guessing a name for something we know nothing about.
 */
final class Labels {

	/**
	 * How a connection signs in, named the way the wizard named it when it was chosen.
	 *
	 * Deliberately the short form. This lands in table columns beside a dozen other
	 * facts, and the full explanation belongs on the health screen where there is room
	 * to state the trade-off.
	 *
	 * @param string $flow One of the Connection::FLOW_* constants.
	 * @return string
	 */
	public static function auth_flow( string $flow ): string {
		switch ( $flow ) {
			case Connection::FLOW_CLIENT_CREDENTIALS:
				return __( 'Full integration', 'oddeven-lead-routing-for-salesforce' );

			case Connection::FLOW_WEB_SERVER:
				return __( 'Signed in as you', 'oddeven-lead-routing-for-salesforce' );

			case Connection::FLOW_WEB_TO_LEAD:
				return __( 'Basic', 'oddeven-lead-routing-for-salesforce' );
		}

		return $flow;
	}

	/**
	 * What a delivery method is, in one column's worth of words.
	 *
	 * The distinction that matters is whether Salesforce answers, so that is what the
	 * label says. Naming the protocol instead would be naming the part of it the
	 * reader cannot act on.
	 *
	 * @param string $transport One of the Feed::TRANSPORT_* constants.
	 * @return string
	 */
	public static function transport( string $transport ): string {
		switch ( $transport ) {
			case Feed::TRANSPORT_REST:
				return __( 'Confirmed', 'oddeven-lead-routing-for-salesforce' );

			case Feed::TRANSPORT_WEB_TO_LEAD:
				return __( 'Not confirmed', 'oddeven-lead-routing-for-salesforce' );
		}

		return $transport;
	}

	/**
	 * What each submission status is called on screen.
	 *
	 * The stored values are the queue's vocabulary -- `dead` is precise and accurate
	 * and nobody wants to read it about their own lead. Kept here so the filter
	 * dropdown, the queue table and the dashboard cannot drift into three different
	 * words for one state.
	 *
	 * @return array<string, string>
	 */
	public static function submission_statuses(): array {
		return array(
			Submission::STATUS_SUCCESS    => __( 'Delivered', 'oddeven-lead-routing-for-salesforce' ),
			Submission::STATUS_PENDING    => __( 'Waiting', 'oddeven-lead-routing-for-salesforce' ),
			Submission::STATUS_PROCESSING => __( 'Sending', 'oddeven-lead-routing-for-salesforce' ),
			Submission::STATUS_FAILED     => __( 'Waiting to retry', 'oddeven-lead-routing-for-salesforce' ),
			Submission::STATUS_DEAD       => __( 'Failed', 'oddeven-lead-routing-for-salesforce' ),
			Submission::STATUS_TEST       => __( 'Test mode', 'oddeven-lead-routing-for-salesforce' ),
		);
	}

	/**
	 * One submission status, in words.
	 *
	 * @param string $status One of the Submission::STATUS_* constants.
	 * @return string
	 */
	public static function submission_status( string $status ): string {
		$all = self::submission_statuses();

		return $all[ $status ] ?? $status;
	}

	/**
	 * The colour that accompanies a status word.
	 *
	 * Colour is the second signal, never the only one -- every caller prints the word
	 * as well. Returned from here so one state cannot be amber in one table and red in
	 * the next.
	 *
	 * @param string $status One of the Submission::STATUS_* constants.
	 * @return string
	 */
	public static function submission_colour( string $status ): string {
		switch ( $status ) {
			case Submission::STATUS_SUCCESS:
				return '#00713c';

			case Submission::STATUS_DEAD:
				return '#b32d2e';

			case Submission::STATUS_FAILED:
				return '#8a4b00';

			case Submission::STATUS_PROCESSING:
				return '#2271b1';
		}

		return '#646970';
	}

	/**
	 * A delivery method with the consequence spelled out, for the editor's chooser.
	 *
	 * This is the one architectural choice a marketer is asked to make, so the option
	 * text carries the trade-off rather than leaving it to help text nobody expands.
	 *
	 * @param string $transport One of the Feed::TRANSPORT_* constants.
	 * @return string
	 */
	public static function transport_choice( string $transport ): string {
		switch ( $transport ) {
			case Feed::TRANSPORT_REST:
				return __( 'Confirmed — Salesforce replies with the record it created', 'oddeven-lead-routing-for-salesforce' );

			case Feed::TRANSPORT_WEB_TO_LEAD:
				return __( 'Not confirmed — Salesforce accepts the submission without replying', 'oddeven-lead-routing-for-salesforce' );
		}

		return $transport;
	}
}
