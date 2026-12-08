<?php
/**
 * Salesforce REST transport.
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
 * Creates an sObject record over the Salesforce REST API.
 *
 * Always invoked from an Action Scheduler worker, never from the request that
 * captured the form. That is the plugin's central invariant, and this class is where
 * it would be easiest to break.
 *
 * It never throws. Every failure -- transport, authentication, validation -- comes
 * back as a failed {@see Result} carrying a stable error code, because the retry
 * policy branches on the code and a thrown exception would take the whole worker with
 * it.
 */
final class RestTransport implements TransportInterface {

	/**
	 * Identifier of this transport, matching the feeds table.
	 */
	public const ID = 'rest';

	/**
	 * HTTP client.
	 *
	 * @var ClientInterface
	 */
	private $http;

	/**
	 * Connection store.
	 *
	 * @var ConnectionRepository
	 */
	private $connections;

	/**
	 * Auth provider lookup.
	 *
	 * @var AuthProviderRegistry
	 */
	private $auth;

	/**
	 * Field mapper.
	 *
	 * @var MappingEngine
	 */
	private $mapper;

	/**
	 * Constructor.
	 *
	 * @param ClientInterface      $http        HTTP client.
	 * @param ConnectionRepository $connections Connection store.
	 * @param AuthProviderRegistry $auth        Auth provider lookup.
	 * @param MappingEngine        $mapper      Field mapper.
	 */
	public function __construct(
		ClientInterface $http,
		ConnectionRepository $connections,
		AuthProviderRegistry $auth,
		MappingEngine $mapper
	) {
		$this->http        = $http;
		$this->connections = $connections;
		$this->auth        = $auth;
		$this->mapper      = $mapper;
	}

	/**
	 * The REST API can create any sObject the org exposes.
	 *
	 * @param string $sobject Salesforce sObject API name.
	 * @return bool
	 */
	public function supports( string $sobject ): bool {
		return '' !== trim( $sobject );
	}

	/**
	 * Deliver one submission.
	 *
	 * @param Submission $submission Submission to deliver.
	 * @param Feed       $feed       Feed that matched.
	 * @return Result Success value is the created Salesforce record id.
	 */
	public function send( Submission $submission, Feed $feed ): Result {
		$sobject = (string) $feed->get_sobject();

		if ( ! $this->supports( $sobject ) ) {
			return Result::fail(
				'feed_misconfigured',
				__( 'This feed has no Salesforce object configured.', 'oddeven-lead-routing-for-salesforce' )
			);
		}

		$connection = $this->resolve_connection( $feed );

		if ( $connection->is_error() ) {
			return $connection;
		}

		$c = $connection->get_value();

		if ( ! $c instanceof Connection ) {
			return Result::fail( 'connection_missing', __( 'No Salesforce connection for this feed.', 'oddeven-lead-routing-for-salesforce' ) );
		}

		$provider = $this->auth->for_connection( $c );

		if ( null === $provider ) {
			return self::no_provider_for( $c );
		}

		$token = $provider->get_access_token( $c );

		if ( $token->is_error() ) {
			return $token;
		}

		$payload = $this->build_payload( $submission, $feed );

		if ( $payload->is_error() ) {
			return $payload;
		}

		$payload = (array) $payload->get_value();

		$response = $this->http->post_json(
			$this->endpoint( $c, $sobject ),
			$payload,
			array( 'Authorization' => 'Bearer ' . (string) $token->get_value() )
		);

		if ( $response->is_error() ) {
			return $response;
		}

		$http = $response->get_value();

		return $http instanceof Response
			? $this->interpret( $http, $feed )
			: Result::fail( 'http_no_response', __( 'No response from Salesforce.', 'oddeven-lead-routing-for-salesforce' ) );
	}

	/**
	 * Build the request body without sending it.
	 *
	 * Resolves the connection and the auth provider as well as the payload, because a
	 * feed pointing at a deleted connection is exactly the sort of thing Test Mode
	 * exists to catch before go-live. No token is requested: that is a network call,
	 * and a preview must not make one.
	 *
	 * @param Submission $submission Submission to preview.
	 * @param Feed       $feed       Feed that matched.
	 * @return Result Success value is the sObject payload.
	 */
	public function preview( Submission $submission, Feed $feed ): Result {
		$sobject = (string) $feed->get_sobject();

		if ( ! $this->supports( $sobject ) ) {
			return Result::fail(
				'feed_misconfigured',
				__( 'This feed has no Salesforce object configured.', 'oddeven-lead-routing-for-salesforce' )
			);
		}

		$connection = $this->resolve_connection( $feed );

		if ( $connection->is_error() ) {
			return $connection;
		}

		$c = $connection->get_value();

		if ( ! $c instanceof Connection ) {
			return Result::fail( 'connection_missing', __( 'No Salesforce connection for this feed.', 'oddeven-lead-routing-for-salesforce' ) );
		}

		if ( null === $this->auth->for_connection( $c ) ) {
			return self::no_provider_for( $c );
		}

		return $this->build_payload( $submission, $feed );
	}

	/**
	 * Why a connection cannot sign in, in terms of what to change.
	 *
	 * The common case is not an exotic flow but a connection made for Web-to-Lead --
	 * which carries no credentials by design -- chosen on a form whose delivery method
	 * is Confirmed. That is a mismatch between two settings, and the message names
	 * both and the two ways out.
	 *
	 * @param Connection $connection The connection.
	 * @return Result Always a failure.
	 */
	private static function no_provider_for( Connection $connection ): Result {
		if ( $connection->is_credential_free() ) {
			return Result::fail(
				'connection_web_to_lead_only',
				sprintf(
					/* translators: %s: connection label. */
					__( 'The connection "%s" was set up for Web-to-Lead and has no Salesforce sign-in, but this form\'s delivery method is Confirmed, which needs one. Either change the form\'s delivery method to "Not confirmed", or connect Salesforce with client credentials on the Connections screen and choose that connection.', 'oddeven-lead-routing-for-salesforce' ),
					$connection->get_label()
				),
				array( 'auth_flow' => $connection->get_auth_flow() )
			);
		}

		return Result::fail(
			'auth_flow_unsupported',
			__( 'This connection uses an authentication flow Oddeven Lead Routing does not implement.', 'oddeven-lead-routing-for-salesforce' ),
			array( 'auth_flow' => $connection->get_auth_flow() )
		);
	}

	/**
	 * Map a submission to an sObject payload.
	 *
	 * @param Submission $submission Submission to map.
	 * @param Feed       $feed       Feed supplying the mapping.
	 * @return Result Success value is the payload.
	 */
	private function build_payload( Submission $submission, Feed $feed ): Result {
		$payload = $this->mapper->map( $submission, $feed );

		return array() === $payload
			? Result::fail(
				'payload_empty',
				__( 'The field mapping produced no values, so nothing was sent.', 'oddeven-lead-routing-for-salesforce' )
			)
			: Result::ok( $payload );
	}

	/**
	 * Turn a Salesforce response into a Result.
	 *
	 * @param Response $http HTTP response.
	 * @param Feed     $feed Feed that produced the request, for explaining failures.
	 * @return Result
	 */
	private function interpret( Response $http, Feed $feed ): Result {
		$json = $http->get_json();

		if ( $http->is_success() ) {
			$id = isset( $json['id'] ) && is_string( $json['id'] ) ? $json['id'] : '';

			if ( '' === $id ) {
				return Result::fail(
					'sf_response_malformed',
					__( 'Salesforce accepted the record but returned no id.', 'oddeven-lead-routing-for-salesforce' ),
					array( 'status' => $http->get_status() )
				);
			}

			return Result::ok( $id, array( 'status' => $http->get_status() ) );
		}

		// Salesforce returns a list of errors, each with its own errorCode. The first
		// is the one worth surfacing; the rest travel in the context.
		$first   = is_array( $json ) && isset( $json[0] ) && is_array( $json[0] ) ? $json[0] : array();
		$sf_code = isset( $first['errorCode'] ) && is_string( $first['errorCode'] ) ? $first['errorCode'] : '';
		$message = isset( $first['message'] ) && is_string( $first['message'] ) ? $first['message'] : '';
		$fields  = isset( $first['fields'] ) && is_array( $first['fields'] ) ? $first['fields'] : array();

		// Salesforce's message is written for whoever holds the request body. The
		// person reading this holds a feed with a list of mapping rows, so the error
		// is re-expressed in those terms. The original travels in the context, where
		// it is still available for a bug report.
		return Result::fail(
			'' !== $sf_code ? 'sf_' . strtolower( $sf_code ) : 'http_' . $http->get_status(),
			RestErrorExplainer::explain( $sf_code, $message, $fields, $feed ),
			array(
				'status'        => $http->get_status(),
				'sf_error_code' => $sf_code,
				'sf_message'    => $message,
				'fields'        => $fields,
				'retry_after'   => $http->get_retry_after(),
			)
		);
	}

	/**
	 * Look up the connection a feed points at.
	 *
	 * @param Feed $feed Feed to resolve.
	 * @return Result Success value is a Connection.
	 */
	private function resolve_connection( Feed $feed ): Result {
		$external_id = (string) $feed->get_connection_external_id();

		if ( '' === $external_id ) {
			return Result::fail(
				'connection_missing',
				__( 'This feed is not linked to a Salesforce connection.', 'oddeven-lead-routing-for-salesforce' )
			);
		}

		return $this->connections->get_by_external_id( $external_id );
	}

	/**
	 * Build the sObject create endpoint.
	 *
	 * The API version comes from the connection, falling back to the single constant
	 * that defines the default. It is never written inline: a version hardcoded at a
	 * call site is one the next upgrade silently misses.
	 *
	 * @param Connection $c       Connection supplying instance url and version.
	 * @param string     $sobject sObject API name.
	 * @return string
	 */
	private function endpoint( Connection $c, string $sobject ): string {
		$version = $c->get_api_version();

		if ( '' === $version ) {
			$version = defined( 'LBSF_DEFAULT_API_VERSION' ) ? (string) constant( 'LBSF_DEFAULT_API_VERSION' ) : '';
		}

		return $c->get_instance_url() . '/services/data/v' . $version . '/sobjects/' . rawurlencode( $sobject );
	}
}
