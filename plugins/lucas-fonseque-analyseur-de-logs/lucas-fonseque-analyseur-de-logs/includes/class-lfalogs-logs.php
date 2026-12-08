<?php
/**
 * Server logs of the hosting account (cPanel: ~/access-logs for the day, ~/logs for the monthly archives):
 * detection, and sending with the protocol of the dashboard's push.php script.
 * Only the access log of this site is read; nothing is written outside the WordPress options.
 *
 * @package AnalyseurDeLogs
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Log reader and sender.
 */
class LFALOGS_Logs {

	/** Size of an archive piece (bytes, before base64). */
	const CHUNK = 3000000;
	/** Bytes of the day's log read per round. */
	const LIVE_CHUNK = 4000000;

	/**
	 * Host of the site, without www.
	 *
	 * @return string
	 */
	public static function host() {
		$host = strtolower( (string) wp_parse_url( home_url(), PHP_URL_HOST ) );
		return 0 === strpos( $host, 'www.' ) ? substr( $host, 4 ) : $host;
	}

	/**
	 * Folder that holds the access-logs folder, when it is set by hand. Order: the LFALOGS_LOG_HOME constant
	 * (wp-config.php), then the lfalogs_log_home filter, then the setting of the plugin page.
	 *
	 * @param string $source Where it comes from: constant, filter or setting ('' when nothing is set).
	 * @return string Folder, without trailing slash ('' when nothing is set).
	 */
	public static function configured_home( &$source = '' ) {
		$source = '';
		$path   = '';
		if ( defined( 'LFALOGS_LOG_HOME' ) && '' !== (string) LFALOGS_LOG_HOME ) {
			$source = 'constant';
			$path   = (string) LFALOGS_LOG_HOME;
		} else {
			/**
			 * Folder of the hosting account that holds the access-logs folder.
			 *
			 * @param string $path Folder, empty to let the plugin look for it.
			 */
			$filtered = apply_filters( 'lfalogs_log_home', '' );
			if ( is_string( $filtered ) && '' !== $filtered ) {
				$source = 'filter';
				$path   = $filtered;
			} else {
				$saved = (string) get_option( 'lfalogs_loghome', '' );
				if ( '' !== $saved ) {
					$source = 'setting';
					$path   = $saved;
				}
			}
		}
		return '' === $path ? '' : untrailingslashit( wp_normalize_path( $path ) );
	}

	/**
	 * Possible home folders of the hosting account: the one set by hand, or else the ones found on their own.
	 *
	 * @return string[]
	 */
	public static function homes() {
		$set = self::configured_home();
		if ( '' !== $set ) {
			return array( $set );
		}
		$out = array();
		$env = getenv( 'HOME' );
		if ( $env ) {
			$out[] = untrailingslashit( $env );
		}
		if ( function_exists( 'posix_getpwuid' ) && function_exists( 'posix_geteuid' ) ) {
			$pw = posix_getpwuid( posix_geteuid() );
			if ( is_array( $pw ) && ! empty( $pw['dir'] ) ) {
				$out[] = untrailingslashit( $pw['dir'] );
			}
		}
		// The folders above the site root: the account home is the one that holds the access-logs folder, wherever it is.
		// ABSPATH is the folder of WordPress; when WordPress runs from a sub-folder, the folders above it are walked as well.
		$dir = untrailingslashit( wp_normalize_path( ABSPATH ) );
		for ( $i = 0; $i < 7 && '' !== $dir && '/' !== $dir; $i++ ) {
			if ( self::in_basedir( $dir . '/access-logs' ) ) {
				$out[] = $dir;
			}
			$dir = untrailingslashit( dirname( $dir ) );
		}
		return array_values( array_unique( $out ) );
	}

	/**
	 * Whether a path is inside the folders allowed by open_basedir (when it is set).
	 *
	 * @param string $path Path.
	 * @return bool
	 */
	private static function in_basedir( $path ) {
		$basedir = (string) ini_get( 'open_basedir' );
		if ( '' === $basedir ) {
			return true;
		}
		foreach ( explode( PATH_SEPARATOR, $basedir ) as $allowed ) {
			$allowed = rtrim( $allowed, '/' );
			if ( '' !== $allowed && ( $path === $allowed || 0 === strpos( $path, $allowed . '/' ) ) ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * Whether a log file name is the one of this site (never that of a subdomain).
	 *
	 * @param string $base File name, without folder.
	 * @return bool
	 */
	public static function matches( $base ) {
		$forced = (string) get_option( 'lfalogs_logname', '' );
		if ( '' !== $forced ) {
			return $base === $forced;
		}
		$h = self::host();
		if ( '' === $h ) {
			return false;
		}
		$nodots = str_replace( '.', '', $h ) . '.';
		return $h . '-ssl_log' === $base || 'www.' . $h . '-ssl_log' === $base
			|| ( 0 === strpos( $base, $nodots ) && '-ssl_log' === substr( $base, -8 ) );
	}

	/**
	 * Calls a file function without letting PHP print a warning; keeps the warning to explain the problem.
	 *
	 * @param callable $callback Function.
	 * @param mixed    $arg      Argument.
	 * @param string   $reason   Warning text, if any.
	 * @return mixed
	 */
	private static function quiet( $callback, $arg, &$reason ) {
		error_clear_last();
		$r    = @call_user_func( $callback, $arg ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- open_basedir warnings are caught and explained on the admin page.
		$last = error_get_last();
		if ( $last && '' === $reason ) {
			$reason = (string) $last['message'];
		}
		return $r;
	}

	/**
	 * Looks for the logs of this site.
	 *
	 * @return array status (ok, basedir, nodir, unreadable, nofile), home, live, live_size, live_mtime, archives (month => file), candidates, reason, basedir.
	 */
	public static function detect() {
		$out   = array(
			'status'     => 'nodir',
			'home'       => '',
			'live'       => '',
			'live_size'  => 0,
			'live_mtime' => 0,
			'archives'   => array(),
			'candidates' => array(),
			'reason'     => '',
			'basedir'    => (string) ini_get( 'open_basedir' ),
		);
		$homes = self::homes();
		if ( $homes ) {
			$out['home'] = $homes[0];
		}
		foreach ( $homes as $home ) {
			$dir = $home . '/access-logs';
			if ( ! self::in_basedir( $dir ) ) {
				$out['status'] = 'basedir';
				$out['home']   = $home;
				continue;
			}
			$reason = '';
			if ( ! self::quiet( 'is_dir', $dir, $reason ) ) {
				if ( '' !== $reason ) {
					$out['status'] = 'basedir';
					$out['reason'] = $reason;
					$out['home']   = $home;
				}
				continue;
			}
			$out['home'] = $home;
			$files       = self::quiet( 'glob', $dir . '/*-ssl_log', $reason );
			if ( ! is_array( $files ) || ! self::quiet( 'is_readable', $dir, $reason ) ) {
				$out['status'] = 'unreadable';
				$out['reason'] = $reason;
				return $out;
			}
			$live = '';
			foreach ( $files as $f ) {
				$base                = basename( $f );
				$out['candidates'][] = $base;
				if ( self::matches( $base ) && ( '' === $live || filemtime( $f ) > filemtime( $live ) ) ) {
					$live = $f;
				}
			}
			if ( '' === $live ) {
				$out['status'] = 'nofile';
				return $out;
			}
			if ( ! is_readable( $live ) ) {
				$out['status'] = 'unreadable';
				$out['live']   = $live;
				return $out;
			}
			$out['status']     = 'ok';
			$out['live']       = $live;
			$out['live_size']  = (int) filesize( $live );
			$out['live_mtime'] = (int) filemtime( $live );
			$archives          = self::quiet( 'glob', $home . '/logs/' . basename( $live ) . '-*.gz', $reason );
			foreach ( is_array( $archives ) ? $archives : array() as $f ) {
				if ( preg_match( '/-([A-Z][a-z]{2}-\d{4})\.gz$/', $f, $m ) && is_readable( $f ) ) {
					$out['archives'][ $m[1] ] = $f;
				}
			}
			return $out;
		}
		return $out;
	}

	/**
	 * Lock so that two sends never run at the same time (WP-Cron and "Send now").
	 *
	 * @return bool
	 */
	private static function lock() {
		if ( add_option( 'lfalogs_lock', time(), '', false ) ) {
			return true;
		}
		if ( time() - (int) get_option( 'lfalogs_lock' ) > 15 * MINUTE_IN_SECONDS ) {
			delete_option( 'lfalogs_lock' );
			return add_option( 'lfalogs_lock', time(), '', false );
		}
		return false;
	}

	/**
	 * Seconds a run may last. This plugin never changes a PHP limit (time, memory, error reporting): when the host allows less
	 * than the wanted time (max_execution_time), the run is shorter and the rest of the work goes at the next run.
	 *
	 * @param int $wanted Seconds wanted.
	 * @return int
	 */
	private static function budget( $wanted ) {
		$wanted = max( 0, (int) $wanted );
		$max    = (int) ini_get( 'max_execution_time' ); // 0 means no limit (command line, some hosts).
		if ( $max > 0 ) {
			$wanted = min( $wanted, max( 5, $max - 20 ) ); // keeps room for the last request, which has its own time limit.
		}
		return $wanted;
	}

	/**
	 * Sends the monthly archives when they change, then the new lines of the day's log.
	 * Each run is short (a few seconds of work, then it stops and picks up at the next run), so it fits shared hosting.
	 *
	 * @param int $budget Seconds wanted (a long archive goes on at the next run, piece by piece; never more than the host allows).
	 * @return bool True when the logs could be read and the dashboard answered.
	 */
	public static function run( $budget = 25 ) {
		$c = LFALOGS_Plugin::connection();
		if ( ! $c || ! self::lock() ) {
			return false;
		}
		try {
			return self::run_locked( $c, self::budget( $budget ) );
		} finally {
			delete_option( 'lfalogs_lock' );
		}
	}

	/**
	 * The work of run(), once the lock is held.
	 *
	 * @param array $c      Connection.
	 * @param int   $budget Seconds available.
	 * @return bool
	 */
	private static function run_locked( $c, $budget ) {
		$state = get_option( 'lfalogs_state' );
		$state = is_array( $state ) ? $state : array();
		$det   = self::detect();
		if ( 'ok' !== $det['status'] ) {
			$state['problem']  = $det['status'];
			$state['last_try'] = time();
			update_option( 'lfalogs_state', $state, false );
			LFALOGS_Plugin::log( 'error', __( 'The server logs cannot be read from WordPress: nothing was sent.', 'lucas-fonseque-analyseur-de-logs' ), 'unreadable' );
			return false;
		}
		$until             = time() + $budget;
		$state['more']     = false;
		$state['last_try'] = time();
		$ok                = self::send_archives( $c, $det['archives'], $state, $until );
		if ( null !== $ok && time() < $until ) {
			$ok = self::send_live( $c, $det['live'], $state, $until );
		} elseif ( null !== $ok ) {
			$state['more'] = true;
		}
		if ( null !== $ok ) {
			$state['last_ok'] = time();
			$state['problem'] = '';
		} else {
			$state['problem'] = 'dashboard';
		}
		update_option( 'lfalogs_state', $state, false );
		if ( null !== $ok && ! empty( $state['more'] ) && ! wp_next_scheduled( LFALOGS_Plugin::MORE ) ) {
			// A long backlog (first send of a big log): the next piece goes in a minute, not in an hour.
			wp_schedule_single_event( time() + MINUTE_IN_SECONDS, LFALOGS_Plugin::MORE );
		}
		return null !== $ok;
	}

	/**
	 * Monthly archives: sent whole when they change, in pieces of 3 MB; a long archive goes on at the next run.
	 *
	 * @param array $c        Connection.
	 * @param array $archives Month => file.
	 * @param array $state    Sending state (updated).
	 * @param int   $until    Time limit.
	 * @return bool|null Null when the dashboard cannot be reached or refuses the key.
	 */
	private static function send_archives( $c, $archives, &$state, $until ) {
		$state['arch'] = isset( $state['arch'] ) && is_array( $state['arch'] ) ? $state['arch'] : array();
		foreach ( $archives as $name => $f ) {
			clearstatcache();
			$size = (int) filesize( $f );
			$sig  = $size . '-' . (int) filemtime( $f );
			if ( isset( $state['arch'][ $name ] ) && $state['arch'][ $name ] === $sig ) {
				continue;
			}
			$piece = max( self::CHUNK, (int) ceil( $size / 60 ) ); // The dashboard accepts 60 pieces at most.
			$parts = max( 1, (int) ceil( $size / $piece ) );
			$i     = 0;
			$at    = 0;
			if ( isset( $state['part']['name'], $state['part']['sig'] ) && $state['part']['name'] === $name && $state['part']['sig'] === $sig ) {
				$i  = (int) $state['part']['next'];
				$at = (int) $state['part']['at'];
			}
			for ( ; $i < $parts; $i++ ) {
				clearstatcache();
				if ( time() >= $until || (int) filesize( $f ) . '-' . (int) filemtime( $f ) !== $sig ) {
					/* translators: 1: month of the archive, 2: piece number, 3: number of pieces. */
					LFALOGS_Plugin::log( 'info', sprintf( __( 'Archive %1$s: piece %2$d of %3$d, the rest goes at the next run.', 'lucas-fonseque-analyseur-de-logs' ), $name, $i + 1, $parts ), 'archive-' . $name );
					$state['more'] = true;
					return true;
				}
				$chunk = 0 === $size ? '' : file_get_contents( $f, false, null, $i * $piece, $piece ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- reads a byte range of a local server log (WP_Filesystem cannot read a range; wp_remote_get is for URLs).
				if ( false === $chunk ) {
					/* translators: %s: month of the archive. */
					LFALOGS_Plugin::log( 'error', sprintf( __( 'Archive %s could not be read.', 'lucas-fonseque-analyseur-de-logs' ), $name ) );
					break;
				}
				$r = LFALOGS_Api::push(
					$c['site'],
					$c['key'],
					array(
						'kind'     => 'archive',
						'name'     => $name,
						'part'     => $i,
						'parts'    => $parts,
						'at'       => $at,
						'data_b64' => base64_encode( $chunk ), // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode -- binary gzip data sent as JSON (protocol of the dashboard).
					),
					max( 15, min( 60, $until - time() + 10 ) )
				);
				if ( null === $r || array() === $r ) {
					if ( array() === $r ) {
						LFALOGS_Plugin::log( 'error', __( 'The dashboard refused the key of this site. Disconnect it, then connect it again.', 'lucas-fonseque-analyseur-de-logs' ) );
					}
					update_option( 'lfalogs_state', $state, false );
					return null;
				}
				if ( empty( $r['ok'] ) ) {
					// Piece refused (out of order after a cut): the archive starts again from the first piece at the next run.
					unset( $state['part'] );
					update_option( 'lfalogs_state', $state, false );
					/* translators: 1: month of the archive, 2: message from the dashboard. */
					LFALOGS_Plugin::log( 'error', sprintf( __( 'Archive %1$s refused: %2$s.', 'lucas-fonseque-analyseur-de-logs' ), $name, isset( $r['erreur'] ) ? (string) $r['erreur'] : '?' ) );
					continue 2;
				}
				$at           += strlen( $chunk );
				$state['part'] = array(
					'name' => $name,
					'sig'  => $sig,
					'next' => $i + 1,
					'at'   => $at,
				);
				update_option( 'lfalogs_state', $state, false );
			}
			unset( $state['part'] );
			$state['arch'][ $name ] = $sig;
			update_option( 'lfalogs_state', $state, false );
			/* translators: 1: month of the archive, 2: size. */
			LFALOGS_Plugin::log( 'ok', sprintf( __( 'Archive %1$s sent (%2$s).', 'lucas-fonseque-analyseur-de-logs' ), $name, size_format( $size ) ) );
		}
		return true;
	}

	/**
	 * Fingerprint of the 64 bytes just before a position of the log.
	 *
	 * @param string $file Log file.
	 * @param int    $off  Position.
	 * @return string
	 */
	private static function tail( $file, $off ) {
		$len   = min( 64, max( 0, (int) $off ) );
		$bytes = $len > 0 ? file_get_contents( $file, false, null, (int) $off - $len, $len ) : ''; // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- reads a byte range of a local server log (WP_Filesystem cannot read a range; wp_remote_get is for URLs).
		return false === $bytes ? '' : sha1( $bytes );
	}

	/**
	 * Day's log: only the lines added since the last send; picks up at the size the dashboard has.
	 *
	 * @param array  $c     Connection.
	 * @param string $live  File.
	 * @param array  $state Sending state (updated).
	 * @param int    $until Time limit.
	 * @return bool|null
	 */
	private static function send_live( $c, $live, &$state, $until ) {
		clearstatcache();
		$ino   = (int) fileinode( $live );
		$size  = (int) filesize( $live );
		$prev  = isset( $state['live'] ) && is_array( $state['live'] ) ? $state['live'] : array(
			'ino' => 0,
			'off' => 0,
		);
		$reset = false;
		// The file is the same one if it still has the same inode, is not shorter, and still holds the same bytes just before our position
		// (a log truncated and rewritten in place can grow past the old position before the next send).
		$same_tail = (int) $prev['off'] < 1 || ! isset( $prev['tail'] ) || self::tail( $live, (int) $prev['off'] ) === $prev['tail'];
		if ( (int) $prev['ino'] !== $ino || $size < (int) $prev['off'] || ! $same_tail ) {
			$state['live'] = array(
				'ino' => $ino,
				'off' => 0,
			);
			$reset         = true;
		}
		$off  = (int) $state['live']['off'];
		$sent = 0;
		for ( $round = 0; $round < 8; $round++ ) {
			if ( time() >= $until ) {
				break;
			}
			$buf = $size > $off ? (string) file_get_contents( $live, false, null, $off, self::LIVE_CHUNK ) : ''; // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- reads a byte range of a local server log (WP_Filesystem cannot read a range; wp_remote_get is for URLs).
			$cut = strrpos( $buf, "\n" );
			$buf = false === $cut ? '' : substr( $buf, 0, $cut + 1 );
			if ( '' === $buf && ! $reset ) {
				break;
			}
			$r = LFALOGS_Api::push(
				$c['site'],
				$c['key'],
				array(
					'kind'     => 'live',
					'reset'    => $reset,
					'offset'   => $off,
					'data_b64' => '' === $buf ? '' : base64_encode( (string) gzencode( $buf, 6 ) ), // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode -- compressed log lines sent as JSON (protocol of the dashboard).
				),
				max( 15, min( 60, $until - time() + 10 ) )
			);
			if ( null === $r ) {
				return null;
			}
			if ( empty( $r['ok'] ) ) {
				if ( ! isset( $r['size'] ) ) {
					LFALOGS_Plugin::log(
						'error',
						array() === $r ? __( 'The dashboard refused the key of this site. Disconnect it, then connect it again.', 'lucas-fonseque-analyseur-de-logs' )
							/* translators: %s: message from the dashboard. */
							: sprintf( __( 'Sending refused: %s.', 'lucas-fonseque-analyseur-de-logs' ), isset( $r['erreur'] ) ? (string) $r['erreur'] : '?' )
					);
					return null;
				}
				// The dashboard does not have the same length: pick up at its length if possible, otherwise start again from zero.
				$srv   = (int) $r['size'];
				$reset = $srv > $size;
				$off   = $reset ? 0 : $srv;
				continue;
			}
			$reset         = false;
			$off           = (int) $r['size'];
			$state['live'] = array(
				'ino'  => $ino,
				'off'  => $off,
				'tail' => self::tail( $live, $off ),
			);
			update_option( 'lfalogs_state', $state, false );
			$sent += strlen( $buf );

			$state['lines'] = ( isset( $state['lines'] ) ? (int) $state['lines'] : 0 ) + substr_count( $buf, "\n" );
			if ( strlen( $buf ) < self::LIVE_CHUNK - 500000 ) {
				break;
			}
		}
		clearstatcache();
		if ( (int) filesize( $live ) - $off > self::LIVE_CHUNK / 2 ) {
			$state['more'] = true;
		}
		$state['last_run'] = time();
		update_option( 'lfalogs_state', $state, false );
		if ( $sent > 0 ) {
			/* translators: %s: size. */
			LFALOGS_Plugin::log( 'ok', sprintf( __( 'Day\'s log: %s of new lines sent.', 'lucas-fonseque-analyseur-de-logs' ), size_format( $sent ) ) );
		}
		return true;
	}
}
