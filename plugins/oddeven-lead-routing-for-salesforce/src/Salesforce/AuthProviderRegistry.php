<?php
/**
 * Auth provider lookup.
 *
 * @package OddevenLeadRouting
 */

declare( strict_types = 1 );

namespace OddevenLeadRouting\Salesforce;

use OddevenLeadRouting\Contracts\AuthProviderInterface;
use OddevenLeadRouting\DTO\Connection;

defined( 'ABSPATH' ) || exit;

/**
 * Resolves the auth provider for a connection, by its flow.
 *
 * This is the seam that keeps a second OAuth flow from touching anything else. A
 * transport asks the registry for a provider and calls `get_access_token()`; it never
 * learns which flow answered. Adding the web server flow with PKCE means registering
 * one more provider here and changing nothing in the transport layer.
 *
 * If a future flow ever forces a change below this interface, the interface was
 * wrong -- that is the design check, and it is meant to be applied deliberately
 * rather than discovered later.
 *
 * The username-password flow is not registered, and will not be.
 */
final class AuthProviderRegistry {

	/**
	 * Providers keyed by flow id.
	 *
	 * @var array<string, AuthProviderInterface>
	 */
	private $providers = array();

	/**
	 * Register a provider.
	 *
	 * @param AuthProviderInterface $provider Provider to register.
	 * @return void
	 */
	public function add( AuthProviderInterface $provider ): void {
		$this->providers[ $provider->get_flow_id() ] = $provider;
	}

	/**
	 * Provider for a connection's flow.
	 *
	 * @param Connection $connection Connection to authenticate.
	 * @return AuthProviderInterface|null Null when no provider handles the flow.
	 */
	public function for_connection( Connection $connection ): ?AuthProviderInterface {
		return $this->providers[ $connection->get_auth_flow() ] ?? null;
	}

	/**
	 * Flows that currently have a provider.
	 *
	 * @return array<int, string>
	 */
	public function flows(): array {
		return array_keys( $this->providers );
	}
}
