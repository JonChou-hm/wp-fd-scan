<?php
/**
 * Contract for Salesforce OAuth flows.
 *
 * @package OddevenLeadRouting
 */

declare( strict_types = 1 );

namespace OddevenLeadRouting\Contracts;

use OddevenLeadRouting\DTO\Connection;
use OddevenLeadRouting\Support\Result;

defined( 'ABSPATH' ) || exit;

/**
 * Obtains and validates Salesforce access tokens for one OAuth flow.
 *
 * Two flows are supported, both against an External Client App:
 *
 * - `client_credentials` - the default and primary path. No refresh token exists or
 *   is stored; a new access token is minted when the current one expires.
 * - `web_server` - the secondary path, authorization code with PKCE.
 *
 * The OAuth username-password flow must never be implemented. Salesforce retires it
 * in Winter '27 and it is not an acceptable fallback under any circumstance.
 */
interface AuthProviderInterface {

	/**
	 * Stable machine identifier for the flow this provider implements.
	 *
	 * Matches the `auth_flow` column of the connections table. One of
	 * `client_credentials` or `web_server`.
	 *
	 * @return string
	 */
	public function get_flow_id(): string;

	/**
	 * Return a usable access token for the connection.
	 *
	 * Implementations handle expiry internally: if the stored token is still valid
	 * it is returned as is, otherwise a new one is obtained and persisted before
	 * returning. Callers never inspect expiry themselves.
	 *
	 * @param Connection $c Connection to authenticate.
	 * @return Result Success value is the bearer token as a string.
	 */
	public function get_access_token( Connection $c ): Result;

	/**
	 * Check the connection's credentials against Salesforce.
	 *
	 * Used by the "Test connection" action and after credentials are saved. Updates
	 * the connection's status, org id and verification timestamp as a side effect.
	 *
	 * @param Connection $c Connection to verify.
	 * @return Result Success value is an array of org identity details.
	 */
	public function verify( Connection $c ): Result;
}
