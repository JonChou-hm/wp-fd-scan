<?php
/**
 * Refreshes an attachment after its file bytes changed.
 *
 * @package ADAComply_PDF_Connector
 */

defined( 'ABSPATH' ) || exit;

/**
 * Old preview images out, new metadata and previews in, caches purged.
 */
final class ADAComply_Attachment_Refresher {

	/**
	 * Run every refresh step.
	 *
	 * @param int $attachment_id Attachment ID.
	 */
	public static function refresh( $attachment_id ) {
		$file = get_attached_file( $attachment_id );
		self::delete_old_previews( $attachment_id, $file );
		self::regenerate_metadata( $attachment_id, $file );
		clean_post_cache( $attachment_id );
		ADAComply_Cache_Purger::purge( (string) wp_get_attachment_url( $attachment_id ), $attachment_id );
	}

	/**
	 * Delete the preview images made from the old PDF.
	 *
	 * @param int    $attachment_id Attachment ID.
	 * @param string $file          PDF path.
	 */
	private static function delete_old_previews( $attachment_id, $file ) {
		$meta = wp_get_attachment_metadata( $attachment_id );
		if ( ! is_array( $meta ) || empty( $meta['sizes'] ) || ! is_array( $meta['sizes'] ) ) {
			return;
		}
		$dir = trailingslashit( dirname( $file ) );
		foreach ( $meta['sizes'] as $size ) {
			if ( empty( $size['file'] ) ) {
				continue;
			}
			$path = $dir . wp_basename( $size['file'] );
			if ( file_exists( $path ) && $path !== $file ) {
				wp_delete_file( $path );
			}
		}
	}

	/**
	 * Make new metadata and preview images, and set the new file size.
	 *
	 * @param int    $attachment_id Attachment ID.
	 * @param string $file          PDF path.
	 */
	private static function regenerate_metadata( $attachment_id, $file ) {
		if ( ! function_exists( 'wp_generate_attachment_metadata' ) ) {
			require_once ABSPATH . 'wp-admin/includes/image.php';
		}
		try {
			$meta = wp_generate_attachment_metadata( $attachment_id, $file );
		} catch ( Throwable $e ) {
			ADAComply_Logger::warning( sprintf( 'Preview rebuild failed for attachment %d: %s', $attachment_id, $e->getMessage() ) );
			$meta = array();
		}
		if ( ! is_array( $meta ) ) {
			$meta = array();
		}
		clearstatcache( true, $file );
		$meta['filesize'] = (int) filesize( $file );
		wp_update_attachment_metadata( $attachment_id, $meta );
	}
}
