<?php
/**
 * Türkiye province and district directory.
 *
 * @package DukkanKit
 */

namespace DukkanKit\Domain;

use RuntimeException;

final class DistrictDirectory {
	/** @param array<string, list<string>> $districts */
	private function __construct( private readonly array $districts ) {}

	public static function from_file( string $path ): self {
		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- Reads a bundled local JSON asset, never a URL.
		$json = file_get_contents( $path );
		if ( false === $json ) {
			throw new RuntimeException( 'District directory could not be read.' );
		}
		$data = json_decode( $json, true, 512, JSON_THROW_ON_ERROR );
		return new self( $data );
	}

	public function province_count(): int {
		return count( $this->districts );
	}

	public function district_count(): int {
		return array_sum( array_map( 'count', $this->districts ) );
	}

	/** @return array<string, list<string>> */
	public function all(): array {
		return $this->districts;
	}

	public function canonical_district( string $province, string $district ): ?string {
		$needle = self::normalize( $district );
		if ( '' === $needle || ! isset( $this->districts[ $province ] ) ) {
			return null;
		}
		foreach ( $this->districts[ $province ] as $candidate ) {
			if ( self::normalize( $candidate ) === $needle ) {
				return $candidate;
			}
		}
		return null;
	}

	private static function normalize( string $value ): string {
		$value = preg_replace( '/\s+/u', ' ', trim( $value ) ) ?? '';
		$value = strtr(
			$value,
			array(
				'Ç' => 'ç',
				'Ğ' => 'ğ',
				'I' => 'ı',
				'İ' => 'i',
				'Ö' => 'ö',
				'Ş' => 'ş',
				'Ü' => 'ü',
			)
		);
		return strtolower( $value );
	}
}
