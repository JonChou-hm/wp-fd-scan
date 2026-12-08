<?php
/**
 * Internal standalone-file recovery staging; public cleanup remains disabled.
 *
 * @package SafeMediaCleaner
 */

namespace SafeMediaCleaner;

defined( 'ABSPATH' ) || exit;

/** No method in this foundation removes an uploads original or authorizes purge. */
final class File_Recovery {
	/**
	 * Prevent same-connection hook reentry.
	 *
	 * @var bool
	 */
	private static $operating = false;

	/**
	 * Expose only the busy flag to the shared quarantine lock guard.
	 *
	 * @throws \RuntimeException Invalid state or failed safety validation.
	 */
	public static function is_operating(): bool {
		return self::$operating;
	}

	/**
	 * Capture a bounded write-ahead recovery record, then stage independent copies.
	 *
	 * Internal foundation API only; paths must later come from a reviewed audit.
	 * This does NOT certify ownership/non-usage or remove any public file.
	 *
	 * @param array $paths Relative paths to back up.
	 * @return array Durable recovery record.
	 * @throws \RuntimeException Authorization, storage or payload failure.
	 */
	public static function stage( array $paths ): array {
		return self::locked(
			static function () use ( $paths ) {
				self::authorize();
				$error = Storage::mutation_error();
				if ( $error ) {
					throw new \RuntimeException( $error->get_error_code() ); } // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Exception codes are encoded at the eventual REST/CLI boundary.
				if ( ! $paths || count( $paths ) > File_Recovery_Manifest::FILES || ! Quarantine::ensure_dir() ) {
					throw new \RuntimeException( 'file_recovery_storage_unavailable' ); }
				File_Capacity::journal();
				$token = bin2hex( random_bytes( 24 ) );
				$job   = array(
					'version'   => File_Recovery_Manifest::VERSION,
					'token'     => $token,
					'owner'     => get_current_user_id(),
					'root'      => Upload_Review::root(),
					'directory' => basename( Quarantine::dir() ),
					'state'     => 'prepared',
					'files'     => array(),
				);
				foreach ( array_values( $paths ) as $i => $path ) {
					if ( ! File_Recovery_Manifest::path( $path ) ) {
						throw new \RuntimeException( 'file_recovery_path_invalid' ); }
					$job['files'][] = array_merge(
						array(
							'path'    => $path,
							'payload' => 'file-' . $token . '-' . $i . '.bin',
							'state'   => 'pending',
						),
						File_Recovery_IO::identity( wp_get_upload_dir()['basedir'], $path ),
						File_Attributes::read( wp_get_upload_dir()['basedir'], $path )
					);
				}
				File_Capacity::space( Quarantine::dir(), array_sum( array_column( $job['files'], 'bytes' ) ) );
				File_Recovery_Store::save( $job, true );
				return self::stage_locked( $job );
			}
		);
	}

	/**
	 * Resume independent copies using the original durable manifest.
	 *
	 * @param string $token Recovery identifier.
	 * @return array Recovery state.
	 * @throws \RuntimeException Invalid state or failed safety validation.
	 */
	public static function resume( string $token ): array {
		return self::locked(
			static function () use ( $token ) {
				$job = self::owned( $token );
				if ( ! in_array( $job['state'], array( 'prepared', 'staged' ), true ) || Storage::mutation_error() ) {
					throw new \RuntimeException( 'file_recovery_resume_refused' ); }
				return self::stage_locked( $job );
			}
		);
	}

	/**
	 * Restore only exact saved bytes, retaining every conflict for operator review.
	 *
	 * @param string $token Owner-bound record.
	 * @return array Recovery state.
	 * @throws \RuntimeException Invalid state or failed safety validation.
	 */
	public static function restore( string $token ): array {
		return self::locked(
			static function () use ( $token ) {
				$job = self::owned( $token );
				if ( ! empty( $job['imported'] ) && empty( $job['trusted'] ) ) {
					throw new \RuntimeException( 'file_import_confirmation_required' );
				}
				return File_Import::cleanup( self::restore_internal( $job ) );
			}
		);
	}

	/**
	 * Refuse uninstall unless all staged recovery data can be safely resolved.
	 *
	 * Includes malformed/unknown rows; no owner authorization is needed by the
	 * uninstall preflight. It already runs under the same site media lock.
	 *
	 * @return bool All records resolve without overwriting media.
	 * @throws \RuntimeException Invalid state or failed safety validation.
	 */
	public static function uninstall_ready(): bool {
		try {
			return self::locked(
				static function () {
					$after = '';
					do {
						$names = File_Recovery_Store::names( $after );
						foreach ( $names as $name ) {
							$after = $name;
							$job   = File_Recovery_Store::read( substr( $name, strlen( File_Recovery_Store::PREFIX ) ) );
							if ( ! empty( $job['imported'] ) && empty( $job['trusted'] ) ) {
								throw new \RuntimeException( 'file_import_confirmation_required' );
							}
							if ( 'purged' !== $job['state'] ) {
								File_Import::cleanup( self::restore_internal( $job ) );
							}
						}
						$count = count( $names );
					} while ( 50 === $count );
					return true;
				}
			);
		} catch ( \Throwable $error ) {
			return false; }
	}

	/**
	 * Stage using a prewritten manifest, saving progress after each verified copy.
	 *
	 * @param array $job Valid journal.
	 * @return array Saved state.
	 * @throws \RuntimeException Invalid state or failed safety validation.
	 */
	private static function stage_locked( array $job ): array {
		$root = self::root( $job );
		foreach ( $job['files'] as $i => $file ) {
			File_Recovery_IO::stage( $root, $job['directory'], $file );
			$job['files'][ $i ]['state'] = 'staged';
			File_Recovery_Store::save( $job );
		}
		$job['state'] = 'staged';
		File_Recovery_Store::save( $job );
		return $job;
	}

	/**
	 * Recovery is idempotent across publication, state-write and cleanup failures.
	 *
	 * @param array $job Journal.
	 * @return array Saved journal.
	 * @throws \RuntimeException Invalid state or failed safety validation.
	 */
	public static function restore_internal( array $job ): array {
		if ( ! self::$operating || ( ! empty( $job['imported'] ) && ( empty( $job['trusted'] ) || Storage::mutation_error() ) ) ) {
			throw new \RuntimeException( 'file_import_confirmation_required' );
		}
		// A completed receipt must not resurrect media changed/deleted later. Unknown
		// payloads remain protected by the independent directory-clear preflight.
		if ( 'restored' === $job['state'] ) {
			return $job;
		}
		if ( in_array( $job['state'], array( 'purging', 'purged' ), true ) ) {
			throw new \RuntimeException( 'file_recovery_purge_authorized' );
		}
		$root         = self::root( $job );
		$job['state'] = 'restoring';
		File_Recovery_Store::save( $job );
		foreach ( $job['files'] as $i => $file ) {
			$payload = $job['directory'] . '/' . $file['payload'];
			if ( null !== Upload_Audit::resolve( $root, $payload ) && ! File_Recovery_IO::matches( $root, $payload, $file ) && File_Recovery_IO::matches( $root, $file['path'], $file ) ) {
				File_Recovery_IO::stage( $root, $job['directory'], $file );
			}
			if ( ! empty( $job['imported'] ) ) {
				File_Import::stage_for_restore( $job, $file ); }
			File_Recovery_IO::restore( $root, $job['directory'], $file );
			$job['files'][ $i ]['state'] = 'restored';
			File_Recovery_Store::save( $job );
			if ( ! empty( $file['capture'] ) ) {
				$dir = $root . '/' . $job['directory'] . '/' . dirname( $file['capture'] );
				if ( file_exists( $dir ) || is_link( $dir ) ) {
					if ( ! Storage::local_path( $dir ) || ! is_dir( $dir ) ) {
						throw new \RuntimeException( 'file_recovery_cleanup_failed' ); }
					$captured = array_merge( $file, array( 'payload' => $file['capture'] ) );
					File_Recovery_IO::cleanup( $root, $job['directory'], $captured );
					if ( ! rmdir( $dir ) ) { // phpcs:ignore WordPress.WP.AlternativeFunctions -- Only the verified empty private capture directory may be removed.
						throw new \RuntimeException( 'file_recovery_cleanup_failed' );
					}
				}
			}
			if ( empty( $job['imported'] ) || file_exists( $root . '/' . $job['directory'] . '/' . $file['payload'] ) || is_link( $root . '/' . $job['directory'] . '/' . $file['payload'] ) ) {
				File_Recovery_IO::cleanup( $root, $job['directory'], $file );
			}
		}
		if ( ! empty( $job['imported'] ) ) {
			$job = File_Import::cleanup( $job ); }
		File_Quarantine::resolved( $job );
		$job['state'] = 'restored';
		File_Recovery_Store::save( $job );
		return $job;
	}

	/**
	 * Bind both public root identity and protected directory before every operation.
	 *
	 * @param array $job Journal.
	 * @return string Safe root.
	 * @throws \RuntimeException Storage identity or guards changed.
	 */
	public static function root( array $job ): string {
		File_Recovery_Manifest::validate( $job );
		$root = wp_get_upload_dir()['basedir'];
		if ( ! Storage::local_path( $root ) || ! hash_equals( $job['root'], Upload_Review::root() ) || basename( Quarantine::dir() ) !== $job['directory'] || ! Quarantine::ensure_dir() || null === Upload_Audit::resolve( $root, $job['directory'] ) ) {
			throw new \RuntimeException( 'file_recovery_storage_changed' ); }
		return $root;
	}

	/**
	 * Read fresh state and enforce its current owner, even for restores.
	 *
	 * @param string $token Token.
	 * @return array Journal.
	 * @throws \RuntimeException Unauthorized access.
	 */
	public static function owned( string $token ): array {
		self::authorize();
		$job = File_Recovery_Store::read( $token );
		if ( get_current_user_id() !== $job['owner'] ) {
			throw new \RuntimeException( 'file_recovery_forbidden' ); }
		return $job;
	}

	/**
	 * Require the plugin and upload permissions on every ordinary entry point.
	 *
	 * @throws \RuntimeException Unauthorized access.
	 */
	private static function authorize(): void {
		if ( ! get_current_user_id() || ! current_user_can( Plugin::capability() ) || ! current_user_can( 'upload_files' ) ) {
			throw new \RuntimeException( 'file_recovery_forbidden' ); }
	}

	/**
	 * Serialize with attachment quarantine; filters cannot reenter this engine.
	 *
	 * @param callable $work Operation.
	 * @return mixed Operation result.
	 * @throws \RuntimeException Busy or nested operation.
	 */
	public static function locked( callable $work ) {
		global $wpdb;
		$key = 'smc:' . md5( DB_NAME . ':' . $wpdb->prefix );
		if ( self::$operating || Quarantine::is_operating() ) {
			throw new \RuntimeException( 'file_recovery_busy' ); }
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Same live site-wide media lock as attachment operations.
		if ( '1' !== (string) $wpdb->get_var( $wpdb->prepare( 'SELECT GET_LOCK(%s,0)', $key ) ) ) {
			throw new \RuntimeException( 'file_recovery_busy' ); }
		self::$operating = true;
		try {
			return $work();
		} finally {
			self::$operating = false;
			$wpdb->get_var( $wpdb->prepare( 'SELECT RELEASE_LOCK(%s)', $key ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Release this acquisition only.
		}
	}
}
