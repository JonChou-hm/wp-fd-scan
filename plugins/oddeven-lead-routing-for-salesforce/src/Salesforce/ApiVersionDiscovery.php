<?php
/**
 * Salesforce API version discovery.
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
 * Asks an org which API versions it supports, and takes the newest.
 *
 * A hardcoded API version is a slow leak. Salesforce ships three releases a year and
 * retires old versions on a published schedule; a plugin pinned to the version that
 * was current when it was written keeps working for a few years and then starts
 * failing on orgs that have moved on, with an error nobody traces back to a constant.
 * Every org can also differ -- a sandbox on a preview release exposes a newer version
 * than production.
 *
 * So the version is discovered once, at connect time, and stored on the connection
 * row. `LBSF_DEFAULT_API_VERSION` remains only as the floor for when discovery cannot
 * run, and falling back to it is logged, because a silent fallback would reintroduce
 * exactly the hardcoded version this exists to remove.
 *
 * `/services/data/` is the one Salesforce endpoint that does not itself need a
 * version in its path, which is what makes it usable for this.
 */
final class ApiVersionDiscovery {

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
	 * Highest API version an org reports.
	 *
	 * @param Connection            $c        Connection to interrogate.
	 * @param AuthProviderInterface $provider Provider supplying the access token.
	 * @return Result Success value is a version string such as `64.0`.
	 */
	public function highest( Connection $c, AuthProviderInterface $provider ): Result {
		if ( '' === $c->get_instance_url() ) {
			return Result::fail(
				'connection_incomplete',
				__( 'This connection has no Salesforce instance url.', 'oddeven-lead-routing-for-salesforce' )
			);
		}

		$token = $provider->get_access_token( $c );

		if ( $token->is_error() ) {
			return $token;
		}

		$response = $this->http->get(
			$c->get_instance_url() . '/services/data/',
			array( 'Authorization' => 'Bearer ' . (string) $token->get_value() )
		);

		if ( $response->is_error() ) {
			return $response;
		}

		$http = $response->get_value();

		if ( ! $http instanceof Response ) {
			return Result::fail(
				'version_discovery_failed',
				__( 'No response from Salesforce when asking which API versions it supports.', 'oddeven-lead-routing-for-salesforce' )
			);
		}

		if ( ! $http->is_success() ) {
			return Result::fail(
				'version_discovery_failed',
				__( 'Salesforce did not return its list of API versions.', 'oddeven-lead-routing-for-salesforce' ),
				array( 'status' => $http->get_status() )
			);
		}

		$version = self::newest( $http->get_json() );

		if ( '' === $version ) {
			return Result::fail(
				'version_discovery_empty',
				__( 'Salesforce returned no usable API versions.', 'oddeven-lead-routing-for-salesforce' ),
				array( 'status' => $http->get_status() )
			);
		}

		return Result::ok( $version, array( 'status' => $http->get_status() ) );
	}

	/**
	 * Newest version in a `/services/data/` response.
	 *
	 * Compared numerically rather than as strings, because `9.0` sorts above `64.0`
	 * lexically and Salesforce has been through both.
	 *
	 * @param array<mixed>|null $json Decoded response body.
	 * @return string Empty when nothing usable was found.
	 */
	private static function newest( ?array $json ): string {
		if ( null === $json ) {
			return '';
		}

		$best  = '';
		$value = -1.0;

		foreach ( $json as $entry ) {
			if ( ! is_array( $entry ) || ! isset( $entry['version'] ) || ! is_scalar( $entry['version'] ) ) {
				continue;
			}

			$candidate = trim( (string) $entry['version'] );

			if ( 1 !== preg_match( '/^[0-9]+(\.[0-9]+)?$/', $candidate ) ) {
				continue;
			}

			if ( (float) $candidate > $value ) {
				$value = (float) $candidate;
				$best  = $candidate;
			}
		}

		return $best;
	}
}
