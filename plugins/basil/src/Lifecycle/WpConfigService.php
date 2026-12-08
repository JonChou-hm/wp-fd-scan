<?php
/**
 * Ownership-safe WP_CACHE configuration changes.
 *
 * @package BasilCache
 */

declare(strict_types=1);

namespace BasilCache\Lifecycle;

use Throwable;
use WP_Filesystem_Base;

/**
 * Parses and changes only Basil's exact marked wp-config.php block.
 */
final class WpConfigService {

	public const STATUS_MISSING     = 'missing';
	public const STATUS_TRUE        = 'true';
	public const STATUS_FALSE       = 'false';
	public const STATUS_DYNAMIC     = 'dynamic';
	public const STATUS_OWNED       = 'owned';
	public const STATUS_CORRUPT     = 'corrupt';
	public const STATUS_UNAVAILABLE = 'unavailable';

	public const ENABLE_EXISTING = 'existing';
	public const ENABLE_ADDED    = 'added';
	public const ENABLE_FAILED   = 'failed';

	public const REPAIR_REPAIRED   = 'config_repaired';
	public const REPAIR_NOT_NEEDED = 'config_repair_not_needed';
	public const REPAIR_FAILED     = 'config_repair_failed';

	private const BEGIN_MARKER = '/* BEGIN BASIL CACHE */';
	private const END_MARKER   = '/* END BASIL CACHE */';
	private const BODY         = "if ( ! defined( 'WP_CACHE' ) ) {\n"
		. "\tdefine( 'WP_CACHE', true );\n"
		. "}\n";
	private const MARKED_BLOCK = self::BEGIN_MARKER . "\n"
		. self::BODY
		. self::END_MARKER;
	private const BLOCK        = "\n" . self::MARKED_BLOCK . "\n";

	/**
	 * Create the wp-config.php boundary.
	 *
	 * @param WP_Filesystem_Base $filesystem WordPress filesystem connection.
	 * @param string             $wordpress_root Absolute WordPress core directory.
	 */
	public function __construct(
		private readonly WP_Filesystem_Base $filesystem,
		private readonly string $wordpress_root
	) {
	}

	/**
	 * Classify the effective WP_CACHE declaration in the configuration source.
	 */
	public function status(): string {
		$path = $this->configuration_path();
		if ( null === $path ) {
			return self::STATUS_UNAVAILABLE;
		}

		$bytes = $this->filesystem->get_contents( $path );
		if ( false === $bytes ) {
			return self::STATUS_UNAVAILABLE;
		}

		return $this->classify( $bytes );
	}

	/**
	 * Add the exact marked block only when WP_CACHE has no declaration.
	 */
	public function ensure_enabled(): string {
		$status = $this->status();
		if ( in_array( $status, array( self::STATUS_TRUE, self::STATUS_OWNED ), true ) ) {
			return self::ENABLE_EXISTING;
		}

		if ( self::STATUS_MISSING !== $status ) {
			return self::ENABLE_FAILED;
		}

		$path = $this->configuration_path();
		if ( null === $path ) {
			return self::ENABLE_FAILED;
		}

		$current = $this->filesystem->get_contents( $path );
		if ( false === $current ) {
			return self::ENABLE_FAILED;
		}

		$offset = $this->settings_include_offset( $current );
		if ( null === $offset ) {
			return self::ENABLE_FAILED;
		}

		$before  = substr( $current, 0, $offset );
		$after   = substr( $current, $offset );
		$updated = $before . self::BLOCK . $after;
		if ( self::STATUS_OWNED !== $this->classify( $updated ) ) {
			return self::ENABLE_FAILED;
		}

		return $this->write_exact( $path, $current, $updated )
			? self::ENABLE_ADDED
			: self::ENABLE_FAILED;
	}

	/**
	 * Remove only Basil's exact block and preserve every surrounding byte.
	 */
	public function remove_owned(): bool {
		$status = $this->status();
		if (
			in_array(
				$status,
				array(
					self::STATUS_MISSING,
					self::STATUS_TRUE,
					self::STATUS_FALSE,
					self::STATUS_DYNAMIC,
				),
				true
			)
		) {
			return true;
		}

		if ( self::STATUS_OWNED !== $status ) {
			return false;
		}

		$path = $this->configuration_path();
		if ( null === $path ) {
			return false;
		}

		$current = $this->filesystem->get_contents( $path );
		if ( false === $current || 1 !== substr_count( $current, self::BLOCK ) ) {
			return false;
		}

		$updated = str_replace( self::BLOCK, '', $current, $count );
		if ( 1 !== $count || self::STATUS_MISSING !== $this->classify( $updated ) ) {
			return false;
		}

		return $this->write_exact( $path, $current, $updated );
	}

	/**
	 * Remove only exact Basil blocks and marker comments from a corrupt config.
	 *
	 * Other declarations and every unrecognized byte remain untouched.
	 */
	public function repair_markers(): string {
		if ( self::STATUS_CORRUPT !== $this->status() ) {
			return self::REPAIR_NOT_NEEDED;
		}

		$path = $this->configuration_path();
		if ( null === $path ) {
			return self::REPAIR_FAILED;
		}

		$current = $this->filesystem->get_contents( $path );
		if ( false === $current || self::STATUS_CORRUPT !== $this->classify( $current ) ) {
			return self::REPAIR_FAILED;
		}

		$updated = $this->remove_exact_marked_blocks( $current );
		$updated = $this->remove_marker_comments( $updated );
		if (
			$current === $updated
			|| self::STATUS_CORRUPT === $this->classify( $updated )
		) {
			return self::REPAIR_FAILED;
		}

		return $this->write_exact( $path, $current, $updated )
			? self::REPAIR_REPAIRED
			: self::REPAIR_FAILED;
	}

	/**
	 * Locate wp-config.php using the same two locations as WordPress core.
	 */
	public function configuration_path(): ?string {
		$root = rtrim( str_replace( '\\', '/', $this->wordpress_root ), '/' );
		if (
			'' === $root
			|| '/' === $root
			|| str_contains( $root, '/../' )
			|| ! (
				str_starts_with( $root, '/' )
				|| 1 === preg_match( '/\A[A-Za-z]:\//D', $root )
			)
		) {
			return null;
		}

		$primary = $root . '/wp-config.php';
		if ( $this->filesystem->is_file( $primary ) ) {
			return is_link( $primary ) ? null : $primary;
		}

		$parent = dirname( $root );
		$config = $parent . '/wp-config.php';
		if (
			$parent !== $root
			&& $this->filesystem->is_file( $config )
			&& ! is_link( $config )
			&& ! $this->filesystem->exists( $parent . '/wp-settings.php' )
		) {
			return $config;
		}

		return null;
	}

	/**
	 * Classify markers and all syntactic declarations of WP_CACHE.
	 *
	 * @param string $bytes Complete configuration source.
	 */
	private function classify( string $bytes ): string {
		$marker_counts = $this->marker_counts( $bytes );
		$begin_count   = $marker_counts['begin'];
		$end_count     = $marker_counts['end'];
		$block_count   = $this->exact_marked_block_count( $bytes );
		$values        = $this->definition_values( $bytes );

		if ( 0 !== $begin_count || 0 !== $end_count ) {
			return 1 === $begin_count
				&& 1 === $end_count
				&& 1 === $block_count
				&& array( 'true' ) === $values
				? self::STATUS_OWNED
				: self::STATUS_CORRUPT;
		}

		if ( array() === $values ) {
			return self::STATUS_MISSING;
		}

		if ( array( 'true' ) === $values ) {
			return self::STATUS_TRUE;
		}

		if ( array( 'false' ) === $values ) {
			return self::STATUS_FALSE;
		}

		return self::STATUS_DYNAMIC;
	}

	/**
	 * Count only real PHP comment tokens containing Basil's exact markers.
	 *
	 * @param string $bytes Complete configuration source.
	 * @return array{begin: int, end: int}
	 */
	private function marker_counts( string $bytes ): array {
		$counts = array(
			'begin' => 0,
			'end'   => 0,
		);

		foreach ( token_get_all( $bytes ) as $token ) {
			if ( ! is_array( $token ) || T_COMMENT !== $token[0] ) {
				continue;
			}

			if ( self::BEGIN_MARKER === $token[1] ) {
				++$counts['begin'];
			}

			if ( self::END_MARKER === $token[1] ) {
				++$counts['end'];
			}
		}

		return $counts;
	}

	/**
	 * Count exact canonical Basil blocks that begin at a real marker token.
	 *
	 * @param string $bytes Complete configuration source.
	 */
	private function exact_marked_block_count( string $bytes ): int {
		$count  = 0;
		$offset = 0;
		$length = strlen( self::MARKED_BLOCK );

		foreach ( token_get_all( $bytes ) as $token ) {
			$text = is_array( $token ) ? $token[1] : $token;
			if (
				is_array( $token )
				&& T_COMMENT === $token[0]
				&& self::BEGIN_MARKER === $text
				&& self::MARKED_BLOCK === substr( $bytes, $offset, $length )
			) {
				++$count;
			}

			$offset += strlen( $text );
		}

		return $count;
	}

	/**
	 * Remove canonical Basil blocks only when anchored by real marker tokens.
	 *
	 * @param string $bytes Complete configuration source.
	 */
	private function remove_exact_marked_blocks( string $bytes ): string {
		$ranges = array();
		$offset = 0;
		$length = strlen( self::MARKED_BLOCK );

		foreach ( token_get_all( $bytes ) as $token ) {
			$text = is_array( $token ) ? $token[1] : $token;
			if (
				is_array( $token )
				&& T_COMMENT === $token[0]
				&& self::BEGIN_MARKER === $text
				&& self::MARKED_BLOCK === substr( $bytes, $offset, $length )
			) {
				$ranges[] = $offset;
			}

			$offset += strlen( $text );
		}

		foreach ( array_reverse( $ranges ) as $start ) {
			$bytes = substr( $bytes, 0, $start )
				. substr( $bytes, $start + $length );
		}

		return $bytes;
	}

	/**
	 * Remove exact Basil marker comment tokens while preserving all other bytes.
	 *
	 * @param string $bytes Complete configuration source.
	 */
	private function remove_marker_comments( string $bytes ): string {
		$updated = '';

		foreach ( token_get_all( $bytes ) as $token ) {
			$text = is_array( $token ) ? $token[1] : $token;
			if (
				is_array( $token )
				&& T_COMMENT === $token[0]
				&& in_array( $text, array( self::BEGIN_MARKER, self::END_MARKER ), true )
			) {
				continue;
			}

			$updated .= $text;
		}

		return $updated;
	}

	/**
	 * Parse literal WP_CACHE define() values without executing configuration code.
	 *
	 * @param string $bytes Complete configuration source.
	 * @return list<string>
	 */
	private function definition_values( string $bytes ): array {
		$tokens = token_get_all( $bytes );
		$values = array();
		$count  = count( $tokens );
		for ( $index = 0; $index < $count; ++$index ) {
			$token = $tokens[ $index ];
			if ( is_array( $token ) && T_CONST === $token[0] ) {
				$values = array_merge(
					$values,
					$this->constant_definition_values( $tokens, $index + 1 )
				);
				continue;
			}

			if ( ! $this->is_define_token( $token ) ) {
				continue;
			}

			$open_index = $this->next_significant_index( $tokens, $index + 1 );

			$name_index = null === $open_index
				? null
				: $this->next_significant_index( $tokens, $open_index + 1 );

			$comma_index = null === $name_index
				? null
				: $this->next_significant_index( $tokens, $name_index + 1 );

			$value_index = null === $comma_index
				? null
				: $this->next_significant_index( $tokens, $comma_index + 1 );
			if (
				null === $open_index
				|| '(' !== $tokens[ $open_index ]
				|| null === $name_index
				|| ! $this->is_wp_cache_name( $tokens[ $name_index ] )
				|| null === $comma_index
				|| ',' !== $tokens[ $comma_index ]
				|| null === $value_index
			) {
				continue;
			}

			$values[] = $this->declaration_value( $tokens[ $value_index ] );
		}

		return $values;
	}

	/**
	 * Parse WP_CACHE values from one const declaration without executing it.
	 *
	 * @param array $tokens Token stream.
	 * @param int   $index  First token after the const keyword.
	 * @return list<string>
	 * @phpstan-param list<array{int, string, int}|string> $tokens
	 */
	private function constant_definition_values( array $tokens, int $index ): array {
		$values = array();
		$count  = count( $tokens );
		for ( ; $index < $count; ++$index ) {
			$token = $tokens[ $index ];
			if ( ';' === $token ) {
				break;
			}

			if (
				! is_array( $token )
				|| T_STRING !== $token[0]
				|| 'WP_CACHE' !== $token[1]
			) {
				continue;
			}

			$equals_index = $this->next_significant_index( $tokens, $index + 1 );
			$value_index  = null === $equals_index
				? null
				: $this->next_significant_index( $tokens, $equals_index + 1 );
			if (
				null === $equals_index
				|| '=' !== $tokens[ $equals_index ]
				|| null === $value_index
			) {
				continue;
			}

			$values[] = $this->declaration_value( $tokens[ $value_index ] );
		}

		return $values;
	}

	/**
	 * Classify one literal declaration value conservatively.
	 *
	 * @param array{int, string, int}|string $token Value token.
	 */
	private function declaration_value( array|string $token ): string {
		if ( ! is_array( $token ) || T_STRING !== $token[0] ) {
			return 'dynamic';
		}

		$literal = strtolower( $token[1] );

		return in_array( $literal, array( 'true', 'false' ), true )
			? $literal
			: 'dynamic';
	}

	/**
	 * Find the include statement that boots wp-settings.php.
	 *
	 * @param string $bytes Complete configuration source.
	 */
	private function settings_include_offset( string $bytes ): ?int {
		$tokens = token_get_all( $bytes );
		$offset = 0;
		$count  = count( $tokens );
		for ( $index = 0; $index < $count; ++$index ) {
			$token      = $tokens[ $index ];
			$token_text = is_array( $token ) ? $token[1] : $token;
			if (
				is_array( $token )
				&& in_array(
					$token[0],
					array( T_INCLUDE, T_INCLUDE_ONCE, T_REQUIRE, T_REQUIRE_ONCE ),
					true
				)
			) {
				$statement = $token_text;
				for ( $cursor = $index + 1; $cursor < $count; ++$cursor ) {
					$part       = $tokens[ $cursor ];
					$part_text  = is_array( $part ) ? $part[1] : $part;
					$statement .= $part_text;
					if ( ';' === $part_text ) {
						break;
					}
				}

				if ( str_contains( $statement, 'wp-settings.php' ) ) {
					return $offset;
				}
			}

			$offset += strlen( $token_text );
		}

		return null;
	}

	/**
	 * Find the next non-comment and non-whitespace token.
	 *
	 * @param array $tokens Token stream.
	 * @param int   $index  Initial token index.
	 * @phpstan-param list<array{int, string, int}|string> $tokens
	 */
	private function next_significant_index( array $tokens, int $index ): ?int {
		$count = count( $tokens );
		for ( ; $index < $count; ++$index ) {
			$token = $tokens[ $index ];
			if (
				! is_array( $token )
				|| ! in_array( $token[0], array( T_WHITESPACE, T_COMMENT, T_DOC_COMMENT ), true )
			) {
				return $index;
			}
		}

		return null;
	}

	/**
	 * Determine whether a token invokes the global define function.
	 *
	 * @param array{int, string, int}|string $token PHP token.
	 */
	private function is_define_token( array|string $token ): bool {
		return is_array( $token )
			&& in_array( $token[0], array( T_STRING, T_NAME_FULLY_QUALIFIED ), true )
			&& 'define' === strtolower( ltrim( $token[1], '\\' ) );
	}

	/**
	 * Determine whether a token is the exact WP_CACHE string argument.
	 *
	 * @param array{int, string, int}|string $token PHP token.
	 */
	private function is_wp_cache_name( array|string $token ): bool {
		return is_array( $token )
			&& T_CONSTANT_ENCAPSED_STRING === $token[0]
			&& in_array( $token[1], array( "'WP_CACHE'", '"WP_CACHE"' ), true );
	}

	/**
	 * Publish changed config bytes only while the original snapshot remains current.
	 *
	 * @param string $path    Exact configuration path.
	 * @param string $current Original bytes.
	 * @param string $updated Expected changed bytes.
	 */
	private function write_exact( string $path, string $current, string $updated ): bool {
		try {
			$temp = dirname( $path )
				. '/.basil-wp-config-'
				. bin2hex( random_bytes( 16 ) )
				. '.tmp';
		} catch ( Throwable ) {
			return false;
		}

		$mode = defined( 'FS_CHMOD_FILE' ) ? FS_CHMOD_FILE : 0644;
		if (
			! $this->filesystem->put_contents( $temp, $updated, $mode )
			|| $updated !== $this->filesystem->get_contents( $temp )
		) {
			$this->filesystem->delete( $temp, false, 'f' );

			return false;
		}

		if ( $current !== $this->filesystem->get_contents( $path ) ) {
			$this->filesystem->delete( $temp, false, 'f' );

			return false;
		}

		$this->filesystem->move( $temp, $path, true );
		$this->filesystem->delete( $temp, false, 'f' );

		return $updated === $this->filesystem->get_contents( $path );
	}
}
