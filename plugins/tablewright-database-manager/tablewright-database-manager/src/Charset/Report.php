<?php

declare(strict_types=1);

namespace Tablewright\DatabaseManager\Charset;

defined( 'ABSPATH' ) || exit;

use Tablewright\DatabaseManager\Actions\TableMaintenance;

/**
 * Tables of this site whose character set or collation differs from the one WordPress uses. Read only: it never
 * changes a table, it only lists them and shows the statement a person could run after taking a backup.
 */
final class Report {
	/** 'utf8mb4_unicode_ci' is utf8mb4. A collation always starts with its character set. */
	public static function charsetOf( string $collation ): string {
		$pos = strpos( $collation, '_' );
		return strtolower( false === $pos ? $collation : substr( $collation, 0, $pos ) );
	}

	/** MySQL and MariaDB call the 3-byte set both utf8 and utf8mb3. */
	public static function sameCharset( string $a, string $b ): bool {
		$norm = static fn( string $c ): string => 'utf8' === strtolower( $c ) ? 'utf8mb3' : strtolower( $c );
		return '' !== $a && '' !== $b && $norm( $a ) === $norm( $b );
	}

	/**
	 * @param string $collation        The table's collation.
	 * @param string $wantedCharset    What WordPress uses.
	 * @param string $wantedCollation  What WordPress uses, or '' when it is not known.
	 * @return string|null 'charset' (another character set), 'collation' (same set, another collation) or null.
	 */
	public static function issue( string $collation, string $wantedCharset, string $wantedCollation ): ?string {
		if ( '' === $collation || '' === $wantedCharset ) {
			return null;
		}
		if ( ! self::sameCharset( self::charsetOf( $collation ), $wantedCharset ) ) {
			return 'charset';
		}
		return '' !== $wantedCollation && strtolower( $collation ) !== strtolower( $wantedCollation ) ? 'collation' : null;
	}

	/** A statement to copy, or '' when a name does not look like one a database would give us. */
	public static function statement( string $table, string $charset, string $collation ): string {
		if ( ! preg_match( '/^[a-z0-9_]+$/D', $charset ) || ( '' !== $collation && ! preg_match( '/^[a-z0-9_]+$/D', $collation ) ) ) {
			return '';
		}
		return 'ALTER TABLE `' . str_replace( '`', '``', $table ) . '` CONVERT TO CHARACTER SET ' . $charset . ( '' !== $collation ? ' COLLATE ' . $collation : '' ) . ';';
	}

	/**
	 * What WordPress uses: its own setting, and the collation of the posts table when that table already uses it.
	 *
	 * @param list<array{name:string,collation:string}> $tables
	 * @return array{charset:string,collation:string}
	 */
	public static function wanted( array $tables ): array {
		global $wpdb;
		$collation = strtolower( (string) $wpdb->collate );
		$charset   = strtolower( (string) $wpdb->charset );
		if ( '' === $charset && '' !== $collation ) {
			$charset = self::charsetOf( $collation );
		}
		if ( '' === $collation ) {
			foreach ( $tables as $t ) {
				if ( $t['name'] === $wpdb->posts && ( '' === $charset || self::sameCharset( self::charsetOf( $t['collation'] ), $charset ) ) ) {
					$collation = strtolower( $t['collation'] );
					$charset   = '' === $charset ? self::charsetOf( $collation ) : $charset;
				}
			}
		}
		return array(
			'charset'   => $charset,
			'collation' => $collation,
		);
	}

	/**
	 * The mismatched tables, biggest first.
	 *
	 * @return array{wanted:array{charset:string,collation:string},rows:list<array{name:string,engine:string,collation:string,charset:string,issue:string,bytes:int,core:bool,statement:string}>,checked:int}
	 */
	public static function rows(): array {
		global $wpdb;
		$tables = TableMaintenance::tables();
		$want   = self::wanted( $tables );
		$core   = array_map( 'strtolower', array_values( $wpdb->tables( 'blog' ) ) );
		$rows   = array();
		foreach ( $tables as $t ) {
			$issue = self::issue( $t['collation'], $want['charset'], $want['collation'] );
			if ( null === $issue ) {
				continue;
			}
			$rows[] = array(
				'name'      => $t['name'],
				'engine'    => $t['engine'],
				'collation' => $t['collation'],
				'charset'   => self::charsetOf( $t['collation'] ),
				'issue'     => $issue,
				'bytes'     => $t['bytes'],
				'core'      => in_array( strtolower( $t['name'] ), $core, true ),
				'statement' => self::statement( $t['name'], $want['charset'], $want['collation'] ),
			);
		}
		usort( $rows, static fn( array $a, array $b ): int => $b['bytes'] <=> $a['bytes'] );
		return array(
			'wanted'  => $want,
			'rows'    => $rows,
			'checked' => count( $tables ),
		);
	}
}
