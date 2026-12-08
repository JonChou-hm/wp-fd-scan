<?php
defined('ABSPATH') || exit;

/**
 * Generate a ZIP archive from a list of file paths.
 *
 * The free plugin always produces a flat ZIP of the selected files. The optional
 * "Media Bulk Download Pro" add-on (from pluginnests.com) hooks in to customise
 * entry names (preserved folder structure) and to append extra entries (a metadata
 * CSV). This plugin ships none of that Pro logic itself — only the extension points.
 *
 * @param string[] $file_paths     Absolute paths to files to include.
 * @param string   $zip_filename   Desired ZIP filename.
 * @param int[]    $attachment_ids Attachment IDs for the selected files (passed to add-on hooks).
 * @return string|WP_Error Public URL of the ZIP on success, WP_Error on failure.
 */
function pluginnests_mbdl_generate_zip( $file_paths = [], $zip_filename = 'download.zip', $attachment_ids = [] ) {
	if ( empty( $file_paths ) || ! is_array( $file_paths ) ) {
		return new WP_Error( 'zip_no_files', __( 'No files provided to zip.', 'media-bulk-download-lite' ) );
	}

	$upload = wp_upload_dir();
	$zipdir = trailingslashit( $upload['basedir'] ) . 'zip-temp';
	if ( ! file_exists( $zipdir ) ) {
		wp_mkdir_p( $zipdir );
	}

	$zippath = trailingslashit( $zipdir ) . sanitize_file_name( $zip_filename );
	if ( file_exists( $zippath ) ) {
		wp_delete_file( $zippath );
	}

	// Some managed hosts ship PHP without the zip extension. Instantiating
	// ZipArchive there is a fatal error, which leaves the user staring at a
	// spinner with no explanation. Check first and say what is wrong.
	if ( ! class_exists( 'ZipArchive' ) ) {
		return new WP_Error(
			'zip_missing',
			__( 'This server is missing the PHP zip extension, so archives cannot be created. Please ask your host to enable it.', 'media-bulk-download-lite' )
		);
	}

	$zip = new ZipArchive();
	if ( true !== $zip->open( $zippath, ZipArchive::CREATE | ZipArchive::OVERWRITE ) ) {
		return new WP_Error( 'zip_open_failed', __( 'Could not create ZIP archive.', 'media-bulk-download-lite' ) );
	}

	$added = 0;
	foreach ( $file_paths as $path ) {
		$path = wp_normalize_path( $path );
		if ( ! $path || ! file_exists( $path ) || ! is_readable( $path ) ) {
			continue;
		}

		/**
		 * Filter the in-ZIP entry name for a file. Defaults to a flat basename.
		 * The Pro add-on uses this to preserve the year/month folder structure.
		 *
		 * @param string $entry_name Default flat basename.
		 * @param string $path       Absolute file path.
		 */
		$entry_name = apply_filters( 'pluginnests_mbdl_zip_entry_name', wp_basename( $path ), $path );

		$zip->addFile( $path, $entry_name );
		$added++;
	}

	/**
	 * Fires after files are added but before the ZIP is closed, so an add-on can
	 * inject extra entries (e.g. the Pro metadata CSV) via $zip->addFromString().
	 *
	 * @param ZipArchive $zip            The open archive.
	 * @param int[]      $attachment_ids Attachment IDs for the selected files.
	 */
	do_action( 'pluginnests_mbdl_before_zip_close', $zip, $attachment_ids );

	$zip->close();

	if ( ! file_exists( $zippath ) || $added === 0 ) {
		return new WP_Error( 'zip_empty', __( 'ZIP file is empty or failed to generate.', 'media-bulk-download-lite' ) );
	}

	return esc_url_raw( trailingslashit( $upload['baseurl'] ) . 'zip-temp/' . basename( $zippath ) );
}
