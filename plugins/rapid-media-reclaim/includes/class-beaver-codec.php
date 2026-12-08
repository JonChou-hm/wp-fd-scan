<?php
/**
 * Bounded, non-instantiating Beaver storage and journal codec.
 *
 * @package SafeMediaCleaner
 */

namespace SafeMediaCleaner;

defined( 'ABSPATH' ) || exit;

/** Only canonical trees of scalars, arrays and exact public stdClass are writable. */
final class Beaver_Codec {
	// phpcs:disable WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode, WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_decode -- Bounded versioned raw-byte journal encoding, never executable code.
	/**
	 * Decode inert objects, copy into safe stdClass, then require canonical bytes.
	 *
	 * @param string $bytes Bounded raw storage.
	 * @throws \RuntimeException Unsupported storage or exhausted budget.
	 */
	public static function decode( string $bytes ): array {
		if ( strlen( $bytes ) > Merge::SOURCE_BYTES ) {
			throw new \RuntimeException( 'merge_source_oversized' );
		}
		// phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged, WordPress.PHP.DiscouragedPHPFunctions.serialize_unserialize -- No classes allowed; raw bytes and native depth bounded before copying.
		$value = @unserialize(
			$bytes,
			array(
				'allowed_classes' => false,
				'max_depth'       => 96,
			)
		);
		if ( false === $value ) {
			throw new \RuntimeException( 'merge_source_malformed' );
		}
		$nodes = 0;
		$value = self::copy( $value, false, 0, $nodes );
		// phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.serialize_serialize -- Only validated, freshly copied public stdClass/arrays/scalars reach serialization.
		if ( serialize( $value ) !== $bytes ) {
			// Copying removes aliases; canonical equality also rejects duplicate keys,
			// visibility tricks, trailing bytes and noncanonical scalar encodings.
			throw new \RuntimeException( 'merge_source_noncanonical' );
		}
		if ( ! is_array( $value ) ) {
			throw new \RuntimeException( 'beaver_unsupported_format' );
		}
		// phpcs:ignore WordPress.WP.AlternativeFunctions.json_encode_json_encode -- Strict JSON budget check must reject invalid UTF8 rather than repair the stored value.
		$json = json_encode( $value );
		if ( false === $json || strlen( $json ) > 65536 ) {
			throw new \RuntimeException( 'merge_source_oversized' );
		}
		return $value;
	}

	/**
	 * Validate a caller's tree and project it to arrays for the existing typed writer.
	 *
	 * @param mixed $value Decoded layout.
	 * @throws \RuntimeException Unsupported tree.
	 */
	public static function arrays( $value ): array {
		$nodes = 0;
		$plain = self::copy( $value, true, 0, $nodes );
		if ( ! is_array( $plain ) || ! is_array( $value ) ) {
			throw new \RuntimeException( 'beaver_unsupported_format' );
		}
		return $plain;
	}

	/**
	 * Copy with a shared work budget; never call methods or autoload class names.
	 *
	 * @param mixed $value Inert value.
	 * @param bool  $arrays Project objects to arrays.
	 * @param int   $depth Current depth.
	 * @param int   $nodes Shared work counter.
	 * @throws \RuntimeException Unsupported value or exhausted budget.
	 */
	private static function copy( $value, bool $arrays, int $depth, int &$nodes ) {
		if ( ++$nodes > 20000 ) {
			throw new \RuntimeException( 'merge_source_budget' );
		}
		if ( $depth > 24 ) {
			throw new \RuntimeException( 'merge_source_too_deep' );
		}
		$object = is_object( $value );
		if ( $object ) {
			$props = (array) $value;
			if ( $value instanceof \__PHP_Incomplete_Class && 'stdClass' === ( $props['__PHP_Incomplete_Class_Name'] ?? '' ) ) {
				unset( $props['__PHP_Incomplete_Class_Name'] );
			} elseif ( 'stdClass' !== get_class( $value ) ) {
				throw new \RuntimeException( 'merge_source_object_rejected' );
			}
			$value = $props;
		}
		if ( is_array( $value ) ) {
			$result = $object && ! $arrays ? new \stdClass() : array();
			foreach ( $value as $key => $child ) {
				if ( false !== strpos( (string) $key, "\0" ) || '__PHP_Incomplete_Class_Name' === $key ) {
					throw new \RuntimeException( 'merge_source_object_rejected' );
				}
				$child = self::copy( $child, $arrays, $depth + 1, $nodes );
				if ( is_object( $result ) ) {
					$result->{ (string) $key} = $child;
				} else {
					$result[ $key ] = $child;
				}
			}
			return $result;
		}
		if ( null !== $value && ! is_scalar( $value ) ) {
			throw new \RuntimeException( 'merge_source_malformed' );
		}
		return $value;
	}

	/**
	 * Restore each original container type and property order after a typed edit.
	 *
	 * @param mixed $original Validated original tree.
	 * @param mixed $changed Typed rewritten projection with identical keys.
	 */
	public static function restore( $original, $changed ) {
		if ( ! is_array( $changed ) ) {
			return $changed;
		}
		$result = is_object( $original ) ? new \stdClass() : array();
		$shape  = (array) $original;
		foreach ( $changed as $key => $child ) {
			$child = self::restore( $shape[ $key ], $child );
			if ( is_object( $result ) ) {
				$result->{ (string) $key} = $child;
			} else {
				$result[ $key ] = $child;
			}
		}
		return $result;
	}

	/**
	 * JSON-safe versioned snapshot; raw bytes, rather than JSON, preserve shape.
	 *
	 * @param array $value Validated layout.
	 */
	public static function snapshot( array $value ): array {
		// phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.serialize_serialize -- Input is the validated typed writer result; decode below independently verifies the complete tree.
		$bytes = serialize( $value );
		self::decode( $bytes );
		return array(
			'encoding' => 'beaver-raw:1',
			'bytes'    => base64_encode( $bytes ),
			'sha256'   => hash( 'sha256', $bytes ),
		);
	}

	/**
	 * Verify a persisted snapshot before any CAS, including a no-op retry.
	 *
	 * @param mixed $snapshot Versioned journal side.
	 * @throws \RuntimeException Corrupt representation or unsafe bytes.
	 */
	public static function snapshot_bytes( $snapshot ): string {
		if ( ! is_array( $snapshot ) || array_keys( $snapshot ) !== array( 'encoding', 'bytes', 'sha256' ) || 'beaver-raw:1' !== $snapshot['encoding'] || ! is_string( $snapshot['bytes'] ) || strlen( $snapshot['bytes'] ) > 349528 || ! is_string( $snapshot['sha256'] ) ) {
			throw new \RuntimeException( 'beaver_journal_representation' );
		}
		$bytes = base64_decode( $snapshot['bytes'], true );
		if ( false === $bytes || base64_encode( $bytes ) !== $snapshot['bytes'] || ! hash_equals( hash( 'sha256', $bytes ), $snapshot['sha256'] ) ) {
			throw new \RuntimeException( 'beaver_journal_fingerprint' );
		}
		self::decode( $bytes );
		return $bytes;
	}
}
