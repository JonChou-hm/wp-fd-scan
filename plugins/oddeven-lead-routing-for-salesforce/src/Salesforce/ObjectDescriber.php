<?php
/**
 * Salesforce object metadata.
 *
 * @package OddevenLeadRouting
 */

declare( strict_types = 1 );

namespace OddevenLeadRouting\Salesforce;

use OddevenLeadRouting\Data\ConnectionRepository;
use OddevenLeadRouting\DTO\Connection;
use OddevenLeadRouting\DTO\Feed;
use OddevenLeadRouting\Http\ClientInterface;
use OddevenLeadRouting\Http\Response;
use OddevenLeadRouting\Support\Result;

defined( 'ABSPATH' ) || exit;

/**
 * Asks an org what a given object's fields actually are.
 *
 * This is what makes a mapping editor able to refuse a mapping that cannot work. Until
 * now the editor accepted any Salesforce field name typed into it, which is how a
 * client ended up pointing a free-text subject field at `Lead.Salutation` -- a
 * restricted picklist. Salesforce answered every post with HTTP 200 and rejected every
 * record, and the plugin they were using logged it as "entry created TRUE".
 *
 * The trade this makes, stated plainly: the mapping editor stops being purely local.
 * It now depends on an authenticated call to the org, so it is slower on a cold cache
 * and unavailable when the connection is broken. That is worth it, because the
 * alternative is validating at send time -- which means finding out from an empty
 * Salesforce report a week later.
 *
 * Cached per connection, object and API version. Salesforce metadata changes when an
 * administrator changes it, which is rare and deliberate, so a long cache with an
 * explicit refresh is right; a short one would put a network round trip in front of
 * every page load of the editor.
 */
final class ObjectDescriber {

	/**
	 * How long a description is trusted.
	 */
	private const TTL = 12 * HOUR_IN_SECONDS;

	/**
	 * Transient prefix.
	 */
	private const CACHE_PREFIX = 'lbsf_describe_';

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
	 * Constructor.
	 *
	 * @param ClientInterface      $http        HTTP client.
	 * @param ConnectionRepository $connections Connection store.
	 * @param AuthProviderRegistry $auth        Auth provider lookup.
	 */
	public function __construct( ClientInterface $http, ConnectionRepository $connections, AuthProviderRegistry $auth ) {
		$this->http        = $http;
		$this->connections = $connections;
		$this->auth        = $auth;
	}

	/**
	 * Describe the object a feed targets.
	 *
	 * @param Feed $feed    Feed.
	 * @param bool $refresh Ignore any cached copy.
	 * @return Result Success value is a list of field descriptions keyed by API name.
	 */
	public function for_feed( Feed $feed, bool $refresh = false ): Result {
		$sobject = trim( (string) $feed->get_sobject() );

		if ( '' === $sobject ) {
			return Result::fail( 'feed_misconfigured', __( 'This feed has no Salesforce object.', 'oddeven-lead-routing-for-salesforce' ) );
		}

		$external_id = (string) $feed->get_connection_external_id();

		if ( '' === $external_id ) {
			return Result::fail( 'connection_missing', __( 'This feed has no Salesforce connection.', 'oddeven-lead-routing-for-salesforce' ) );
		}

		$loaded = $this->connections->get_by_external_id( $external_id );

		if ( $loaded->is_error() ) {
			return $loaded;
		}

		$connection = $loaded->get_value();

		if ( ! $connection instanceof Connection ) {
			return Result::fail( 'connection_missing', __( 'This feed has no Salesforce connection.', 'oddeven-lead-routing-for-salesforce' ) );
		}

		return $this->describe( $connection, $sobject, $refresh );
	}

	/**
	 * Describe one object on one connection.
	 *
	 * @param Connection $connection Connection to ask.
	 * @param string     $sobject    sObject API name.
	 * @param bool       $refresh    Ignore any cached copy.
	 * @return Result Success value is a list of field descriptions keyed by API name.
	 */
	public function describe( Connection $connection, string $sobject, bool $refresh = false ): Result {
		if ( $connection->is_credential_free() ) {
			// Web-to-Lead has no API to ask. Its field names are the endpoint's own, not
			// an object's, and there is nothing to validate them against.
			return Result::fail(
				'describe_unavailable',
				__( 'This connection cannot look up Salesforce fields, because the basic method does not sign in to Salesforce.', 'oddeven-lead-routing-for-salesforce' )
			);
		}

		$key = $this->cache_key( $connection, $sobject );

		if ( ! $refresh ) {
			$cached = get_transient( $key );

			if ( is_array( $cached ) ) {
				return Result::ok( $cached, array( 'cached' => true ) );
			}
		}

		// Connections from find()/find_all() carry no secrets by design, so a caller
		// holding one from a listing cannot authenticate with it. Re-fetching through
		// the repository is cheaper than making every caller remember which accessor
		// decrypts -- a distinction that has caught this codebase more than once.
		if ( '' === $connection->get_client_secret() && '' !== $connection->get_external_id() ) {
			$hydrated = $this->connections->get_by_external_id( $connection->get_external_id() );

			if ( $hydrated->is_ok() && $hydrated->get_value() instanceof Connection ) {
				$connection = $hydrated->get_value();
			}
		}

		$provider = $this->auth->for_connection( $connection );

		if ( null === $provider ) {
			return Result::fail(
				'auth_flow_unsupported',
				__( 'This connection uses a sign-in method Oddeven Lead Routing does not implement.', 'oddeven-lead-routing-for-salesforce' )
			);
		}

		$token = $provider->get_access_token( $connection );

		if ( $token->is_error() ) {
			return $token;
		}

		$response = $this->http->get(
			$this->endpoint( $connection, $sobject ),
			array( 'Authorization' => 'Bearer ' . (string) $token->get_value() )
		);

		if ( $response->is_error() ) {
			return $response;
		}

		$http = $response->get_value();

		if ( ! $http instanceof Response ) {
			return Result::fail( 'http_no_response', __( 'No response from Salesforce.', 'oddeven-lead-routing-for-salesforce' ) );
		}

		if ( ! $http->is_success() ) {
			return Result::fail(
				'describe_failed',
				sprintf(
					/* translators: %s: Salesforce object name. */
					__( 'Salesforce would not describe "%s". Check the object name, and that the connection\'s user can see it.', 'oddeven-lead-routing-for-salesforce' ),
					$sobject
				),
				array( 'status' => $http->get_status() )
			);
		}

		$fields = self::fields_from( $http->get_json() );

		if ( array() === $fields ) {
			return Result::fail(
				'describe_empty',
				__( 'Salesforce returned no fields for that object.', 'oddeven-lead-routing-for-salesforce' )
			);
		}

		set_transient( $key, $fields, self::TTL );

		return Result::ok( $fields, array( 'cached' => false ) );
	}

	/**
	 * Forget every cached description for a connection.
	 *
	 * Called when a connection changes, because a different org has different fields.
	 *
	 * @param Connection $connection Connection.
	 * @param string     $sobject    Object to forget, or empty for the common ones.
	 * @return void
	 */
	public function forget( Connection $connection, string $sobject = '' ): void {
		if ( '' !== $sobject ) {
			delete_transient( $this->cache_key( $connection, $sobject ) );

			return;
		}

		foreach ( array( 'Lead', 'Contact', 'Account', 'Case', 'Opportunity' ) as $common ) {
			delete_transient( $this->cache_key( $connection, $common ) );
		}
	}

	/**
	 * Reduce a describe response to the parts a mapping editor needs.
	 *
	 * Non-createable fields are dropped outright. An autonumber, a formula or a rollup
	 * cannot be written to, so offering one in a dropdown is offering a mapping that
	 * can only fail.
	 *
	 * @param array<mixed>|null $json Decoded describe response.
	 * @return array<string, array<string, mixed>> Field descriptions keyed by API name.
	 */
	private static function fields_from( ?array $json ): array {
		if ( null === $json || ! isset( $json['fields'] ) || ! is_array( $json['fields'] ) ) {
			return array();
		}

		$fields = array();

		foreach ( $json['fields'] as $field ) {
			if ( ! is_array( $field ) || ! isset( $field['name'] ) || ! is_string( $field['name'] ) ) {
				continue;
			}

			if ( empty( $field['createable'] ) ) {
				continue;
			}

			$values = array();

			if ( isset( $field['picklistValues'] ) && is_array( $field['picklistValues'] ) ) {
				foreach ( $field['picklistValues'] as $value ) {
					if ( is_array( $value ) && isset( $value['value'] ) && is_scalar( $value['value'] ) && ! empty( $value['active'] ) ) {
						$values[] = (string) $value['value'];
					}
				}
			}

			$fields[ $field['name'] ] = array(
				'name'       => $field['name'],
				'label'      => isset( $field['label'] ) && is_string( $field['label'] ) ? $field['label'] : $field['name'],
				'type'       => isset( $field['type'] ) && is_string( $field['type'] ) ? $field['type'] : 'string',
				'custom'     => ! empty( $field['custom'] ),
				'required'   => empty( $field['nillable'] ) && empty( $field['defaultedOnCreate'] ),
				'restricted' => ! empty( $field['restrictedPicklist'] ),
				'values'     => $values,
				'length'     => isset( $field['length'] ) && is_numeric( $field['length'] ) ? (int) $field['length'] : 0,
			);
		}

		return $fields;
	}

	/**
	 * Describe endpoint for an object.
	 *
	 * @param Connection $connection Connection.
	 * @param string     $sobject    sObject API name.
	 * @return string
	 */
	private function endpoint( Connection $connection, string $sobject ): string {
		$version = $connection->get_api_version();

		if ( '' === $version ) {
			$version = defined( 'LBSF_DEFAULT_API_VERSION' ) ? (string) constant( 'LBSF_DEFAULT_API_VERSION' ) : '';
		}

		return $connection->get_instance_url() . '/services/data/v' . $version . '/sobjects/' . rawurlencode( $sobject ) . '/describe';
	}

	/**
	 * Cache key for one object on one connection.
	 *
	 * Includes the API version, because a version change can change the field set.
	 *
	 * @param Connection $connection Connection.
	 * @param string     $sobject    sObject API name.
	 * @return string
	 */
	private function cache_key( Connection $connection, string $sobject ): string {
		return self::CACHE_PREFIX . md5( $connection->get_external_id() . '|' . $connection->get_api_version() . '|' . $sobject );
	}
}
