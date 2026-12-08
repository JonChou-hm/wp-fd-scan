<?php
/** Package preset use cases. */

namespace CepCerto\Application\Package;

use CepCerto\Application\Contracts\PackagePresetRepositoryInterface;

final class PackagePresetService {
	const MAX_PACKAGES = 20;

	/** @var PackagePresetRepositoryInterface */
	private $repository;

	/** @var callable */
	private $id_factory;

	public function __construct( PackagePresetRepositoryInterface $repository, callable $id_factory ) {
		$this->repository = $repository;
		$this->id_factory = $id_factory;
	}

	public function all() {
		$packages = $this->repository->load();
		if ( ! empty( $packages ) ) {
			return array_values( $packages );
		}

		$packages = array( $this->repository->legacy_default() );
		$this->repository->save( $packages );
		return $packages;
	}

	public function find_index( array $packages, $id ) {
		$id = strtolower( (string) $id );
		foreach ( $packages as $index => $package ) {
			if ( strtolower( (string) ( isset( $package['id'] ) ? $package['id'] : '' ) ) === $id ) {
				return $index;
			}
		}
		return false;
	}

	/**
	 * @return array{packages:array<int,array<string,mixed>>,created:bool}
	 */
	public function save( array $input ) {
		$packages = $this->all();
		$id       = isset( $input['id'] ) ? (string) $input['id'] : '';
		$index    = '' !== $id ? $this->find_index( $packages, $id ) : false;

		if ( false === $index && count( $packages ) >= self::MAX_PACKAGES ) {
			throw new PackagePresetException( 'limit' );
		}

		$this->assert_valid( $input );
		$is_default = false !== $index ? ! empty( $packages[ $index ]['is_default'] ) : empty( $packages );
		$name       = trim( (string) $input['name'] );
		$name       = function_exists( 'mb_substr' ) ? mb_substr( $name, 0, 60 ) : substr( $name, 0, 60 );
		$package    = array(
			'id'         => false !== $index ? $packages[ $index ]['id'] : (string) call_user_func( $this->id_factory ),
			'name'       => $name,
			'width'      => (float) $input['width'],
			'height'     => (float) $input['height'],
			'length'     => (float) $input['length'],
			'weight'     => (float) $input['weight'],
			'is_default' => $is_default,
		);

		if ( false === $index ) {
			$packages[] = $package;
		} else {
			$packages[ $index ] = $package;
		}

		$this->persist( $packages, $is_default ? $package : null );
		return array( 'packages' => array_values( $packages ), 'created' => false === $index );
	}

	public function delete( $id ) {
		$packages = $this->all();
		if ( count( $packages ) <= 1 ) {
			throw new PackagePresetException( 'last' );
		}

		$index = $this->find_index( $packages, $id );
		if ( false === $index ) {
			throw new PackagePresetException( 'missing' );
		}

		$was_default = ! empty( $packages[ $index ]['is_default'] );
		array_splice( $packages, $index, 1 );
		$default = null;
		if ( $was_default ) {
			$packages[0]['is_default'] = true;
			$default                   = $packages[0];
		}

		$this->persist( $packages, $default );
		return array_values( $packages );
	}

	public function make_default( $id ) {
		$packages = $this->all();
		$index    = $this->find_index( $packages, $id );
		if ( false === $index ) {
			throw new PackagePresetException( 'missing' );
		}

		foreach ( $packages as $key => $package ) {
			$packages[ $key ]['is_default'] = $key === $index;
		}

		$this->persist( $packages, $packages[ $index ] );
		return array_values( $packages );
	}

	private function assert_valid( array $input ) {
		$name   = isset( $input['name'] ) ? trim( (string) $input['name'] ) : '';
		$width  = isset( $input['width'] ) ? (float) $input['width'] : 0;
		$height = isset( $input['height'] ) ? (float) $input['height'] : 0;
		$length = isset( $input['length'] ) ? (float) $input['length'] : 0;
		$weight = isset( $input['weight'] ) ? (float) $input['weight'] : 0;

		if ( '' === $name || $width < 15.2 || $width > 100 || $height < 10.5 || $height > 100 || $length < 20 || $length > 100 || $weight < 0.01 || $weight > 30 || ( $width + $height + $length ) > 200 ) {
			throw new PackagePresetException( 'invalid' );
		}
	}

	private function persist( array $packages, array $default = null ) {
		$this->repository->save( array_values( $packages ) );
		if ( null !== $default ) {
			$this->repository->sync_legacy_default( $default );
		}
	}
}
