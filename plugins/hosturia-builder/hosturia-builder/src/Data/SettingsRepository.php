<?php
/**
 * Plugin settings storage.
 *
 * @package Hosturia\Builder
 */

declare(strict_types=1);

namespace Hosturia\Builder\Data;

use Hosturia\Builder\Core\Config;

defined( 'ABSPATH' ) || exit;

/**
 * One small autoloaded option (`hosturia_builder_settings`), merged over the config defaults.
 */
final class SettingsRepository {

	public const OPTION = 'hosturia_builder_settings';

	/**
	 * Merged settings for this request.
	 *
	 * @var array<string, mixed>|null
	 */
	private ?array $cache = null;

	/**
	 * Get a setting by dot path, for example "tokens.primary".
	 *
	 * @param string $path Dot path.
	 * @return mixed
	 */
	public function get( string $path ): mixed {
		$value = $this->all();

		foreach ( explode( '.', $path ) as $key ) {
			if ( ! is_array( $value ) || ! array_key_exists( $key, $value ) ) {
				return null;
			}
			$value = $value[ $key ];
		}

		return $value;
	}

	/**
	 * All settings merged over the defaults.
	 *
	 * @return array<string, mixed>
	 */
	public function all(): array {
		if ( null === $this->cache ) {
			$stored      = get_option( self::OPTION, array() );
			$this->cache = $this->merge( $this->defaults(), is_array( $stored ) ? $stored : array() );
		}

		return $this->cache;
	}

	/**
	 * Default settings from config.
	 *
	 * @return array<string, mixed>
	 */
	public function defaults(): array {
		return (array) Config::get( 'settings', array() );
	}

	/**
	 * Save already-sanitized settings.
	 *
	 * @param array<string, mixed> $settings Sanitized settings.
	 */
	public function update( array $settings ): void {
		update_option( self::OPTION, $settings, true );
		$this->cache = null;
	}

	/**
	 * Create the option with defaults if it does not exist yet.
	 */
	public function install(): void {
		add_option( self::OPTION, $this->defaults(), '', true );
	}

	/**
	 * Recursive merge that only keeps keys known in the defaults.
	 *
	 * @param array<string, mixed> $defaults Defaults.
	 * @param array<string, mixed> $stored   Stored values.
	 * @return array<string, mixed>
	 */
	private function merge( array $defaults, array $stored ): array {
		foreach ( $defaults as $key => $default ) {
			if ( ! array_key_exists( $key, $stored ) ) {
				continue;
			}

			$defaults[ $key ] = is_array( $default ) && is_array( $stored[ $key ] )
				? $this->merge( $default, $stored[ $key ] )
				: $stored[ $key ];
		}

		return $defaults;
	}
}
