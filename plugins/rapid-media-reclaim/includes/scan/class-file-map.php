<?php
/**
 * Physical attachment file inventory.
 *
 * @package SafeMediaCleaner
 */

namespace SafeMediaCleaner\Scan;

use SafeMediaCleaner\Installer;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
/** File Map service. */
final class File_Map {
	/**
	 * Replace file inventory for a bounded set of attachment IDs.
	 *
	 * @param array $ids Ids.
	 * @param array $generations Generations.
	 * @throws \RuntimeException When the operation cannot safely complete.
	 */
	public static function refresh( array $ids, array $generations ): void {
		if ( class_exists( \SafeMediaCleaner\Status_Index::class ) ) {
			\SafeMediaCleaner\Status_Index::write(
				$generations,
				static function () use ( $ids, $generations ) {
					self::write_refresh( $ids, $generations );
				}
			);
		} else {
			self::write_refresh( $ids, $generations ); }
	}

	/**
	 * Replace authoritative file rows.
	 *
	 * @param array $ids IDs.
	 * @param array $generations Generations.
	 * @throws \RuntimeException Inventory read/write failed.
	 */
	private static function write_refresh( array $ids, array $generations ): void {
		global $wpdb;
		if ( ! $ids || ! $generations ) {
			return;
		}
		Url_Resolver::invalidate( $generations );
		$metadata = array();
		$raw      = $wpdb->get_results( $wpdb->prepare( "SELECT post_id,meta_key,meta_value FROM {$wpdb->postmeta} WHERE meta_key IN ('_wp_attached_file','_wp_attachment_metadata','_wp_attachment_backup_sizes') AND post_id IN (" . implode( ',', array_fill( 0, count( $ids ), '%d' ) ) . ')', $ids ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Inventory writes use an internal table and one prepared placeholder tuple per row; dynamic tuple count is intentional.
		if ( $wpdb->last_error ) {
			throw new \RuntimeException( 'Could not read attachment metadata.' );
		}
		foreach ( $raw as $row ) {
			$metadata[ $row->post_id ][ $row->meta_key ] = $row->meta_value;
		}
		$uploads = wp_upload_dir();
		$table   = Installer::table( 'files' );
		$rows    = array();
		foreach ( $ids as $id ) {
			$original = $metadata[ $id ]['_wp_attached_file'] ?? '';
			$meta     = @unserialize( $metadata[ $id ]['_wp_attachment_metadata'] ?? '', array( 'allowed_classes' => false ) ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged, WordPress.PHP.DiscouragedPHPFunctions.serialize_unserialize -- Read existing WordPress serialized metadata with object creation disabled; malformed stored values are ignored.
			$backup   = @unserialize( $metadata[ $id ]['_wp_attachment_backup_sizes'] ?? '', array( 'allowed_classes' => false ) ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged, WordPress.PHP.DiscouragedPHPFunctions.serialize_unserialize -- Read existing WordPress serialized metadata with object creation disabled; malformed stored values are ignored.
			if ( ! is_string( $original ) || '' === $original ) {
				continue;
			}
			$dir   = dirname( $original );
			$dir   = '.' === $dir ? '' : $dir . '/';
			$files = array( array( $original, 'original', '' ) );
			foreach ( (array) ( $meta['sizes'] ?? array() ) as $name => $size ) {
				if ( isset( $size['file'] ) ) {
					$files[] = array( $dir . $size['file'], 'size', $name );
				}
			}
			if ( ! empty( $meta['original_image'] ) ) {
				$files[] = array( $dir . $meta['original_image'], 'scaled_source', '' );
			}
			foreach ( array( 'thumb', 'source_image', 'animated_video', 'animated_video_poster' ) as $key ) {
				if ( ! empty( $meta[ $key ] ) && is_string( $meta[ $key ] ) ) {
					$files[] = array( $dir . $meta[ $key ], 'companion', $key ); }
			}
			foreach ( (array) $backup as $name => $size ) {
				if ( is_array( $size ) && isset( $size['file'] ) ) {
					$files[] = array( $dir . $size['file'], 'backup', $name );
				}
			}
			$seen = array();
			foreach ( $files as $file ) {
				$path = str_replace( '\\', '/', $file[0] );
				// Size aliases (e.g. WooCommerce shop_single/woocommerce_single) point at one file: count it once.
				if ( isset( $seen[ strtolower( $path ) ] ) ) {
					continue;
				}
				$seen[ strtolower( $path ) ] = true;
				$path                        = preg_replace( '~^' . preg_quote( rtrim( $uploads['basedir'], '/' ) . '/', '~' ) . '~', '', $path );
				$absolute                    = $uploads['basedir'] . '/' . $path;
				$bytes                       = is_file( $absolute ) ? (int) filesize( $absolute ) : 0;
				foreach ( $generations as $g ) {
					$rows[] = array( $id, strtolower( $path ), strtolower( substr( basename( $path ), 0, 191 ) ), $file[1], $file[2], $bytes, $g );
				}
			}
		}
		foreach ( $generations as $g ) {
			$wpdb->query( $wpdb->prepare( "DELETE FROM {$table} WHERE generation=%d AND attachment_id IN (" . implode( ',', array_fill( 0, count( $ids ), '%d' ) ) . ')', array_merge( array( $g ), $ids ) ) ); // phpcs:ignore PluginCheck.Security.DirectDB.UnescapedDBParameter, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Inventory writes use an internal table and one prepared placeholder tuple per row; dynamic tuple count is intentional.
		}
		foreach ( array_chunk( $rows, 300 ) as $chunk ) {
			$args = array();
			foreach ( $chunk as $row ) {
				$args = array_merge( $args, $row );
			}
			if ( false === $wpdb->query( $wpdb->prepare( "INSERT INTO {$table} (attachment_id,path,name,kind,size_name,bytes,generation) VALUES " . implode( ',', array_fill( 0, count( $chunk ), '(%d,%s,%s,%s,%s,%d,%d)' ) ), $args ) ) ) { // phpcs:ignore PluginCheck.Security.DirectDB.UnescapedDBParameter, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber -- Inventory writes use an internal table and one prepared placeholder tuple per row; dynamic tuple count is intentional.
				throw new \RuntimeException( 'Could not write file inventory.' );
			}
		}
	}
}
