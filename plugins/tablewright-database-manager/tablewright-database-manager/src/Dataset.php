<?php

declare(strict_types=1);

namespace Tablewright\DatabaseManager;

defined( 'ABSPATH' ) || exit;

/**
 * Names that popular plugins are known to use, shipped with the plugin.
 * Built offline by tools/build-dataset.php. It never makes a network call.
 */
final class Dataset {
	/** @var array{built:string,listed:int,options:array<string,array{string,string}>,tables:array<string,array{string,string}>,names:array<string,array{string,string}>}|null */
	private static ?array $data = null;

	/** Test hook: use another file, or null to reset. */
	public static function useFile( ?string $path ): void {
		self::$data = null === $path ? null : self::read( $path );
		// A test file stands alone: no shipped brands unless the test asks for them with useBrands().
		self::$brands = null === $path ? null : array(
			'manual'    => array(),
			'generated' => array(),
		);
	}

	/** Test hook: load the shipped brand list again after useFile(). */
	public static function useBrands(): void {
		self::$brands = null;
	}

	/** @return array{built:string,listed:int} */
	public static function info(): array {
		$d = self::data();
		return array(
			'built'  => $d['built'],
			'listed' => $d['listed'],
		);
	}

	/**
	 * The one plugin a name belongs to, or null when none or more than one matches.
	 *
	 * @param string $kind 'options' or 'tables'.
	 * @return array{slug:string,name:string}|null
	 */
	public static function match( string $needle, string $kind ): ?array {
		$brand = self::brand( $needle, $kind );
		if ( null !== $brand ) {
			return $brand;
		}
		$index = self::data()[ 'tables' === $kind ? 'tables' : 'options' ];
		$name  = strtolower( $needle );
		$keys  = array( $name );
		for ( $i = 0, $n = strlen( $name ); $i < $n; $i++ ) {
			if ( '_' === $name[ $i ] || '-' === $name[ $i ] ) {
				$keys[] = substr( $name, 0, $i + 1 );
			}
		}
		$found = null;
		foreach ( $keys as $key ) {
			if ( isset( $index[ $key ] ) ) {
				if ( null !== $found && $found[0] !== $index[ $key ][0] ) {
					return null;
				}
				$found = $index[ $key ];
			}
		}
		return null === $found ? null : array(
			'slug' => $found[0],
			'name' => $found[1],
		);
	}

	/**
	 * Exact option names that one plugin writes. Every name given must belong to the same plugin.
	 *
	 * @param list<string> $names Raw option names. Transient prefixes are ignored.
	 * @return array{slug:string,name:string}|null
	 */
	public static function matchNames( array $names ): ?array {
		$known = self::data()['names'];
		$found = null;
		foreach ( $names as $raw ) {
			$hit = $known[ strtolower( PrefixGrouper::base( (string) $raw ) ) ] ?? null;
			if ( null === $hit || ( null !== $found && $found[0] !== $hit[0] ) ) {
				return null;
			}
			$found = $hit;
		}
		return null === $found ? null : array(
			'slug' => $found[0],
			'name' => $found[1],
		);
	}

	/** @return array{built:string,listed:int,options:array<string,array{string,string}>,tables:array<string,array{string,string}>,names:array<string,array{string,string}>} */
	/** @var array{manual:array<string,array<string,array{string,string}>>,generated:array<string,array<string,array{string,string}>>}|null */
	private static ?array $brands = null;

	/**
	 * The main prefix of a popular plugin. data/brands-manual.json (checked by hand) is asked first and wins outright;
	 * data/brands.json (recorded from real installs by tools/brands) only answers when the hand list has nothing,
	 * and never for a plugin the hand list covers. Within each list the longest prefix wins.
	 * These come before the generated prefixes.json, which drops a prefix as soon as another plugin mentions it,
	 * for example Yoast's wpseo_ in other plugins' compatibility code.
	 *
	 * @return array{slug:string,name:string}|null
	 */
	public static function brand( string $needle, string $kind ): ?array {
		if ( null === self::$brands ) {
			self::$brands = self::readBrands();
		}
		$k = 'tables' === $kind ? 'tables' : 'options';
		foreach ( array( 'manual', 'generated' ) as $list ) {
			$hit = self::longest( strtolower( $needle ), self::$brands[ $list ][ $k ] ?? array() );
			if ( null !== $hit ) {
				return array(
					'slug' => $hit[0],
					'name' => $hit[1],
				);
			}
		}
		return null;
	}

	/**
	 * @param array<string,array{string,string}> $map prefix => [slug, name]
	 * @return array{string,string}|null
	 */
	private static function longest( string $name, array $map ): ?array {
		$best = '';
		foreach ( array_keys( $map ) as $prefix ) {
			if ( strlen( (string) $prefix ) > strlen( $best ) && str_starts_with( $name, (string) $prefix ) ) {
				$best = (string) $prefix;
			}
		}
		return '' === $best ? null : $map[ $best ];
	}

	/** @return array{manual:array<string,array<string,array{string,string}>>,generated:array<string,array<string,array{string,string}>>} */
	private static function readBrands(): array {
		$out  = array(
			'manual'    => array(
				'options' => array(),
				'tables'  => array(),
			),
			'generated' => array(
				'options' => array(),
				'tables'  => array(),
			),
		);
		$hand = array();
		foreach ( array(
			'manual'    => 'brands-manual.json',
			'generated' => 'brands.json',
		) as $list => $file ) {
			$path = dirname( __DIR__ ) . '/data/' . $file;
			$raw  = is_readable( $path ) ? file_get_contents( $path ) : false; // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- Local file shipped in the plugin.
			$j    = false === $raw ? null : json_decode( $raw, true );
			foreach ( is_array( $j ) ? (array) ( $j['plugins'] ?? array() ) : array() as $p ) {
				$slug = (string) ( $p['slug'] ?? '' );
				if ( 'manual' === $list ) {
					$hand[ $slug ] = true;
				} elseif ( isset( $hand[ $slug ] ) ) {
					continue; // The hand list is the only source for the plugins it covers.
				}
				foreach ( array( 'options', 'tables' ) as $k ) {
					foreach ( (array) ( $p[ $k ] ?? array() ) as $prefix ) {
						$out[ $list ][ $k ][ strtolower( (string) $prefix ) ] = array( $slug, (string) ( $p['name'] ?? $slug ) );
					}
				}
			}
		}
		return $out;
	}

	private static function data(): array {
		if ( null === self::$data ) {
			self::$data = self::read( dirname( __DIR__ ) . '/data/prefixes.json' );
		}
		return self::$data;
	}

	/** @return array{built:string,listed:int,options:array<string,array{string,string}>,tables:array<string,array{string,string}>,names:array<string,array{string,string}>} */
	private static function read( string $path ): array {
		$out = array(
			'built'   => '',
			'listed'  => 0,
			'options' => array(),
			'tables'  => array(),
			'names'   => array(),
		);
		$raw = is_readable( $path ) ? file_get_contents( $path ) : false; // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- Local file shipped in the plugin.
		$j   = false === $raw ? null : json_decode( $raw, true );
		if ( ! is_array( $j ) || ! isset( $j['plugins'] ) || ! is_array( $j['plugins'] ) ) {
			return $out;
		}
		$out['built']  = (string) ( $j['built'] ?? '' );
		$out['listed'] = (int) ( $j['listed'] ?? 0 );
		foreach ( $j['plugins'] as $p ) {
			foreach ( array(
				'options' => 'prefixes',
				'tables'  => 'tables',
				'names'   => 'names',
			) as $kind => $field ) {
				foreach ( (array) ( $p[ $field ] ?? array() ) as $prefix ) {
					$out[ $kind ][ (string) $prefix ] = array( (string) $p['slug'], (string) $p['name'] );
				}
			}
		}
		return $out;
	}
}
