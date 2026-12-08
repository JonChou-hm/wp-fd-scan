<?php
defined( 'ABSPATH' ) || exit;

/**
 * Cache statistics and activity log.
 */
class Cyclone_Stats {

	const LOG_OPTION   = 'cyclone_static_log';
	const LOG_MAX      = 100;
	const STATS_TRANSIENT = 'cyclone_static_stats';

	public static function get_stats(): array {
		$cached = get_transient( self::STATS_TRANSIENT );
		if ( $cached !== false ) {
			return $cached;
		}

		$cache_dir = Cyclone_Options::get_cache_dir();
		$stats     = [
			'total_files' => 0,
			'total_bytes' => 0,
			'oldest_mtime'=> 0,
			'newest_mtime'=> 0,
		];

		if ( ! is_dir( $cache_dir ) ) {
			return $stats;
		}

		$iterator = new RecursiveIteratorIterator(
			new RecursiveDirectoryIterator( $cache_dir, FilesystemIterator::SKIP_DOTS )
		);

		foreach ( $iterator as $file ) {
			if ( $file->isFile() && $file->getFilename() === 'index.html' ) {
				$mtime = $file->getMTime();
				$stats['total_files']++;
				$stats['total_bytes'] += $file->getSize();
				if ( $stats['oldest_mtime'] === 0 || $mtime < $stats['oldest_mtime'] ) {
					$stats['oldest_mtime'] = $mtime;
				}
				if ( $mtime > $stats['newest_mtime'] ) {
					$stats['newest_mtime'] = $mtime;
				}
			}
		}

		set_transient( self::STATS_TRANSIENT, $stats, 60 );
		return $stats;
	}

	public static function bust_stats_cache(): void {
		delete_transient( self::STATS_TRANSIENT );
	}

	/**
	 * Return free and total disk space for the cache partition.
	 */
	public static function get_disk_info(): array {
		$cache_dir   = Cyclone_Options::get_cache_dir();
		$target      = is_dir( $cache_dir ) ? $cache_dir : dirname( $cache_dir );
		$free_bytes  = @disk_free_space( $target );
		$total_bytes = @disk_total_space( $target );
		return [
			'free_bytes'  => $free_bytes  !== false ? (int) $free_bytes  : null,
			'total_bytes' => $total_bytes !== false ? (int) $total_bytes : null,
		];
	}

	/**
	 * Log a generation event.
	 */
	public static function log( string $url, bool $success, string $message = '' ): void {
		$log   = (array) get_option( self::LOG_OPTION, [] );
		$entry = [
			'time'    => time(),
			'url'     => $url,
			'success' => $success,
			'message' => $message,
		];

		array_unshift( $log, $entry );

		if ( count( $log ) > self::LOG_MAX ) {
			$log = array_slice( $log, 0, self::LOG_MAX );
		}

		update_option( self::LOG_OPTION, $log );
		self::bust_stats_cache();
	}

	public static function get_log( int $limit = 20 ): array {
		$log = (array) get_option( self::LOG_OPTION, [] );
		return array_slice( $log, 0, $limit );
	}

	public static function clear_log(): void {
		delete_option( self::LOG_OPTION );
	}

	public static function format_bytes( int $bytes ): string {
		if ( $bytes >= 1073741824 ) {
			/* translators: %s: file size in gigabytes */
			return sprintf( __( '%s GB', 'cyclone-static' ), round( $bytes / 1073741824, 2 ) );
		}
		if ( $bytes >= 1048576 ) {
			/* translators: %s: file size in megabytes */
			return sprintf( __( '%s MB', 'cyclone-static' ), round( $bytes / 1048576, 1 ) );
		}
		if ( $bytes >= 1024 ) {
			/* translators: %s: file size in kilobytes */
			return sprintf( __( '%s KB', 'cyclone-static' ), round( $bytes / 1024, 1 ) );
		}
		/* translators: %s: file size in bytes */
		return sprintf( __( '%s B', 'cyclone-static' ), $bytes );
	}
}
