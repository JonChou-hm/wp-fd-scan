<?php
/**
 * Bounded recovery of retained data from FREE 6.19.9.
 *
 * Copyright (c) 2026 Ilja Hynek / P-I-R-@-T™.
 *
 * @package P_I_R_A_T_Tools
 */

namespace AIST\Core;

use AIST\Support\Filesystem;
use AIST\Support\Helpers;

if ( ! defined( 'ABSPATH' ) ) {
	exit; }

/** Bounded, non-destructive recovery for the single supported 6.19.9 layout change. */
final class StorageMigration {

	private const MAX_ENTRIES = 2000;
	private const MAX_FILE    = 8388608;
	private const MAX_BYTES   = 33554432;

	/**
	 * Recover known retained files without overwriting the destination.
	 *
	 * @return array Recovery counters and status.
	 */
	public static function recover(): array {
		$report = array(
			'status'          => 'NO_SOURCE',
			'copied'          => 0,
			'identical'       => 0,
			'conflicts'       => 0,
			'skipped'         => 0,
			'failed'          => 0,
			'bytes'           => 0,
			'source_retained' => true,
		);
		if ( ! is_admin() || ! current_user_can( 'manage_options' ) || ! Helpers::alternative_storage()
			|| ! Helpers::is_writable_storage() ) {
			$report['status'] = 'BLOCKED';
			return $report; }
		$source = Helpers::previous_standard_storage();
		if ( '' === $source ) {
			$report['status'] = Helpers::unverified_standard_status();
			return $report;
		}
		$target = Helpers::storage_dir();
		if ( $source === $target || ! self::safe_file( $source . '/.aist-storage-marker.json' )
			|| ! self::safe_file( $target . '/.aist-storage-marker.json' ) ) {
			$report['status'] = 'BLOCKED';
			return $report;
		}
		$catalog          = RetainedDataCatalog::all();
		$entries          = 0;
		$read_bytes       = 0;
		$deadline         = microtime( true ) + 10.0;
		$report['status'] = 'COMPLETE';
		self::walk( $source, $target, '', $catalog, $entries, $read_bytes, $deadline, $report );
		if ( $report['failed'] || $report['conflicts'] || $report['skipped'] ) {
			$report['status'] = 'REVIEW_REQUIRED'; }
		return $report;
	}

	/**
	 * Carry the recorded migration result into the A8.2 maintenance upgrade.
	 *
	 * @param array $pending Deferred installation descriptor.
	 * @return array|null Previous report, never a request to repeat migration.
	 */
	public static function previous_report( array $pending ): ?array {
		if ( '6.19.10' !== ( $pending['from_version'] ?? '' ) || '2026.12-free41-dev204-a8' !== ( $pending['from_build'] ?? '' ) ) {
			return null;
		}
		$previous = get_option( 'aist_install_setup_status', array() );
		if ( ! is_array( $previous ) || '6.19.9' !== ( $previous['from_version'] ?? '' )
			|| '6.19.10' !== ( $previous['to_version'] ?? '' ) || '2026.12-free41-dev204-a8' !== ( $previous['to_build'] ?? '' )
			|| ! is_array( $previous['storage_migration'] ?? null ) ) {
			return null;
		}
		return $previous['storage_migration'];
	}

	/**
	 * Check the canonical directory and reject symbolic links.
	 *
	 * @param string $path Absolute directory path.
	 * @return bool
	 */
	private static function safe_dir( string $path ): bool {
		$real = realpath( $path );
		return is_string( $real ) && wp_normalize_path( $real ) === $path && is_dir( $path ) && ! is_link( $path );
	}

	/**
	 * Check a readable regular file with a single hard link.
	 *
	 * @param string $path Absolute file path.
	 * @return bool
	 */
	private static function safe_file( string $path ): bool {
		clearstatcache( true, $path );
		if ( ! is_file( $path ) || is_link( $path ) || ! is_readable( $path ) || ! self::safe_dir( dirname( $path ) ) ) {
			return false; }
		$stat = lstat( $path );
		return is_array( $stat ) && 1 === ( $stat['nlink'] ?? 0 );
	}

	/**
	 * Resolve a recognized retained-data category.
	 *
	 * @param string $relative Relative source filename.
	 * @param array  $catalog Retained-data descriptors.
	 * @return string
	 */
	private static function kind( string $relative, array $catalog ): string {
		// Never restore process state, locks, temporary files or mutable settings.
		if ( ! preg_match( '/\.(?:json|log|csv|html)$/D', $relative )
			|| str_starts_with( $relative, 'audit-jobs/' ) || str_starts_with( $relative, 'crawler-verification/' )
			|| 'site-intelligence/site-intelligence-settings.json' === $relative ) {
			return ''; }
		if ( preg_match( '#^logs/plugin-[0-9]{14}-[a-z0-9]+\.log$#D', $relative ) ) {
			return 'shared.archived_log'; }
		foreach ( $catalog as $id => $desc ) {
			foreach ( $desc['patterns'] as $pattern ) {
				if ( preg_match( $pattern, $relative ) === 1 ) {
					return $id; }
			}
		}
		return '';
	}

	/**
	 * Walk the bounded source tree and restore recognized files.
	 *
	 * @param string $source Verified source root.
	 * @param string $target Verified target root.
	 * @param string $relative Current relative directory.
	 * @param array  $catalog Retained-data descriptors.
	 * @param int    $entries Number of entries examined, by reference.
	 * @param int    $read_bytes Bytes examined, by reference.
	 * @param float  $deadline Absolute operation deadline.
	 * @param array  $report Recovery report, by reference.
	 * @return void
	 */
	private static function walk(
		string $source,
		string $target,
		string $relative,
		array $catalog,
		int &$entries,
		int &$read_bytes,
		float $deadline,
		array &$report
	): void {
		$directory = $source . ( '' === $relative ? '' : '/' . $relative );
		if ( substr_count( $relative, '/' ) > 7 || ! self::safe_dir( $directory ) ) {
			++$report['failed'];
			return; }
		try {
			$items = new \DirectoryIterator( $directory ); } catch ( \Throwable $e ) {
			++$report['failed'];
			return; }
			foreach ( $items as $item ) {
				if ( $item->isDot() ) {
					continue; }
				if ( ++$entries > self::MAX_ENTRIES || microtime( true ) > $deadline || $read_bytes >= self::MAX_BYTES ) {
					++$report['failed'];
					return;
				}
				$name = $item->getFilename();
				if ( ! preg_match( '/^[A-Za-z0-9._-]+$/D', $name ) ) {
					continue; }
				$rel  = '' === $relative ? $name : $relative . '/' . $name;
				$path = $source . '/' . $rel;
				if ( $item->isLink() ) {
					++$report['skipped'];
					continue; }
				if ( $item->isDir() ) {
					if ( '' === $relative && ! self::known_root( $rel, $catalog ) ) {
						continue; }
					if ( in_array( $rel, array( 'audit-jobs', 'crawler-verification' ), true ) ) {
						++$report['skipped'];
						continue; }
					self::walk( $source, $target, $rel, $catalog, $entries, $read_bytes, $deadline, $report );
					continue;
				}
				$kind = self::kind( $rel, $catalog );
				if ( '' === $kind ) {
					continue; }
				if ( ! self::safe_file( $path ) ) {
					++$report['skipped'];
					continue; }
				$size = Filesystem::fileSize( $path );
				if ( ! is_int( $size ) || $size < 0 || $size > self::MAX_FILE || $read_bytes + $size > self::MAX_BYTES ) {
					++$report['skipped'];
					continue;
				}
				$read_bytes += $size;
				$bytes       = self::snapshot( $path, $size );
				if ( null === $bytes ) {
					++$report['failed'];
					continue; }
				$digest = hash( 'sha256', $bytes );
				if ( str_ends_with( $rel, '.json' ) && ! self::valid_json( $bytes ) ) {
					++$report['skipped'];
					continue; }
				if ( 'shared.plugin_log' === $kind ) {
					// Separate archive; never append to or replace the active operational log.
					$rel = 'logs/plugin-6199-' . $digest . '.log';
				}
				self::restore( $source, $path, $target . '/' . $rel, $bytes, $digest, $kind, $report );
			}
	}

	/**
	 * Determine whether the catalog recognizes a top-level directory.
	 *
	 * @param string $root Relative root name.
	 * @param array  $catalog Retained-data descriptors.
	 * @return bool
	 */
	private static function known_root( string $root, array $catalog ): bool {
		foreach ( $catalog as $desc ) {
			if ( in_array( $root, $desc['roots'], true ) ) {
				return true; }
		}
		return false;
	}

	/**
	 * Validate a bounded JSON object or array.
	 *
	 * @param string $bytes Source JSON bytes.
	 * @return bool
	 */
	private static function valid_json( string $bytes ): bool {
		// PHP 8.3+ can validate without allocating a decoded document.
		if ( function_exists( 'json_validate' ) ) {
			$first = substr( ltrim( $bytes ), 0, 1 );
			return in_array( $first, array( '{', '[' ), true ) && json_validate( $bytes, 64 );
		}
		// Limit allocations on PHP 8.0–8.2; larger source files remain intact.
		return strlen( $bytes ) <= 2097152 && is_array( json_decode( $bytes, true, 64 ) );
	}

	/**
	 * Read a bounded snapshot under a shared nonblocking lock.
	 *
	 * @param string $path Absolute source file path.
	 * @param int    $size Expected source byte count.
	 * @return string|null
	 */
	private static function snapshot( string $path, int $size ): ?string {
		$stream = Filesystem::open( $path, 'rb' );
		if ( ! is_resource( $stream ) ) {
			return null; }
		try {
			if ( ! Filesystem::lock( $stream, LOCK_SH | LOCK_NB ) ) {
				return null; }
			$bytes        = '';
			$bytes_length = 0;
			while ( $bytes_length <= $size ) {
				$chunk = Filesystem::read( $stream, min( 65536, $size + 1 - $bytes_length ) );
				if ( ! is_string( $chunk ) ) {
					return null; }
				if ( '' === $chunk ) {
					break; }
				$bytes        .= $chunk;
				$bytes_length += strlen( $chunk );
			}
			return $bytes_length === $size ? $bytes : null;
		} finally {
			Filesystem::close( $stream ); }
	}

	/**
	 * Stage, verify, and publish one retained file without replacement.
	 *
	 * @param string $source Verified source root.
	 * @param string $path Source file path.
	 * @param string $target Destination file path.
	 * @param string $bytes Verified source snapshot.
	 * @param string $digest Expected SHA-256 digest.
	 * @param string $kind Retained-data category.
	 * @param array  $report Recovery report, by reference.
	 * @return void
	 */
	private static function restore(
		string $source,
		string $path,
		string $target,
		string $bytes,
		string $digest,
		string $kind,
		array &$report
	): void {
		$parent = dirname( $target );
		if ( ! self::create_parents( $parent ) || ! Helpers::private_storage_write_allowed( $target ) ) {
			++$report['failed'];
			return; }
		$lock  = null;
		$stage = '';
		try {
			if ( 'shared.crawler_history' === $kind || ( 'pro.security_monitor' === $kind && 'security-monitor.json' === basename( $target ) ) ) {
				$lock_path = $target . '.lock';
				if ( ( file_exists( $lock_path ) || is_link( $lock_path ) ) && ! self::safe_file( $lock_path ) ) {
					++$report['failed'];
					return; }
				$lock = Filesystem::open( $lock_path, 'c' );
				if ( ! is_resource( $lock ) || ! Filesystem::lock( $lock, LOCK_EX | LOCK_NB ) ) {
					++$report['failed'];
					return; }
			}
			clearstatcache( true, $target );
			if ( file_exists( $target ) || is_link( $target ) ) {
				if ( self::safe_file( $target ) && Filesystem::fileSize( $target ) === strlen( $bytes )
					&& Filesystem::hashFile( 'sha256', $target ) === $digest ) {
					++$report['identical']; } else {
					++$report['conflicts']; }
					return;
			}
			$stage_candidate = $parent . '/aist-restore-' . bin2hex( random_bytes( 12 ) ) . '.' . pathinfo( $target, PATHINFO_EXTENSION );
			$stream          = Filesystem::open( $stage_candidate, 'xb' );
			if ( ! is_resource( $stream ) ) {
				++$report['failed'];
				return; }
			$stage = $stage_candidate;
			try {
				$offset = 0;
				$length = strlen( $bytes );
				while ( $offset < $length ) {
					$written = Filesystem::write( $stream, substr( $bytes, $offset, 65536 ) );
					if ( ! is_int( $written ) || $written <= 0 ) {
						++$report['failed'];
						return; }
					$offset += $written;
				}
                // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fflush -- Flush the bounded staging stream before verification and atomic publication.
				if ( ! fflush( $stream ) ) {
					++$report['failed'];
					return; }
			} finally {
				Filesystem::close( $stream ); }
			if ( ! self::safe_file( $stage ) || Filesystem::hashFile( 'sha256', $stage ) !== $digest
				|| ! self::safe_file( $source . '/.aist-storage-marker.json' ) || ! Helpers::storage_marker_valid( $source ) || ! self::safe_file( $path )
				|| Filesystem::fileSize( $path ) !== strlen( $bytes ) || Filesystem::hashFile( 'sha256', $path ) !== $digest ) {
				++$report['failed'];
				return;
			}
			if ( ! Filesystem::publish_exclusive( $stage, $target ) ) {
				++$report['failed'];
				return; }
			if ( Filesystem::hashFile( 'sha256', $target ) !== $digest ) {
				++$report['failed'];
				return; }
			++$report['copied'];
			$report['bytes'] += strlen( $bytes );
		} finally {
			if ( '' !== $stage && ! Filesystem::delete( $stage ) ) {
				++$report['failed']; }
			if ( is_resource( $lock ) ) {
				Filesystem::lock( $lock, LOCK_UN );
				Filesystem::close( $lock ); }
		}
	}

	/**
	 * Create only canonical directories beneath the selected storage root.
	 *
	 * @param string $directory Absolute destination directory.
	 * @return bool
	 */
	private static function create_parents( string $directory ): bool {
		$root = Helpers::storage_dir();
		if ( $directory === $root ) {
			return self::safe_dir( $root ); }
		if ( ! str_starts_with( $directory, $root . '/' ) ) {
			return false; }
		if ( self::safe_dir( $directory ) ) {
			return true; }
		if ( file_exists( $directory ) || is_link( $directory ) || ! self::create_parents( dirname( $directory ) ) ) {
			return false; }
		// Create only empty directories; the write boundary independently probes the actual destination parent.
		return wp_mkdir_p( $directory ) && self::safe_dir( $directory );
	}
}
