<?php
/**
 * Local Media Sideloader with Deduplication & Automatic WebP Conversion for Salla & Zid Images.
 *
 * @package NaqlaSallaZid\Migrator
 */

declare(strict_types=1);

namespace NaqlaSallaZid\Migrator;

use NaqlaSallaZid\Core\Settings;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class MediaHandler {

	/**
	 * Sideload a remote Salla/Zid image into WordPress Media Library with optional WebP conversion.
	 */
	public static function import_image( string $url, int $parent_id = 0, string $title = '', int $batch_id = 0 ): int {
		$url = esc_url_raw( trim( $url ) );
		if ( '' === $url || ! wp_http_validate_url( $url ) ) {
			return 0;
		}

		$hash     = md5( $url );
		$existing = self::find_existing_by_hash( $hash );
		if ( $existing > 0 ) {
			return $existing;
		}

		if ( ! function_exists( 'download_url' ) ) {
			require_once ABSPATH . 'wp-admin/includes/file.php';
		}
		if ( ! function_exists( 'media_handle_sideload' ) ) {
			require_once ABSPATH . 'wp-admin/includes/media.php';
			require_once ABSPATH . 'wp-admin/includes/image.php';
		}

		$tmp = download_url( $url, 25 );
		if ( is_wp_error( $tmp ) ) {
			return 0;
		}

		$path_part = (string) wp_parse_url( $url, PHP_URL_PATH );
		$filename  = basename( $path_part );
		if ( '' === $filename || ! str_contains( $filename, '.' ) ) {
			$filename = 'naqla-sz-' . substr( $hash, 0, 10 ) . '.jpg';
		}
		$filename = sanitize_file_name( $filename );

		if ( Settings::get( 'import.convert_webp', true ) && ! str_ends_with( strtolower( $filename ), '.webp' ) ) {
			$converted = self::maybe_convert_to_webp( $tmp, $filename );
			if ( null !== $converted ) {
				$tmp      = $converted['tmp'];
				$filename = $converted['filename'];
			}
		}

		$file_array = array(
			'name'     => $filename,
			'tmp_name' => $tmp,
		);

		$att_id = media_handle_sideload( $file_array, $parent_id, sanitize_text_field( $title ) );
		if ( is_wp_error( $att_id ) ) {
			if ( file_exists( $tmp ) ) {
				wp_delete_file( $tmp );
			}
			return 0;
		}

		$id = (int) $att_id;
		update_post_meta( $id, '_naqla_sz_source_image_hash', $hash );
		update_post_meta( $id, '_naqla_sz_source_image_url', $url );
		if ( $batch_id > 0 ) {
			update_post_meta( $id, '_naqla_sz_batch_id', $batch_id );
		}
		if ( '' !== $title ) {
			update_post_meta( $id, '_wp_attachment_image_alt', sanitize_text_field( $title ) );
		}

		return $id;
	}

	/**
	 * Convert temporary image file to WebP if supported.
	 *
	 * @return array{tmp: string, filename: string}|null
	 */
	private static function maybe_convert_to_webp( string $tmp_file, string $filename ): ?array {
		if ( ! function_exists( 'wp_get_image_editor' ) ) {
			return null;
		}

		$editor = wp_get_image_editor( $tmp_file );
		if ( is_wp_error( $editor ) ) {
			return null;
		}

		if ( method_exists( $editor, 'supports_mime_type' ) && ! $editor->supports_mime_type( 'image/webp' ) ) {
			return null;
		}

		$webp_tmp = $tmp_file . '.webp';
		$saved    = $editor->save( $webp_tmp, 'image/webp' );
		if ( is_wp_error( $saved ) || empty( $saved['path'] ) || ! file_exists( $saved['path'] ) ) {
			return null;
		}

		if ( file_exists( $tmp_file ) ) {
			wp_delete_file( $tmp_file );
		}

		$base = pathinfo( $filename, PATHINFO_FILENAME );
		return array(
			'tmp'      => (string) $saved['path'],
			'filename' => sanitize_file_name( $base . '.webp' ),
		);
	}

	private static function find_existing_by_hash( string $hash ): int {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$att_id = $wpdb->get_var(
			$wpdb->prepare(
				"SELECT post_id FROM {$wpdb->postmeta} WHERE meta_key = %s AND meta_value = %s LIMIT 1",
				'_naqla_sz_source_image_hash',
				$hash
			)
		);
		return ( $att_id && 'attachment' === get_post_type( (int) $att_id ) ) ? (int) $att_id : 0;
	}
}
