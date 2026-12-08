<?php
/**
 * Downloads the fixed PDF from file_url into a temp file.
 *
 * @package ADAComply_PDF_Connector
 */

defined( 'ABSPATH' ) || exit;

/**
 * Safe download with time and size limits.
 */
final class ADAComply_Downloader {

	const TIMEOUT_SECONDS = 60;
	const MAX_BYTES       = 104857600; // 100 MB.

	/**
	 * Download to a temp file in $dir (same folder as the target, so rename is atomic).
	 *
	 * Errors carry data array( 'retry' => bool ). Retry errors become HTTP 503.
	 *
	 * @param string $url File URL.
	 * @param string $dir Folder for the temp file.
	 * @return string|WP_Error Temp file path.
	 */
	public static function download( $url, $dir ) {
		if ( ! wp_is_writable( $dir ) ) {
			return self::error( 'upload_folder_not_writable', false );
		}
		$max  = (int) apply_filters( 'adacomply_max_download_bytes', self::MAX_BYTES );
		$tmp  = trailingslashit( $dir ) . '.adacomply-' . wp_generate_password( 12, false ) . '.tmp';
		$resp = wp_safe_remote_get(
			$url,
			array(
				'timeout'             => self::TIMEOUT_SECONDS,
				'stream'              => true,
				'filename'            => $tmp,
				'limit_response_size' => $max,
				'redirection'         => 3,
			)
		);
		if ( is_wp_error( $resp ) ) {
			self::cleanup( $tmp );
			ADAComply_Logger::warning( 'Download failed: ' . $resp->get_error_message() );
			return self::error( 'download_error', true );
		}
		$code = (int) wp_remote_retrieve_response_code( $resp );
		if ( $code >= 500 || 429 === $code || 0 === $code ) {
			self::cleanup( $tmp );
			return self::error( 'download_http_' . $code, true );
		}
		if ( 200 !== $code ) {
			self::cleanup( $tmp );
			return self::error( 'download_http_' . $code, false );
		}
		return self::check_file( $tmp, $max );
	}

	/**
	 * Check size and the %PDF start bytes.
	 *
	 * @param string $tmp Temp file.
	 * @param int    $max Size cap.
	 * @return string|WP_Error
	 */
	private static function check_file( $tmp, $max ) {
		clearstatcache( true, $tmp );
		$size = file_exists( $tmp ) ? (int) filesize( $tmp ) : 0;
		if ( $size >= $max ) {
			self::cleanup( $tmp );
			return self::error( 'downloaded_file_too_large', false );
		}
		$head = '';
		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fopen
		$handle = $size > 0 ? fopen( $tmp, 'rb' ) : false;
		if ( $handle ) {
			$head = (string) fread( $handle, 4 ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fread
			fclose( $handle ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose
		}
		if ( '%PDF' !== $head ) {
			self::cleanup( $tmp );
			return self::error( 'downloaded_file_not_pdf', false );
		}
		return $tmp;
	}

	/**
	 * Delete a temp file if it exists.
	 *
	 * @param string $tmp Path.
	 */
	public static function cleanup( $tmp ) {
		if ( file_exists( $tmp ) ) {
			wp_delete_file( $tmp );
		}
	}

	/**
	 * Build an error.
	 *
	 * @param string $reason Token.
	 * @param bool   $retry  Whether a retry may fix it.
	 * @return WP_Error
	 */
	private static function error( $reason, $retry ) {
		return new WP_Error( $reason, $reason, array( 'retry' => $retry ) );
	}
}
