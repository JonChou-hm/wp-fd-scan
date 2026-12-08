<?php
/**
 * Manually authorized removal of verified standalone quarantine payloads only.
 *
 * @package SafeMediaCleaner
 */

namespace SafeMediaCleaner;

defined( 'ABSPATH' ) || exit;

/** Public replacement paths are never deletion targets. */
final class File_Purge {
	/**
	 * Report conservative age/routing facts, independently from manual permission.
	 *
	 * @param array $job Journal.
	 * @return array Observation window facts.
	 */
	public static function window( array $job ): array {
		return Routing_Window::group(
			array(
				array(
					'attachment_id'   => 0,
					'created_at'      => gmdate( 'Y-m-d H:i:s', (int) ( $job['quarantined_at'] ?? time() ) ),
					'status'          => 'quarantined' === $job['state'] || 'purging' === $job['state'] ? 'quarantined' : '',
					'hits'            => (int) ( $job['hits'] ?? 0 ),
					'recognized_seen' => File_Quarantine::seen( $job['files'][0]['path'] ),
				),
			),
			Routing_Window::status(),
			time(),
			Settings::get()['quarantine_days']
		);
	}

	/**
	 * Remove only two exact private payloads after all current safety gates pass.
	 *
	 * @param string $token Approved owner record.
	 * @return array Public receipt.
	 * @throws \RuntimeException Unverified policy, payload, state or deletion.
	 */
	public static function run( string $token ): array {
		return File_Recovery::locked(
			static function () use ( $token ) {
				$job = File_Recovery::owned( $token );
				if ( 'purged' === $job['state'] ) {
					return File_Jobs::present( $job );
				}
				if ( ! in_array( $job['state'], array( 'quarantined', 'purging' ), true ) || ! empty( $job['imported'] ) || 1 !== count( $job['files'] ) || empty( $job['files'][0]['capture'] ) ) {
					throw new \RuntimeException( 'file_purge_unavailable' );
				}
				File_Approval::ready( $job );
				if ( empty( self::window( $job )['verified_window_complete'] ) ) {
					throw new \RuntimeException( 'file_purge_window_incomplete' );
				}
				$root = File_Recovery::root( $job );
				$file = $job['files'][0];
				// Validate both remaining locations before authorizing any deletion.
				foreach ( array( 'payload', 'capture' ) as $slot ) {
					$relative = $job['directory'] . '/' . $file[ $slot ];
					if ( ! File_Recovery_IO::matches( $root, $relative, $file ) && empty( $job['purge_intent'][ $slot ] ) ) {
						throw new \RuntimeException( 'file_purge_payload_changed' );
					}
				}
				$job['state'] = 'purging';
				File_Recovery_Store::save( $job );
				foreach ( array( 'payload', 'capture' ) as $slot ) {
					$relative = $job['directory'] . '/' . $file[ $slot ];
					$path     = $root . '/' . $relative;
					clearstatcache( true, $path );
					if ( file_exists( $path ) || is_link( $path ) ) {
						if ( ! File_Recovery_IO::matches( $root, $relative, $file ) ) {
							throw new \RuntimeException( 'file_purge_payload_changed' );
						}
						$job['purge_intent'][ $slot ] = true;
						File_Recovery_Store::save( $job );
						if ( false === apply_filters( 'safe_media_cleaner_unlink_file_allowed', true, $path ) || Storage::mutation_error() || File_Recovery::root( $job ) !== $root || ! File_Epoch::matches( $job['approval']['revision'] ) || empty( self::window( $job )['verified_window_complete'] ) || ! File_Recovery_IO::matches( $root, $relative, $file ) || ! unlink( $path ) ) { // phpcs:ignore WordPress.WP.AlternativeFunctions -- Only hash-verified journal-owned private payloads; intent is durable first.
							throw new \RuntimeException( 'file_purge_cleanup_failed' );
						}
						clearstatcache( true, $path );
						if ( file_exists( $path ) || is_link( $path ) ) {
							throw new \RuntimeException( 'file_purge_cleanup_failed' );
						}
						$job['purge_verified'][ $slot ] = true;
						File_Recovery_Store::save( $job );
					} elseif ( empty( $job['purge_intent'][ $slot ] ) ) {
						throw new \RuntimeException( 'file_purge_payload_missing' );
					}
				}
				$dir = $root . '/' . $job['directory'] . '/' . dirname( $file['capture'] );
				if ( is_dir( $dir ) && ( ! Storage::local_path( $dir ) || ! rmdir( $dir ) ) ) { // phpcs:ignore WordPress.WP.AlternativeFunctions -- Only the empty owned capture directory; unknown entries refuse completion.
					throw new \RuntimeException( 'file_purge_cleanup_failed' );
				}
				File_Quarantine::resolved( $job );
				$job['state']     = 'purged';
				$job['purged_at'] = time();
				// An interrupted unlink without a verified receipt stays unknown.
				$job['verified_removed_bytes'] = ! empty( $job['purge_verified']['payload'] ) && ! empty( $job['purge_verified']['capture'] ) ? $file['bytes'] : null;
				File_Recovery_Store::save( $job );
				return File_Jobs::present( $job );
			}
		);
	}
}
