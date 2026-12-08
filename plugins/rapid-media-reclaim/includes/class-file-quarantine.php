<?php
/**
 * Explicit, backup-gated standalone quarantine with durable captured originals.
 *
 * @package SafeMediaCleaner
 */

namespace SafeMediaCleaner;

defined( 'ABSPATH' ) || exit;
/** Permanent purge is deliberately absent; unknown capture bytes are retained. */
final class File_Quarantine {
	const WATCH = 'safe_media_cleaner_file_watch_';
	const SEEN  = 'safe_media_cleaner_file_seen_';
	/**
	 * Stage one exact audited file; backup creation never grants removal permission.
	 *
	 * @param string $audit Audit token.
	 * @param int    $row Saved row ID.
	 * @return array Public workflow state.
	 * @throws \RuntimeException Invalid state or failed safety validation.
	 */
	public static function prepare( string $audit, int $row ): array {
		$review = File_Review::check( $audit, $row );
		if ( $review['coverage']['hits'] || $review['storage']['audit_only'] || self::seen( $review['path'] ) || self::lookup( $review['path'] ) ) {
			throw new \RuntimeException( 'file_quarantine_review_blocked' ); }
		$job = File_Recovery::stage( array( $review['path'] ) );
		return File_Recovery::locked(
			static function () use ( $job, $audit, $row, $review ) {
				$job = File_Recovery::owned( $job['token'] );
				if ( $job['files'][0]['sha256'] !== $review['identity']['sha256'] ) {
					throw new \RuntimeException( 'file_approval_payload_changed' ); }
				$job['selection'] = array(
					'token' => $audit,
					'row'   => $row,
				);
				File_Recovery_Store::save( $job );
				return File_Jobs::present( $job );
			}
		);
	}
	/**
	 * Capture a public original atomically into a new exclusive private directory.
	 *
	 * Source replacement races never unlink unknown bytes: rename retains them at
	 * the prewritten capture path, and restoration refuses overwriting any public
	 * replacement. Uncoordinated raw-SQL/FS writers remain outside WP-hook fencing.
	 *
	 * @param string $token Approved single-file workflow.
	 * @return array Public state.
	 * @throws \RuntimeException Invalid state or failed safety validation.
	 */
	public static function move( string $token ): array {
		return File_Recovery::locked(
			static function () use ( $token ) {
				$job = File_Recovery::owned( $token );
				File_Approval::ready( $job );
				$settings = Settings::get();
				if ( empty( $settings['request_watch'] ) || empty( $settings['auto_restore'] ) || 'verified-PHP' !== Server_Watch::status()['mode'] || ! empty( $job['hits'] ) || self::seen( $job['files'][0]['path'] ) ) {
					throw new \RuntimeException( 'file_quarantine_watch_required' ); }
				$root      = File_Recovery::root( $job );
				$file      = $job['files'][0];
				$watch_key = self::WATCH . hash( 'sha256', strtolower( $file['path'] ) );
				if ( ! add_option( $watch_key, $token, '', false ) && self::lookup( $file['path'] ) !== $token ) {
					throw new \RuntimeException( 'file_quarantine_already_active' ); }
				if ( self::lookup( $file['path'] ) !== $token ) {
					throw new \RuntimeException( 'file_quarantine_watch_write_failed' ); }
				$job['files'][0]['capture'] = 'capture-' . $token . '-0/file.bin';
				$job['state']               = 'quarantining';
				File_Recovery_Store::save( $job );
				$source      = Upload_Audit::resolve( $root, $file['path'] );
				$capture_dir = $root . '/' . $job['directory'] . '/capture-' . $token . '-0';
				if ( ! Storage::local_path( $capture_dir ) || ! @mkdir( $capture_dir, 0700 ) ) { // phpcs:ignore WordPress.WP.AlternativeFunctions, WordPress.PHP.NoSilencedErrors.Discouraged -- A new exclusive private directory prevents overwriting any pre-existing capture.
					throw new \RuntimeException( 'file_quarantine_capture_failed' ); }
				$target = $capture_dir . '/file.bin';
				if ( ! $source || ! File_Epoch::matches( $job['approval']['revision'] ) || false === apply_filters( 'safe_media_cleaner_move_file_allowed', true, $source, $target ) || ! File_Epoch::matches( $job['approval']['revision'] ) || ! self::capture_allowed( $job, $root ) || ! @rename( $source, $target ) ) { // phpcs:ignore WordPress.WP.AlternativeFunctions, WordPress.PHP.NoSilencedErrors.Discouraged -- Atomic capture into our exclusively created directory; captured bytes are never discarded on mismatch.
					throw new \RuntimeException( 'file_quarantine_capture_failed' ); }
				if ( ! File_Recovery_IO::matches( $root, $job['directory'] . '/' . $job['files'][0]['capture'], $file ) || File_Attributes::read( $root, $job['directory'] . '/' . $job['files'][0]['capture'] ) !== array(
					'mode'  => $file['mode'],
					'mtime' => $file['mtime'],
				) ) {
					// Put the captured replacement back when possible; retain it and the
					// original backup for explicit conflict review. Never delete unknown bytes.
					if ( ! file_exists( $root . '/' . $file['path'] ) ) {
						@link( $target, $root . '/' . $file['path'] ); } // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- No-replace recovery of a raced original; all bytes remain at the manifest capture path regardless of success.
					throw new \RuntimeException( 'file_quarantine_source_raced' ); }
				$job['state']          = 'quarantined';
				$job['quarantined_at'] = time();
				File_Recovery_Store::save( $job );
				return File_Jobs::present( $job );
			}
		);
	}
	/**
	 * Recheck configuration after extension hooks, immediately before capture.
	 *
	 * @param array  $job Locked record.
	 * @param string $root Pinned uploads directory.
	 * @return bool Current storage and watcher gates.
	 * @throws \RuntimeException Failed storage verification.
	 */
	private static function capture_allowed( array $job, string $root ): bool {
		$settings = Settings::get();
		return File_Recovery::root( $job ) === $root && ! Storage::mutation_error() && ! empty( $settings['request_watch'] ) && ! empty( $settings['auto_restore'] ) && 'verified-PHP' === Server_Watch::status()['mode'] && ! self::seen( $job['files'][0]['path'] );
	}

	/**
	 * Exact indexed path lookup. No scan or journal enumeration on public requests.
	 *
	 * @param string $path Valid uploads-relative path.
	 * @return string Token or empty.
	 * @throws \RuntimeException Invalid state or failed safety validation.
	 */
	public static function lookup( string $path ): string {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Exact unique option key lookup, fresh and bounded.
		$value = $wpdb->get_var( $wpdb->prepare( "SELECT option_value FROM {$wpdb->options} WHERE option_name=%s", self::WATCH . hash( 'sha256', strtolower( $path ) ) ) );
		if ( $wpdb->last_error ) {
			throw new \RuntimeException( 'file_quarantine_watch_unavailable' ); }
		return is_string( $value ) && preg_match( '/^[a-f0-9]{48}$/D', $value ) ? $value : '';
	}
	/**
	 * Durable false-positive protection; requests cannot silently re-quarantine it.
	 *
	 * @param string $path Original path.
	 * @return bool Recorded request.
	 * @throws \RuntimeException Invalid state or failed safety validation.
	 */
	public static function seen( string $path ): bool {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Current false-positive fence, never a cached negative.
		$v = $wpdb->get_var( $wpdb->prepare( "SELECT option_value FROM {$wpdb->options} WHERE option_name=%s", self::SEEN . hash( 'sha256', strtolower( $path ) ) ) );
		return (bool) $wpdb->last_error || null !== $v;
	}
	/**
	 * Recover a requested standalone file under the same media lock.
	 *
	 * @param string $path Canonical same-origin upload path, validated by caller.
	 * @return bool Restored for a redirect/retry.
	 * @throws \RuntimeException Invalid state or failed safety validation.
	 */
	public static function requested( string $path ): bool {
		try {
			$token = self::lookup( $path );
			if ( ! $token ) {
				return false; }
			return File_Recovery::locked(
				static function () use ( $token, $path ) {
					$job = File_Recovery_Store::read( $token );
					if ( ! in_array( $job['state'], array( 'quarantining', 'quarantined', 'restoring', 'purging' ), true ) || 0 !== strcasecmp( $job['files'][0]['path'], $path ) || ! empty( $job['imported'] ) ) {
						return false; }
					$job['hits']           = (int) ( $job['hits'] ?? 0 ) + 1;
					$job['last_requested'] = time();
					File_Recovery_Store::save( $job );
					$key = self::SEEN . hash( 'sha256', strtolower( $path ) );
					update_option( $key, time(), false );
					if ( ! self::seen( $path ) ) {
						throw new \RuntimeException( 'file_quarantine_hit_write_failed' ); }
					if ( 'purging' === $job['state'] || empty( Settings::get()['auto_restore'] ) ) {
						return false; }
					File_Recovery::restore_internal( $job );
					return true;
				}
			);
		} catch ( \Throwable $error ) {
			Server_Watch::gap( 'standalone_recovery' );
			return false;
		}
	}
	/**
	 * Remove only this record's index after original recovery is verified.
	 *
	 * @param array $job Resolved journal.
	 * @throws \RuntimeException Invalid state or failed safety validation.
	 */
	public static function resolved( array $job ): void {
		foreach ( $job['files'] as $file ) {
			if ( self::lookup( $file['path'] ) === $job['token'] ) {
				$key = self::WATCH . hash( 'sha256', strtolower( $file['path'] ) );
				delete_option( $key );
				if ( self::lookup( $file['path'] ) === $job['token'] ) {
					throw new \RuntimeException( 'file_quarantine_watch_write_failed' ); }
			}
		}
	}
}
