<?php

declare(strict_types=1);

namespace Tablewright\DatabaseManager\Trash;

defined( 'ABSPATH' ) || exit;

use Tablewright\DatabaseManager\DbStats;

// phpcs:disable WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL, WordPress.DB.PreparedSQLPlaceholders

/**
 * A file you can keep, made from what the trash holds. Nothing is written to disk: it is built row by row
 * and sent straight to the download. The file contains stored values, which can include keys and passwords.
 *
 * Options and meta come as JSON. A quarantined table comes as SQL (CREATE TABLE and INSERT statements).
 */
final class Backup {
	public const MAX_ROWS_BYTES  = 52428800; // 50 MB of option or meta rows.
	public const MAX_TABLE_BYTES = 20971520; // 20 MB for a table. Bigger: the renamed table itself is the backup.
	private const BATCH          = 500;

	/**
	 * What would be sent, or why not.
	 *
	 * @return array{ok:bool,reason?:string,kind?:string,label?:string,filename?:string,mime?:string,table?:string,original?:string}
	 */
	public static function plan( string $groupKey ): array {
		global $wpdb;
		$rows = Trash::rows( $groupKey );
		if ( ! $rows ) {
			return array(
				'ok'     => false,
				'reason' => 'missing',
			);
		}
		$kind  = (string) $rows[0]['kind'];
		$label = (string) $rows[0]['label'];
		$base  = 'tablewright-backup-' . sanitize_file_name( $label ) . '-' . gmdate( 'Ymd' );
		if ( 'table' === $kind ) {
			$renamed = (string) $rows[0]['renamed_to'];
			if ( '' === $renamed || ! Trash::isTrashTableName( $renamed ) ) {
				return array(
					'ok'     => false,
					'reason' => 'missing',
				);
			}
			DbStats::fresh();
			$bytes = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT data_length + index_length FROM information_schema.tables WHERE table_schema = DATABASE() AND table_name = %s', $renamed ) );
			if ( $bytes > self::MAX_TABLE_BYTES ) {
				return array(
					'ok'     => false,
					'reason' => 'too_big',
				);
			}
			return array(
				'ok'       => true,
				'kind'     => 'table',
				'label'    => $label,
				'filename' => $base . '.sql',
				'mime'     => 'application/sql',
				'table'    => $renamed,
				'original' => (string) ( $rows[0]['payload']['original'] ?? $label ),
			);
		}
		$bytes = array_sum( array_map( static fn( array $r ): int => (int) $r['bytes'], $rows ) );
		if ( $bytes > self::MAX_ROWS_BYTES ) {
			return array(
				'ok'     => false,
				'reason' => 'too_big',
			);
		}
		return array(
			'ok'       => true,
			'kind'     => $kind,
			'label'    => $label,
			'filename' => $base . '.json',
			'mime'     => 'application/json',
		);
	}

	/** Sends the headers and the file, then stops. Call only after plan() said ok. */
	public static function download( string $groupKey ): void {
		$plan = self::plan( $groupKey );
		if ( empty( $plan['ok'] ) ) {
			return;
		}
		nocache_headers();
		header( 'Content-Type: ' . $plan['mime'] . '; charset=utf-8' );
		header( 'Content-Disposition: attachment; filename="' . $plan['filename'] . '"' );
		header( 'X-Content-Type-Options: nosniff' );
		while ( ob_get_level() > 0 ) {
			ob_end_clean();
		}
		self::write(
			$groupKey,
			static function ( string $chunk ): void {
				echo $chunk; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- A download, not a page.
				flush();
			}
		);
		exit;
	}

	/** Builds the file piece by piece. @param callable(string):void $emit */
	public static function write( string $groupKey, callable $emit ): void {
		$plan = self::plan( $groupKey );
		if ( empty( $plan['ok'] ) ) {
			return;
		}
		if ( 'table' === $plan['kind'] ) {
			self::writeTable( (string) $plan['table'], (string) $plan['original'], $emit );
			return;
		}
		$head = (string) wp_json_encode(
			array(
				'tablewright_backup' => 1,
				'kind'               => $plan['kind'],
				'label'              => $plan['label'],
				'site'               => home_url(),
				'created'            => gmdate( 'c' ),
				'note'               => 'Contains stored values. Keep this file private.',
			)
		);
		// Reopen the header object (drop its closing brace) so the rows array can sit inside it.
		$emit( substr( $head, 0, -1 ) . ',"rows":[' );
		$first = true;
		$out   = '';
		foreach ( Trash::rows( $groupKey ) as $row ) {
			foreach ( (array) ( $row['payload']['rows'] ?? array() ) as $item ) {
				$out  .= ( $first ? '' : ',' ) . wp_json_encode( $item );
				$first = false;
				if ( strlen( $out ) > 65536 ) {
					$emit( $out );
					$out = '';
				}
			}
		}
		$emit( $out );
		$emit( ']}' );
	}

	private static function writeTable( string $renamed, string $original, callable $emit ): void {
		global $wpdb;
		$create = (array) $wpdb->get_row( $wpdb->prepare( 'SHOW CREATE TABLE %i', $renamed ), ARRAY_N );
		$sql    = (string) ( $create[1] ?? '' );
		$emit( "-- Tablewright backup of {$original}\n-- Created " . gmdate( 'c' ) . "\n-- Contains stored values. Keep this file private.\n\n" );
		// The table was renamed to hide it. The file carries its real name.
		$emit( preg_replace( '/^CREATE TABLE `' . preg_quote( $renamed, '/' ) . '`/', 'CREATE TABLE `' . str_replace( '`', '``', $original ) . '`', $sql, 1 ) . ";\n\n" );
		$offset = 0;
		$more   = false;
		do {
			$rows = (array) $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM %i LIMIT %d OFFSET %d', $renamed, self::BATCH, $offset ), ARRAY_N );
			if ( ! $rows ) {
				break;
			}
			$values = array();
			foreach ( $rows as $row ) {
				$values[] = '(' . implode( ',', array_map( array( self::class, 'quote' ), $row ) ) . ')';
			}
			$emit( 'INSERT INTO `' . str_replace( '`', '``', $original ) . '` VALUES ' . implode( ',', $values ) . ";\n" );
			$offset += self::BATCH;
			$more    = count( $rows ) === self::BATCH;
		} while ( $more );
	}

	private static function quote( mixed $v ): string {
		global $wpdb;
		// This writes SQL text into the downloaded backup file; it never runs against the database.
		return null === $v ? 'NULL' : "'" . $wpdb->remove_placeholder_escape( esc_sql( (string) $v ) ) . "'";
	}
}
