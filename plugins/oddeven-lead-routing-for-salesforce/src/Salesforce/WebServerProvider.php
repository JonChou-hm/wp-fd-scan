<?php
/**
 * Web server OAuth flow.
 *
 * @package OddevenLeadRouting
 */

declare( strict_types = 1 );

namespace OddevenLeadRouting\Salesforce;

use OddevenLeadRouting\Contracts\AuthProviderInterface;
use OddevenLeadRouting\Data\ConnectionRepository;
use OddevenLeadRouting\DTO\Connection;
use OddevenLeadRouting\Http\ClientInterface;
use OddevenLeadRouting\Http\Response;
use OddevenLeadRouting\Support\Result;

defined( 'ABSPATH' ) || exit;

/**
 * The secondary authentication path: authorization code with a proof key, against an
 * External Client App.
 *
 * Client credentials remains the primary path and the one the product argues for. This
 * exists because some orgs will not enable it -- it needs a Run As integration user,
 * and the free Integration license cannot hold standard-object CRUD -- and the answer
 * to that must not be the username-password grant Salesforce is retiring.
 *
 * The consent round trip lives in `AuthorizationCodeFlow`, which needs a browser. What
 * this class does is the part the pipeline needs and can do unattended: turn a stored
 * refresh token into a live access token. That is the whole reason the two are
 * separate, and the reason adding this flow changed nothing in the transports.
 *
 * Unlike client credentials, this flow *does* return `expires_in`, so the expiry is
 * known rather than assumed.
 */
final class WebServerProvider implements AuthProviderInterface {

	/**
	 * Fallback lifetime when a token response omits `expires_in`, in seconds.
	 */
	public const DEFAULT_LIFETIME = 7200;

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
	 * Constructor.
	 *
	 * @param ClientInterface      $http        HTTP client.
	 * @param ConnectionRepository $connections Connection store.
	 */
	public function __construct( ClientInterface $http, ConnectionRepository $connections ) {
		$this->http        = $http;
		$this->connections = $connections;
	}

	/**
	 * Stable identifier of the flow this provider implements.
	 *
	 * @return string
	 */
	public function get_flow_id(): string {
		return Connection::FLOW_WEB_SERVER;
	}

	/**
	 * Return a usable bearer token, refreshing it if the stored one has expired.
	 *
	 * @param Connection $c Connection to authenticate.
	 * @return Result Success value is the bearer token as a string.
	 */
	public function get_access_token( Connection $c ): Result {
		if ( ! $c->is_token_expired() ) {
			return Result::ok( (string) $c->get_access_token() );
		}

		$refreshed = $this->refresh( $c );

		if ( $refreshed->is_error() ) {
			return $refreshed;
		}

		$json = $refreshed->get_value();

		if ( ! is_array( $json ) || ! isset( $json['access_token'] ) || ! is_string( $json['access_token'] ) ) {
			return Result::fail(
				'auth_response_malformed',
				__( 'Salesforce returned a token response that could not be understood.', 'oddeven-lead-routing-for-salesforce' )
			);
		}

		$bearer = $json['access_token'];
		$id     = $c->get_id();

		// Salesforce may answer a refresh with a replacement refresh token, spending the
		// one just presented. Discarding the replacement leaves a grant good for exactly
		// one more refresh, after which every delivery fails and says only to reconnect --
		// which mints another single-use grant and repeats. Observed against a real org:
		// the second use of a refresh token returned invalid_grant, "expired
		// access/refresh token", minutes after the first had succeeded.
		$rotated = isset( $json['refresh_token'] ) && is_string( $json['refresh_token'] )
			? $json['refresh_token']
			: '';

		if ( null !== $id ) {
			$stored = $this->connections->store_access_token( $id, $bearer, self::expires_at( $json ), $rotated );

			if ( $stored->is_error() ) {
				// Usable for this attempt even though it was not saved. Failing here
				// would turn a storage problem into a lost lead.
				return Result::ok( $bearer, array( 'not_persisted' => $stored->get_error_code() ) );
			}
		}

		return Result::ok( $bearer );
	}

	/**
	 * Check the connection against Salesforce.
	 *
	 * A refresh proves the grant is still live, which is the thing that actually
	 * breaks here: an administrator revoking the app, or the org expiring the refresh
	 * token under its session policy. Both surface as a failed refresh and nowhere
	 * else until a lead is lost.
	 *
	 * @param Connection $c Connection to verify.
	 * @return Result Success value is an array of org identity details.
	 */
	public function verify( Connection $c ): Result {
		$granted = $this->get_access_token( $c );

		if ( $granted->is_error() ) {
			return $granted;
		}

		$bearer = (string) $granted->get_value();

		$response = $this->http->get(
			$c->get_instance_url() . '/services/oauth2/userinfo',
			array( 'Authorization' => 'Bearer ' . $bearer )
		);

		if ( $response->is_error() ) {
			return $response;
		}

		$http = $response->get_value();

		if ( ! $http instanceof Response ) {
			return Result::fail( 'auth_response_malformed', __( 'No response from Salesforce.', 'oddeven-lead-routing-for-salesforce' ) );
		}

		// The identity endpoint needs a scope the app may not have been granted. A
		// token that works is still a token that works, so a refusal here reports what
		// is known rather than failing a connection that is fine.
		if ( ! $http->is_success() ) {
			return Result::ok(
				array(
					'instance_url' => $c->get_instance_url(),
					'org_id'       => (string) $c->get_org_id(),
					'token_type'   => 'Bearer',
					'identity'     => 'unavailable',
				)
			);
		}

		$json = $http->get_json();

		return Result::ok(
			array(
				'instance_url' => $c->get_instance_url(),
				'org_id'       => isset( $json['organization_id'] ) && is_string( $json['organization_id'] )
					? $json['organization_id']
					: (string) $c->get_org_id(),
				'token_type'   => 'Bearer',
				'username'     => isset( $json['preferred_username'] ) && is_string( $json['preferred_username'] )
					? $json['preferred_username']
					: '',
			)
		);
	}

	/**
	 * Trade the stored refresh token for a new access token.
	 *
	 * @param Connection $c Connection to authenticate.
	 * @return Result Success value is the decoded token response.
	 */
	private function refresh( Connection $c ): Result {
		$refresh = (string) $c->get_refresh_token();

		if ( '' === $refresh ) {
			return Result::fail(
				'reauthorization_required',
				__( 'This connection has no stored Salesforce grant. Open it and connect to Salesforce again.', 'oddeven-lead-routing-for-salesforce' )
			);
		}

		if ( '' === $c->get_instance_url() || '' === $c->get_client_id() ) {
			return Result::fail(
				'connection_incomplete',
				__( 'This connection is missing its Salesforce address or consumer key.', 'oddeven-lead-routing-for-salesforce' )
			);
		}

		$body = array(
			'grant_type'    => 'refresh_token',
			'refresh_token' => $refresh,
			'client_id'     => $c->get_client_id(),
		);

		if ( '' !== $c->get_client_secret() ) {
			$body['client_secret'] = $c->get_client_secret();
		}

		$response = $this->http->post_form( $c->get_instance_url() . '/services/oauth2/token', $body );

		if ( $response->is_error() ) {
			return $response;
		}

		$http = $response->get_value();

		if ( ! $http instanceof Response ) {
			return Result::fail( 'auth_response_malformed', __( 'No response from Salesforce.', 'oddeven-lead-routing-for-salesforce' ) );
		}

		$json = $http->get_json();

		if ( ! $http->is_success() ) {
			return self::failure_from( $http, $json );
		}

		return Result::ok( $json ?? array() );
	}

	/**
	 * When a freshly issued token should be treated as expired.
	 *
	 * @param array<mixed> $json Decoded token response.
	 * @return string UTC datetime string.
	 */
	public static function expires_at( array $json ): string {
		$lifetime = isset( $json['expires_in'] ) && is_numeric( $json['expires_in'] )
			? (int) $json['expires_in']
			: (int) apply_filters( 'lbsf_token_lifetime', self::DEFAULT_LIFETIME );

		return gmdate( 'Y-m-d H:i:s', time() + max( 60, $lifetime ) );
	}

	/**
	 * Turn a failed refresh into something an administrator can act on.
	 *
	 * @param Response          $http HTTP response.
	 * @param array<mixed>|null $json Decoded body, when it was JSON.
	 * @return Result
	 */
	private static function failure_from( Response $http, ?array $json ): Result {
		$error       = isset( $json['error'] ) && is_string( $json['error'] ) ? $json['error'] : '';
		$description = isset( $json['error_description'] ) && is_string( $json['error_description'] )
			? $json['error_description']
			: '';

		$context = array(
			'status'            => $http->get_status(),
			'sf_error'          => $error,
			'retry_after'       => $http->get_retry_after(),
			'error_description' => $description,
		);

		// Salesforce answers a revoked, expired or wrong grant with the same code. All
		// three need the same thing done about them, and saying so is more use than
		// repeating what Salesforce said.
		if ( 'invalid_grant' === $error ) {
			return Result::fail(
				'reauthorization_required',
				__( 'Salesforce no longer accepts this connection\'s stored grant. It was revoked, or it expired under the org\'s session policy. Open the connection and connect to Salesforce again.', 'oddeven-lead-routing-for-salesforce' ),
				$context
			);
		}

		if ( 'invalid_client' === $error || 'invalid_client_id' === $error ) {
			return Result::fail(
				'auth_invalid_client',
				__( 'Salesforce rejected the consumer key or secret. Check them, and check that the External Client App still exists in this org.', 'oddeven-lead-routing-for-salesforce' ),
				$context
			);
		}

		return Result::fail(
			'auth_failed',
			'' !== $description ? $description : __( 'Salesforce refused to renew access for this connection.', 'oddeven-lead-routing-for-salesforce' ),
			$context
		);
	}
}
