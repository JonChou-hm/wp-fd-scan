<?php
defined( 'ABSPATH' ) || exit;

/**
 * Walks core/plugin/theme files in batches and diffs them against the
 * trusted baseline in Pivofim_Database. Called from Pivofim_Cron; no hooks of its own.
 *
 * Baseline trust rule: wp_pivofim_files is only ever written to by
 * seed_baseline() (initial build) and accept_current_state() (explicit
 * accept, called by update-tracker or admin actions). A routine diff never
 * overwrites file_hash — it only records an event and, if the file is still
 * on disk, touches last_scan_cycle so the file isn't mistaken for deleted.
 */
class Pivofim_Scanner {

	/**
	 * Marks "a batch genuinely ran very recently" -- refreshed at the start
	 * of every baseline/scan batch, cron-triggered or manual alike. It drives
	 * the "Scan now" button's server-rendered disabled state on a fresh page
	 * load (Pivofim_Admin::render_dashboard_page()): a second tab opened while
	 * a scan is actively mid-flight in the first renders the button disabled
	 * and says a scan is running, instead of inviting a second click. This is
	 * technical protection against a parallel scan, not a limit -- the
	 * server-side mutex (Pivofim_Cron::LOCK_KEY) is what actually prevents
	 * two batches from running at once.
	 *
	 * TTL is comfortably above MAX_BATCH_SECONDS plus request/network
	 * overhead, so a live loop's gap between batches never lapses it, but
	 * short enough that a genuinely closed tab reads as "abandoned" within
	 * roughly a batch or two, not hours.
	 */
	const HEARTBEAT_TRANSIENT = 'pivofim_scan_heartbeat';
	const HEARTBEAT_TTL       = 90;

	public static function refresh_heartbeat() {
		set_transient( self::HEARTBEAT_TRANSIENT, 1, self::HEARTBEAT_TTL );
	}

	public static function is_scan_in_progress() {
		return (bool) get_transient( self::HEARTBEAT_TRANSIENT );
	}

	/**
	 * Diagnostic line for the PHP error log, written only when the site has
	 * both WP_DEBUG and WP_DEBUG_LOG turned on -- never on a production site
	 * that hasn't opted in to debug logging.
	 */
	private static function log_debug( $message ) {
		if ( defined( 'WP_DEBUG' ) && WP_DEBUG && defined( 'WP_DEBUG_LOG' ) && WP_DEBUG_LOG ) {
			// phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log -- sole error_log() call, reached only when WP_DEBUG && WP_DEBUG_LOG are both enabled.
			error_log( $message );
		}
	}

	/**
	 * Soft per-batch time budget, independent of and in addition to
	 * batch_size's file-count cap. Per-file I/O cost isn't something this
	 * plugin controls or can predict (network-attached storage, an
	 * on-access scanner intercepting reads, a slow disk...), so a fixed
	 * file count alone can't guarantee a batch finishes before a host's
	 * max_execution_time. 20s leaves comfortable headroom under the common
	 * 30s shared-hosting default while still being long enough that a
	 * healthy host isn't cut short after only a handful of files.
	 */
	const MAX_BATCH_SECONDS = 20;

	/**
	 * Re-walks the filesystem on every batch instead of caching the file
	 * list between ticks. Simpler and avoids persisting a large blob across
	 * requests; the cost is dominated by I/O/hashing anyway, not the walk.
	 */
	private static function get_target_files() {
		$patterns = self::get_excluded_patterns();
		$files    = array();

		self::add_core_files( $patterns, $files );

		// Drop-ins (advanced-cache.php, object-cache.php, db.php...) live directly in wp-content.
		foreach ( (array) glob( Pivofim_Paths::dir( 'content' ) . '/*.php' ) as $absolute_path ) {
			self::maybe_add_file( $absolute_path, $patterns, $files );
		}

		self::walk_directory( Pivofim_Paths::dir( 'plugins' ), $patterns, $files );
		self::walk_directory( Pivofim_Paths::dir( 'mu-plugins' ), $patterns, $files );
		self::walk_directory( Pivofim_Paths::dir( 'themes' ), $patterns, $files );

		sort( $files );

		return $files;
	}

	/**
	 * Core: the root *.php files plus wp-admin/ and wp-includes/. Shared by the
	 * full scan and by refresh_source( 'core' ) so the two can never disagree
	 * about what "core" is.
	 */
	private static function add_core_files( array $patterns, array &$files ) {
		$core = Pivofim_Paths::dir( 'core' );

		foreach ( (array) glob( $core . '/*.php' ) as $absolute_path ) {
			self::maybe_add_file( $absolute_path, $patterns, $files );
		}

		self::walk_directory( $core . '/wp-admin', $patterns, $files );
		self::walk_directory( $core . '/' . WPINC, $patterns, $files );
	}

	private static function walk_directory( $absolute_dir, array $patterns, array &$files ) {
		if ( ! is_dir( $absolute_dir ) ) {
			return;
		}

		/*
		 * A folder PHP may not open (permissions, another owner), a symlink that open_basedir does
		 * not let PHP examine, and dangling or looping symlinks must not end the scan: they are
		 * skipped. While the walk runs, only PHP's open_basedir notices are muted; every other
		 * warning still reaches the normal error handling.
		 */
		// phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_set_error_handler -- Scoped to this walk and restored in the finally block below; it only mutes PHP's open_basedir notices.
		set_error_handler(
			static function ( $errno, $message ) {
				return false !== strpos( $message, 'open_basedir restriction in effect' );
			},
			E_WARNING
		);

		try {
			$iterator = new RecursiveIteratorIterator(
				new RecursiveDirectoryIterator( $absolute_dir, FilesystemIterator::SKIP_DOTS ),
				RecursiveIteratorIterator::LEAVES_ONLY,
				RecursiveIteratorIterator::CATCH_GET_CHILD
			);

			foreach ( $iterator as $file_info ) {
				try {
					if ( $file_info->isFile() ) {
						self::maybe_add_file( $file_info->getPathname(), $patterns, $files );
					}
				} catch ( RuntimeException $e ) {
					continue;
				}
			}
		} catch ( UnexpectedValueException $e ) {
			self::log_debug( sprintf( 'P-ivo File Integrity Monitor: could not read %s (skipped).', $absolute_dir ) );
		} finally {
			restore_error_handler();
		}
	}

	private static function maybe_add_file( $absolute_path, array $patterns, array &$files ) {
		$relative_path = self::to_relative_path( $absolute_path );

		if ( '' !== $relative_path && ! self::is_excluded( $relative_path, $patterns ) ) {
			$files[] = $relative_path;
		}
	}

	private static function to_relative_path( $absolute_path ) {
		return Pivofim_Paths::to_relative( $absolute_path );
	}

	private static function is_excluded( $relative_path, array $patterns ) {
		foreach ( $patterns as $pattern ) {
			$pattern = trim( $pattern );

			if ( '' !== $pattern && false !== strpos( $relative_path, $pattern ) ) {
				return true;
			}
		}

		return false;
	}

	private static function get_excluded_patterns() {
		$settings = get_option( 'pivofim_settings', array() );

		return isset( $settings['excluded_paths'] ) && is_array( $settings['excluded_paths'] )
			? $settings['excluded_paths']
			: array();
	}

	private static function get_batch_size() {
		$settings = get_option( 'pivofim_settings', array() );
		$size     = isset( $settings['batch_size'] ) ? (int) $settings['batch_size'] : 500;

		return $size > 0 ? $size : 500;
	}

	private static function classify( $relative_path ) {
		if ( 0 === strpos( $relative_path, 'wp-content/plugins/' ) ) {
			$parts = explode( '/', substr( $relative_path, strlen( 'wp-content/plugins/' ) ) );
			return array( 'plugin', isset( $parts[0] ) ? $parts[0] : '' );
		}

		if ( 0 === strpos( $relative_path, 'wp-content/mu-plugins/' ) ) {
			$parts = explode( '/', substr( $relative_path, strlen( 'wp-content/mu-plugins/' ) ) );
			return array( 'mu-plugin', isset( $parts[0] ) ? $parts[0] : '' );
		}

		if ( 0 === strpos( $relative_path, 'wp-content/themes/' ) ) {
			$parts = explode( '/', substr( $relative_path, strlen( 'wp-content/themes/' ) ) );
			return array( 'theme', isset( $parts[0] ) ? $parts[0] : '' );
		}

		if ( 0 === strpos( $relative_path, 'wp-content/' ) ) {
			return array( 'dropin', '' );
		}

		return array( 'core', '' );
	}

	/**
	 * Builds the baseline in chunks. Returns an array with 'complete' (true
	 * once a full pass over get_target_files() has been processed), plus
	 * 'processed' (the offset after this batch) and 'total' (files in this
	 * pass) -- both already computed for the 'complete' decision below, just
	 * exposed so a caller (the "Scan now" AJAX response) can render real
	 * progress instead of these numbers staying internal.
	 *
	 * Stops early once MAX_BATCH_SECONDS has elapsed, persisting the offset
	 * at exactly the file it stopped on -- the same resume mechanism as
	 * stopping at batch_size, just triggered by the clock instead of a
	 * count when per-file I/O is slower than expected. $processed (not
	 * count($batch)) is what advances the offset, so a time-cut batch never
	 * skips the files it didn't get to -- and 'processed' in the return
	 * value is exactly that same running offset, accurate whether this
	 * batch stopped on time, on batch_size, or finished the whole pass.
	 */
	public static function run_baseline_batch() {
		self::refresh_heartbeat();

		$files  = self::get_target_files();
		$total  = count( $files );
		$offset = (int) get_option( 'pivofim_scan_offset', 0 );
		$batch  = array_slice( $files, $offset, self::get_batch_size() );

		$started   = microtime( true );
		$processed = 0;

		foreach ( $batch as $relative_path ) {
			self::seed_baseline( $relative_path );
			$processed++;

			if ( microtime( true ) - $started >= self::MAX_BATCH_SECONDS ) {
				break;
			}
		}

		$new_offset = $offset + $processed;
		$batch_done = $processed === count( $batch );
		$complete   = $batch_done && ( empty( $batch ) || $new_offset >= $total );

		if ( $complete ) {
			delete_option( 'pivofim_scan_offset' );
			delete_transient( self::HEARTBEAT_TRANSIENT );
		} else {
			update_option( 'pivofim_scan_offset', $new_offset );
		}

		return array(
			'complete'  => $complete,
			'processed' => $new_offset,
			'total'     => $total,
		);
	}

	/**
	 * Diffs one batch of files against the baseline. Returns an array with
	 * 'complete' (true once a full pass has completed, at which point stale
	 * baseline rows -- files that existed last pass but weren't seen this
	 * pass -- are reported as deletions and the cycle counter advances),
	 * plus 'processed' (offset after this batch) and 'total' (files in this
	 * cycle) -- both already computed for the 'complete'/$cycle_done
	 * decision below, just exposed for the caller to render real progress.
	 *
	 * Stops early once MAX_BATCH_SECONDS has elapsed, the same time-boxing
	 * as run_baseline_batch() -- see that method's docblock. $cycle_done
	 * requires $processed to have consumed the *entire* $batch, not just
	 * reached the end of the file list: a time cutoff mid-batch must never
	 * be mistaken for "this was the last, shorter-than-batch_size batch of
	 * the cycle" (that legitimate case is empty($batch) or $new_offset >=
	 * $total, but only once nothing in this batch was left unprocessed).
	 * Getting this wrong would call finish_cycle() -- which reports every
	 * baseline row not touched THIS cycle as deleted -- while files this
	 * same batch simply hadn't reached yet still exist on disk. The
	 * returned 'processed' is that same $new_offset either way, so it's
	 * accurate regardless of which of those cutoffs (if any) applied.
	 */
	public static function run_scan_batch() {
		self::refresh_heartbeat();

		$files  = self::get_target_files();
		$total  = count( $files );
		$offset = (int) get_option( 'pivofim_scan_offset', 0 );
		$cycle  = (int) get_option( 'pivofim_scan_cycle', 1 );
		$batch  = array_slice( $files, $offset, self::get_batch_size() );

		/*
		 * Recorded whenever a fresh cycle starts, regardless of trigger (cron
		 * or manual); Pivofim_Notifier reads it to tell a cooldown started by
		 * this same cycle apart from an older one.
		 */
		if ( 0 === $offset ) {
			update_option( Pivofim_Cron::LAST_SCAN_STARTED_OPTION, time() );
		}

		$started   = microtime( true );
		$processed = 0;

		foreach ( $batch as $relative_path ) {
			self::diff_file( $relative_path, $cycle );
			$processed++;

			if ( microtime( true ) - $started >= self::MAX_BATCH_SECONDS ) {
				break;
			}
		}

		$new_offset = $offset + $processed;
		$batch_done = $processed === count( $batch );
		$cycle_done = $batch_done && ( empty( $batch ) || $new_offset >= $total );

		if ( $cycle_done ) {
			self::finish_cycle( $cycle );
			delete_option( 'pivofim_scan_offset' );
			update_option( 'pivofim_scan_cycle', $cycle + 1 );
			delete_transient( self::HEARTBEAT_TRANSIENT );
			// Whoever finished the cycle (an automatic step or "Scan now"),
			// no further automatic step is needed.
			wp_clear_scheduled_hook( Pivofim_Cron::SCAN_CONTINUE_HOOK );
		} else {
			update_option( 'pivofim_scan_offset', $new_offset );
		}

		if ( class_exists( 'Pivofim_Notifier' ) ) {
			Pivofim_Notifier::maybe_send( $cycle_done );
		}

		return array(
			'complete'  => $cycle_done,
			'processed' => $new_offset,
			'total'     => $total,
		);
	}

	/**
	 * Guards every Pivofim_Paths::to_absolute() call in this class. Paths from
	 * get_target_files() are always filesystem-derived and inherently safe,
	 * but accept_current_state() can also be reached with a path sourced
	 * from outside the scan (a stored event row, an external API response)
	 * or, in principle, any future caller — so this is enforced at the
	 * chokepoint, not just trusted at the call site.
	 */
	public static function is_safe_relative_path( $relative_path ) {
		if ( ! is_string( $relative_path ) || '' === $relative_path ) {
			return false;
		}

		if ( false !== strpos( $relative_path, '..' ) ) {
			return false;
		}

		// Reject absolute paths: unix leading slash, Windows drive letter, UNC.
		return 1 !== preg_match( '#^([a-zA-Z]:[\\\\/]|[\\\\/])#', $relative_path );
	}

	/**
	 * SHA-256 of a file, or false when PHP may not read it. A file that is not readable (permissions)
	 * is checked first, so it is skipped without a PHP warning; a read that fails for any other
	 * reason still raises its warning. Callers already treat false as "could not hash".
	 */
	private static function hash_readable( $absolute_path ) {
		return is_readable( $absolute_path ) ? hash_file( 'sha256', $absolute_path ) : false;
	}

	private static function seed_baseline( $relative_path ) {
		if ( ! self::is_safe_relative_path( $relative_path ) ) {
			return;
		}

		$absolute_path = Pivofim_Paths::to_absolute( $relative_path );

		if ( ! is_file( $absolute_path ) ) {
			return;
		}

		$hash = self::hash_readable( $absolute_path );

		if ( false === $hash ) {
			// A transient read failure (locked by another process, a
			// permissions hiccup, etc.) must never seed a corrupt/empty
			// baseline hash -- skip this file for this pass. It's picked up
			// as a normal 'added' file on the next routine scan once it's
			// readable again, rather than baselined with bad data now.
			self::log_debug( sprintf( 'P-ivo File Integrity Monitor: could not hash %s while building the baseline (skipped this pass).', $relative_path ) );
			return;
		}

		list( $source_type, $source_slug ) = self::classify( $relative_path );

		Pivofim_Database::upsert_file(
			array(
				'file_path'       => $relative_path,
				'file_hash'       => $hash,
				'file_size'       => filesize( $absolute_path ),
				'file_mtime'      => filemtime( $absolute_path ),
				'source_type'     => $source_type,
				'source_slug'     => $source_slug,
				'last_scan_cycle' => 0,
			)
		);
	}

	private static function diff_file( $relative_path, $cycle ) {
		if ( ! self::is_safe_relative_path( $relative_path ) ) {
			return;
		}

		$absolute_path = Pivofim_Paths::to_absolute( $relative_path );

		if ( ! is_file( $absolute_path ) ) {
			return;
		}

		$hash = self::hash_readable( $absolute_path );

		if ( false === $hash ) {
			// Same transient-read-failure guard as seed_baseline(): never
			// report this as a content change. touch_scan_cycle() still
			// runs so the file isn't mistaken for deleted this cycle -- the
			// real diff is simply retried on the next scan.
			Pivofim_Database::touch_scan_cycle( $relative_path, $cycle );
			self::log_debug( sprintf( 'P-ivo File Integrity Monitor: could not hash %s during scan (skipped this cycle).', $relative_path ) );
			return;
		}

		$existing = Pivofim_Database::get_file( $relative_path );

		if ( ! $existing ) {
			self::record_change( $relative_path, 'added', '', $hash );
			return;
		}

		Pivofim_Database::touch_scan_cycle( $relative_path, $cycle );

		if ( $existing->file_hash !== $hash ) {
			self::record_change( $relative_path, 'modified', $existing->file_hash, $hash );
		}
	}

	private static function finish_cycle( $cycle ) {
		$stale    = Pivofim_Database::get_stale_files( $cycle );
		$listings = array();
		$kept     = 0;
		$first    = '';

		foreach ( $stale as $row ) {
			// Not seen is not the same as gone: a file the walk could not reach keeps its baseline
			// row and raises no event.
			if ( self::is_unverifiable( $row->file_path, $listings ) ) {
				Pivofim_Database::touch_scan_cycle( $row->file_path, $cycle );
				++$kept;
				$first = '' === $first ? $row->file_path : $first;
				continue;
			}

			self::record_change( $row->file_path, 'deleted', $row->file_hash, '' );
			Pivofim_Database::delete_file( $row->file_path );
		}

		if ( $kept > 0 ) {
			self::log_debug( sprintf( 'P-ivo File Integrity Monitor: %1$d baseline file(s) could not be checked this cycle because PHP cannot read their folder (first: %2$s); they were left as they are.', $kept, $first ) );
		}
	}

	/**
	 * Whether a baseline file that is missing from the walk may still exist: the nearest existing
	 * folder above it cannot be read or entered by this process, or open_basedir is on and the
	 * name is still listed in its folder (a symlink that open_basedir does not let PHP examine).
	 * With open_basedir off, a folder that can be read and does not hold the file means the file is
	 * gone, as before (a dangling symlink is reported like any other deletion).
	 *
	 * @param string $relative_path Baseline key of the file.
	 * @param array  $listings      Folder listings already read in this pass (by reference).
	 */
	private static function is_unverifiable( $relative_path, array &$listings ) {
		if ( ! self::is_safe_relative_path( $relative_path ) ) {
			return false;
		}

		$absolute = Pivofim_Paths::to_absolute( $relative_path );
		$dir      = dirname( $absolute );

		for ( $level = 0; $level < 64; $level++ ) {
			if ( is_dir( $dir ) ) {
				// is_executable() says nothing about a folder on Windows (it only looks at file extensions),
				// so the "enter" permission is checked on other systems only.
				if ( ! is_readable( $dir ) || ( '\\' !== DIRECTORY_SEPARATOR && ! is_executable( $dir ) ) ) {
					return true;
				}

				if ( '' === (string) ini_get( 'open_basedir' ) ) {
					return false;
				}

				if ( ! isset( $listings[ $dir ] ) ) {
					$listings[ $dir ] = (array) scandir( $dir );
				}

				return in_array( basename( $absolute ), $listings[ $dir ], true );
			}

			$parent = dirname( $dir );

			if ( $parent === $dir ) {
				return false;
			}

			$dir = $parent;
		}

		return false;
	}

	private static function record_change( $relative_path, $change_type, $old_hash, $new_hash ) {
		$latest = Pivofim_Database::get_latest_event( $relative_path, 'baseline' );

		if ( $latest && $latest->change_type === $change_type && $latest->new_hash === $new_hash ) {
			return;
		}

		Pivofim_Database::insert_event(
			array(
				'file_path'        => $relative_path,
				'change_type'      => $change_type,
				'detection_source' => 'baseline',
				'old_hash'         => $old_hash,
				'new_hash'         => $new_hash,
			)
		);
	}

	/**
	 * Refreshes the baseline for an entire plugin/theme/core scope after a
	 * legitimate WP update — accepts every file currently on disk under that
	 * scope, and removes baseline rows for files the update deleted so they
	 * aren't later reported as "deleted" by the routine scan.
	 */
	public static function refresh_source( $source_type, $source_slug = '' ) {
		$current_paths = self::get_source_files( $source_type, $source_slug );

		foreach ( $current_paths as $relative_path ) {
			self::accept_current_state( $relative_path );
		}

		$current_set = array_flip( $current_paths );

		foreach ( Pivofim_Database::get_files_by_source( $source_type, $source_slug ) as $row ) {
			if ( ! isset( $current_set[ $row->file_path ] ) ) {
				Pivofim_Database::delete_file( $row->file_path );
			}
		}
	}

	private static function get_source_files( $source_type, $source_slug ) {
		if ( '' !== $source_slug && ! self::is_safe_relative_path( $source_slug ) ) {
			return array();
		}

		$patterns = self::get_excluded_patterns();
		$files    = array();

		switch ( $source_type ) {
			case 'plugin':
				self::walk_directory( Pivofim_Paths::dir( 'plugins' ) . '/' . $source_slug, $patterns, $files );
				break;

			case 'mu-plugin':
				self::walk_directory( Pivofim_Paths::dir( 'mu-plugins' ) . '/' . $source_slug, $patterns, $files );
				break;

			case 'theme':
				self::walk_directory( Pivofim_Paths::dir( 'themes' ) . '/' . $source_slug, $patterns, $files );
				break;

			case 'core':
				self::add_core_files( $patterns, $files );
				break;
		}

		sort( $files );

		return $files;
	}

	/**
	 * Explicitly trusts the file's current on-disk state as the new
	 * baseline. Used by refresh_source() and the future admin "accept as
	 * correct" action — never called from the routine diff path.
	 */
	public static function accept_current_state( $relative_path ) {
		if ( ! self::is_safe_relative_path( $relative_path ) ) {
			return false;
		}

		$absolute_path = Pivofim_Paths::to_absolute( $relative_path );

		if ( ! is_file( $absolute_path ) ) {
			return Pivofim_Database::delete_file( $relative_path );
		}

		$hash = self::hash_readable( $absolute_path );

		if ( false === $hash ) {
			// Same transient-read-failure guard as seed_baseline()/
			// diff_file(): never trust a corrupt/empty hash into the
			// baseline. Report failure so the caller (an admin's explicit
			// "Accept as correct" click, or a post-update baseline refresh)
			// knows nothing was actually accepted for this file.
			self::log_debug( sprintf( 'P-ivo File Integrity Monitor: could not hash %s while accepting its current state (skipped).', $relative_path ) );
			return false;
		}

		list( $source_type, $source_slug ) = self::classify( $relative_path );
		$cycle = (int) get_option( 'pivofim_scan_cycle', 1 );

		return Pivofim_Database::upsert_file(
			array(
				'file_path'       => $relative_path,
				'file_hash'       => $hash,
				'file_size'       => filesize( $absolute_path ),
				'file_mtime'      => filemtime( $absolute_path ),
				'source_type'     => $source_type,
				'source_slug'     => $source_slug,
				'last_scan_cycle' => $cycle,
			)
		);
	}
}
