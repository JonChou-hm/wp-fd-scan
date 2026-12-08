<?php
/**
 * Conservative eligibility for manual duplicate quarantine, never permanent purge.
 *
 * @package SafeMediaCleaner
 */

namespace SafeMediaCleaner;

defined( 'ABSPATH' ) || exit;

/** Read live evidence and require a scan begun after the explicit checkpoint. */
final class Merge_Retirement_Policy {
	/**
	 * Validate a completed journal and currently observable cache/evidence state.
	 *
	 * @param array $job Owner-authorized, digest-checked source job.
	 * @param bool  $fresh Require the post-checkpoint full scan.
	 * @throws \RuntimeException Unresolved usage, cache, storage or ownership.
	 */
	public static function check( array $job, bool $fresh ): void {
		if ( 'applied' !== $job['status'] || ! $job['plan']['writes'] || get_option( Merge::ACTIVE ) ) {
			throw new \RuntimeException( 'retirement_reference_job_incomplete' ); }
		if ( 'running' === Scan_Runner::state()['status'] ) {
			throw new \RuntimeException( 'retirement_scan_busy' ); }
		$error = Storage::mutation_error();
		if ( $error ) {
			throw new \RuntimeException( 'retirement_storage_or_index_incomplete' ); }
		$tasks      = Builder_Cache::tasks( $job['plan'] );
		$cache_time = 0;
		if ( $tasks ) {
			foreach ( $tasks as $task ) {
				if ( ! in_array( $task['builder'], array( 'elementor', 'beaver' ), true ) ) {
					throw new \RuntimeException( 'retirement_cache_review_required' ); }
			}
			$cache = $job['cache'] ?? array();
			if ( ! is_array( $cache ) ) {
				throw new \RuntimeException( 'retirement_cache_review_required' ); }
			Builder_Cache::validate( $job['plan'], $cache );
			if ( 'applied' !== ( $cache['phase'] ?? '' ) || 'regenerated' !== $cache['status'] || empty( $cache['finished_at'] ) ) {
				throw new \RuntimeException( 'retirement_cache_review_required' ); }
			$cache_time = (int) $cache['finished_at'];
			foreach ( $cache['tasks'] as $task ) {
				$profile       = 'elementor' === $task['builder'] ? ( defined( 'ELEMENTOR_VERSION' ) ? 'elementor:' . ELEMENTOR_VERSION : '' ) : ( defined( 'FL_BUILDER_VERSION' ) ? 'beaver:' . FL_BUILDER_VERSION : '' );
				$saved_profile = $task['profile'] ?? '';
				if ( ! in_array( $profile, array( 'elementor:4.3.5', 'beaver:2.11.1.2' ), true ) || $profile !== $saved_profile ) {
					throw new \RuntimeException( 'retirement_cache_review_required' ); }
				if ( ! in_array( $task['builder'], array( 'elementor', 'beaver' ), true ) || empty( $task['artifacts'] ) ) {
					throw new \RuntimeException( 'retirement_cache_review_required' ); }
				$expected = 'elementor' === $task['builder'] ? array( 'elementor/css/post-' . $task['id'] . '.css' ) : array( 'bb-plugin/cache/' . $task['id'] . '-layout.css', 'bb-plugin/cache/' . $task['id'] . '-layout.js' );
				$paths    = array_column( $task['artifacts'], 'path' );
				if ( $expected !== $paths ) {
					throw new \RuntimeException( 'retirement_cache_review_required' ); }
				foreach ( $task['artifacts'] as $asset ) {
					if ( ! is_array( $asset ) || ! in_array( $asset['status'] ?? '', array( 'file', 'empty' ), true ) ) {
						throw new \RuntimeException( 'retirement_cache_review_required' ); }
					$path = Builder_Cache_Assets::path( $asset['path'] );
					if ( 'empty' === $asset['status'] ) {
						if ( file_exists( $path ) ) {
							throw new \RuntimeException( 'retirement_cache_changed' ); }
					} else {
						$current = Duplicate_Scanner::fingerprint( wp_get_upload_dir()['basedir'], $asset['path'], 1048576 );
						if ( ! is_string( $asset['sha256'] ?? null ) || empty( $current['sha256'] ) || ! hash_equals( $asset['sha256'], $current['sha256'] ) || $asset['bytes'] !== $current['bytes'] ) {
							throw new \RuntimeException( 'retirement_cache_changed' ); }
					}
				}
			}
		}
		if ( $fresh ) {
			$scan       = self::scan();
			$checkpoint = $job['retirement'] ?? array();
			if ( 'done' !== $scan['status'] || time() - $scan['finished_at'] > HOUR_IN_SECONDS || $scan['finished_at'] < $scan['started_at'] || $scan['started_at'] > time() || Index::generation() !== (int) $scan['generation'] || Index::generation() <= (int) ( $checkpoint['generation'] ?? PHP_INT_MAX ) || (int) $scan['started_at'] <= max( (int) ( $checkpoint['after'] ?? PHP_INT_MAX ), $cache_time ) ) {
				throw new \RuntimeException( 'retirement_fresh_scan_required' ); }
		}
		foreach ( $job['plan']['retired'] as $id ) {
			self::ownership( $id );
			if ( ! current_user_can( 'edit_post', $id ) || ! current_user_can( 'delete_post', $id ) || 'attachment' !== get_post_type( $id ) || Recovery_Format::meta( (int) $id, Keep::META ) || Recovery_Import::is_protected( $id ) || Quarantine::records_for( array( $id ) ) ) {
				throw new \RuntimeException( 'retirement_attachment_unavailable' ); }
		}
		self::guards( $job );
		if ( $fresh ) {
			self::unused( $job['plan']['retired'] ); }
		$ids     = array_fill_keys( $job['plan']['retired'], (int) $job['plan']['canonical'] );
		$proof   = Media_Variants::capture( $ids, $job['plan']['identities'] );
		$covered = array_merge( array_keys( $proof['files'] ), array_column( $job['plan']['identities'], 'path' ) );
		foreach ( array_keys( $proof['states'] ) as $member ) {
			Recovery_Format::backups( (int) $member );
			$inventory = Quarantine::attachment_files( (int) $member );
			if ( is_wp_error( $inventory ) || array_diff( $inventory, $covered ) ) {
				throw new \RuntimeException( 'retirement_unverified_variants' ); }
		}
		foreach ( $job['plan']['identities'] as $id => $file ) {
			$current = Duplicate_Scanner::fingerprint( wp_get_upload_dir()['basedir'], $file['path'] );
			if ( ! current_user_can( 'edit_post', $id ) || empty( $current['sha256'] ) || ! hash_equals( $file['sha256'], $current['sha256'] ) ) {
				throw new \RuntimeException( 'retirement_payload_changed' ); }
		}
	}



	/**
	 * Ownership query failures never mean that a shared path is unclaimed.
	 *
	 * @param int $id Attachment ID.
	 * @throws \RuntimeException Shared or unreadable ownership.
	 */
	public static function ownership( int $id ): void {
		global $wpdb;
		$path = Recovery_Format::meta( $id, '_wp_attached_file' );
		if ( ! is_string( $path ) || ! Recovery_Export::relative( $path ) ) {
			throw new \RuntimeException( 'retirement_attachment_unavailable' ); }
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Fresh ownership proof, fixed tables and prepared values; never hydrate attachment metadata.
		$shared = $wpdb->get_var( $wpdb->prepare( "SELECT EXISTS(SELECT 1 FROM {$wpdb->postmeta} m INNER JOIN {$wpdb->posts} p ON p.ID=m.post_id WHERE m.meta_key='_wp_attached_file' AND m.meta_value=%s AND m.post_id<>%d AND p.post_type='attachment')", $path, $id ) );
		if ( $wpdb->last_error || null === $shared || 0 !== (int) $shared ) {
			throw new \RuntimeException( 'retirement_attachment_unavailable' ); }
	}

	/**
	 * Reread protected identities rather than accepting a request-local meta cache.
	 *
	 * @param array $job Approved source journal.
	 * @throws \RuntimeException Missing or competing recovery protection.
	 */
	public static function guards( array $job ): void {
		foreach ( $job['plan']['retired'] as $id ) {
			$tokens = Recovery_Format::meta( $id, Merge::GUARD );
			if ( ! is_array( $tokens ) || count( $tokens ) > 100 || ! in_array( $job['token'], $tokens, true ) ) {
				throw new \RuntimeException( 'retirement_other_recovery_job' ); }
			foreach ( $tokens as $other ) {
				if ( ! is_string( $other ) || ! preg_match( '/^[a-f0-9]{48}$/D', $other ) ) {
					throw new \RuntimeException( 'retirement_other_recovery_job' ); }
				$record = get_option( Merge::PREFIX . $other );
				if ( $other !== $job['token'] && is_array( $record ) && 'rolled_back' !== ( $record['status'] ?? '' ) ) {
					throw new \RuntimeException( 'retirement_other_recovery_job' ); }
			}
		}
	}

	/**
	 * Read the raw scan fence without formatted dates or request-local option caches.
	 *
	 * @return array Current generation/status/start fence.
	 * @throws \RuntimeException Missing, excessive or unreadable state.
	 */
	public static function scan(): array {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Fresh bounded operation fence, prepared option name, no class hydration.
		$raw = $wpdb->get_var( $wpdb->prepare( "SELECT IF(OCTET_LENGTH(option_value)<=1048576,option_value,NULL) FROM {$wpdb->options} WHERE option_name=%s", Scan_Runner::OPTION ) );
		// phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged, WordPress.PHP.DiscouragedPHPFunctions.serialize_unserialize -- Inert byte/depth-bounded fence; malformed state is refused.
		$state = is_string( $raw ) ? @unserialize(
			$raw,
			array(
				'allowed_classes' => false,
				'max_depth'       => 16,
			)
		) : false; // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged, WordPress.PHP.DiscouragedPHPFunctions.serialize_unserialize -- Inert, byte/depth-bounded scan fence; malformed state is refused below.
		if ( $wpdb->last_error || ! is_array( $state ) || ! is_int( $state['generation'] ?? null ) || ! is_int( $state['started_at'] ?? null ) || ! is_int( $state['finished_at'] ?? null ) || ! is_string( $state['status'] ?? null ) ) {
			throw new \RuntimeException( 'retirement_fresh_scan_required' ); }
		return array(
			'generation'  => $state['generation'],
			'started_at'  => $state['started_at'],
			'status'      => $state['status'],
			'finished_at' => $state['finished_at'],
		);
	}

	/**
	 * Any current reference, including weak evidence, requires human resolution.
	 *
	 * @param array $ids Selected duplicate IDs.
	 * @throws \RuntimeException Evidence exists or cannot be read reliably.
	 */
	public static function unused( array $ids ): void {
		global $wpdb;
		$table = Installer::table( 'refs' );
		$list  = implode( ',', array_map( 'intval', $ids ) );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter -- Internal table, integer IDs and prepared generation; live evidence, never cached.
		$count = $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$table} WHERE generation=%d AND attachment_id IN ({$list})", Index::generation() ) );
		if ( $wpdb->last_error || null === $count || 0 !== (int) $count ) {
			throw new \RuntimeException( 'retirement_usage_review_required' ); }
	}
}
