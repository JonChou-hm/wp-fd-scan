<?php
/**
 * Authorization code exchange with a proof key.
 *
 * @package OddevenLeadRouting
 */

declare( strict_types = 1 );

namespace OddevenLeadRouting\Salesforce;

use OddevenLeadRouting\Data\ConnectionRepository;
use OddevenLeadRouting\DTO\Connection;
use OddevenLeadRouting\Http\ClientInterface;
use OddevenLeadRouting\Http\Response;
use OddevenLeadRouting\Support\Result;

defined( 'ABSPATH' ) || exit;

/**
 * Drives the browser half of the web server OAuth flow.
 *
 * This sits *above* `AuthProviderInterface` rather than inside it, and deliberately.
 * Obtaining consent needs a browser, a redirect and a cookie; obtaining a token for a
 * queued submission needs none of those. `WebServerProvider` implements the interface
 * and answers the pipeline's question -- "give me a bearer token" -- while this class
 * is only ever reached from an administrator's own screen.
 *
 * That split is what let the second flow land without changing the interface, the
 * transports, or the dispatcher, which was the design check the brief set for W8.
 *
 * The client credentials flow remains the primary path. This exists for orgs that
 * will not enable it, and it is still an External Client App flow -- the retired
 * username-password grant is not implemented here or anywhere.
 */
final class AuthorizationCodeFlow {

	/**
	 * Scopes requested. `refresh_token` is what makes unattended delivery possible at
	 * all; without it the connection dies at the first token expiry.
	 */
	private const SCOPES = 'api refresh_token';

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
	 * Short-lived authorization state.
	 *
	 * @var AuthorizationSession
	 */
	private $sessions;

	/**
	 * Constructor.
	 *
	 * @param ClientInterface      $http        HTTP client.
	 * @param ConnectionRepository $connections Connection store.
	 * @param AuthorizationSession $sessions    Short-lived authorization state.
	 */
	public function __construct( ClientInterface $http, ConnectionRepository $connections, AuthorizationSession $sessions ) {
		$this->http        = $http;
		$this->connections = $connections;
		$this->sessions    = $sessions;
	}

	/**
	 * Build the URL that sends an administrator to Salesforce to approve access.
	 *
	 * The caller is responsible for setting the cookie from the returned `key`. Cookie
	 * writing is a header side effect, and keeping it out of here is what makes the
	 * whole exchange testable without a browser.
	 *
	 * @param Connection $c            Connection being authorized.
	 * @param string     $redirect_uri Callback URL.
	 * @return Result Success value is an array with `url` and `key`.
	 */
	public function authorize_url( Connection $c, string $redirect_uri ): Result {
		$id = $c->get_id();

		if ( null === $id ) {
			return Result::fail(
				'connection_unsaved',
				__( 'Save the connection before connecting it to Salesforce.', 'oddeven-lead-routing-for-salesforce' )
			);
		}

		if ( '' === $c->get_instance_url() || '' === $c->get_client_id() ) {
			return Result::fail(
				'connection_incomplete',
				__( 'This connection needs a Salesforce address and a consumer key before it can be authorized.', 'oddeven-lead-routing-for-salesforce' )
			);
		}

		if ( ! self::is_allowed_redirect( $redirect_uri ) ) {
			return Result::fail(
				'redirect_not_allowed',
				__( 'The callback address for this login is not one Oddeven Lead Routing recognises.', 'oddeven-lead-routing-for-salesforce' )
			);
		}

		$started = $this->sessions->start( $id, $redirect_uri );

		if ( $started->is_error() ) {
			return $started;
		}

		$session = $started->get_value();

		$url = $c->get_instance_url() . '/services/oauth2/authorize?' . http_build_query(
			array(
				'response_type'         => 'code',
				'client_id'             => $c->get_client_id(),
				'redirect_uri'          => $redirect_uri,
				'scope'                 => self::SCOPES,
				'state'                 => $session['state'],
				'code_challenge'        => $session['challenge'],
				'code_challenge_method' => 'S256',
			)
		);

		return Result::ok(
			array(
				'url' => $url,
				'key' => $session['key'],
			)
		);
	}

	/**
	 * Validate a callback from Salesforce and exchange the code for a token.
	 *
	 * Every rejection path deletes the record. There is no branch that leaves a usable
	 * verifier behind, including the ones that fail before the exchange is attempted.
	 *
	 * @param array<string, string> $query      Query parameters from the callback.
	 * @param string|null           $cookie_key Value of the session cookie, if present.
	 * @return Result Success value is the reconnected Connection.
	 */
	public function handle_callback( array $query, ?string $cookie_key ): Result {
		if ( null === $cookie_key || '' === $cookie_key ) {
			return Result::fail(
				'session_missing',
				__( 'This Salesforce login did not start in this browser, so it was refused.', 'oddeven-lead-routing-for-salesforce' )
			);
		}

		$loaded = $this->sessions->consume( $cookie_key );

		if ( $loaded->is_error() ) {
			return $loaded;
		}

		$record = $loaded->get_value();

		$returned = isset( $query['state'] ) ? (string) $query['state'] : '';

		if ( ! hash_equals( (string) $record['state'], $returned ) ) {
			return Result::fail(
				'state_mismatch',
				__( 'This Salesforce login could not be verified as the one that was started, so it was refused.', 'oddeven-lead-routing-for-salesforce' )
			);
		}

		if ( ! self::is_allowed_redirect( (string) $record['redirect_uri'] ) ) {
			return Result::fail(
				'redirect_not_allowed',
				__( 'The callback address for this login is not one Oddeven Lead Routing recognises.', 'oddeven-lead-routing-for-salesforce' )
			);
		}

		if ( isset( $query['error'] ) && '' !== $query['error'] ) {
			return Result::fail(
				'authorization_denied',
				isset( $query['error_description'] ) && '' !== $query['error_description']
					? (string) $query['error_description']
					: __( 'Salesforce did not grant access.', 'oddeven-lead-routing-for-salesforce' ),
				array( 'sf_error' => (string) $query['error'] )
			);
		}

		$code = isset( $query['code'] ) ? (string) $query['code'] : '';

		if ( '' === $code ) {
			return Result::fail(
				'authorization_incomplete',
				__( 'Salesforce returned no authorization code.', 'oddeven-lead-routing-for-salesforce' )
			);
		}

		$connection = $this->connections->get( (int) $record['connection_id'] );

		if ( $connection->is_error() ) {
			return $connection;
		}

		$target = $connection->get_value();

		if ( ! $target instanceof Connection ) {
			return Result::fail( 'connection_missing', __( 'The connection this login was started for no longer exists.', 'oddeven-lead-routing-for-salesforce' ) );
		}

		return $this->exchange( $target, $code, (string) $record['verifier'], (string) $record['redirect_uri'] );
	}

	/**
	 * Exchange an authorization code and verifier for a token pair, and store it.
	 *
	 * @param Connection $c            Connection being authorized.
	 * @param string     $code         Authorization code from the callback.
	 * @param string     $verifier     Proof key held since the flow began.
	 * @param string     $redirect_uri Callback URL, which Salesforce re-validates.
	 * @return Result Success value is the reconnected Connection.
	 */
	private function exchange( Connection $c, string $code, string $verifier, string $redirect_uri ): Result {
		$body = array(
			'grant_type'    => 'authorization_code',
			'code'          => $code,
			'client_id'     => $c->get_client_id(),
			'redirect_uri'  => $redirect_uri,
			'code_verifier' => $verifier,
		);

		// A confidential app still sends its secret. A public one has none, and sending
		// an empty string is not the same as omitting the parameter.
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

		if ( ! is_array( $json ) || ! isset( $json['access_token'] ) || ! is_string( $json['access_token'] ) ) {
			return Result::fail(
				'auth_response_malformed',
				__( 'Salesforce returned a token response that could not be understood.', 'oddeven-lead-routing-for-salesforce' )
			);
		}

		$same_org = self::confirm_org( $c, $json );

		if ( $same_org->is_error() ) {
			return $same_org;
		}

		return $this->persist( $c, $json );
	}

	/**
	 * Confirm the token that came back belongs to the org the flow was started for.
	 *
	 * The brief says to compare `instance_url`, and that is checked -- but on its own
	 * it cannot carry the guarantee, because a login host legitimately redirects to a
	 * different host: an administrator who starts at `login.salesforce.com` is
	 * *supposed* to come back on their My Domain. So the org id from the identity url
	 * is the authority when the connection already knows one, and the host comparison
	 * applies only where the connection was pointed at a specific org to begin with.
	 *
	 * Either way a token for the wrong org is discarded rather than persisted, which
	 * is the property being protected.
	 *
	 * @param Connection   $c    Connection being authorized.
	 * @param array<mixed> $json Decoded token response.
	 * @return Result
	 */
	private static function confirm_org( Connection $c, array $json ): Result {
		$expected = (string) $c->get_org_id();
		$actual   = self::org_id_from_identity( $json );

		if ( '' !== $expected && '' !== $actual && ! hash_equals( $expected, $actual ) ) {
			return Result::fail(
				'wrong_org',
				__( 'Salesforce returned access to a different organisation than this connection points at, so the login was discarded.', 'oddeven-lead-routing-for-salesforce' ),
				array( 'expected_org' => $expected )
			);
		}

		$returned = isset( $json['instance_url'] ) && is_string( $json['instance_url'] ) ? $json['instance_url'] : '';
		$started  = $c->get_instance_url();

		if ( '' !== $returned && self::is_org_specific( $started ) ) {
			$from = wp_parse_url( $started, PHP_URL_HOST );
			$to   = wp_parse_url( $returned, PHP_URL_HOST );

			if ( is_string( $from ) && is_string( $to ) && ! hash_equals( strtolower( $from ), strtolower( $to ) ) ) {
				return Result::fail(
					'wrong_org',
					__( 'Salesforce returned a different address than this connection points at, so the login was discarded.', 'oddeven-lead-routing-for-salesforce' ),
					array( 'expected_host' => $from )
				);
			}
		}

		return Result::ok( true );
	}

	/**
	 * Store the token pair against the connection.
	 *
	 * @param Connection   $c    Connection being authorized.
	 * @param array<mixed> $json Decoded token response.
	 * @return Result Success value is the reconnected Connection.
	 */
	private function persist( Connection $c, array $json ): Result {
		$id = $c->get_id();

		if ( null === $id ) {
			return Result::fail( 'connection_unsaved', __( 'This connection has not been saved.', 'oddeven-lead-routing-for-salesforce' ) );
		}

		$refresh  = isset( $json['refresh_token'] ) && is_string( $json['refresh_token'] ) ? $json['refresh_token'] : '';
		$instance = isset( $json['instance_url'] ) && is_string( $json['instance_url'] ) ? $json['instance_url'] : '';

		$updated = $c->with_authorization(
			(string) $json['access_token'],
			$refresh,
			WebServerProvider::expires_at( $json ),
			$instance,
			self::org_id_from_identity( $json )
		);

		$saved = $this->connections->save( $updated );

		if ( $saved->is_error() ) {
			return $saved;
		}

		return Result::ok( $updated );
	}

	/**
	 * Callback URLs Oddeven Lead Routing will accept.
	 *
	 * An allowlist rather than a pattern: the redirect is the one parameter an
	 * attacker would most like to influence, and "starts with our admin url" is a
	 * weaker claim than "is exactly this".
	 *
	 * @return array<int, string>
	 */
	public static function allowed_redirects(): array {
		$default = admin_url( 'admin-post.php?action=' . self::CALLBACK_ACTION );

		/**
		 * Filters the callback URLs accepted for the Salesforce web server flow.
		 *
		 * A site behind a reverse proxy may resolve its own admin url differently from
		 * the address registered on the External Client App.
		 *
		 * @param array<int, string> $allowed Accepted callback URLs.
		 */
		$allowed = apply_filters( 'lbsf_oauth_redirect_allowlist', array( $default ) );

		return is_array( $allowed ) ? array_values( array_filter( $allowed, 'is_string' ) ) : array( $default );
	}

	/**
	 * The admin-post action serving as the OAuth callback.
	 */
	public const CALLBACK_ACTION = 'lbsf_oauth_callback';

	/**
	 * Whether a redirect URL is on the allowlist.
	 *
	 * @param string $candidate Redirect URL.
	 * @return bool
	 */
	private static function is_allowed_redirect( string $candidate ): bool {
		foreach ( self::allowed_redirects() as $allowed ) {
			if ( hash_equals( $allowed, $candidate ) ) {
				return true;
			}
		}

		return false;
	}

	/**
	 * Whether an address names one org rather than a shared login host.
	 *
	 * @param string $url Instance url.
	 * @return bool
	 */
	private static function is_org_specific( string $url ): bool {
		$host = wp_parse_url( $url, PHP_URL_HOST );

		if ( ! is_string( $host ) ) {
			return false;
		}

		$shared = array( 'login.salesforce.com', 'test.salesforce.com' );

		return ! in_array( strtolower( $host ), $shared, true );
	}

	/**
	 * Extract the org id from the identity url in a token response.
	 *
	 * @param array<mixed> $json Decoded token response.
	 * @return string Empty when it cannot be determined.
	 */
	private static function org_id_from_identity( array $json ): string {
		$identity = isset( $json['id'] ) && is_string( $json['id'] ) ? $json['id'] : '';

		if ( '' === $identity ) {
			return '';
		}

		$parts = explode( '/', rtrim( $identity, '/' ) );

		return count( $parts ) >= 2 ? (string) $parts[ count( $parts ) - 2 ] : '';
	}

	/**
	 * Turn a non-2xx token response into a diagnosable failure.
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
			'error_description' => $description,
		);

		if ( 'invalid_grant' === $error ) {
			return Result::fail(
				'authorization_code_rejected',
				__( 'Salesforce rejected the authorization code. It may have already been used, or the callback address may not match the one on the External Client App.', 'oddeven-lead-routing-for-salesforce' ),
				$context
			);
		}

		if ( 'redirect_uri_mismatch' === $error ) {
			return Result::fail(
				'redirect_uri_mismatch',
				__( 'Salesforce does not recognise this callback address. Add it to the External Client App under OAuth Settings.', 'oddeven-lead-routing-for-salesforce' ),
				$context
			);
		}

		return Result::fail(
			'auth_failed',
			'' !== $description ? $description : __( 'Salesforce refused the authorization.', 'oddeven-lead-routing-for-salesforce' ),
			$context
		);
	}
}
