<?php
/**
 * Private database logger (PSR-3 style levels).
 *
 * Log lines are stored in the plugin's own database table, so there are no log files and no
 * public URLs. Log files written by versions up to 1.0.8 (wp-content/uploads/{slug}-logs/) are
 * imported into the table once and then deleted, together with their folder.
 *
 * @package Flowvia\AutoPrintPackingSlips
 */

namespace Flowvia\AutoPrintPackingSlips\Framework;

defined( 'ABSPATH' ) || exit;

final class Logger {

	public const LEVELS = array(
		'debug'     => 100,
		'info'      => 200,
		'notice'    => 250,
		'warning'   => 300,
		'error'     => 400,
		'critical'  => 500,
		'alert'     => 550,
		'emergency' => 600,
	);

	private string $min_level;

	private bool $storage_ready = false;

	public function __construct( private string $slug, private string $hook_prefix, ?string $min_level = null ) {
		$debug           = defined( 'WP_DEBUG' ) && WP_DEBUG;
		$this->min_level = $min_level ?? ( $debug ? 'debug' : 'info' );
	}

	public function debug( string $message, array $context = array() ): void {
		$this->log( 'debug', $message, $context );
	}

	public function info( string $message, array $context = array() ): void {
		$this->log( 'info', $message, $context );
	}

	public function notice( string $message, array $context = array() ): void {
		$this->log( 'notice', $message, $context );
	}

	public function warning( string $message, array $context = array() ): void {
		$this->log( 'warning', $message, $context );
	}

	public function error( string $message, array $context = array() ): void {
		$this->log( 'error', $message, $context );
	}

	public function critical( string $message, array $context = array() ): void {
		$this->log( 'critical', $message, $context );
	}

	/**
	 * @param array<string, mixed> $context Placeholders {key} are interpolated; an "exception" key is expanded.
	 */
	public function log( string $level, string $message, array $context = array() ): void {
		$level = isset( self::LEVELS[ $level ] ) ? $level : 'info';
		if ( self::LEVELS[ $level ] < self::LEVELS[ $this->min_level ] ) {
			return;
		}

		$line = sprintf(
			'%s %s %s',
			gmdate( 'Y-m-d\TH:i:s\Z' ),
			strtoupper( $level ),
			self::interpolate( $message, $context )
		);

		$this->store( $line, gmdate( 'Y-m-d H:i:s' ) );

		/**
		 * Fires after a log entry is written (e.g. to forward errors to Slack/e-mail).
		 */
		do_action( 'flowvia_auto_print_packing_slips_log', $level, $message, $context );
	}

	/**
	 * Replace {placeholders} and append the remaining context as JSON.
	 */
	public static function interpolate( string $message, array $context ): string {
		$extra = array();

		if ( isset( $context['exception'] ) && $context['exception'] instanceof \Throwable ) {
			$e                    = $context['exception'];
			$context['exception'] = sprintf( '%s: %s in %s:%d', get_class( $e ), $e->getMessage(), $e->getFile(), $e->getLine() );
		}

		foreach ( $context as $key => $value ) {
			$placeholder = '{' . $key . '}';
			if ( str_contains( $message, $placeholder ) && ( is_scalar( $value ) || $value instanceof \Stringable || null === $value ) ) {
				$message = str_replace( $placeholder, (string) $value, $message );
			} else {
				$extra[ $key ] = $value;
			}
		}

		if ( $extra ) {
			$message .= ' ' . wp_json_encode( $extra, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE );
		}

		return $message;
	}

	/** The private log table: wp_{prefix}_logs. */
	public function table(): string {
		global $wpdb;
		return $wpdb->prefix . $this->hook_prefix . '_logs';
	}

	/** True once the log table exists (it is created by the 1.0.9 migration). */
	private function ready(): bool {
		global $wpdb;
		if ( ! $this->storage_ready ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- The table may still be created during activation or an update.
			$this->storage_ready = $this->table() === $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $this->table() ) ) );
		}
		return $this->storage_ready;
	}

	/**
	 * Adds one line. $key makes imports of old log files safe to repeat.
	 */
	public function store( string $line, string $created, ?string $key = null ): bool {
		global $wpdb;
		if ( ! $this->ready() ) {
			return false;
		}
		if ( null !== $key ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Import into the plugin's private log table; the unique key skips lines already imported.
			return false !== $wpdb->query( $wpdb->prepare( 'INSERT IGNORE INTO %i (created_at, message, entry_key) VALUES (%s, %s, %s)', $this->table(), $created, $line, $key ) );
		}
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Append-only private log table; nothing to cache.
		return false !== $wpdb->insert(
			$this->table(),
			array(
				'created_at' => $created,
				'message'    => $line,
			),
			array( '%s', '%s' )
		);
	}

	/** @return string[] Days with log lines, newest first, as "YYYY-MM-DD.log" names for the Logs screen and download. */
	public function days(): array {
		global $wpdb;
		if ( ! $this->ready() ) {
			return array();
		}
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Admin-only read of the private log table; must be current.
		$days = $wpdb->get_col( $wpdb->prepare( 'SELECT DISTINCT DATE(created_at) AS day FROM %i ORDER BY day DESC', $this->table() ) );
		return array_map( static fn( $day ) => $day . '.log', $days ?: array() );
	}

	/**
	 * Lines of one day. With $limit, the newest $limit lines, newest first; without, all lines, oldest first.
	 *
	 * @return string[]
	 */
	public function read( string $day, int $limit = 0 ): array {
		global $wpdb;
		if ( ! $this->ready() || ! preg_match( '/^\d{4}-\d{2}-\d{2}\.log$/D', $day ) ) {
			return array();
		}
		$date  = substr( $day, 0, 10 );
		$start = $date . ' 00:00:00';
		$end   = $date . ' 23:59:59';
		// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Admin-only read of the private log table; must be current.
		$lines = $limit > 0
			? $wpdb->get_col( $wpdb->prepare( 'SELECT message FROM %i WHERE created_at BETWEEN %s AND %s ORDER BY id DESC LIMIT %d', $this->table(), $start, $end, $limit ) )
			: $wpdb->get_col( $wpdb->prepare( 'SELECT message FROM %i WHERE created_at BETWEEN %s AND %s ORDER BY id ASC', $this->table(), $start, $end ) );
		// phpcs:enable
		return $lines ?: array();
	}

	/** Delete log lines older than $days. */
	public function cleanup( int $days = 30 ): int {
		global $wpdb;
		if ( ! $this->ready() ) {
			return 0;
		}
		$before = gmdate( 'Y-m-d H:i:s', time() - max( 1, $days ) * DAY_IN_SECONDS );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Configured log retention.
		return (int) $wpdb->query( $wpdb->prepare( 'DELETE FROM %i WHERE created_at < %s', $this->table(), $before ) );
	}

	/** Delete every log line, and any old log folder left by version 1.0.8 or earlier. */
	public function delete_all(): void {
		global $wpdb;
		if ( $this->ready() ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Delete all logs (admin action or data removal on uninstall).
			$wpdb->query( $wpdb->prepare( 'DELETE FROM %i', $this->table() ) );
		}
		$this->remove_legacy_folder( true );
	}

	/** The folder that versions up to 1.0.8 wrote log files to. */
	private function legacy_directory(): string {
		$uploads = wp_upload_dir( null, false );
		return trailingslashit( $uploads['basedir'] ) . $this->slug . '-logs';
	}

	/**
	 * Imports the log files of versions up to 1.0.8 into the table, then deletes each imported file
	 * and the folder. Lines already imported are skipped, so it is safe to run again.
	 *
	 * @return bool True when no legacy log file is left.
	 */
	public function import_legacy_files(): bool {
		$dir = $this->legacy_directory();
		if ( ! is_dir( $dir ) || is_link( $dir ) ) {
			return true;
		}
		if ( ! $this->ready() ) {
			return false;
		}

		$complete = true;
		$files    = array_merge( glob( $dir . '/*.log.php' ) ?: array(), glob( $dir . '/*.log' ) ?: array() );
		foreach ( $files as $file ) {
			if ( is_link( $file ) || ! is_readable( $file ) ) {
				$complete = false;
				continue;
			}
			$lines = file( $file, FILE_IGNORE_NEW_LINES ) ?: array();
			$ok    = true;
			foreach ( $lines as $index => $line ) {
				$line = rtrim( $line, "\r" );
				// Only real log lines start with a timestamp; the first line of the old files does not.
				if ( ! preg_match( '/^(\d{4}-\d{2}-\d{2})T(\d{2}:\d{2}:\d{2})Z /', $line, $m ) ) {
					continue;
				}
				$created = $m[1] . ' ' . $m[2];
				if ( ! $this->store( $line, $created, hash( 'sha256', basename( $file ) . '/' . $index . '/' . $line ) ) ) {
					$ok = false;
					break;
				}
			}
			if ( $ok ) {
				wp_delete_file( $file );
			}
			if ( file_exists( $file ) ) {
				$complete = false;
			}
		}

		$this->remove_legacy_folder( false );
		return $complete;
	}

	/**
	 * Removes the old log folder. Without $everything, only when nothing but its .htaccess and
	 * index.php placeholders is left.
	 */
	private function remove_legacy_folder( bool $everything ): void {
		$dir = $this->legacy_directory();
		if ( ! is_dir( $dir ) || is_link( $dir ) ) {
			return;
		}
		$entries = array_values( array_diff( scandir( $dir ) ?: array(), array( '.', '..' ) ) );
		if ( ! $everything && array_diff( $entries, array( '.htaccess', 'index.php', 'web.config' ) ) ) {
			return;
		}
		foreach ( $entries as $entry ) {
			$path = $dir . '/' . $entry;
			if ( is_file( $path ) && ! is_link( $path ) ) {
				wp_delete_file( $path );
			}
		}
		if ( ! array_diff( scandir( $dir ) ?: array(), array( '.', '..' ) ) ) {
			rmdir( $dir ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_rmdir -- Removes the plugin's own empty legacy log folder.
		}
	}
}
