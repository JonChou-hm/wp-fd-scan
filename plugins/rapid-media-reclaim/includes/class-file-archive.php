<?php
/**
 * Authenticated, ephemeral standalone ZIP export and backup receipts.
 *
 * @package SafeMediaCleaner
 */

namespace SafeMediaCleaner;

defined( 'ABSPATH' ) || exit;
/** Persistent recovery payloads survive even an interrupted ZIP download. */
final class File_Archive {
	/**
	 * Register only an authenticated admin-post download.
	 *
	 * @throws \RuntimeException Invalid state or failed safety validation.
	 */
	public static function init(): void {
		add_action( 'admin_post_safe_media_cleaner_file_backup', array( __CLASS__, 'download' ) );
	}
	/**
	 * Manifest-bound digest; owner/root/private names never enter the archive.
	 *
	 * @param array $job Recovery journal.
	 * @return array Portable backup manifest.
	 * @throws \RuntimeException Invalid state or failed safety validation.
	 */
	public static function manifest( array $job ): array {
		$files = array();
		foreach ( $job['files'] as $file ) {
			if ( ! File_Attributes::valid( $file ) ) {
				throw new \RuntimeException( 'file_backup_attributes_required' ); }
			$files[] = array_intersect_key( $file, array_flip( array( 'path', 'sha256', 'bytes', 'mode', 'mtime' ) ) );
		}
		return array(
			'format'  => 'rapid-media-reclaim-files',
			'version' => 1,
			'site_id' => $job['source_site'] ?? Recovery_Format::site(),
			'files'   => $files,
		);
	}
	/**
	 * Build and verify a temporary ZIP from exact current recovery bytes.
	 *
	 * @param array $job Locked validated journal.
	 * @return resource Temporary handle; caller must close it.
	 * @throws \RuntimeException Unsafe storage, payload or ZIP failure.
	 * @throws \Throwable Native archive/stream failure; persistent recovery data is retained.
	 */
	public static function build( array $job ) {
		$root = File_Recovery::root( $job );
		$plan = self::manifest( $job );
		if ( ! class_exists( '\\ZipArchive' ) ) {
			throw new \RuntimeException( 'file_backup_zip_required' ); }
		$handle = tmpfile(); // phpcs:ignore WordPress.WP.AlternativeFunctions -- OS-owned ephemeral file; never sole recovery data, closed on every outcome.
		if ( ! $handle ) {
			throw new \RuntimeException( 'file_backup_storage_unavailable' ); }
		try {
			$path = stream_get_meta_data( $handle )['uri'];
			foreach ( array( ABSPATH, defined( 'WP_CONTENT_DIR' ) ? WP_CONTENT_DIR : ABSPATH, $root ) as $web ) {
				$web = realpath( $web );
				if ( $web && 0 === strpos( $path . '/', rtrim( $web, '/' ) . '/' ) ) {
					throw new \RuntimeException( 'file_backup_storage_unavailable' ); }
			}
			if ( ! Storage::local_path( $path ) || ( fileperms( $path ) & 0077 ) ) {
				throw new \RuntimeException( 'file_backup_storage_unavailable' ); }
			File_Capacity::space( dirname( $path ), array_sum( array_column( $job['files'], 'bytes' ) ) + 1048576 );
			$zip = new \ZipArchive();
			if ( true !== $zip->open( $path, \ZipArchive::OVERWRITE ) || ! $zip->addFromString( 'manifest.json', wp_json_encode( $plan ) ) ) {
				throw new \RuntimeException( 'file_backup_build_failed' ); }
			try {
				foreach ( $job['files'] as $i => $file ) {
					$relative     = $job['directory'] . '/' . $file['payload'];
					$payload_root = ! empty( $job['imported'] ) && ! empty( $job['source_zip'] ) ? dirname( File_Import::source( $job ) ) : $root;
					if ( $payload_root !== $root ) {
						$relative = $file['payload']; }
					if ( ! File_Recovery_IO::matches( $payload_root, $relative, $file ) ) {
						$relative     = $file['path'];
						$payload_root = $root; }
					if ( ! File_Recovery_IO::matches( $payload_root, $relative, $file ) || ! $zip->addFile( Upload_Audit::resolve( $payload_root, $relative ), 'payload/' . $i . '.bin' ) || ! $zip->setCompressionName( 'payload/' . $i . '.bin', \ZipArchive::CM_STORE ) ) {
						throw new \RuntimeException( 'file_backup_payload_changed' ); }
				}
			} finally {
				if ( ! $zip->close() ) {
					throw new \RuntimeException( 'file_backup_build_failed' ); }
			}
			if ( File_Archive_Format::inspect( $path ) !== $plan ) {
				throw new \RuntimeException( 'file_backup_build_failed' ); }
			// ZipArchive may publish a replacement inode; the original tmpfile handle
			// would then stream zero bytes. Open the verified final inode first.
			$download = fopen( $path, 'rb' ); // phpcs:ignore WordPress.WP.AlternativeFunctions -- Exact verified private temporary archive.
			if ( ! $download ) {
				throw new \RuntimeException( 'file_backup_storage_unavailable' );
			}
			fclose( $handle ); // phpcs:ignore WordPress.WP.AlternativeFunctions -- Unlink the temporary pathname while the verified download handle retains its inode.
			return $download;
		} catch ( \Throwable $error ) {
			fclose( $handle ); // phpcs:ignore WordPress.WP.AlternativeFunctions -- Remove ephemeral backup on failure, retain durable staged payloads.
			throw $error;
		}
	}
	/**
	 * Confirm a user-retained, current manifest-bound download.
	 *
	 * @param string $token Owner journal.
	 * @return array Public recovery state.
	 * @throws \RuntimeException Invalid state or failed safety validation.
	 */
	public static function confirm( string $token ): array {
		return File_Recovery::locked(
			static function () use ( $token ) {
				$job    = File_Recovery::owned( $token );
				$digest = hash( 'sha256', wp_json_encode( self::manifest( $job ) ) );
				if ( ! hash_equals( $digest, (string) ( $job['download_digest'] ?? '' ) ) || empty( $job['downloaded_at'] ) ) {
					throw new \RuntimeException( 'file_backup_download_required' ); }
				$job['backup_digest'] = $digest;
				File_Recovery_Store::save( $job );
				return File_Jobs::present( $job );
			}
		);
	}
	/**
	 * Stream a verified ZIP after owner/capability and token-specific nonce checks.
	 *
	 * @throws \RuntimeException Invalid state or failed safety validation.
	 */
	public static function download(): void {
		$handle = null;
		try {
			$token = isset( $_GET['token'] ) && is_string( $_GET['token'] ) ? sanitize_text_field( wp_unslash( $_GET['token'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification -- Token-specific nonce checked immediately below, before any journal access.
			$nonce = isset( $_GET['_wpnonce'] ) && is_string( $_GET['_wpnonce'] ) ? sanitize_text_field( wp_unslash( $_GET['_wpnonce'] ) ) : '';
			if ( ! wp_verify_nonce( $nonce, 'safe_media_cleaner_file_backup_' . $token ) ) {
				throw new \RuntimeException( 'file_backup_forbidden' ); }
			$handle = File_Recovery::locked(
				static function () use ( $token ) {
					$job = File_Recovery::owned( $token );
					$zip = self::build( $job );
					try {
						$job['download_digest'] = hash( 'sha256', wp_json_encode( self::manifest( $job ) ) );
						$job['downloaded_at']   = time();
						File_Recovery_Store::save( $job );
					} catch ( \Throwable $error ) {
						fclose( $zip ); // phpcs:ignore WordPress.WP.AlternativeFunctions -- No receipt means no successful export acknowledgement.
						throw $error;
					}
					return $zip;
				}
			);
			$stat   = fstat( $handle );
			if ( ! is_array( $stat ) || ! is_int( $stat['size'] ?? null ) || 0 >= $stat['size'] ) {
				throw new \RuntimeException( 'file_backup_storage_unavailable' );
			}
			nocache_headers();
			header( 'Content-Type: application/zip' );
			header( 'X-Content-Type-Options: nosniff' );
			header( 'Content-Disposition: attachment; filename="rapid-media-reclaim-files.zip"' );
			header( 'Content-Length: ' . $stat['size'] );
			fpassthru( $handle ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Verified ZIP bytes, not HTML; authenticated and nonce protected.
		} catch ( \Throwable $error ) {
			wp_die( esc_html__( 'This backup is unavailable or could not be verified. Refresh Tools and retry with the owning account.', 'rapid-media-reclaim' ), '', array( 'response' => 403 ) );
		} finally {
			if ( is_resource( $handle ) ) {
				fclose( $handle ); } // phpcs:ignore WordPress.WP.AlternativeFunctions -- Automatically unlink the temporary ZIP after streaming.
		}
		exit;
	}
}
