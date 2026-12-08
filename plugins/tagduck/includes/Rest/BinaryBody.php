<?php
/**
 * Raw image body of a REST response.
 *
 * @package TagDuck
 */

namespace TagDuck\Rest;

defined( 'ABSPATH' ) || exit;

/**
 * REST responses are JSON; an image is not. The route callback returns a response whose data is one of
 * these, and ImportController::serve_binary() (`rest_pre_serve_request`) writes it instead of the JSON.
 * A file body is a temp file: it is deleted after it was sent, and by a shutdown function if the request dies
 * first (e.g. the browser closed the connection).
 */
final class BinaryBody {

	/**
	 * Constructor.
	 *
	 * @param string $bytes Image bytes ('' when `$path` is used).
	 * @param string $path  Temp file with the image ('' when `$bytes` is used).
	 */
	public function __construct( private readonly string $bytes = '', private readonly string $path = '' ) {
		if ( '' !== $path ) {
			register_shutdown_function( array( $this, 'dispose' ) );
		}
	}

	/**
	 * Writes the image and removes the temp file.
	 *
	 * @param bool $headers_only Answer to a HEAD request: no body.
	 * @return void
	 */
	public function send( bool $headers_only = false ): void {
		try {
			if ( $headers_only ) {
				return;
			}
			if ( '' !== $this->path ) {
				readfile( $this->path ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_readfile -- Streams a temp file to the browser; not a WP_Filesystem job.
			} else {
				echo $this->bytes; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Binary image data from TagDuck, sent with an image Content-Type.
			}
		} finally {
			$this->dispose();
		}
	}

	/**
	 * Deletes the temp file (safe to call repeatedly).
	 *
	 * @return void
	 */
	public function dispose(): void {
		if ( '' !== $this->path && file_exists( $this->path ) ) {
			unlink( $this->path ); // phpcs:ignore WordPress.WP.AlternativeFunctions.unlink_unlink -- Also runs at shutdown, when wp_delete_file() filters may no longer be reliable.
		}
	}
}
