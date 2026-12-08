<?php

namespace Neuroon\Connector\Registry;

defined( 'ABSPATH' ) || exit;

final class Manifest {
	private $slug;
	private $file;
	private $version;
	private $requires;
	private $capability;
	private $facts;

	public function __construct( array $manifest ) {
		$slug = isset( $manifest['slug'] ) ? (string) $manifest['slug'] : '';
		if ( 1 !== preg_match( '/^neuroon-[a-z0-9-]+$/', $slug ) ) {
			throw new \InvalidArgumentException( 'a Neuroon plugin slug must match ^neuroon-[a-z0-9-]+$' );
		}
		if ( empty( $manifest['version'] ) || ! is_string( $manifest['version'] ) ) {
			throw new \InvalidArgumentException( 'a Neuroon plugin manifest needs a version' );
		}
		if ( 1 !== preg_match( '/^[0-9A-Za-z.+-]+\z/', $manifest['version'] ) ) {
			throw new \InvalidArgumentException( 'a Neuroon plugin version must match ^[0-9A-Za-z.+-]+$' );
		}
		$this->slug       = $slug;
		$this->file       = isset( $manifest['file'] ) ? (string) $manifest['file'] : '';
		$this->version    = $manifest['version'];
		$this->requires   = isset( $manifest['requires'] ) ? (string) $manifest['requires'] : '^1.0';
		$this->capability = isset( $manifest['capability'] ) ? (string) $manifest['capability'] : '';
		$this->facts      = isset( $manifest['facts'] ) && is_array( $manifest['facts'] ) ? array_values( array_map( 'strval', $manifest['facts'] ) ) : array();
	}

	public function slug(): string {
		return $this->slug;
	}

	public function file(): string {
		return $this->file;
	}

	public function version(): string {
		return $this->version;
	}

	public function requires(): string {
		return $this->requires;
	}

	public function capability(): string {
		return $this->capability;
	}

	public function facts(): array {
		return $this->facts;
	}

	public function active(): bool {
		return true;
	}

	public function satisfied_by( string $connector_version ): bool {
		return VersionConstraint::satisfies( $this->requires, $connector_version );
	}
}
