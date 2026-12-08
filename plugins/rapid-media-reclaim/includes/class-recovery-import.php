<?php
/**
 * Private multipart intake, read-only planning and explicitly confirmed resumable restore.
 *
 * @package SafeMediaCleaner
 */

namespace SafeMediaCleaner;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** One active recovery per site; every mutation runs under Quarantine's operation guard. */
final class Recovery_Import {
	/** Register bounded preview cleanup. Active restores never expire. */
	public static function init(): void {
		add_action( 'safe_media_cleaner_import_cleanup', array( __CLASS__, 'cleanup' ) );
	}

	/**
	 * Accept only a real, successful PHP multipart upload into private non-web storage.
	 *
	 * @param array $upload PHP upload entry, never a JSON filesystem path.
	 * @throws \RuntimeException Invalid upload or private-storage failure.
	 */
	public static function upload( array $upload ): array {
		Recovery_Import_Store::authorize();
		return Quarantine::recovery_operation(
			static function () use ( $upload ) {
				return self::receive( $upload );
			}
		);
	}

	/**
	 * Serialized intake reserves the durable journal before copying uploaded data.
	 *
	 * @param array $upload Real PHP upload.
	 * @throws \RuntimeException Invalid input or private storage failure.
	 */
	private static function receive( array $upload ): array {
		if ( ! isset( $upload['error'], $upload['tmp_name'], $upload['size'], $upload['name'] ) || UPLOAD_ERR_OK !== $upload['error'] || ! is_string( $upload['tmp_name'] ) || ! is_string( $upload['name'] ) || ! is_int( $upload['size'] ) || $upload['size'] < 1 || $upload['size'] > Recovery_Export::MAX_TOTAL + 8 * MB_IN_BYTES || ! preg_match( '/\.zip$/iD', $upload['name'] ) || ! is_uploaded_file( $upload['tmp_name'] ) || (int) filesize( $upload['tmp_name'] ) !== $upload['size'] ) {
			throw new \RuntimeException( __( 'Choose a valid recovery ZIP upload within the server upload limit. Filesystem paths and incomplete uploads are not accepted.', 'rapid-media-reclaim' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- REST encoded at presentation.
		}
		// Limit intake inventory, including expired jobs whose physical cleanup failed.
		if ( ! Recovery_Import_Store::room() ) {
			throw new \RuntimeException( __( 'Too many recovery uploads remain. Finish active recovery or allow expired previews to be cleaned up before uploading again.', 'rapid-media-reclaim' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- REST encoded at presentation.
		}
		$hash = hash_file( 'sha256', $upload['tmp_name'] );
		if ( ! is_string( $hash ) || ! preg_match( '/^[a-f0-9]{64}$/D', $hash ) ) {
			throw new \RuntimeException( __( 'The uploaded ZIP could not be read safely. Upload it again.', 'rapid-media-reclaim' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- REST encoded at presentation.
		}
		$token = bin2hex( random_bytes( 24 ) );
		$root  = Recovery_Export::root() . '/import-' . $token;
		$job   = array(
			'token'         => $token,
			'root'          => $root,
			'owner'         => get_current_user_id(),
			'expires'       => time() + DAY_IN_SECONDS,
			'archive_hash'  => $hash,
			'archive_bytes' => $upload['size'],
			'status'        => 'receiving',
			'confirmed'     => false,
			'cursor'        => 0,
			'plan'          => null,
			'scratch'       => null,
		);
		Recovery_Import_Store::save( $job, true );
		wp_schedule_single_event( $job['expires'], 'safe_media_cleaner_import_cleanup', array( $token ) );
		if ( ! Storage::local_path( $root ) || ! @mkdir( $root, 0700 ) || ! move_uploaded_file( $upload['tmp_name'], $root . '/backup.zip' ) ) { // phpcs:ignore Generic.PHP.ForbiddenFunctions.Found, WordPress.PHP.NoSilencedErrors.Discouraged, WordPress.WP.AlternativeFunctions -- Native move_uploaded_file preserves PHP upload provenance into an exclusive private directory; public WordPress upload handlers would expose the ZIP; failure retains the registered job.
			throw new \RuntimeException( __( 'The private recovery upload could not be saved. No media was changed.', 'rapid-media-reclaim' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- REST encoded at presentation.
		}
		chmod( $root . '/backup.zip', 0600 ); // phpcs:ignore WordPress.WP.AlternativeFunctions -- Private archive permissions, outside all public roots.
		$job['status'] = 'verifying';
		try {
			$job['plan'] = Recovery_Archive::inspect( Recovery_Import_Store::archive( $job ) );
			Recovery_Format::validate( $job['plan'] );
		} catch ( \RuntimeException $error ) {
			$job['status'] = 'rejected';
			Recovery_Import_Store::save( $job );
			throw $error;
		}
		Recovery_Import_Store::save( $job );
		return self::present( $job );
	}

	/**
	 * Verify one bounded member, or resume one durable restore step.
	 *
	 * @param string $token Owner-bound job.
	 */
	public static function step( string $token ): array {
		Recovery_Import_Store::owned( $token );
		return Quarantine::recovery_operation(
			static function () use ( $token ) {
				$job = Recovery_Import_Store::owned( $token );
				if ( 'verifying' === $job['status'] ) {
					$file = $job['plan']['files'][ $job['cursor'] ] ?? null;
					if ( $file ) {
						Recovery_Archive::verify_payload( Recovery_Import_Store::archive( $job ), $file );
						++$job['cursor'];
					}
					if ( count( $job['plan']['files'] ) === $job['cursor'] ) {
						$job['status'] = 'preview';
					}
					Recovery_Import_Store::save( $job );
				} elseif ( 'restoring' === $job['status'] ) {
					self::restore_step( $job );
				} elseif ( 'done' === $job['status'] && Recovery_Import_Store::active() === $token ) {
					delete_option( Recovery_Import_Store::ACTIVE );
					if ( Recovery_Import_Store::active() === $token ) {
						throw new \RuntimeException( __( 'Recovery finished but its protection could not be released. Retry from Tools.', 'rapid-media-reclaim' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- REST encoded at presentation.
					}
				}
				return self::present( $job );
			}
		);
	}

	/**
	 * Build a read-only preview; never adopts a site identity or changes attachments.
	 *
	 * @param string $token Owner-bound job.
	 * @throws \RuntimeException Verification is incomplete.
	 */
	public static function preview( string $token ): array {
		$job = Recovery_Import_Store::owned( $token );
		if ( 'preview' !== $job['status'] ) {
			throw new \RuntimeException( __( 'Finish verifying this ZIP before previewing recovery.', 'rapid-media-reclaim' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- REST encoded at presentation.
		}
		return Recovery_Import_Plan::build( $job );
	}

	/**
	 * Fresh-plan attestation is required before any site/media mutation.
	 *
	 * @param string $token Owner-bound job.
	 * @param string $digest Preview digest.
	 * @param bool   $trusted Explicit trusted-backup attestation.
	 * @param bool   $adopt Explicit same-home reinstall identity adoption.
	 * @throws \RuntimeException Invalid or stale confirmation.
	 */
	public static function confirm( string $token, string $digest, bool $trusted, bool $adopt ): array {
		Recovery_Import_Store::owned( $token );
		return Quarantine::recovery_operation(
			static function () use ( $token, $digest, $trusted, $adopt ) {
				$job = Recovery_Import_Store::owned( $token );
				if ( 'preview' !== $job['status'] || ! $trusted || ! preg_match( '/^[a-f0-9]{64}$/D', $digest ) ) {
					throw new \RuntimeException( __( 'Review a verified preview and explicitly confirm that this is your trusted backup.', 'rapid-media-reclaim' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- REST encoded at presentation.
				}
				self::storage_check();
				$plan = Recovery_Import_Plan::build( $job, true );
				if ( ! hash_equals( $digest, $plan['digest'] ) || $plan['conflicts'] || ( $plan['adoption_required'] && ! $adopt ) ) {
					throw new \RuntimeException( __( 'Recovery conditions changed or conflicts remain. Refresh the preview, resolve conflicts and confirm again.', 'rapid-media-reclaim' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- REST encoded at presentation.
				}
				$active = Recovery_Import_Store::active();
				if ( $active && $active !== $token ) {
					throw new \RuntimeException( __( 'Finish the active recovery job before confirming another backup.', 'rapid-media-reclaim' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- REST encoded at presentation.
				}
				if ( ! $active && ! add_option( Recovery_Import_Store::ACTIVE, $token, '', false ) ) {
					throw new \RuntimeException( __( 'Could not reserve recovery. Retry confirmation.', 'rapid-media-reclaim' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- REST encoded at presentation.
				}
				$job['initial']    = $plan['_initial'];
				$job['insertions'] = array();
				foreach ( $job['plan']['items'] as $id => $item ) {
					if ( ! empty( $job['initial'][ $id ]['missing'] ) ) {
						$job['insertions'][ $id ] = home_url( '/rapid-media-reclaim-recovery/' . bin2hex( random_bytes( 24 ) ) . '/' . $id );
					}
				}
				$job['confirmed'] = time();
				$job['adopt']     = $plan['adoption_required'] && $adopt;
				$job['digest']    = $digest;
				$job['status']    = 'restoring';
				$job['phase']     = 'attachments';
				$job['cursor']    = 0;
				$job['records']   = array();
				$job['restored']  = array();
				Recovery_Import_Store::save( $job );
				return self::present( $job );
			}
		);
	}

	/**
	 * One resumable mutation step. This method is called only inside the shared guard.
	 *
	 * @param array $job Confirmed durable job.
	 * @throws \RuntimeException Recovery could not safely advance.
	 */
	private static function restore_step( array &$job ): void {
		if ( Recovery_Import_Store::active() !== $job['token'] ) {
			throw new \RuntimeException( __( 'Recovery ownership changed. Progress was retained for review.', 'rapid-media-reclaim' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- REST encoded at presentation.
		}
		self::storage_check();
		$manifest = $job['plan']['manifest'];
		if ( 2 <= $manifest['version'] ) {
			$site = get_option( Recovery_Format::SITE, '' );
			if ( '' === $site && $job['adopt'] && untrailingslashit( $manifest['home'] ) === untrailingslashit( get_option( 'home' ) ) ) {
				add_option( Recovery_Format::SITE, $manifest['site_id'], '', false );
				$site = get_option( Recovery_Format::SITE, '' );
			}
			if ( $site !== $manifest['site_id'] || untrailingslashit( $manifest['home'] ) !== untrailingslashit( get_option( 'home' ) ) ) {
				throw new \RuntimeException( __( 'The backup site identity no longer matches. Recovery was paused.', 'rapid-media-reclaim' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- REST encoded at presentation.
			}
		}
		Recovery_Attachments::detect_review( $job );
		Recovery_Attachments::check( $job );
		$ownership = Quarantine::recovery_ownership( $job['plan']['files'], array_keys( $job['plan']['items'] ) );
		if ( is_wp_error( $ownership ) ) {
			throw new \RuntimeException( $ownership->get_error_message() ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- REST encoded at presentation.
		}
		$ids = array_keys( $job['plan']['items'] );
		if ( 'attachments' === $job['phase'] ) {
			Recovery_Attachments::ensure( $job, $ids[ $job['cursor'] ] );
			++$job['cursor'];
			if ( count( $ids ) === $job['cursor'] ) {
				$job['phase']  = 'registering';
				$job['cursor'] = 0;
			}
		} elseif ( 'registering' === $job['phase'] ) {
			$id  = $ids[ $job['cursor'] ];
			$row = Quarantine::recovery_record( $job['plan']['items'][ $id ], 'import' . substr( $job['token'], 0, 26 ) );
			if ( is_wp_error( $row ) ) {
				throw new \RuntimeException( $row->get_error_message() ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- REST encoded at presentation.
			}
			$job['records'][ $id ] = $row;
			++$job['cursor'];
			if ( count( $ids ) === $job['cursor'] ) {
				$job['phase']  = 'copying';
				$job['cursor'] = 0;
			}
		} elseif ( 'copying' === $job['phase'] ) {
			$file    = $job['plan']['files'][ $job['cursor'] ];
			$entries = json_decode( $job['records'][ $file['attachment_id'] ]['files'], true );
			$entry   = null;
			foreach ( $entries as $candidate ) {
				if ( $candidate['from'] === $file['from'] ) {
					$entry = $candidate;
				}
			}
			if ( ! $entry ) {
				throw new \RuntimeException( __( 'Recovery manifest is incomplete. All data was retained.', 'rapid-media-reclaim' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- REST encoded at presentation.
			}
			if ( Recovery_Payload::stage( $job, $file, $entry ) ) {
				++$job['cursor'];
			}
			if ( count( $job['plan']['files'] ) === $job['cursor'] ) {
				$job['phase']  = 'restoring';
				$job['cursor'] = 0;
			}
		} elseif ( 'restoring' === $job['phase'] ) {
			$id = $ids[ $job['cursor'] ];
			if ( ! $job['plan']['items'][ $id ]['owner_id'] ) {
				$result = Quarantine::recovery_restore( $id );
				if ( is_wp_error( $result ) ) {
					// A crash/final-progress failure may leave an already completed normal
					// restore. Accept it only after every group destination is verified below.
					if ( 'safe_media_cleaner_not_quarantined' !== $result->get_error_code() ) {
						throw new \RuntimeException( $result->get_error_message() ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- REST encoded at presentation.
					}
				}
				self::verify_destinations( $job, $id );
			}
			$job['restored'][] = $id;
			++$job['cursor'];
			if ( count( $ids ) === $job['cursor'] ) {
				self::verify_destinations( $job );
				if ( Quarantine::records_for( $ids ) ) {
					throw new \RuntimeException( __( 'Recovery files are available but quarantine state still needs review. Retry to finish.', 'rapid-media-reclaim' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- REST encoded at presentation.
				}
				$job['status'] = 'done';
			}
		}
		Recovery_Import_Store::save( $job );
		if ( 'done' === $job['status'] ) {
			delete_option( Recovery_Import_Store::ACTIVE );
			if ( Recovery_Import_Store::active() === $job['token'] ) {
				throw new \RuntimeException( __( 'Recovery finished but its protection could not be released. Retry from Tools.', 'rapid-media-reclaim' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- REST encoded at presentation.
			}
			wp_schedule_single_event( $job['expires'] > time() ? $job['expires'] : time() + 60, 'safe_media_cleaner_import_cleanup', array( $job['token'] ) );
		}
	}

	/**
	 * Conservatively pause new import mutations while retaining all recovery state.
	 *
	 * @throws \RuntimeException Storage or evidence restriction is active.
	 */
	private static function storage_check(): void {
		$error = Storage::mutation_error();
		if ( $error ) {
			throw new \RuntimeException( $error->get_error_message() ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- REST encoded at presentation.
		}
	}

	/**
	 * Verify complete recovered file identities and metadata before claiming success.
	 *
	 * @param array $job Job.
	 * @param int   $owner Optional payload owner.
	 * @throws \RuntimeException A recovered file identity is invalid.
	 */
	private static function verify_destinations( array $job, int $owner = 0 ): void {
		Recovery_Attachments::check( $job );
		foreach ( $job['plan']['files'] as $file ) {
			if ( $owner && $owner !== $file['attachment_id'] ) {
				continue;
			}
			if ( ! Recovery_Payload::identical( untrailingslashit( wp_get_upload_dir()['basedir'] ) . '/' . $file['from'], $file ) ) {
				throw new \RuntimeException( __( 'A recovered file failed its final identity check. Progress was retained; retry recovery.', 'rapid-media-reclaim' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- REST encoded at presentation.
			}
		}
	}

	/**
	 * Normal deletion/quarantine/purge must not race an unresolved import.
	 *
	 * @param int $id Attachment ID.
	 */
	public static function is_protected( int $id ): bool {
		$token = Recovery_Import_Store::active();
		if ( ! $token ) {
			return false;
		}
		try {
			$job = Recovery_Import_Store::read( (string) $token );
			return isset( $job['plan']['items'][ $id ] );
		} catch ( \RuntimeException $error ) {
			return true; // An unreadable active journal must fail closed.
		}
	}

	/** Return owned resumable jobs without internal paths, metadata or reservations. */
	public static function recent(): array {
		return array_map( array( __CLASS__, 'present' ), Recovery_Import_Store::recent() );
	}

	/**
	 * User-facing state uses explicit phase counters, never a misleading overall percent.
	 *
	 * @param array $job Durable job.
	 */
	public static function present( array $job ): array {
		$phase = $job['phase'] ?? 'verifying';
		return array(
			'token'           => $job['token'],
			'status'          => $job['status'],
			'phase'           => $phase,
			'completed'       => $job['cursor'],
			'total'           => ! is_array( $job['plan'] ) ? 0 : ( in_array( $phase, array( 'attachments', 'registering', 'restoring' ), true ) ? count( $job['plan']['items'] ) : count( $job['plan']['files'] ) ),
			'items'           => is_array( $job['plan'] ) ? count( $job['plan']['items'] ) : 0,
			'expires'         => $job['confirmed'] ? null : $job['expires'],
			'review_id'       => $job['review_id'] ?? null,
			'review_original' => $job['review_original'] ?? null,
			'review_reason'   => $job['review_reason'] ?? '',
		);
	}

	/**
	 * Expire only idle previews/completed jobs and verified job-owned temporary ZIPs.
	 * Active, review and incomplete physical cleanup states remain discoverable.
	 *
	 * @param string $token Job identifier.
	 */
	public static function cleanup( string $token ): void {
		try {
			Quarantine::recovery_operation(
				static function () use ( $token ) {
					$job    = Recovery_Import_Store::read( $token );
					$active = Recovery_Import_Store::active();
					if ( 'unreadable' === $active || $job['expires'] > time() || ! in_array( $job['status'], array( 'receiving', 'verifying', 'preview', 'rejected', 'done' ), true ) || ! empty( $job['scratch'] ) || $active === $token ) {
						return;
					}
					if ( ! is_dir( $job['root'] ) && ! file_exists( $job['root'] ) && ! is_link( $job['root'] ) ) {
						delete_option( Recovery_Import_Store::PREFIX . $token );
						return;
					}
					$path = Recovery_Import_Store::archive( $job );
					if ( file_exists( $path ) ) {
						if ( ! Recovery_Payload::identical(
							$path,
							array(
								'bytes'  => $job['archive_bytes'],
								'sha256' => $job['archive_hash'],
							)
						) ) {
							return;
						}
						if ( false === apply_filters( 'safe_media_cleaner_unlink_file_allowed', true, $path ) ) {
							return;
						}
						@unlink( $path ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged, WordPress.WP.AlternativeFunctions -- Remove only the verified exact job ZIP; bypass path-rewriting deletion filters.
					}
					clearstatcache( true, $path );
					if ( file_exists( $path ) || ! @rmdir( $job['root'] ) ) { // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged, WordPress.WP.AlternativeFunctions -- Remove only the verified empty job directory; retain the journal on failure.
						return;
					}
					delete_option( Recovery_Import_Store::PREFIX . $token );
				}
			);
		} catch ( \RuntimeException $error ) {
			return; // Maintenance retries; failures never discard a journal.
		}
	}

	/** Retain every unresolved import and its guards/payloads during uninstall. */
	public static function uninstall_ready(): bool {
		global $wpdb;
		$after = '';
		do {
			$names = $wpdb->get_col( $wpdb->prepare( "SELECT option_name FROM {$wpdb->options} WHERE option_name LIKE %s AND option_name>%s ORDER BY option_name LIMIT 50", $wpdb->esc_like( Recovery_Import_Store::PREFIX ) . '%', $after ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Stream current journals before uninstall may delete any state.
			if ( $wpdb->last_error ) {
				return false;
			}
			foreach ( $names as $name ) {
				$after = $name;
				$token = substr( $name, strlen( Recovery_Import_Store::PREFIX ) );
				try {
					$job = Recovery_Import_Store::read( $token );
					if ( ! in_array( $job['status'], array( 'receiving', 'verifying', 'preview', 'rejected', 'done' ), true ) || ! empty( $job['scratch'] ) || Recovery_Import_Store::active() === $token ) {
						return false;
					}
					$job['expires'] = 0;
					Recovery_Import_Store::save( $job );
					self::cleanup( $token );
					if ( get_option( $name, false ) !== false ) {
						return false;
					}
				} catch ( \RuntimeException $error ) {
					return false;
				}
			}
			$count = count( $names );
		} while ( 50 === $count );
		return ! Recovery_Import_Store::active();
	}
}
