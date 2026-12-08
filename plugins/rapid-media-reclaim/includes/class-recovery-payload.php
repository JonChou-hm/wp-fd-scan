<?php
/**
 * Bounded cross-mount staging, then same-mount exclusive publication to quarantine.
 *
 * @package SafeMediaCleaner
 */

namespace SafeMediaCleaner;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** Every scratch path and inode is journaled before payload bytes are written. */
final class Recovery_Payload {
	/**
	 * Complete identity check, including every existing ancestor and file size.
	 *
	 * @param string $path Local regular file.
	 * @param array  $file Validated manifest entry.
	 */
	public static function identical( string $path, array $file ): bool {
		clearstatcache( true, $path );
		return Storage::local_path( $path ) && is_file( $path ) && (int) filesize( $path ) === $file['bytes'] && hash_equals( $file['sha256'], (string) hash_file( 'sha256', $path ) );
	}

	/**
	 * Stage one verified ZIP member into its durable quarantine manifest.
	 *
	 * @param array $job Confirmed job; scratch progress is persisted before copying.
	 * @param array $file Inspected payload entry.
	 * @param array $entry Registered quarantine entry.
	 * @return bool True when ready; false after scratch allocation (next step copies).
	 * @throws \RuntimeException Staging or progress persistence failed.
	 */
	public static function stage( array &$job, array $file, array $entry ): bool {
		$root        = Quarantine::dir();
		$destination = $root . '/' . $file['attachment_id'] . '/' . $entry['to'];
		$original    = untrailingslashit( wp_get_upload_dir()['basedir'] ) . '/' . $file['from'];
		if ( ! Storage::local_path( $destination ) || ! Storage::local_path( $original ) ) {
			self::fail();
		}
		if ( file_exists( $original ) && ! self::identical( $original, $file ) ) {
			self::fail();
		}
		if ( file_exists( $destination ) ) {
			if ( ! self::identical( $destination, $file ) ) {
				self::fail();
			}
			self::cleanup_scratch( $job );
			return true;
		}
		if ( ! Quarantine::ensure_dir() || ! wp_mkdir_p( dirname( $destination ) ) || ! Storage::local_path( $destination ) ) {
			self::fail();
		}
		// A private-volume-to-uploads link is not assumed. Copy to a journaled scratch
		// inode on the quarantine mount, then use no-overwrite same-mount publication.
		if ( ! empty( $job['scratch'] ) && null === $job['scratch']['ino'] ) {
			$pending = $job['scratch']['path'];
			if ( ! Storage::local_path( $pending ) || file_exists( $pending ) || is_link( $pending ) ) {
				$job['status']        = 'review';
				$job['review_reason'] = 'preparation';
				Recovery_Import_Store::save( $job );
				self::fail();
			}
			$job['scratch'] = null;
			Recovery_Import_Store::save( $job );
		}
		if ( empty( $job['scratch'] ) ) {
			$scratch = dirname( $destination ) . '/.recovery-' . $job['token'] . '-' . $job['cursor'];
			if ( ! Storage::local_path( $scratch ) || file_exists( $scratch ) ) {
				self::fail();
			}
			$job['scratch'] = array(
				'path'  => $scratch,
				'entry' => $entry,
				'dev'   => null,
				'ino'   => null,
			);
			Recovery_Import_Store::save( $job );
			$handle = @fopen( $scratch, 'x+b' ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged, WordPress.WP.AlternativeFunctions -- Exclusive creation is required; never overwrite a replacement.
			if ( ! is_resource( $handle ) ) {
				self::fail();
			}
			try {
				$stat                  = fstat( $handle );
				$job['scratch']['dev'] = $stat['dev'];
				$job['scratch']['ino'] = $stat['ino'];
				Recovery_Import_Store::save( $job );
			} catch ( \RuntimeException $error ) {
				// There are no payload bytes yet. In-process fstat proof permits cleanup
				// after a failed journal save; a killed process cannot infer that proof.
				if ( self::owned_scratch( $job, fstat( $handle ) ) && 0 === filesize( $scratch ) && false !== apply_filters( 'safe_media_cleaner_unlink_file_allowed', true, $scratch ) ) {
					@unlink( $scratch ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged, WordPress.WP.AlternativeFunctions -- Exact empty inode created by the still-open handle; never a payload or original.
				}
				throw $error;
			} finally {
				fclose( $handle ); // phpcs:ignore WordPress.WP.AlternativeFunctions -- Close owned scratch handle.
			}
			return false;
		}
		$scratch = $job['scratch']['path'];
		if ( dirname( $scratch ) !== dirname( $destination ) || $job['scratch']['entry'] !== $entry || ! self::owned_scratch( $job ) ) {
			self::fail();
		}
		$archive = Recovery_Import_Store::archive( $job );
		Recovery_Archive::verify_payload( $archive, $file );
		$zip = new \ZipArchive();
		if ( true !== $zip->open( $archive, \ZipArchive::RDONLY ) ) {
			self::fail();
		}
		$input  = false;
		$output = false;
		try {
			$input  = $zip->getStream( $file['archive'] );
			$output = @fopen( $scratch, 'r+b' ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged, WordPress.WP.AlternativeFunctions -- Open an inode verified against the durable journal before truncation.
			if ( ! is_resource( $input ) || ! is_resource( $output ) || ! self::owned_scratch( $job, fstat( $output ) ) || ! ftruncate( $output, 0 ) ) {
				self::fail();
			}
			$bytes = 0;
			while ( ! feof( $input ) ) {
				$chunk = fread( $input, 65536 ); // phpcs:ignore WordPress.WP.AlternativeFunctions -- Bounded untrusted decompression.
				if ( false === $chunk || ( '' === $chunk && ! feof( $input ) ) || strlen( $chunk ) + $bytes > $file['bytes'] || false === apply_filters( 'safe_media_cleaner_recovery_copy_allowed', true, $file['from'] ) ) {
					self::fail();
				}
				$written = fwrite( $output, $chunk ); // phpcs:ignore WordPress.WP.AlternativeFunctions -- Bounded writes to the verified owned inode.
				if ( strlen( $chunk ) !== $written ) {
					self::fail();
				}
				$bytes += $written;
			}
			if ( $bytes !== $file['bytes'] || ! fflush( $output ) ) {
				self::fail();
			}
		} finally {
			if ( is_resource( $input ) ) {
				fclose( $input ); // phpcs:ignore WordPress.WP.AlternativeFunctions -- Release ZIP stream on failure.
			}
			if ( is_resource( $output ) ) {
				fclose( $output ); // phpcs:ignore WordPress.WP.AlternativeFunctions -- Release scratch handle on failure.
			}
			$zip->close();
		}
		$type = wp_check_filetype_and_ext( $scratch, basename( $file['from'] ), get_allowed_mime_types() );
		if ( ! self::owned_scratch( $job ) || ! self::identical( $scratch, $file ) || empty( $type['ext'] ) || ! Storage::local_path( $destination ) || false === apply_filters( 'safe_media_cleaner_move_file_allowed', true, $scratch, $destination ) ) {
			self::fail();
		}
		if ( ! @link( $scratch, $destination ) && ! self::identical( $destination, $file ) ) { // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- Atomic same-mount no-overwrite publication; racing identical files are fully verified.
			self::fail();
		}
		if ( ! self::identical( $destination, $file ) ) {
			self::fail();
		}
		self::cleanup_scratch( $job );
		return true;
	}

	/**
	 * Delete only a scratch inode whose device/inode identity is in our journal.
	 *
	 * @param array $job Durable job state.
	 */
	private static function cleanup_scratch( array &$job ): void {
		if ( empty( $job['scratch'] ) ) {
			return;
		}
		$path = $job['scratch']['path'];
		if ( file_exists( $path ) || is_link( $path ) ) {
			if ( ! self::owned_scratch( $job ) || false === apply_filters( 'safe_media_cleaner_unlink_file_allowed', true, $path ) ) {
				self::fail();
			}
			@unlink( $path ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged, WordPress.WP.AlternativeFunctions -- Delete only the exact verified job-owned temporary inode.
			clearstatcache( true, $path );
			if ( file_exists( $path ) || is_link( $path ) ) {
				self::fail();
			}
		}
		$job['scratch'] = null;
		Recovery_Import_Store::save( $job );
	}

	/**
	 * Verify a scratch path and optionally its already-open handle.
	 *
	 * @param array      $job Journal.
	 * @param array|null $opened fstat result.
	 */
	private static function owned_scratch( array $job, ?array $opened = null ): bool {
		$scratch = $job['scratch'];
		clearstatcache( true, $scratch['path'] );
		$stat = Storage::local_path( $scratch['path'] ) && is_file( $scratch['path'] ) ? stat( $scratch['path'] ) : false;
		return $stat && null !== $scratch['dev'] && null !== $scratch['ino'] && $scratch['dev'] === $stat['dev'] && $scratch['ino'] === $stat['ino'] && ( null === $opened || ( $opened['dev'] === $stat['dev'] && $opened['ino'] === $stat['ino'] ) );
	}

	/**
	 * Retain original data, scratch identity and quarantine manifest on every failure.
	 *
	 * @throws \RuntimeException Copy/publication/cleanup failed.
	 */
	private static function fail(): void {
		throw new \RuntimeException( __( 'A recovery file is changed, occupied, unsafe, or could not be copied or cleaned up. All recovery progress was retained. Resolve the conflict and retry.', 'rapid-media-reclaim' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- REST encoded at presentation.
	}
}
