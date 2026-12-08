<?php
/**
 * Administrative allocation limits for standalone recovery work.
 *
 * @package SafeMediaCleaner
 */

namespace SafeMediaCleaner;

defined( 'ABSPATH' ) || exit;

/** Refuse new allocations without discarding an existing recovery record. */
final class File_Capacity {
	/**
	 * Limit simultaneous unfinished journals, counting corruption conservatively.
	 *
	 * @throws \RuntimeException Too many unresolved recovery records.
	 */
	public static function journal(): void {
		$after  = '';
		$active = 0;
		do {
			$names = File_Recovery_Store::names( $after );
			foreach ( $names as $name ) {
				$after = $name;
				try {
					$job     = File_Recovery_Store::read( substr( $name, strlen( File_Recovery_Store::PREFIX ) ) );
					$active += in_array( $job['state'], array( 'restored', 'purged' ), true ) ? 0 : 1;
				} catch ( \RuntimeException $error ) {
					++$active;
				}
				if ( 50 <= $active ) {
					throw new \RuntimeException( 'file_recovery_capacity_reached' );
				}
			}
			$count = count( $names );
		} while ( 50 === $count );
	}

	/**
	 * Leave a reserve before cooperative allocation, without promising a disk lock.
	 *
	 * @param string $directory Existing local allocation directory.
	 * @param int    $bytes Maximum additional bytes.
	 * @throws \RuntimeException Unavailable/insufficient free space.
	 */
	public static function space( string $directory, int $bytes ): void {
		if ( ! Storage::local_path( $directory ) || ! is_dir( $directory ) ) {
			throw new \RuntimeException( 'file_recovery_storage_unavailable' );
		}
		$free = disk_free_space( $directory ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions -- Advisory local allocation check; stream failures remain recoverable through durable journals.
		if ( false === $free || $free < $bytes + 16777216 ) {
			throw new \RuntimeException( 'file_recovery_space_required' );
		}
	}
}
