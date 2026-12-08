<?php
/**
 * Text length limits that TagDuck sets (`GET /me` → `limits`).
 *
 * @package TagDuck
 */

namespace TagDuck;

defined( 'ABSPATH' ) || exit;

/**
 * The batch context and the per-photo context have a maximum length that TagDuck can change without a plugin
 * release. The values come from the cached `/me` answer; while unknown the fallback applies.
 */
final class Limits {

	/** Used while TagDuck has not told us (no cache yet, or an older cache). */
	public const FALLBACK = 500;

	/**
	 * Both limits from a `/me` response body (`limits` block).
	 *
	 * @param mixed $limits The `limits` value of the response, or anything else when absent.
	 * @return array{contextMaxLength:int,perImageContextMaxLength:int}
	 */
	public static function normalize( $limits ): array {
		$limits = is_array( $limits ) ? $limits : array();
		$read   = static function ( $value ): int {
			return is_numeric( $value ) && (int) $value > 0 ? (int) $value : self::FALLBACK;
		};

		return array(
			'contextMaxLength'         => $read( $limits['contextMaxLength'] ?? null ),
			'perImageContextMaxLength' => $read( $limits['perImageContextMaxLength'] ?? null ),
		);
	}

	/**
	 * Both limits from a connection payload (`{ ok, data: { limits } }`) or the fallback.
	 *
	 * @param array<string,mixed>|null $payload Connection payload.
	 * @return array{contextMaxLength:int,perImageContextMaxLength:int}
	 */
	public static function from_payload( ?array $payload ): array {
		$data = ( null !== $payload && ! empty( $payload['ok'] ) && isset( $payload['data'] ) && is_array( $payload['data'] ) ) ? $payload['data'] : array();

		return self::normalize( $data['limits'] ?? null );
	}

	/**
	 * Both limits from the cached `/me` result (no API call).
	 *
	 * @return array{contextMaxLength:int,perImageContextMaxLength:int}
	 */
	public static function current(): array {
		$cached = get_transient( Options::CONNECTION_CACHE );

		return self::from_payload( is_array( $cached ) ? $cached : null );
	}

	/**
	 * Maximum length of a batch context.
	 *
	 * @return int
	 */
	public static function context(): int {
		return self::current()['contextMaxLength'];
	}

	/**
	 * Maximum length of the context of one photo.
	 *
	 * @return int
	 */
	public static function per_image(): int {
		return self::current()['perImageContextMaxLength'];
	}
}
