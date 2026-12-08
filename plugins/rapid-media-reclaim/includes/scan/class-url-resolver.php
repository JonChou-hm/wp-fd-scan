<?php
/**
 * Batched file and attachment lookup.
 *
 * @package SafeMediaCleaner
 */

namespace SafeMediaCleaner\Scan;

use SafeMediaCleaner\Installer;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
/** Url Resolver service. */
final class Url_Resolver {
	/**
	 * Scan generation.
	 *
	 * @var int
	 */
	private $generation;
	/**
	 * Bounded request-local resolution cache.
	 *
	 * @var array
	 */
	private $cache = array();
	/**
	 * Configure the generation and source scope.
	 *
	 * @param int $generation Generation.
	 */
	public function __construct( int $generation ) {
		$this->generation = $generation;
	}
	/**
	 * Canonicalize URLs and uploads-relative paths for lookup.
	 *
	 * @param string $url Url.
	 * @param string $base_path Base path.
	 * @param array  $aliases Explicit CDN/old upload roots.
	 * @return string Result.
	 */
	public static function normalize( string $url, string $base_path = '/wp-content/uploads', array $aliases = array() ): string {
		$url      = rawurldecode( html_entity_decode( str_replace( '\\/', '/', $url ), ENT_QUOTES, 'UTF-8' ) );
		$url      = preg_split( '/[?#]/', $url )[0];
		$rootless = preg_replace( '~^https?:~i', '', $url );
		usort(
			$aliases,
			static function ( $a, $b ) {
				return strlen( $b ) <=> strlen( $a );
			}
		);
		foreach ( $aliases as $alias ) {
			$prefix = preg_replace( '~^https?:~i', '', rtrim( rawurldecode( $alias ), '/' ) ) . '/';
			if ( 0 === strncasecmp( $rootless, $prefix, strlen( $prefix ) ) ) {
				return strtolower( substr( $rootless, strlen( $prefix ) ) );
			}
		}
		$url = preg_replace( '~^(?:https?:)?//[^/]+~i', '', $url );
		$url = str_replace( '\\', '/', $url );
		$pos = strpos( strtolower( $url ), strtolower( rtrim( $base_path, '/' ) ) . '/' );
		if ( false !== $pos ) {
			$url = substr( $url, $pos + strlen( rtrim( $base_path, '/' ) ) + 1 );
		}
		return strtolower( ltrim( $url, '/' ) );
	}
	/**
	 * Generate conservative aliases for WordPress image derivatives.
	 *
	 * @param string $path Path.
	 * @return array Result.
	 */
	public static function variants( string $path ): array {
		$out = array( $path );
		for ( $i = 0; $i < 4; ++$i ) {
			foreach ( $out as $p ) {
				$out[] = preg_replace( '/-(?:\d+x\d+|scaled|rotated|e\d{10,})(?=\.[^.]+$)/', '', $p );
				if ( preg_match( '/\.(webp|avif)$/', $p ) ) {
					$stem  = preg_replace( '/\.(webp|avif)$/', '', $p );
					$out[] = $stem;
					$out[] = $stem . '.jpg';
					$out[] = $stem . '.jpeg';
					$out[] = $stem . '.png';
				}
			}
			$out = array_values( array_unique( $out ) );
		}
		return $out;
	}
	/**
	 * Resolve evidence using bounded IN queries and request-local caches.
	 *
	 * @param array $evidence Evidence.
	 * @return array Result.
	 */
	public function resolve_many( array $evidence ): array {
		global $wpdb;
		$uploads = wp_upload_dir();
		$base    = wp_parse_url( $uploads['baseurl'], PHP_URL_PATH );
		$base    = $base ? $base : '/wp-content/uploads';
		$aliases = \SafeMediaCleaner\Settings::get()['upload_aliases'];
		$paths   = array();
		$ids     = array();
		$keys    = array();
		foreach ( $evidence as $i => $ref ) {
			$key        = $ref['match_type'] . ':' . $ref['value'];
			$keys[ $i ] = $key;
			if ( isset( $this->cache[ $key ] ) ) {
				continue;
			}
			$this->cache[ $key ] = array();
			if ( 'id' === $ref['match_type'] ) {
				$ids[ (int) $ref['value'] ][] = $key;
			} elseif ( 'filename' !== $ref['match_type'] ) {
				foreach ( self::variants( self::normalize( (string) $ref['value'], $base, $aliases ) ) as $p ) {
					$paths[ $p ][] = $key;
				}
			}
		}
		foreach ( array_chunk( array_keys( $ids ), 300 ) as $chunk ) {
			$sql       = $wpdb->prepare( "SELECT ID FROM {$wpdb->posts} WHERE post_type='attachment' AND ID IN (" . implode( ',', array_fill( 0, count( $chunk ), '%d' ) ) . ')', $chunk );
			$found_ids = $wpdb->get_col( $sql ); // phpcs:ignore PluginCheck.Security.DirectDB.UnescapedDBParameter, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared -- Custom index/recovery query requires current database state; identifiers are internal, values are prepared or integer-normalized.
			self::check_database();
			foreach ( $found_ids as $id ) {
				foreach ( $ids[ $id ] as $key ) {
					$this->cache[ $key ][] = (int) $id;
				}
			}
		}
		$table = Installer::table( 'files' );
		foreach ( array_chunk( array_keys( $paths ), 300 ) as $chunk ) {
			$sql         = $wpdb->prepare( "SELECT path,attachment_id FROM {$table} WHERE generation=%d AND path IN (" . implode( ',', array_fill( 0, count( $chunk ), '%s' ) ) . ')', array_merge( array( $this->generation ), $chunk ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Internal table identifier; generation and path values use placeholders.
			$found_paths = $wpdb->get_results( $sql ); // phpcs:ignore PluginCheck.Security.DirectDB.UnescapedDBParameter, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared -- Custom index/recovery query requires current database state; identifiers are internal, values are prepared or integer-normalized.
			self::check_database();
			foreach ( $found_paths as $row ) {
				foreach ( $paths[ $row->path ] as $key ) {
					$this->cache[ $key ][] = (int) $row->attachment_id;
				}
			}
		}
		// Bare file names: one indexed lookup per batch.
		$names = array();
		foreach ( $evidence as $ref ) {
			if ( 'filename' === $ref['match_type'] ) {
				$names[ strtolower( substr( (string) $ref['value'], 0, 191 ) ) ] = array();
			}
		}
		foreach ( array_chunk( array_keys( $names ), 300 ) as $chunk ) {
			$rows = $wpdb->get_results( $wpdb->prepare( "SELECT DISTINCT name,attachment_id FROM {$table} WHERE generation=%d AND name IN (" . implode( ',', array_fill( 0, count( $chunk ), '%s' ) ) . ')', array_merge( array( $this->generation ), $chunk ) ) ); // phpcs:ignore PluginCheck.Security.DirectDB.UnescapedDBParameter, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Custom index/recovery query requires current database state; identifiers are internal, values are prepared or integer-normalized.
			self::check_database();
			foreach ( $rows as $row ) {
				$names[ $row->name ][] = (int) $row->attachment_id;
			}
		}
		$out = array();
		foreach ( $evidence as $i => $ref ) {
			if ( 'filename' === $ref['match_type'] ) {
				$out[ $i ] = array_values( array_unique( $names[ strtolower( substr( (string) $ref['value'], 0, 191 ) ) ] ?? array() ) );
			} else {
				$out[ $i ] = array_unique( $this->cache[ $keys[ $i ] ] );
			}
		}
		if ( count( $this->cache ) > 4000 ) {
			$this->cache = array();
		}
		return $out;
	}
	/**
	 * * Fail the scan if a resolver query could not be completed.
	 *
	 * @throws \RuntimeException When the operation cannot safely complete.
	 */
	private static function check_database(): void {
		global $wpdb;
		if ( $wpdb->last_error ) {
			throw new \RuntimeException( 'Could not resolve media references.' );
		}
	}
	/**
	 * Invalidate shared filename indexes after an inventory mutation.
	 *
	 * @param array $generations Target generations.
	 */
	public static function invalidate( array $generations ): void {
		// File names are looked up in the database for every batch; nothing to clear.
		unset( $generations );
	}
}
