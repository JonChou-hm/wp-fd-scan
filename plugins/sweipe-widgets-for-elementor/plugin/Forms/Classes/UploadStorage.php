<?php
/**
 * Upload Storage
 *
 * Where form uploads are kept, and the only way back to them.
 *
 * @package Sweipe
 */

namespace MobiusStudio\SweipeWidgets\Forms\Classes;

use MobiusStudio\SweipeWidgets\Plugin;

/**
 * Class UploadStorage
 *
 * A visitor's upload used to land in the public uploads/YYYY/MM/ folder under the name it
 * was sent with, where anyone who guessed "cv.pdf" could fetch it, and nothing ever removed
 * it. Uploads now go to uploads/sweipe-forms/YYYY/MM/ under a random name, the folder
 * refuses direct requests (.htaccess; on nginx the random name is the protection), an
 * administrator downloads them through handle_download(), and they are deleted with the
 * submission they belong to.
 */
class UploadStorage {

	/**
	 * Folder under wp-content/uploads.
	 *
	 * @var string
	 */
	public const DIR = 'sweipe-forms';

	/**
	 * The download handler's admin-post.php action (and nonce prefix).
	 *
	 * @var string
	 */
	public const DOWNLOAD_ACTION = 'sweipe_form_file';

	/**
	 * Length of the random file name, before the extension.
	 *
	 * @var int
	 */
	public const NAME_LENGTH = 32;

	/**
	 * A stored file, relative to the store: YYYY/MM/<random>.<ext>. Nothing else is ever
	 * resolved, which is what keeps a crafted value from reaching any other file.
	 *
	 * @var string
	 */
	private const RELATIVE_PATTERN = '#(?:^|/)' . self::DIR . '/(\d{4}/\d{2}/[A-Za-z0-9]+\.[A-Za-z0-9]+)$#';

	/**
	 * Absolute path of the store (no trailing slash).
	 *
	 * @return string
	 */
	public static function base_dir(): string {
		$uploads = wp_upload_dir( null, false );

		return untrailingslashit( $uploads['basedir'] ) . '/' . self::DIR;
	}

	/**
	 * `upload_dir` filter that points one wp_handle_upload() call at the store.
	 *
	 * Added and removed around the call in UploadField::process_field(), so nothing else
	 * that uploads in the same request is redirected.
	 *
	 * @param array $dirs Upload directory data.
	 * @return array
	 */
	public static function filter_upload_dir( array $dirs ): array {
		$dirs['subdir'] = '/' . self::DIR . '/' . current_time( 'Y/m' );
		$dirs['path']   = untrailingslashit( $dirs['basedir'] ) . $dirs['subdir'];
		$dirs['url']    = untrailingslashit( $dirs['baseurl'] ) . $dirs['subdir'];

		return $dirs;
	}

	/**
	 * `unique_filename_callback` for wp_handle_upload(): a random name, the extension kept.
	 *
	 * WordPress has checked the extension against the field's types by the time it asks.
	 *
	 * @param string $dir  Target directory.
	 * @param string $name Sanitized original file name (unused on purpose).
	 * @param string $ext  Extension with its leading dot.
	 * @return string
	 */
	public static function random_filename( $dir, $name, $ext ): string {
		$ext = strtolower( (string) preg_replace( '/[^A-Za-z0-9]/', '', (string) $ext ) );

		do {
			$filename = wp_generate_password( self::NAME_LENGTH, false ) . ( '' !== $ext ? '.' . $ext : '' );
		} while ( file_exists( trailingslashit( (string) $dir ) . $filename ) );

		return $filename;
	}

	/**
	 * Create the store and drop the deny-all .htaccess and the index.php into it.
	 *
	 * Both files cover every YYYY/MM folder below, so they are written once, at the base.
	 *
	 * @return bool Whether the folder exists.
	 */
	public static function protect(): bool {
		$dir = self::base_dir();

		if ( ! wp_mkdir_p( $dir ) ) {
			return false;
		}

		Plugin::harden_uploads_directory( trailingslashit( $dir ) );

		return true;
	}

	/**
	 * The references a stored field value holds: one per file.
	 *
	 * UploadField stores the file URLs joined by ", "; an array (decoded JSON) is taken too.
	 *
	 * @param string|array $value Stored field value.
	 * @return string[]
	 */
	public static function references( $value ): array {
		$parts = is_array( $value ) ? $value : explode( ',', (string) $value );
		$parts = array_map( static fn( $part ): string => trim( is_scalar( $part ) ? (string) $part : '' ), $parts );

		return array_values( array_filter( $parts, static fn( string $part ): bool => '' !== $part ) );
	}

	/**
	 * A reference (the stored URL, or YYYY/MM/<name>.<ext>) reduced to its path inside the
	 * store, or null when it does not point into the store.
	 *
	 * @param string $reference Stored URL or relative path.
	 * @return string|null
	 */
	public static function relative_path( string $reference ): ?string {
		$path = (string) wp_parse_url( trim( $reference ), PHP_URL_PATH );

		if ( preg_match( '#^\d{4}/\d{2}/[A-Za-z0-9]+\.[A-Za-z0-9]+$#', $path ) ) {
			return $path;
		}

		return preg_match( self::RELATIVE_PATTERN, $path, $match ) ? $match[1] : null;
	}

	/**
	 * Absolute path of a stored file, or null when the reference is not one or it is gone.
	 *
	 * @param string $reference Stored URL or relative path.
	 * @return string|null
	 */
	public static function path( string $reference ): ?string {
		$relative = self::relative_path( $reference );

		if ( null === $relative ) {
			return null;
		}

		$path = self::base_dir() . '/' . $relative;

		return is_file( $path ) ? $path : null;
	}

	/**
	 * Nonce-protected admin link to a stored file, or null when it is not one.
	 *
	 * Raw (escape it on output), unlike wp_nonce_url()'s HTML-escaped result.
	 *
	 * @param string $reference Stored URL or relative path.
	 * @return string|null
	 */
	public static function download_url( string $reference ): ?string {
		$relative = self::relative_path( $reference );

		if ( null === $relative ) {
			return null;
		}

		return add_query_arg(
			array(
				'action'   => self::DOWNLOAD_ACTION,
				'file'     => $relative,
				'_wpnonce' => wp_create_nonce( self::DOWNLOAD_ACTION . '_' . $relative ),
			),
			admin_url( 'admin-post.php' )
		);
	}

	/**
	 * Delete the stored files a field value references. Anything outside the store — a file
	 * uploaded before it existed, or whatever a value merely names — is left alone.
	 *
	 * @param string|array $value Stored field value.
	 * @return int Number of files deleted.
	 */
	public static function delete( $value ): int {
		$deleted = 0;

		foreach ( self::references( $value ) as $reference ) {
			$path = self::path( $reference );

			if ( null === $path ) {
				continue;
			}

			wp_delete_file( $path );

			if ( ! file_exists( $path ) ) {
				++$deleted;
			}
		}

		return $deleted;
	}

	/**
	 * Stream one stored file to an administrator (admin-post.php handler).
	 *
	 * Always as an attachment with nosniff, so an uploaded file never renders inside the
	 * admin's session.
	 *
	 * @return void
	 */
	public static function handle_download(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You do not have permission to download this file.', 'sweipe-widgets-for-elementor' ), '', array( 'response' => 403 ) );
		}

		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- verified on the next line.
		$relative = isset( $_GET['file'] ) ? self::relative_path( sanitize_text_field( wp_unslash( $_GET['file'] ) ) ) : null;
		$nonce    = isset( $_GET['_wpnonce'] ) ? sanitize_text_field( wp_unslash( $_GET['_wpnonce'] ) ) : '';

		if ( null === $relative || ! wp_verify_nonce( $nonce, self::DOWNLOAD_ACTION . '_' . $relative ) ) {
			wp_die( esc_html__( 'Security check failed.', 'sweipe-widgets-for-elementor' ), '', array( 'response' => 403 ) );
		}

		$path = self::path( $relative );

		if ( null === $path || ! is_readable( $path ) ) {
			wp_die( esc_html__( 'The file could not be found.', 'sweipe-widgets-for-elementor' ), '', array( 'response' => 404 ) );
		}

		$type = wp_check_filetype( $path );

		nocache_headers();
		header( 'Content-Type: ' . ( $type['type'] ? $type['type'] : 'application/octet-stream' ) );
		header( 'Content-Disposition: attachment; filename="' . basename( $path ) . '"' );
		header( 'Content-Length: ' . (string) filesize( $path ) );
		header( 'X-Content-Type-Options: nosniff' );

		while ( ob_get_level() > 0 ) {
			ob_end_clean();
		}

		readfile( $path ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_readfile -- streaming a private file to an administrator.
		exit;
	}
}
