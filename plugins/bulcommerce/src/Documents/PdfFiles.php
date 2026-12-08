<?php
/**
 * The temporary PDF files a document is attached to an e-mail as.
 *
 * Each PDF is written to a private folder of its own (0700 / 0600) and removed as soon as the shop
 * has handed the e-mail to wp_mail, at the end of the request at the latest; what an interrupted
 * request left behind is swept the next time an attachment is made. Mail plugins that queue the
 * message and read the file later, in another request, cannot use these attachments.
 *
 * Both shops attach the same way, so both write their files here.
 *
 * @package BulCommerce
 */

namespace BulCommerce\Documents;

final class PdfFiles {

	private const DIR_PREFIX = 'bulcom-pdf-';

	/** @var string[] written in this request, to remove when it ends */
	private array $files = array();

	/**
	 * The document as a file on disk, ready to attach.
	 *
	 * @throws \RuntimeException when the folder or the file cannot be written.
	 */
	public function write( Document $document ): string {
		$pdf = ( new DocumentPdf() )->render( $document );
		$dir = trailingslashit( get_temp_dir() ) . self::DIR_PREFIX . wp_generate_password( 20, false );
		// Private to the web server's user: other accounts on a shared /tmp must not read invoices.
		if ( ! @mkdir( $dir, 0700 ) ) { // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged, WordPress.WP.AlternativeFunctions.file_system_operations_mkdir
			throw new \RuntimeException( 'The temporary directory is not writable.' );
		}
		@chmod( $dir, 0700 ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged, WordPress.WP.AlternativeFunctions.file_system_operations_chmod
		$file          = $dir . '/' . DocumentPdf::filename( $document );
		$this->files[] = $file;
		if ( false === file_put_contents( $file, $pdf ) ) { // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents
			throw new \RuntimeException( 'The temporary file could not be written.' );
		}
		@chmod( $file, 0600 ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged, WordPress.WP.AlternativeFunctions.file_system_operations_chmod
		return $file;
	}

	public function cleanup(): void {
		foreach ( $this->files as $file ) {
			self::remove( dirname( $file ) );
		}
		$this->files = array();
	}

	/**
	 * Removes folders left by requests that ended before their cleanup ran.
	 *
	 * Called whenever an e-mail is being prepared, not when a file is written: an e-mail that attaches
	 * nothing is just as good an occasion to tidy up. It is not remembered per request either - in one
	 * request that sends several e-mails, a leftover can appear after the first of them.
	 */
	public function sweep(): void {
		foreach ( glob( trailingslashit( get_temp_dir() ) . self::DIR_PREFIX . '*', GLOB_ONLYDIR ) ?: array() as $dir ) {
			$modified = @filemtime( $dir ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
			if ( false !== $modified && $modified < time() - HOUR_IN_SECONDS ) {
				self::remove( $dir );
			}
		}
	}

	private static function remove( string $dir ): void {
		if ( ! str_starts_with( basename( $dir ), self::DIR_PREFIX ) || ! is_dir( $dir ) ) {
			return;
		}
		foreach ( glob( $dir . '/*.pdf' ) ?: array() as $file ) {
			wp_delete_file( $file );
		}
		@rmdir( $dir ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged, WordPress.WP.AlternativeFunctions.file_system_operations_rmdir
	}
}
