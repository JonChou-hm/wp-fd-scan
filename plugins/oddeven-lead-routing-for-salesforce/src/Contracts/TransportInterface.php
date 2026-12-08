<?php
/**
 * Contract for outbound Salesforce transports.
 *
 * @package OddevenLeadRouting
 */

declare( strict_types = 1 );

namespace OddevenLeadRouting\Contracts;

use OddevenLeadRouting\DTO\Feed;
use OddevenLeadRouting\DTO\Submission;
use OddevenLeadRouting\Support\Result;

defined( 'ABSPATH' ) || exit;

/**
 * Delivers a mapped submission to Salesforce over one wire protocol.
 *
 * One implementation per protocol: REST (sObject create), Web-to-Lead, Web-to-Case.
 * A transport is selected per feed and is the only layer permitted to make outbound
 * HTTP calls, which must use `wp_remote_post()` or `wp_remote_get()`.
 *
 * Transports are always invoked from an Action Scheduler worker, never from the
 * request that received the form submission.
 */
interface TransportInterface {

	/**
	 * Whether this transport can deliver the given Salesforce object type.
	 *
	 * Web-to-Lead supports only `Lead`, Web-to-Case only `Case`, while the REST
	 * transport supports any sObject the org exposes.
	 *
	 * @param string $sobject Salesforce sObject API name, for example `Lead`.
	 * @return bool
	 */
	public function supports( string $sobject ): bool;

	/**
	 * Deliver one submission.
	 *
	 * Implementations must not throw. Every failure, including transport errors,
	 * authentication errors and Salesforce validation errors, is returned as a
	 * failed Result carrying a stable error code. A successful Result carries the
	 * created Salesforce record id where the protocol returns one.
	 *
	 * @param Submission $submission Submission to deliver.
	 * @param Feed       $feed       Feed that matched, providing mapping and target.
	 * @return Result Success value is the Salesforce record id, or null when the
	 *                protocol does not return one (Web-to-Lead and Web-to-Case).
	 */
	public function send( Submission $submission, Feed $feed ): Result;

	/**
	 * Build exactly what `send()` would transmit, without transmitting it.
	 *
	 * This is what Test Mode reports, and it belongs on the transport rather than on
	 * the mapper because the mapper's output is not the wire payload. Web-to-Lead adds
	 * the org id and strips fields that must never travel; a preview assembled from
	 * the mapping alone would be a plausible fiction, and a plausible fiction is worse
	 * than no preview at all when the whole point is validating against live traffic
	 * before trusting it.
	 *
	 * Must not perform any network call. Failures that `send()` would have raised
	 * before its first request -- an empty mapping, a missing connection, a missing
	 * org id -- are returned here too, so Test Mode surfaces configuration errors
	 * rather than hiding them until go-live.
	 *
	 * @param Submission $submission Submission to preview.
	 * @param Feed       $feed       Feed that matched.
	 * @return Result Success value is the wire payload as an array.
	 */
	public function preview( Submission $submission, Feed $feed ): Result;
}
