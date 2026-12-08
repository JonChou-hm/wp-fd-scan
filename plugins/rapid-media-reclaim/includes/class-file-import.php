<?php
/**
 * Private, journalled standalone ZIP intake, preview and trusted recovery.
 *
 * @package SafeMediaCleaner
 */

namespace SafeMediaCleaner;

defined( 'ABSPATH' ) || exit;
/** Uploaded paths are never accepted as server filesystem parameters. */
final class File_Import {
	/**
	 * Receive one genuine PHP upload without publishing any original.
	 *
	 * @param array $upload PHP multipart file record.
	 * @return array Public recovery state.
	 * @throws \RuntimeException Invalid state or failed safety validation.
	 */
	public static function upload( array $upload ): array {
		Recovery_Import_Store::authorize();
		return File_Recovery::locked(
			static function () use ( $upload ) {
				if ( UPLOAD_ERR_OK !== ( $upload['error'] ?? null ) || ! is_string( $upload['tmp_name'] ?? null ) || ! is_string( $upload['name'] ?? null ) || ! preg_match( '/\.zip$/iD', $upload['name'] ) || ! is_int( $upload['size'] ?? null ) || $upload['size'] < 1 || $upload['size'] > File_Recovery_Manifest::BYTES + 1048576 || ! is_uploaded_file( $upload['tmp_name'] ) || filesize( $upload['tmp_name'] ) !== $upload['size'] || ! Quarantine::ensure_dir() ) {
					throw new \RuntimeException( 'file_import_upload_invalid' ); }
				File_Capacity::journal();
				$plan  = File_Archive_Format::inspect( $upload['tmp_name'] );
				$token = bin2hex( random_bytes( 24 ) );
				$dir   = Recovery_Export::root() . '/file-import-' . $token;
				$job   = array(
					'version'     => 2,
					'token'       => $token,
					'owner'       => get_current_user_id(),
					'root'        => Upload_Review::root(),
					'directory'   => basename( Quarantine::dir() ),
					'state'       => 'prepared',
					'files'       => array(),
					'imported'    => true,
					'trusted'     => false,
					'source_zip'  => $dir . '/backup.zip',
					'source_hash' => hash_file( 'sha256', $upload['tmp_name'] ),
					'source_site' => $plan['site_id'],
				);
				foreach ( $plan['files'] as $i => $file ) {
					$job['files'][] = array_merge(
						$file,
						array(
							'payload' => 'file-' . $token . '-' . $i . '.bin',
							'state'   => 'pending',
						)
					); }
				File_Capacity::space( Recovery_Export::root(), $upload['size'] + array_sum( array_column( $job['files'], 'bytes' ) ) );
				File_Recovery_Store::save( $job, true );
				if ( ! Storage::local_path( $dir ) || ! @mkdir( $dir, 0700 ) || ! move_uploaded_file( $upload['tmp_name'], $job['source_zip'] ) || ! chmod( $job['source_zip'], 0600 ) ) { // phpcs:ignore Generic.PHP.ForbiddenFunctions.Found, WordPress.WP.AlternativeFunctions, WordPress.PHP.NoSilencedErrors.Discouraged -- Native move_uploaded_file retains PHP upload provenance in an exclusive private directory; core public upload handlers would expose this recovery archive. Exclusive private intake; never use public WordPress upload storage for recovery archives.
					throw new \RuntimeException( 'file_import_save_failed' ); }
				return File_Jobs::present( $job );
			}
		);
	}
	/**
	 * Verify/stage one member per request, without writing public originals.
	 *
	 * @param string $token Owner journal.
	 * @return array Public state.
	 * @throws \RuntimeException Invalid state or failed safety validation.
	 */
	public static function step( string $token ): array {
		return File_Recovery::locked(
			static function () use ( $token ) {
				$job = File_Recovery::owned( $token );
				if ( empty( $job['imported'] ) || ! in_array( $job['state'], array( 'prepared', 'staged' ), true ) ) {
					throw new \RuntimeException( 'file_import_state_invalid' ); }
				$zip_path = self::source( $job );
				$plan     = File_Archive_Format::inspect( $zip_path );
				if ( $plan['site_id'] !== $job['source_site'] || count( $plan['files'] ) !== count( $job['files'] ) ) {
					throw new \RuntimeException( 'file_import_source_changed' ); }
				File_Recovery::root( $job );
				$root = dirname( $zip_path );
				$zip  = new \ZipArchive();
				if ( true !== $zip->open( $zip_path, \ZipArchive::RDONLY ) ) {
					throw new \RuntimeException( 'file_archive_invalid' ); }
				try {
					foreach ( $job['files'] as $i => $file ) {
						if ( array_intersect_key( $file, $plan['files'][ $i ] ) !== $plan['files'][ $i ] ) {
							throw new \RuntimeException( 'file_import_source_changed' ); }
						if ( 'staged' === $file['state'] ) {
							if ( ! File_Recovery_IO::matches( $root, $file['payload'], $file ) ) {
								throw new \RuntimeException( 'file_import_payload_changed' ); }
							continue;
						}
						$stream = $zip->getStream( 'payload/' . $i . '.bin' );
						if ( ! $stream ) {
							throw new \RuntimeException( 'file_archive_invalid' ); }
						try {
							File_Recovery_IO::copy_stream( $stream, $root, $file['payload'], $file ); } finally {
												fclose( $stream ); } // phpcs:ignore WordPress.WP.AlternativeFunctions -- Close the bounded ZIP source.
							$job['files'][ $i ]['state'] = 'staged';
							File_Recovery_Store::save( $job );
							return File_Jobs::present( $job );
					}
				} finally {
					$zip->close(); }
				$job['state'] = 'staged';
				File_Recovery_Store::save( $job );
				return File_Jobs::present( $job );
			}
		);
	}
	/**
	 * Explicitly trust this uploaded backup; cross-site adoption is separate.
	 *
	 * @param string $token Journal.
	 * @param bool   $adopt Cross-site user attestation.
	 * @return array Public state.
	 * @throws \RuntimeException Invalid state or failed safety validation.
	 */
	public static function confirm( string $token, bool $adopt ): array {
		return File_Recovery::locked(
			static function () use ( $token, $adopt ) {
				$job = File_Recovery::owned( $token );
				if ( empty( $job['imported'] ) || 'staged' !== $job['state'] || Storage::mutation_error() || ( Recovery_Format::site() !== $job['source_site'] && ! $adopt ) ) {
					throw new \RuntimeException( 'file_import_confirmation_required' ); }
				self::source( $job );
				$job['trusted'] = true;
				File_Recovery_Store::save( $job );
				return File_Jobs::present( $job );
			}
		);
	}
	/**
	 * Discard only an untrusted upload; never an original or an active quarantine.
	 *
	 * @param string $token Owner upload journal.
	 * @return array Discard receipt.
	 * @throws \RuntimeException Invalid state or failed safety validation.
	 */
	public static function discard( string $token ): array {
		return File_Recovery::locked(
			static function () use ( $token ) {
				$job = File_Recovery::owned( $token );
				if ( empty( $job['imported'] ) || ! empty( $job['trusted'] ) || ! in_array( $job['state'], array( 'prepared', 'staged', 'discarding' ), true ) ) {
					throw new \RuntimeException( 'file_import_discard_refused' ); }
				File_Recovery::root( $job );
				$root         = dirname( $job['source_zip'] );
				$job['state'] = 'discarding';
				File_Recovery_Store::save( $job );
				foreach ( $job['files'] as $i => $file ) {
					$relative = $file['payload'];
					$path     = $root . '/' . $relative;
					if ( ! file_exists( $path ) && ! is_link( $path ) ) {
						continue; }
					if ( ! File_Recovery_IO::matches( $root, $relative, $file ) ) {
						$source = self::source( $job );
						$zip    = new \ZipArchive();
						if ( true !== $zip->open( $source, \ZipArchive::RDONLY ) ) {
							throw new \RuntimeException( 'file_archive_invalid' ); }
						try {
							$stream = $zip->getStream( 'payload/' . $i . '.bin' );
							if ( ! $stream ) {
								throw new \RuntimeException( 'file_archive_invalid' ); }
							try {
								File_Recovery_IO::copy_stream( $stream, $root, $relative, $file, true ); } finally {
														fclose( $stream ); } // phpcs:ignore WordPress.WP.AlternativeFunctions -- Close private ZIP member.
						} finally {
							$zip->close(); }
					}
					if ( false === apply_filters( 'safe_media_cleaner_unlink_file_allowed', true, $path ) || ! unlink( $path ) ) { // phpcs:ignore WordPress.WP.AlternativeFunctions -- Explicit discard removes only verified copies from an untrusted upload, never public files.
						throw new \RuntimeException( 'file_import_discard_failed' ); }
				}
				$job = self::cleanup( $job );
				if ( ! delete_option( File_Recovery_Store::PREFIX . $token ) ) {
					throw new \RuntimeException( 'file_import_discard_failed' ); }
				return array( 'discarded' => true );
			}
		);
	}

	/**
	 * Verify the pinned private uploaded ZIP, independent of temp-dir changes.
	 *
	 * @param array $job Journal.
	 * @return string Private path.
	 * @throws \RuntimeException Invalid state or failed safety validation.
	 */
	public static function source( array $job ): string {
		$path = $job['source_zip'] ?? '';
		if ( ! is_string( $path ) || ! Storage::local_path( $path ) || ! is_file( $path ) || basename( $path ) !== 'backup.zip' || basename( dirname( $path ) ) !== 'file-import-' . $job['token'] || ( fileperms( dirname( $path ) ) & 0077 ) || filesize( $path ) > File_Recovery_Manifest::BYTES + 1048576 || ! hash_equals( (string) ( $job['source_hash'] ?? '' ), (string) hash_file( 'sha256', $path ) ) ) {
			throw new \RuntimeException( 'file_import_source_changed' ); }
		return $path;
	}
	/**
	 * Copy one trusted private member to the guarded publication staging area.
	 *
	 * @param array $job Trusted journal.
	 * @param array $file Entry.
	 * @throws \RuntimeException Invalid state or failed safety validation.
	 */
	public static function stage_for_restore( array $job, array $file ): void {
		$root = File_Recovery::root( $job );
		if ( File_Recovery_IO::matches( $root, $file['path'], $file ) ) {
			return; }
		$private = dirname( self::source( $job ) );
		if ( ! File_Recovery_IO::matches( $private, $file['payload'], $file ) ) {
			throw new \RuntimeException( 'file_import_payload_changed' ); }
		$stream = fopen( $private . '/' . $file['payload'], 'rb' ); // phpcs:ignore WordPress.WP.AlternativeFunctions -- Verified private source, bounded copy into recovery staging.
		if ( ! $stream ) {
			throw new \RuntimeException( 'file_import_payload_changed' ); }
		try {
			File_Recovery_IO::copy_stream( $stream, $root, $job['directory'] . '/' . $file['payload'], $file ); } finally {
			fclose( $stream ); } // phpcs:ignore WordPress.WP.AlternativeFunctions -- Close owned private source stream.
	}

	/**
	 * Remove the verified uploaded ZIP only after successful recovery.
	 *
	 * @param array $job Completed journal.
	 * @return array Updated journal.
	 * @throws \RuntimeException Invalid state or failed safety validation.
	 */
	public static function cleanup( array $job ): array {
		if ( empty( $job['source_zip'] ) ) {
			return $job; }
		$path = $job['source_zip'];
		if ( ! in_array( $job['state'], array( 'restoring', 'restored', 'discarding' ), true ) || ! Storage::local_path( $path ) || basename( dirname( $path ) ) !== 'file-import-' . $job['token'] ) {
			throw new \RuntimeException( 'file_import_cleanup_failed' ); }
		foreach ( $job['files'] as $file ) {
			$payload = dirname( $path ) . '/' . $file['payload'];
			if ( ! file_exists( $payload ) && ! is_link( $payload ) ) {
				continue; }
			if ( 'discarding' !== $job['state'] && ! File_Recovery_IO::matches( wp_get_upload_dir()['basedir'], $file['path'], $file ) ) {
				throw new \RuntimeException( 'file_recovery_restore_conflict' ); }
			if ( ! File_Recovery_IO::matches( dirname( $path ), $file['payload'], $file ) || ! unlink( $payload ) ) { // phpcs:ignore WordPress.WP.AlternativeFunctions -- Exact verified private member; public recovery or explicit discard already authorized cleanup.
				throw new \RuntimeException( 'file_import_cleanup_failed' ); }
		}

		if ( file_exists( $path ) ) {
			self::source( $job );
			if ( ! unlink( $path ) ) { // phpcs:ignore WordPress.WP.AlternativeFunctions -- Exact verified private ZIP, after originals are restored.
				throw new \RuntimeException( 'file_import_cleanup_failed' ); }
		}
		if ( is_dir( dirname( $path ) ) && ! rmdir( dirname( $path ) ) ) { // phpcs:ignore WordPress.WP.AlternativeFunctions -- Remove only the verified empty private import directory, preserve any unknown entries.
			throw new \RuntimeException( 'file_import_cleanup_failed' ); }
		$job['source_zip'] = null;
		File_Recovery_Store::save( $job );
		return $job;
	}
}
