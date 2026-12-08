<?php
/**
 * Minimal service container: shared (singleton) bindings resolved lazily.
 *
 * @package Flowvia\AutoPrintPackingSlips
 */

namespace Flowvia\AutoPrintPackingSlips\Framework;

defined( 'ABSPATH' ) || exit;

final class Container {

	/** @var array<string, callable> */
	private array $factories = array();

	/** @var array<string, mixed> */
	private array $instances = array();

	/**
	 * Bind a factory. The factory receives the container and is called once.
	 */
	public function singleton( string $id, callable $factory ): void {
		$this->factories[ $id ] = $factory;
		unset( $this->instances[ $id ] );
	}

	/**
	 * Store an already-built instance.
	 */
	public function instance( string $id, mixed $value ): void {
		$this->instances[ $id ] = $value;
	}

	public function has( string $id ): bool {
		return isset( $this->instances[ $id ] ) || isset( $this->factories[ $id ] );
	}

	/**
	 * Resolve a service. Unbound class names with no constructor arguments are auto-built.
	 */
	public function get( string $id ): mixed {
		if ( array_key_exists( $id, $this->instances ) ) {
			return $this->instances[ $id ];
		}
		if ( isset( $this->factories[ $id ] ) ) {
			$this->instances[ $id ] = ( $this->factories[ $id ] )( $this );
			return $this->instances[ $id ];
		}
		if ( class_exists( $id ) ) {
			$this->instances[ $id ] = new $id();
			return $this->instances[ $id ];
		}
		throw new \InvalidArgumentException( sprintf( 'Service "%s" is not registered.', esc_html( $id ) ) );
	}
}
