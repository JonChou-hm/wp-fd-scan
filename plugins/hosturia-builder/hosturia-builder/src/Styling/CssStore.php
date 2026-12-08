<?php
/**
 * Writes compiled document CSS to cacheable files.
 *
 * @package Hosturia\Builder
 */

declare(strict_types=1);

namespace Hosturia\Builder\Styling;

use Hosturia\Builder\Core\UploadsDirectory;

defined( 'ABSPATH' ) || exit;

/**
 * One file per post: uploads/hosturia-builder/css/post-{id}-{hash}.css.
 * The hash in the name lets browsers and CDNs cache the file forever.
 */
final class CssStore {

	/**
	 * Constructor.
	 *
	 * @param UploadsDirectory $uploads Uploads folder helper.
	 */
	public function __construct( private readonly UploadsDirectory $uploads ) {}

	/**
	 * Write the CSS file of a post and remove its older versions.
	 *
	 * @param int    $post_id Post id.
	 * @param string $css     Sanitized CSS.
	 * @return bool False when the folder is not writable (CSS is then inlined).
	 */
	public function write( int $post_id, string $css ): bool {
		$this->delete( $post_id );

		if ( '' === $css ) {
			return true;
		}

		$filesystem = $this->uploads->filesystem();
		if ( null === $filesystem || ! $this->uploads->ensure( UploadsDirectory::CSS ) ) {
			return false;
		}

		return $filesystem->put_contents( $this->path( $post_id, md5( $css ) ), $css, FS_CHMOD_FILE );
	}

	/**
	 * Whether the CSS file for this hash exists.
	 *
	 * @param int    $post_id Post id.
	 * @param string $hash    CSS hash.
	 */
	public function exists( int $post_id, string $hash ): bool {
		return '' !== $hash && is_readable( $this->path( $post_id, $hash ) );
	}

	/**
	 * Public URL of the CSS file.
	 *
	 * @param int    $post_id Post id.
	 * @param string $hash    CSS hash.
	 */
	public function url( int $post_id, string $hash ): string {
		return $this->uploads->url( UploadsDirectory::CSS ) . '/' . $this->file_name( $post_id, $hash );
	}

	/**
	 * Delete every CSS file of a post.
	 *
	 * @param int $post_id Post id.
	 */
	public function delete( int $post_id ): void {
		$files = glob( $this->uploads->path( UploadsDirectory::CSS ) . '/post-' . $post_id . '-*.css' );

		foreach ( false === $files ? array() : $files as $file ) {
			wp_delete_file( $file );
		}
	}

	/**
	 * Absolute file path.
	 *
	 * @param int    $post_id Post id.
	 * @param string $hash    CSS hash.
	 */
	private function path( int $post_id, string $hash ): string {
		return $this->uploads->path( UploadsDirectory::CSS ) . '/' . $this->file_name( $post_id, $hash );
	}

	/**
	 * File name with a short hash.
	 *
	 * @param int    $post_id Post id.
	 * @param string $hash    CSS hash.
	 */
	private function file_name( int $post_id, string $hash ): string {
		return 'post-' . $post_id . '-' . substr( $hash, 0, 10 ) . '.css';
	}
}
