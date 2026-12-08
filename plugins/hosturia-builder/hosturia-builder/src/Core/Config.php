<?php
/**
 * Read-only access to config/defaults.php.
 *
 * @package Hosturia\Builder
 */

declare(strict_types=1);

namespace Hosturia\Builder\Core;

defined( 'ABSPATH' ) || exit;

/**
 * Loads the configuration file once and resolves dot paths such as "limits.max_nodes".
 */
final class Config {

	/**
	 * Cached configuration array.
	 *
	 * @var array<string, mixed>|null
	 */
	private static ?array $data = null;

	/**
	 * Get a configuration value.
	 *
	 * @param string $path     Dot path, for example "limits.max_nodes".
	 * @param mixed  $fallback Value returned when the path does not exist.
	 * @return mixed
	 */
	public static function get( string $path, mixed $fallback = null ): mixed {
		$value = self::all();

		foreach ( explode( '.', $path ) as $key ) {
			if ( ! is_array( $value ) || ! array_key_exists( $key, $value ) ) {
				return $fallback;
			}
			$value = $value[ $key ];
		}

		return $value;
	}

	/**
	 * Get the full configuration array.
	 *
	 * @return array<string, mixed>
	 */
	public static function all(): array {
		if ( null === self::$data ) {
			self::$data = require HOSTURIA_BUILDER_PATH . 'config/defaults.php';
		}

		return self::$data;
	}
}
