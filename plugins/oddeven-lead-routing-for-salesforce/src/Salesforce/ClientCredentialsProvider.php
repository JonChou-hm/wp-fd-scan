<?php
/**
 * Client credentials OAuth flow.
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
 * The primary authentication path: OAuth client credentials against an External
 * Client App.
 *
 * This is the whole reason the plugin exists. Salesforce restricted new Connected App
 * creation in Spring '26 and retires the username-password flow in Winter '27, so a
 * connection configured this way is still a supported configuration afterwards.
 *
 * Two properties of this flow shape the code:
 *
 * - **No refresh token is ever issued**, so none is stored. When the access token
 *   expires, a new one is minted from the client credentials directly.
 * - **Salesforce returns no `expires_in`.** The token's real lifetime is the org's
 *   session timeout policy, which is not visible from here. Rather than pretend to
 *   know it, the token is treated as good for a conservative window, and an expiry
 *   that arrives early is handled where it actually shows up: a 401 on a real call,
 *   which invalidates the stored token and retries.
 */
final class ClientCredentialsProvider implements AuthProviderInterface {

	/**
	 * Assumed token lifetime in seconds, when Salesforce does not tell us one.
	 *
	 * Two hours is comfortably inside a default session timeout. Filterable, because
	 * an org with a short policy needs a shorter window.
	 */
	public const DEFAULT_LIFETIME = 7200;

	/**
	 * HTTP client.
	 *
	 * @var ClientInterface
	 */
	private $http;

	/**
	 * Connection store, used to persist a freshly minted token.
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
		return Connection::FLOW_CLIENT_CREDENTIALS;
	}

	/**
	 * Return a usable bearer token, minting one if the stored token has expired.
	 *
	 * @param Connection $c Connection to authenticate.
	 * @return Result Success value is the bearer token as a string.
	 */
	public function get_access_token( Connection $c ): Result {
		if ( ! $c->is_token_expired() ) {
			return Result::ok( (string) $c->get_access_token() );
		}

		$exchange = $this->exchange( $c );

		if ( $exchange->is_error() ) {
			return $exchange;
		}

		$token = $exchange->get_value();

		if ( ! is_array( $token ) || ! isset( $token['access_token'] ) || ! is_string( $token['access_token'] ) ) {
			return Result::fail(
				'auth_response_malformed',
				__( 'Salesforce returned a token response that could not be understood.', 'oddeven-lead-routing-for-salesforce' )
			);
		}

		$id = $c->get_id();

		if ( null !== $id ) {
			$stored = $this->connections->store_access_token( $id, $token['access_token'], self::expires_at() );

			if ( $stored->is_error() ) {
				// The token is usable for this attempt even though it was not saved, so
				// the delivery proceeds. Failing here would turn a storage problem into
				// a lost lead.
				return Result::ok( $token['access_token'], array( 'not_persisted' => $stored->get_error_code() ) );
			}
		}

		return Result::ok( $token['access_token'] );
	}

	/**
	 * Check the connection's credentials against Salesforce.
	 *
	 * Performs a real token exchange, because that is the only thing that proves the
	 * credentials work and that client credentials are enabled on the External Client
	 * App -- which is the step most setups miss.
	 *
	 * @param Connection $c Connection to verify.
	 * @return Result Success value is an array of org identity details.
	 */
	public function verify( Connection $c ): Result {
		$exchange = $this->exchange( $c );

		if ( $exchange->is_error() ) {
			return $exchange;
		}

		$token = $exchange->get_value();

		if ( ! is_array( $token ) ) {
			return Result::fail(
				'auth_response_malformed',
				__( 'Salesforce returned a token response that could not be understood.', 'oddeven-lead-routing-for-salesforce' )
			);
		}

		return Result::ok(
			array(
				'instance_url' => isset( $token['instance_url'] ) && is_string( $token['instance_url'] )
					? $token['instance_url']
					: $c->get_instance_url(),
				'org_id'       => self::org_id_from_identity( $token ),
				'token_type'   => isset( $token['token_type'] ) && is_string( $token['token_type'] ) ? $token['token_type'] : '',
			)
		);
	}

	/**
	 * Exchange client credentials for an access token.
	 *
	 * @param Connection $c Connection to authenticate.
	 * @return Result Success value is the decoded token response.
	 */
	private function exchange( Connection $c ): Result {
		if ( '' === $c->get_instance_url() ) {
			return Result::fail(
				'connection_incomplete',
				__( 'This connection has no Salesforce instance url.', 'oddeven-lead-routing-for-salesforce' )
			);
		}

		if ( '' === $c->get_client_id() || '' === $c->get_client_secret() ) {
			return Result::fail(
				'connection_incomplete',
				__( 'This connection is missing its consumer key or consumer secret.', 'oddeven-lead-routing-for-salesforce' )
			);
		}

		$response = $this->http->post_form(
			$c->get_instance_url() . '/services/oauth2/token',
			array(
				'grant_type'    => 'client_credentials',
				'client_id'     => $c->get_client_id(),
				'client_secret' => $c->get_client_secret(),
			)
		);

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
	 * Turn a non-2xx token response into a diagnosable failure.
	 *
	 * Salesforce reports the two most common setup mistakes here, and both deserve
	 * their own message rather than a generic "authentication failed".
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

		if ( 'invalid_client' === $error || 'invalid_client_id' === $error ) {
			return Result::fail(
				'auth_invalid_client',
				__( 'Salesforce rejected the consumer key or secret. Check them, and check that the External Client App exists in this org.', 'oddeven-lead-routing-for-salesforce' ),
				$context
			);
		}

		if ( 'unsupported_grant_type' === $error || 'invalid_grant' === $error ) {
			return Result::fail(
				'auth_flow_not_enabled',
				__( 'Salesforce refused the client credentials grant. Enable it on the External Client App in BOTH the Settings and Policies sections, and set a Run As integration user.', 'oddeven-lead-routing-for-salesforce' ),
				$context
			);
		}

		return Result::fail(
			'auth_failed',
			'' !== $description ? $description : __( 'Salesforce refused the authentication request.', 'oddeven-lead-routing-for-salesforce' ),
			$context
		);
	}

	/**
	 * Extract the org id from the identity url in a token response.
	 *
	 * The identity url ends `/id/<org id>/<user id>`, which is the only place the org
	 * id appears in a client credentials response.
	 *
	 * @param array<mixed> $token Decoded token response.
	 * @return string Empty when it cannot be determined.
	 */
	private static function org_id_from_identity( array $token ): string {
		$identity = isset( $token['id'] ) && is_string( $token['id'] ) ? $token['id'] : '';

		if ( '' === $identity ) {
			return '';
		}

		$parts = explode( '/', rtrim( $identity, '/' ) );

		return count( $parts ) >= 2 ? (string) $parts[ count( $parts ) - 2 ] : '';
	}

	/**
	 * When a freshly minted token should be treated as expired.
	 *
	 * @return string UTC datetime string.
	 */
	private static function expires_at(): string {
		/**
		 * Filters the assumed lifetime of a client credentials access token.
		 *
		 * Salesforce does not return one, so this is a conservative guess at the org's
		 * session timeout. Shorten it for an org with a strict policy.
		 *
		 * @param int $seconds Assumed lifetime in seconds.
		 */
		$lifetime = apply_filters( 'lbsf_token_lifetime', self::DEFAULT_LIFETIME );

		return gmdate( 'Y-m-d H:i:s', time() + max( 60, (int) $lifetime ) );
	}
}
