<?php
/**
 * Puts the original PDF back from its backup.
 *
 * @package ADAComply_PDF_Connector
 */

defined( 'ABSPATH' ) || exit;

/**
 * Restore copies the backup over the file. The backup itself stays.
 */
final class ADAComply_Restorer {

	/**
	 * Restore one attachment.
	 *
	 * @param int $attachment_id Attachment ID.
	 * @return true|WP_Error
	 */
	public static function restore( $attachment_id ) {
		$attachment_id = (int) $attachment_id;
		$backup        = (string) get_post_meta( $attachment_id, ADAComply_Backup_Store::META_KEY, true );
		if ( '' === $backup || ! is_readable( $backup ) ) {
			ADAComply_Logger::error( sprintf( 'Restore of attachment %d: backup not found', $attachment_id ) );
			return new WP_Error( 'backup_missing', __( 'The backup of the original PDF was not found.', 'adacomply-pdf-connector' ) );
		}
		$target = get_attached_file( $attachment_id );
		if ( ! $target ) {
			return new WP_Error( 'attachment_file_missing', __( 'This attachment has no file.', 'adacomply-pdf-connector' ) );
		}
		$tmp_dir = ADAComply_Backup_Store::temp_folder();
		if ( is_wp_error( $tmp_dir ) ) {
			return new WP_Error( 'restore_failed', __( 'Could not copy the original PDF back.', 'adacomply-pdf-connector' ) );
		}
		$tmp = trailingslashit( $tmp_dir ) . '.adacomply-restore-' . wp_generate_password( 12, false ) . '.tmp';
		if ( ! copy( $backup, $tmp ) || ! ADAComply_File_Placer::swap( $tmp, $target ) ) {
			ADAComply_Downloader::cleanup( $tmp );
			ADAComply_Logger::error( sprintf( 'Restore of attachment %d: copy failed', $attachment_id ) );
			return new WP_Error( 'restore_failed', __( 'Could not copy the original PDF back.', 'adacomply-pdf-connector' ) );
		}
		ADAComply_Attachment_Refresher::refresh( $attachment_id );
		update_post_meta( $attachment_id, ADAComply_File_Placer::META_STATUS, 'restored' );
		update_post_meta( $attachment_id, ADAComply_File_Placer::META_SHA256, hash_file( 'sha256', $target ) );
		update_post_meta( $attachment_id, '_adacomply_restored_at', time() );
		ADAComply_Logger::info( sprintf( 'Restored original of attachment %d', $attachment_id ) );
		ADAComply_Restore_Reporter::report( $attachment_id );
		return true;
	}
}
