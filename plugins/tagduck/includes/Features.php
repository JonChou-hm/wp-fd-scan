<?php
/**
 * Plan features that TagDuck reports (`GET /me` → `features`).
 *
 * @package TagDuck
 */

namespace TagDuck;

defined( 'ABSPATH' ) || exit;

/**
 * Whether the connected plan has a feature. The values come from the cached `/me` answer; while unknown a feature
 * counts as NOT available, so the plugin never sends something that would be answered with `403 feature_not_in_plan`.
 */
final class Features {

	/**
	 * Per-image context (Pro and Agency) from a connection payload (`{ ok, data: { features } }`).
	 *
	 * @param array<string,mixed>|null $payload Connection payload.
	 * @return bool
	 */
	public static function per_image_context_from_payload( ?array $payload ): bool {
		$data = ( null !== $payload && ! empty( $payload['ok'] ) && isset( $payload['data'] ) && is_array( $payload['data'] ) ) ? $payload['data'] : array();

		return isset( $data['features'] ) && is_array( $data['features'] ) && ! empty( $data['features']['perImageContext'] );
	}

	/**
	 * Per-image context from a connection payload, with "unknown" kept apart: null when there is no usable answer
	 * (no key, `/me` unreachable), so the UI never claims a plan limit it does not know.
	 *
	 * @param array<string,mixed>|null $payload Connection payload.
	 * @return bool|null
	 */
	public static function per_image_context_known( ?array $payload ): ?bool {
		if ( null === $payload || empty( $payload['ok'] ) || ! isset( $payload['data'] ) || ! is_array( $payload['data'] ) ) {
			return null;
		}

		return self::per_image_context_from_payload( $payload );
	}

	/**
	 * Per-image context from the cached `/me` result (no API call). False while unknown.
	 *
	 * @return bool
	 */
	public static function per_image_context(): bool {
		$cached = get_transient( Options::CONNECTION_CACHE );

		return self::per_image_context_from_payload( is_array( $cached ) ? $cached : null );
	}
}
