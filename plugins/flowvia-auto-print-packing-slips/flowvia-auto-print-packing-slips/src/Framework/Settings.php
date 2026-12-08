<?php
/**
 * All plugin settings in one option array, with defaults and encrypted secret keys.
 *
 * @package Flowvia\AutoPrintPackingSlips
 */

namespace Flowvia\AutoPrintPackingSlips\Framework;

use Flowvia\AutoPrintPackingSlips\Framework\Support\Crypto;

defined( 'ABSPATH' ) || exit;

final class Settings {

	/** @var array<string, mixed>|null */
	private ?array $stored = null;

	/**
	 * @param array<string, mixed> $defaults
	 * @param string[]             $secrets Keys whose values are encrypted at rest.
	 */
	public function __construct(
		private string $option_name,
		private array $defaults,
		private array $secrets,
		private Crypto $crypto
	) {}

	public function option_name(): string {
		return $this->option_name;
	}

	public function get( string $key, mixed $fallback = null ): mixed {
		$stored = $this->stored();
		$value  = array_key_exists( $key, $stored ) ? $stored[ $key ] : ( $this->defaults[ $key ] ?? $fallback );

		if ( $this->is_secret( $key ) && is_string( $value ) ) {
			return $this->crypto->decrypt( $value );
		}
		return $value;
	}

	/** @return array<string, mixed> Settings merged with defaults (secrets decrypted). */
	public function all(): array {
		$all = array();
		foreach ( array_keys( array_merge( $this->defaults, $this->stored() ) ) as $key ) {
			$all[ $key ] = $this->get( $key );
		}
		return $all;
	}

	/** True when a secret has a stored value (without decrypting it). */
	public function has( string $key ): bool {
		$stored = $this->stored();
		return isset( $stored[ $key ] ) && '' !== $stored[ $key ];
	}

	public function set( string $key, mixed $value ): bool {
		return $this->update( array( $key => $value ) );
	}

	/** @param array<string, mixed> $values */
	public function update( array $values ): bool {
		$stored = $this->stored();
		foreach ( $values as $key => $value ) {
			if ( $this->is_secret( $key ) && is_string( $value ) ) {
				$value = $this->crypto->encrypt( $value );
			}
			$stored[ $key ] = $value;
		}
		$this->stored = $stored;
		return update_option( $this->option_name, $stored, false );
	}

	public function forget( string $key ): bool {
		$stored = $this->stored();
		unset( $stored[ $key ] );
		$this->stored = $stored;
		return update_option( $this->option_name, $stored, false );
	}

	public function delete_all(): bool {
		$this->stored = array();
		return delete_option( $this->option_name );
	}

	public function is_secret( string $key ): bool {
		return in_array( $key, $this->secrets, true );
	}

	/** @return array<string, mixed> */
	private function stored(): array {
		if ( null === $this->stored ) {
			$value        = get_option( $this->option_name, array() );
			$this->stored = is_array( $value ) ? $value : array();
		}
		return $this->stored;
	}
}
