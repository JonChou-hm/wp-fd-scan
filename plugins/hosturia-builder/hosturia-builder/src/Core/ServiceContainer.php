<?php
/**
 * Minimal lazy service container.
 *
 * @package Hosturia\Builder
 */

declare(strict_types=1);

namespace Hosturia\Builder\Core;

use InvalidArgumentException;

defined( 'ABSPATH' ) || exit;

/**
 * Services are built on first use, so a request only pays for what it needs.
 */
final class ServiceContainer {

	/**
	 * Factories keyed by service id.
	 *
	 * @var array<string, callable(ServiceContainer): object>
	 */
	private array $factories = array();

	/**
	 * Built service instances keyed by service id.
	 *
	 * @var array<string, object>
	 */
	private array $instances = array();

	/**
	 * Register a service factory.
	 *
	 * @param string                             $id      Service id (usually the class name).
	 * @param callable(ServiceContainer): object $factory Factory that builds the service.
	 */
	public function set( string $id, callable $factory ): void {
		$this->factories[ $id ] = $factory;
		unset( $this->instances[ $id ] );
	}

	/**
	 * Get (and build on first use) a service.
	 *
	 * @template T of object
	 * @param class-string<T>|string $id Service id.
	 * @return T|object
	 * @throws InvalidArgumentException When the service is unknown.
	 */
	public function get( string $id ): object {
		if ( isset( $this->instances[ $id ] ) ) {
			return $this->instances[ $id ];
		}

		if ( ! isset( $this->factories[ $id ] ) ) {
			throw new InvalidArgumentException( 'Unknown service: ' . esc_html( $id ) );
		}

		$this->instances[ $id ] = ( $this->factories[ $id ] )( $this );

		return $this->instances[ $id ];
	}
}
