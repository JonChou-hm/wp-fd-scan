<?php
/**
 * Chooses the file sent to TagDuck for an attachment.
 *
 * @package TagDuck
 */

namespace TagDuck\Queue;

use TagDuck\Api\Client;

defined( 'ABSPATH' ) || exit;

/**
 * The WordPress "large" intermediate size if it exists, else the attached
 * file. The MIME type is taken from the file that is actually sent.
 */
class FileSelector {

	/** MIME types TagDuck accepts. */
	public const ALLOWED_MIME = array( 'image/jpeg', 'image/png', 'image/webp', 'image/heic', 'image/avif' );

	/**
	 * Picks the file.
	 *
	 * @param int $id Attachment ID.
	 * @return array{path:?string,reason:string} `reason` is '' when `path` is set, else one of the Messages::* skip codes.
	 */
	public function select( int $id ): array {
		$candidate = $this->large_path( $id );
		if ( null === $candidate ) {
			$attached  = get_attached_file( $id );
			$candidate = ( is_string( $attached ) && '' !== $attached ) ? $attached : null;
		}
		if ( null === $candidate ) {
			return array(
				'path'   => null,
				'reason' => Messages::FILE_MISSING,
			);
		}

		$type = wp_check_filetype( $candidate );
		$mime = is_string( $type['type'] ) ? $type['type'] : '';
		if ( ! in_array( $mime, self::ALLOWED_MIME, true ) ) {
			return array(
				'path'   => null,
				'reason' => Messages::UNSUPPORTED_FORMAT,
			);
		}

		// Must exist and lie inside the uploads directory (same guard as Client::upload_image()).
		$real = Client::resolve_upload_path( $candidate );
		if ( null === $real || ! is_file( $real ) ) {
			return array(
				'path'   => null,
				'reason' => Messages::FILE_MISSING,
			);
		}
		$size = filesize( $real );
		if ( false === $size ) {
			return array(
				'path'   => null,
				'reason' => Messages::FILE_MISSING,
			);
		}
		if ( $size > Client::MAX_UPLOAD_BYTES_METADATA_ONLY ) {
			return array(
				'path'   => null,
				'reason' => Messages::TOO_LARGE,
			);
		}

		return array(
			'path'   => $real,
			'reason' => '',
		);
	}

	/**
	 * Absolute path of the "large" size, null when the image has none.
	 *
	 * @param int $id Attachment ID.
	 * @return string|null
	 */
	private function large_path( int $id ): ?string {
		$info = image_get_intermediate_size( $id, 'large' );
		if ( false === $info || '' === $info['path'] ) {
			return null;
		}
		$uploads = wp_get_upload_dir();
		$base    = isset( $uploads['basedir'] ) && is_string( $uploads['basedir'] ) ? $uploads['basedir'] : '';
		if ( '' === $base ) {
			return null;
		}

		return rtrim( $base, '/\\' ) . '/' . ltrim( $info['path'], '/\\' );
	}
}
