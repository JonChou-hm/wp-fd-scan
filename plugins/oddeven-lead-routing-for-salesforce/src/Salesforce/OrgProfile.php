<?php
/**
 * What the org says about itself.
 *
 * @package OddevenLeadRouting
 */

declare( strict_types = 1 );

namespace OddevenLeadRouting\Salesforce;

use OddevenLeadRouting\Contracts\AuthProviderInterface;
use OddevenLeadRouting\DTO\Connection;
use OddevenLeadRouting\Http\ClientInterface;
use OddevenLeadRouting\Http\Response;
use OddevenLeadRouting\Support\Result;

defined( 'ABSPATH' ) || exit;

/**
 * Asks the org for its own name, instance and release, so the health view can report
 * facts instead of assumptions.
 *
 * The instance name is the point. Salesforce upgrades orgs in waves and every org's
 * date is different, so the only honest way to tell an administrator when *their* org
 * changes is to find out which instance they are on and send them to Trust, which
 * publishes the schedule. A date written into this plugin would be wrong for most
 * readers and would go stale between releases -- the brief says not to hardcode one,
 * and this is how that instruction is kept.
 *
 * Everything here is best effort. A failure is not a broken connection: it means this
 * particular question could not be answered, and the caller reports that rather than
 * inventing an answer.
 */
final class OrgProfile {

	/**
	 * How long an answer is cached, in seconds.
	 *
	 * An org's instance and release change a handful of times a year, so this is
	 * cached hard. It is a read on an admin screen, not a delivery path.
	 */
	private const TTL = 21600;

	/**
	 * HTTP client.
	 *
	 * @var ClientInterface
	 */
	private $http;

	/**
	 * Constructor.
	 *
	 * @param ClientInterface $http HTTP client.
	 */
	public function __construct( ClientInterface $http ) {
		$this->http = $http;
	}

	/**
	 * Describe the org behind a connection.
	 *
	 * @param Connection            $c        Connection to ask through.
	 * @param AuthProviderInterface $provider Provider that can mint a token for it.
	 * @return Result Success value is an array of org facts.
	 */
	public function fetch( Connection $c, AuthProviderInterface $provider ): Result {
		$id = $c->get_id();

		if ( null === $id ) {
			return Result::fail( 'connection_unsaved', __( 'This connection has not been saved.', 'oddeven-lead-routing-for-salesforce' ) );
		}

		$cache_key = 'lbsf_org_profile_' . $id;
		$cached    = get_transient( $cache_key );

		if ( is_array( $cached ) ) {
			return Result::ok( $cached );
		}

		$granted = $provider->get_access_token( $c );

		if ( $granted->is_error() ) {
			return $granted;
		}

		$version = '' !== $c->get_api_version()
			? $c->get_api_version()
			: ( defined( 'LBSF_DEFAULT_API_VERSION' ) ? (string) constant( 'LBSF_DEFAULT_API_VERSION' ) : '62.0' );

		$query = 'SELECT Name, InstanceName, IsSandbox, OrganizationType FROM Organization LIMIT 1';

		$response = $this->http->get(
			$c->get_instance_url() . '/services/data/v' . $version . '/query?q=' . rawurlencode( $query ),
			array( 'Authorization' => 'Bearer ' . (string) $granted->get_value() )
		);

		if ( $response->is_error() ) {
			return $response;
		}

		$http = $response->get_value();

		if ( ! $http instanceof Response ) {
			return Result::fail( 'org_profile_unavailable', __( 'No response from Salesforce.', 'oddeven-lead-routing-for-salesforce' ) );
		}

		if ( ! $http->is_success() ) {
			return Result::fail(
				'org_profile_unavailable',
				__( 'Salesforce did not answer a question about the organisation itself. This does not affect delivery.', 'oddeven-lead-routing-for-salesforce' ),
				array( 'status' => $http->get_status() )
			);
		}

		$json    = $http->get_json();
		$records = isset( $json['records'] ) && is_array( $json['records'] ) ? $json['records'] : array();
		$record  = isset( $records[0] ) && is_array( $records[0] ) ? $records[0] : array();

		if ( array() === $record ) {
			return Result::fail(
				'org_profile_unavailable',
				__( 'Salesforce returned no details about the organisation.', 'oddeven-lead-routing-for-salesforce' )
			);
		}

		$profile = array(
			'name'        => isset( $record['Name'] ) && is_string( $record['Name'] ) ? $record['Name'] : '',
			'instance'    => isset( $record['InstanceName'] ) && is_string( $record['InstanceName'] ) ? $record['InstanceName'] : '',
			'is_sandbox'  => ! empty( $record['IsSandbox'] ),
			'org_type'    => isset( $record['OrganizationType'] ) && is_string( $record['OrganizationType'] ) ? $record['OrganizationType'] : '',
			'trust_url'   => '',
			'api_version' => $version,
		);

		if ( '' !== $profile['instance'] ) {
			$profile['trust_url'] = 'https://status.salesforce.com/instances/' . rawurlencode( $profile['instance'] );
		}

		set_transient( $cache_key, $profile, self::TTL );

		return Result::ok( $profile );
	}

	/**
	 * Drop a cached answer, so the next read asks the org again.
	 *
	 * @param int $connection_id Connection id.
	 * @return void
	 */
	public static function forget( int $connection_id ): void {
		delete_transient( 'lbsf_org_profile_' . $connection_id );
	}
}
