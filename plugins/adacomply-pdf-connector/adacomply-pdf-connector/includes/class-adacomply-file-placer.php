<?php
/**
 * Puts a fixed PDF in place of the original, at the same URL.
 *
 * @package ADAComply_PDF_Connector
 */

defined( 'ABSPATH' ) || exit;

/**
 * Download, back up once, atomic swap, refresh, record meta.
 */
final class ADAComply_File_Placer {

	const META_FILE_ID   = '_adacomply_file_id';
	const META_STATUS    = '_adacomply_status';
	const META_PLACED_AT = '_adacomply_placed_at';
	const META_SHA256    = '_adacomply_sha256';

	/**
	 * Place the file. Safe to call again with the same bytes.
	 *
	 * @param int    $attachment_id Attachment ID.
	 * @param string $file_url      Fixed PDF link.
	 * @param int    $file_id       ADAComply file ID.
	 * @return array Delivery result.
	 */
	public static function place( $attachment_id, $file_url, $file_id ) {
		$target = get_attached_file( $attachment_id );
		if ( ! $target || ! file_exists( $target ) ) {
			return ADAComply_Delivery_Result::failure( $file_id, 'attachment_file_missing' );
		}
		$tmp_dir = ADAComply_Backup_Store::temp_folder();
		if ( is_wp_error( $tmp_dir ) ) {
			return ADAComply_Delivery_Result::retry( $file_id, $tmp_dir->get_error_code() );
		}
		$tmp = ADAComply_Downloader::download( $file_url, $tmp_dir );
		if ( is_wp_error( $tmp ) ) {
			$data = $tmp->get_error_data();
			return empty( $data['retry'] )
				? ADAComply_Delivery_Result::failure( $file_id, $tmp->get_error_code() )
				: ADAComply_Delivery_Result::retry( $file_id, $tmp->get_error_code() );
		}
		$new_sha = hash_file( 'sha256', $tmp );
		if ( hash_equals( (string) hash_file( 'sha256', $target ), $new_sha ) ) {
			ADAComply_Downloader::cleanup( $tmp );
			update_post_meta( $attachment_id, self::META_FILE_ID, (int) $file_id );
			ADAComply_Logger::info( sprintf( 'file_id=%d already in place on attachment %d', $file_id, $attachment_id ) );
			return ADAComply_Delivery_Result::success( $file_id, wp_get_attachment_url( $attachment_id ) );
		}
		$backup = ADAComply_Backup_Store::ensure_backup( $attachment_id, $target );
		if ( is_wp_error( $backup ) ) {
			ADAComply_Downloader::cleanup( $tmp );
			return ADAComply_Delivery_Result::retry( $file_id, $backup->get_error_code() );
		}
		if ( ! self::swap( $tmp, $target ) ) {
			ADAComply_Downloader::cleanup( $tmp );
			return ADAComply_Delivery_Result::retry( $file_id, 'file_replace_failed' );
		}
		ADAComply_Attachment_Refresher::refresh( $attachment_id );
		update_post_meta( $attachment_id, self::META_FILE_ID, (int) $file_id );
		update_post_meta( $attachment_id, self::META_STATUS, 'placed' );
		update_post_meta( $attachment_id, self::META_PLACED_AT, time() );
		update_post_meta( $attachment_id, self::META_SHA256, $new_sha );
		ADAComply_Logger::info( sprintf( 'Placed file_id=%d on attachment %d', $file_id, $attachment_id ) );
		return ADAComply_Delivery_Result::success( $file_id, wp_get_attachment_url( $attachment_id ) );
	}

	/**
	 * Atomic replace: rename a temp file from the protected folder over the target.
	 *
	 * @param string $tmp    Temp file in the protected folder.
	 * @param string $target File to replace.
	 * @return bool
	 */
	public static function swap( $tmp, $target ) {
		$perms = fileperms( $target );
		if ( false !== $perms ) {
			chmod( $tmp, $perms & 0777 ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_chmod
		}
		// phpcs:ignore WordPress.WP.AlternativeFunctions.rename_rename
		if ( ! rename( $tmp, $target ) ) {
			ADAComply_Logger::error( 'Could not rename temp file over ' . $target );
			return false;
		}
		clearstatcache( true, $target );
		return true;
	}
}
