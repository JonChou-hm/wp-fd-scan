<?php
namespace Attic\Inventory;

defined( 'ABSPATH' ) || exit;

/**
 * The curated attribution map: prefix -> plugin. Longest-prefix-wins.
 *
 * The map ships with the plugin in data/prefix-map.json and updates with
 * plugin releases. Nothing is fetched at runtime and nothing is written back
 * to the plugin directory: sites extend the map through the
 * `attic_prefix_map_entries` filter instead.
 */
final class PrefixMap {

	private const DEFAULT_PATH = 'data/prefix-map.json';

	/** @var array[] */
	private array $entries;

	private string $version;

	/** @var array<string,array> slug => entry */
	private array $by_slug = [];

	private function __construct( array $entries, string $version = '' ) {
		$this->entries = $entries;
		$this->version = $version;
		foreach ( $entries as $entry ) {
			if ( ! empty( $entry['slug'] ) ) {
				$this->by_slug[ $entry['slug'] ] = $entry;
			}
		}
	}

	public static function load(): self {
		static $self = null;
		if ( $self ) {
			return $self;
		}

		$path = apply_filters(
			'attic_prefix_map_path',
			WP_PLUGIN_DIR . '/' . dirname( plugin_basename( \Attic\ATTIC_FILE ) ) . '/' . self::DEFAULT_PATH
		);

		$decoded = [];
		$version = '';
		if ( is_readable( $path ) ) {
			$raw     = (string) file_get_contents( $path ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- bundled static data file, not remote.
			$parsed  = json_decode( $raw, true );
			if ( is_array( $parsed['entries'] ?? null ) ) {
				$decoded = $parsed['entries'];
				$version = (string) ( $parsed['version'] ?? '' );
			}
		}

		/**
		 * Extend or override the bundled attribution map.
		 *
		 * Each entry: [ 'slug' => string, 'name' => string, 'options' => string[],
		 * 'tables' => string[], 'cron' => string[], 'volatile' => bool ].
		 *
		 * @param array[] $decoded Entries loaded from the bundled map.
		 */
		$decoded = (array) apply_filters( 'attic_prefix_map_entries', $decoded );

		return $self = new self( array_values( $decoded ), $version );
	}

	/** @return array[] */
	public function entries(): array {
		return $this->entries;
	}

	public function entry_count(): int {
		return count( $this->entries );
	}

	public function version(): string {
		return $this->version;
	}

	/**
	 * Attribute a candidate name (option, table suffix or cron hook) to a
	 * plugin by the LONGEST matching option/table/cron prefix.
	 *
	 * Longest match wins on the prefix itself, not on the owning slug: a
	 * short generic prefix must never outrank a specific one just because
	 * its plugin happens to have a longer name.
	 *
	 * @return array{slug:string,name:string,volatile:bool}|null
	 */
	public function attribute( string $name ): ?array {
		$best     = null;
		$best_len = 0;

		foreach ( $this->entries as $entry ) {
			foreach ( [ 'options', 'tables', 'cron' ] as $kind ) {
				foreach ( (array) ( $entry[ $kind ] ?? [] ) as $prefix ) {
					$prefix = (string) $prefix;
					$len    = strlen( $prefix );
					if ( '' === $prefix || $len <= $best_len || 0 !== strncmp( $name, $prefix, strlen( $prefix ) ) ) {
						continue;
					}
					$best_len = $len;
					$best     = $entry;
				}
			}
		}

		if ( null === $best ) {
			return null;
		}

		return [
			'slug'     => (string) ( $best['slug'] ?? '' ),
			'name'     => (string) ( $best['name'] ?? $best['slug'] ?? '' ),
			'volatile' => ! empty( $best['volatile'] ),
		];
	}
}
