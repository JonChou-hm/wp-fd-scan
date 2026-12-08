<?php
/**
 * Salesforce Web-to-Lead transport.
 *
 * @package OddevenLeadRouting
 */

declare( strict_types = 1 );

namespace OddevenLeadRouting\Salesforce;

use OddevenLeadRouting\Contracts\TransportInterface;
use OddevenLeadRouting\Data\ConnectionRepository;
use OddevenLeadRouting\DTO\Connection;
use OddevenLeadRouting\DTO\Feed;
use OddevenLeadRouting\DTO\Submission;
use OddevenLeadRouting\Http\ClientInterface;
use OddevenLeadRouting\Http\Response;
use OddevenLeadRouting\Mapping\MappingEngine;
use OddevenLeadRouting\Support\Result;

defined( 'ABSPATH' ) || exit;

/**
 * Posts a Lead to the Salesforce Web-to-Lead endpoint.
 *
 * The counterpart to {@see RestTransport}, and deliberately unlike it. Web-to-Lead is
 * an unauthenticated form post: there is no External Client App, no OAuth, no token,
 * and therefore no {@see \OddevenLeadRouting\DTO\Connection} at all. A feed on this transport
 * carries the org id itself, which is why {@see Feed::get_org_id()} exists.
 *
 * **What this transport cannot do, and does not pretend to.** Web-to-Lead answers
 * every post with `200` and an HTML body. It does not return a record id, it does not
 * report validation failures, and it silently discards a post whose org id is wrong.
 * A successful Result here therefore means *Salesforce accepted the request*, not
 * *a Lead exists* -- the success value is `null` rather than an invented id, and the
 * context records `confirmed => false` so nothing downstream can mistake one for the
 * other.
 *
 * Because the endpoint will never tell an administrator what was wrong, the checks a
 * REST error would have surfaced are made here **before** posting: a missing org id or
 * a missing required Lead field is reported as a terminal failure naming the field,
 * instead of a lead that vanishes without trace.
 *
 * It never throws. Every failure comes back as a failed {@see Result} carrying a
 * stable error code, because the retry policy branches on the code.
 */
final class WebToLeadTransport implements TransportInterface {

	/**
	 * Identifier of this transport, matching the feeds table.
	 */
	public const ID = 'web_to_lead';

	/**
	 * The only sObject this endpoint creates.
	 */
	public const SOBJECT = 'Lead';

	/**
	 * Production endpoint.
	 */
	private const ENDPOINT_PRODUCTION = 'https://webto.salesforce.com/servlet/servlet.WebToLead?encoding=UTF-8';

	/**
	 * Sandbox endpoint. A Web-to-Lead form generated in a sandbox points here.
	 */
	private const ENDPOINT_SANDBOX = 'https://test.salesforce.com/servlet/servlet.WebToLead?encoding=UTF-8';

	/**
	 * Fields Salesforce requires on a Lead.
	 *
	 * Checked locally because the endpoint will not check them out loud.
	 */
	private const REQUIRED_FIELDS = array( 'last_name', 'company' );

	/**
	 * Fields that must never be forwarded, whatever the mapping says.
	 *
	 * `debug` and `debugEmail` make Salesforce email a debug report to an arbitrary
	 * address, which would turn a feed into a mail relay for anyone able to edit one.
	 * `retURL` only matters to a browser, and this is a server side post. `oid` is set
	 * from the feed and must not be overridable by a mapping row.
	 */
	private const BLOCKED_FIELDS = array( 'debug', 'debugemail', 'returl', 'oid' );

	/**
	 * HTTP client.
	 *
	 * @var ClientInterface
	 */
	private $http;

	/**
	 * Field mapper.
	 *
	 * @var MappingEngine
	 */
	private $mapper;

	/**
	 * Connection store.
	 *
	 * A Web-to-Lead connection carries no credentials. It exists so the org id, the
	 * environment and the failure-notification address are governed by
	 * `lbsf_edit_connections` instead of living on a feed.
	 *
	 * @var ConnectionRepository
	 */
	private $connections;

	/**
	 * Constructor.
	 *
	 * @param ClientInterface      $http        HTTP client.
	 * @param MappingEngine        $mapper      Field mapper.
	 * @param ConnectionRepository $connections Connection store.
	 */
	public function __construct( ClientInterface $http, MappingEngine $mapper, ConnectionRepository $connections ) {
		$this->http        = $http;
		$this->mapper      = $mapper;
		$this->connections = $connections;
	}

	/**
	 * The connection a feed points at, when it points at one.
	 *
	 * @param Feed $feed Feed being delivered.
	 * @return Connection|null
	 */
	private function connection_for( Feed $feed ): ?Connection {
		$external_id = (string) $feed->get_connection_external_id();

		if ( '' === $external_id ) {
			return null;
		}

		$found = $this->connections->get_by_external_id( $external_id );

		return $found->is_ok() && $found->get_value() instanceof Connection ? $found->get_value() : null;
	}

	/**
	 * Web-to-Lead creates Leads and nothing else.
	 *
	 * An empty sObject counts as supported, because a feed on this transport has no
	 * sObject to choose: the endpoint decides.
	 *
	 * @param string $sobject Salesforce sObject API name.
	 * @return bool
	 */
	public function supports( string $sobject ): bool {
		$sobject = trim( $sobject );

		return '' === $sobject || 0 === strcasecmp( $sobject, self::SOBJECT );
	}

	/**
	 * Deliver one submission.
	 *
	 * @param Submission $submission Submission to deliver.
	 * @param Feed       $feed       Feed that matched.
	 * @return Result Success value is null: the protocol returns no record id.
	 */
	public function send( Submission $submission, Feed $feed ): Result {
		$built = $this->preview( $submission, $feed );

		if ( $built->is_error() ) {
			return $built;
		}

		$response = $this->http->post_form( $this->endpoint( $feed ), (array) $built->get_value() );

		if ( $response->is_error() ) {
			return $response;
		}

		$http = $response->get_value();

		return $http instanceof Response
			? $this->interpret( $http )
			: Result::fail( 'http_no_response', __( 'No response from Salesforce.', 'oddeven-lead-routing-for-salesforce' ) );
	}

	/**
	 * Build the form body without posting it.
	 *
	 * @param Submission $submission Submission to preview.
	 * @param Feed       $feed       Feed that matched.
	 * @return Result Success value is the form fields, org id included.
	 */
	public function preview( Submission $submission, Feed $feed ): Result {
		if ( ! $this->supports( (string) $feed->get_sobject() ) ) {
			return Result::fail(
				'feed_misconfigured',
				__( 'Web-to-Lead can only create Leads. Use the REST transport for any other object.', 'oddeven-lead-routing-for-salesforce' ),
				array( 'sobject' => (string) $feed->get_sobject() )
			);
		}

		$connection = $this->connection_for( $feed );

		// The connection is authoritative: its org id is set under the credentials
		// capability. A feed that names a connection which is missing or carries no org
		// id is misconfigured, and must not fall back to a feed-level value that a feed
		// editor could have written. A feed that names no connection at all is a
		// configuration from before connections existed, and its own org id is honoured
		// so it keeps working; the editor no longer allows that shape to be saved.
		if ( '' !== trim( (string) $feed->get_connection_external_id() ) && ( null === $connection || '' === trim( (string) $connection->get_org_id() ) ) ) {
			return Result::fail(
				'feed_misconfigured',
				__( 'This feed\'s connection has no Salesforce org id, or no longer exists. Set the org id on the connection (Connections screen), or choose a connection that has one.', 'oddeven-lead-routing-for-salesforce' )
			);
		}

		$oid = null !== $connection
			? trim( (string) $connection->get_org_id() )
			: trim( (string) $feed->get_org_id() );

		if ( '' === $oid ) {
			return Result::fail(
				'feed_misconfigured',
				__( 'This feed has no Salesforce org id. Web-to-Lead identifies the org by its id, which is the "oid" value in the Web-to-Lead form Salesforce generates.', 'oddeven-lead-routing-for-salesforce' )
			);
		}

		$fields = $this->fields_from( $submission, $feed );

		if ( array() === $fields ) {
			return Result::fail(
				'payload_empty',
				__( 'The field mapping produced no values, so nothing was sent.', 'oddeven-lead-routing-for-salesforce' )
			);
		}

		$missing = $this->missing_required( $fields );

		if ( array() !== $missing ) {
			// Deliberately checked here rather than left to Salesforce. The endpoint
			// would accept this post, answer 200, and drop the lead in silence.
			return Result::fail(
				'web_to_lead_required_field_missing',
				sprintf(
					/* translators: %s: comma separated list of Web-to-Lead field names. */
					__( 'Salesforce requires these fields on a Lead and the mapping does not provide them: %s. Web-to-Lead accepts the post and discards the lead without reporting an error, so Oddeven Lead Routing stops it here instead.', 'oddeven-lead-routing-for-salesforce' ),
					implode( ', ', $missing )
				),
				array( 'fields' => $missing )
			);
		}

		$fields['oid'] = $oid;

		// Salesforce's only channel for explaining a rejected Web-to-Lead post. Set
		// exclusively from the connection, never from a mapping row: `debugEmail` makes
		// Salesforce email an arbitrary address, and a feed editor must not be able to
		// choose that address. See the capability reach rule in CLAUDE.md.
		$notify = null !== $connection ? trim( (string) $connection->get_notify_email() ) : '';

		if ( '' !== $notify && is_email( $notify ) ) {
			$fields['debug']      = '1';
			$fields['debugEmail'] = $notify;
		}

		return Result::ok( $fields );
	}

	/**
	 * Turn a Web-to-Lead response into a Result.
	 *
	 * There is nothing in the body worth parsing: the endpoint returns HTML meant for
	 * a browser, and returns it whether or not the lead was created. The status code
	 * is the only signal, so it is the only thing used.
	 *
	 * @param Response $http HTTP response.
	 * @return Result
	 */
	private function interpret( Response $http ): Result {
		if ( $http->is_success() ) {
			return Result::ok(
				null,
				array(
					'status'    => $http->get_status(),
					'confirmed' => false,
				)
			);
		}

		return Result::fail(
			'http_' . $http->get_status(),
			__( 'The Salesforce Web-to-Lead endpoint rejected the request.', 'oddeven-lead-routing-for-salesforce' ),
			array(
				'status'      => $http->get_status(),
				'retry_after' => $http->get_retry_after(),
			)
		);
	}

	/**
	 * Lead API names and the Web-to-Lead parameter each one posts as.
	 *
	 * A mapping written for Confirmed delivery says `LastName`; Web-to-Lead wants
	 * `last_name`. Switching a form between the two delivery methods should not mean
	 * retyping every row, so the standard fields are translated. Custom fields cannot
	 * be: Web-to-Lead identifies them by their `00N…` id, which only Salesforce knows.
	 *
	 * @var array<string, string> Lowercased API name to parameter.
	 */
	public const API_NAME_ALIASES = array(
		'salutation'        => 'salutation',
		'firstname'         => 'first_name',
		'lastname'          => 'last_name',
		'email'             => 'email',
		'company'           => 'company',
		'phone'             => 'phone',
		'mobilephone'       => 'mobile',
		'fax'               => 'fax',
		'title'             => 'title',
		'website'           => 'URL',
		'street'            => 'street',
		'city'              => 'city',
		'state'             => 'state',
		'postalcode'        => 'zip',
		'country'           => 'country',
		'description'       => 'description',
		'leadsource'        => 'lead_source',
		'industry'          => 'industry',
		'rating'            => 'rating',
		'annualrevenue'     => 'revenue',
		'numberofemployees' => 'employees',
		// Not a Lead field but the parameter Web-to-Lead reads for one. Posted under
		// its API name it is ignored, and the lead lands on the default record type.
		'recordtypeid'      => 'recordType',
	);

	/**
	 * Map a submission to Web-to-Lead form fields.
	 *
	 * Web-to-Lead takes the form field names Salesforce generates -- `last_name`,
	 * `email`, `company` -- and custom field ids, not sObject API names. A standard
	 * Lead API name is translated to its parameter ({@see self::API_NAME_ALIASES});
	 * everything else is used verbatim, and the only other interference is dropping
	 * the fields that must never be forwarded.
	 *
	 * @param Submission $submission Submission to deliver.
	 * @param Feed       $feed       Feed that matched.
	 * @return array<string, string>
	 */
	private function fields_from( Submission $submission, Feed $feed ): array {
		$fields = array();

		foreach ( $this->mapper->map( $submission, $feed ) as $target => $value ) {
			$name = trim( (string) $target );

			if ( '' === $name || in_array( strtolower( $name ), self::BLOCKED_FIELDS, true ) ) {
				continue;
			}

			$name = self::API_NAME_ALIASES[ strtolower( $name ) ] ?? $name;

			if ( is_bool( $value ) ) {
				$value = $value ? '1' : '0';
			}

			if ( null === $value || is_array( $value ) || is_object( $value ) ) {
				continue;
			}

			$fields[ $name ] = (string) $value;
		}

		return $fields;
	}

	/**
	 * Required Lead fields the mapping did not supply a value for.
	 *
	 * @param array<string, string> $fields Mapped fields.
	 * @return array<int, string>
	 */
	private function missing_required( array $fields ): array {
		$present = array();

		foreach ( $fields as $name => $value ) {
			if ( '' !== trim( $value ) ) {
				$present[] = strtolower( (string) $name );
			}
		}

		return array_values( array_diff( self::REQUIRED_FIELDS, $present ) );
	}

	/**
	 * Endpoint for a feed.
	 *
	 * @param Feed $feed Feed being delivered.
	 * @return string
	 */
	private function endpoint( Feed $feed ): string {
		// Read from the connection, because that is where an administrator sets it and
		// the feed option this used to read was set by nothing at all -- so every post
		// went to production regardless. A sandbox org id sent to the production
		// endpoint is accepted with a 200 and discarded, which is precisely the silent
		// failure this transport exists to guard against.
		$connection = $this->connection_for( $feed );

		$environment = null !== $connection
			? $connection->get_environment()
			: (string) $feed->get_option( 'environment', '' );

		$sandbox  = Connection::ENVIRONMENT_SANDBOX === strtolower( $environment );
		$endpoint = $sandbox ? self::ENDPOINT_SANDBOX : self::ENDPOINT_PRODUCTION;

		/**
		 * Filters the Web-to-Lead endpoint.
		 *
		 * Orgs that require posts to their own My Domain host, and test harnesses that
		 * must not post to Salesforce at all, are the reason this is filterable.
		 *
		 * @param string $endpoint Endpoint url.
		 * @param Feed   $feed     Feed being delivered.
		 */
		return (string) apply_filters( 'lbsf_web_to_lead_endpoint', $endpoint, $feed );
	}
}
