<?php
/**
 * Buffered evidence writer.
 *
 * @package SafeMediaCleaner
 */

namespace SafeMediaCleaner\Scan;

use SafeMediaCleaner\Installer;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
/** Ref Collector service. */
final class Ref_Collector {
	/**
	 * Target generations.
	 *
	 * @var int[]
	 */
	private $generations;
	/**
	 * Deduplicated evidence buffer.
	 *
	 * @var array
	 */
	private $rows = array();
	/**
	 * Configure the generation and source scope.
	 *
	 * @param mixed $generations Generations.
	 */
	public function __construct( $generations ) {
		$this->generations = array_unique( (array) $generations );
	}
	/**
	 * Deduplicate evidence while retaining the strongest match.
	 *
	 * @param mixed $attachment_id Attachment id.
	 * @param mixed $strength Strength.
	 * @param mixed $source_type Source type.
	 * @param mixed $source_id Source id.
	 * @param mixed $source_key Source key.
	 * @param mixed $context Context.
	 * @param mixed $match_type Match type.
	 */
	public function add( $attachment_id, $strength, $source_type, $source_id, $source_key, $context, $match_type ): void {
		if ( ! $attachment_id || ( (int) $attachment_id === (int) $source_id && in_array( $source_type, array( 'post_content', 'post_excerpt', 'post_meta', 'builder', 'acf', 'woocommerce', 'featured_image' ), true ) ) ) {
			return;
		}
		$key = wp_json_encode( array( $attachment_id, $source_type, $source_id, $source_key, $context ) );
		if ( isset( $this->rows[ $key ] ) ) {
			$previous = $this->rows[ $key ];
			if ( 'strong' === $previous[1] || ( 'weak' === $strength && 'filename' !== $previous[6] && 'filename' === $match_type ) ) {
				return;
			}
		}
		$this->rows[ $key ] = array( (int) $attachment_id, $strength, $source_type, (int) $source_id, self::truncate( $source_key ), self::truncate( $context ), $match_type );
	}
	/**
	 * Fit an evidence label into its schema column.
	 *
	 * @param string $value Value.
	 * @return string Result.
	 */
	private static function truncate( string $value ): string {
		return function_exists( 'mb_substr' ) ? mb_substr( $value, 0, 191 ) : substr( $value, 0, 191 );
	}
	/**
	 * * Write buffered work and clear the in-memory queue.
	 *
	 * @throws \RuntimeException When the operation cannot safely complete.
	 */
	public function flush(): void {
		if ( class_exists( \SafeMediaCleaner\Status_Index::class ) ) {
			\SafeMediaCleaner\Status_Index::write(
				$this->generations,
				function () {
					$this->write_flush();
				}
			);
		} else {
			$this->write_flush(); }
	}

	/**
	 * Flush authoritative evidence rows.
	 *
	 * @throws \RuntimeException Evidence write failed.
	 */
	private function write_flush(): void {
		global $wpdb;
		$table = Installer::table( 'refs' );
		foreach ( array_chunk( $this->rows, 300 ) as $chunk ) {
			foreach ( $this->generations as $generation ) {
				$args = array();
				foreach ( $chunk as $row ) {
					$args = array_merge( $args, $row, array( $generation ) );
				}
				$sql = "INSERT INTO {$table} (attachment_id,strength,source_type,source_id,source_key,context,match_type,generation) VALUES " . implode( ',', array_fill( 0, count( $chunk ), '(%d,%s,%s,%d,%s,%s,%s,%d)' ) );
				if ( false === $wpdb->query( $wpdb->prepare( $sql, $args ) ) ) { // phpcs:ignore PluginCheck.Security.DirectDB.UnescapedDBParameter, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared -- Custom index/recovery query requires current database state; identifiers are internal, values are prepared or integer-normalized.
					throw new \RuntimeException( 'Could not write media evidence.' );
				}
			}
		}
		$this->rows = array();
	}
}
