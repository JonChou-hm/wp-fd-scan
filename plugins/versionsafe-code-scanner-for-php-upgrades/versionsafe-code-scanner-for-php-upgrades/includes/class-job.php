<?php
/**
 * A resumable scan job: walks components (plugins/themes), scans their PHP files in small
 * time-boxed steps (so slow shared hosting never hits max_execution_time), and aggregates results.
 *
 * Pure PHP — WordPress specifics (component discovery, option storage) are injected, so it is
 * unit-tested on every PHP version without WordPress.
 *
 * @package Versionsafe
 */

namespace Versionsafe;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class Job {

	const MAX_FILE_BYTES        = 3145728; // 3 MB: bigger "PHP" files are generated/vendored data; skipped and reported.
	const MAX_FINDINGS_PER_ITEM = 300;     // Cap stored findings per component (counts stay exact).
	const SKIP_DIRS             = array( '.git', '.svn', '.hg', 'node_modules', '.idea', '.vscode' );
	const RISKY_BYTES           = 262144;  // Files above 256 KB get a checkpoint first (see step()).
	const MEMORY_PER_BYTE       = 110;     // Measured peak: ~95 bytes of RAM per byte of PHP source while tokenizing.
	const MEMORY_HEADROOM       = 8388608; // 8 MB left over for WordPress itself.

	/** @var Scanner */
	private $scanner;

	/** @var callable(): float Current time in seconds. */
	private $clock;

	/** @var callable|null fn( array $state ): void — persist state before a risky file (null = no checkpoints). */
	private $checkpoint;

	/** @var callable|null fn(): ?int — bytes of memory still available (null = unlimited). */
	private $memory;

	/**
	 * @param Scanner       $scanner
	 * @param callable|null $clock      Injectable clock (tests).
	 * @param callable|null $checkpoint Saves the state before a large file, so if that request dies (memory or
	 *                                  time limit) the next step skips the file instead of crashing on it forever.
	 * @param callable|null $memory     Injectable "available memory" probe (tests); default reads memory_limit.
	 */
	public function __construct( Scanner $scanner, $clock = null, $checkpoint = null, $memory = null ) {
		$this->scanner    = $scanner;
		$this->clock      = $clock ? $clock : 'microtime';
		$this->checkpoint = $checkpoint;
		$this->memory     = $memory ? $memory : array( __CLASS__, 'available_memory' );
	}

	/**
	 * Create a new job state.
	 *
	 * @param array  $components List of ['type','id','name','version','root'] (root = absolute dir or single file).
	 * @param string $target     Target PHP version, e.g. '8.4'.
	 * @return array Job state (store it, pass it back to step()).
	 */
	public function create( array $components, $target ) {
		if ( ! preg_match( '/^\d+\.\d+$/', (string) $target ) ) {
			throw new \InvalidArgumentException( 'Invalid target PHP version.' );
		}
		$items = array();
		$total = 0;
		foreach ( array_values( $components ) as $c ) {
			$files   = self::php_files( $c['root'] );
			$total  += count( $files );
			$items[] = array(
				'type'     => (string) $c['type'],
				'id'       => (string) $c['id'],
				'name'     => (string) $c['name'],
				'version'  => isset( $c['version'] ) ? (string) $c['version'] : '',
				'root'     => (string) $c['root'],
				'files'    => count( $files ),
				'errors'   => 0,
				'warnings' => 0,
				'guarded'  => 0,
				'findings' => array(),
				'skipped'  => array(),
				'done'     => false,
			);
		}
		return array(
			'version'    => 1,
			'target'     => (string) $target,
			'items'      => $items,
			'item'       => 0,       // Current component index.
			'phase'      => 'declare', // 'declare' (collect polyfills) then 'scan'.
			'file'       => 0,       // File index within current component and phase.
			'declared'   => array(), // Global functions the current component defines.
			'files_done' => 0,
			'files_total'=> $total,
			'inflight'   => null,    // "item:phase:file" being read when the state was checkpointed.
			'failed'     => array(), // "item:rel" => true for files that crashed a request.
			'finished'   => 0 === count( $items ),
		);
	}

	/**
	 * Advance the job for up to $budget seconds. Always makes progress (at least one file) so a
	 * single slow file can't stall the job forever.
	 *
	 * @return array Updated state.
	 */
	public function step( array $state, $budget = 2.0 ) {
		$start = $this->now();
		$count = count( $state['items'] );
		$did   = false;
		$lists = array(); // File list per component, computed once per step (not once per file).

		// The previous request died while reading this file (out of memory / time): never try it again.
		if ( ! empty( $state['inflight'] ) ) {
			list( $bad_item, , $bad_file ) = explode( ':', $state['inflight'] );
			if ( isset( $state['items'][ (int) $bad_item ] ) ) {
				$bad_rel = self::php_files( $state['items'][ (int) $bad_item ]['root'] );
				if ( isset( $bad_rel[ (int) $bad_file ] ) ) {
					$state['failed'][ $bad_item . ':' . $bad_rel[ (int) $bad_file ] ] = true;
				}
			}
			$state['inflight'] = null;
		}

		while ( ! $state['finished'] ) {
			if ( $did && ( $this->now() - $start ) >= $budget ) {
				break;
			}
			if ( $state['item'] >= $count ) {
				$state['finished'] = true;
				break;
			}
			$item = &$state['items'][ $state['item'] ];
			if ( ! isset( $lists[ $state['item'] ] ) ) {
				$lists[ $state['item'] ] = self::php_files( $item['root'] );
			}
			$files = $lists[ $state['item'] ];

			if ( $state['file'] >= count( $files ) ) {
				if ( 'declare' === $state['phase'] ) {
					$state['phase'] = 'scan';
				} else {
					$item['done']      = true;
					$state['item']++;
					$state['phase']    = 'declare';
					$state['declared'] = array();
				}
				$state['file'] = 0;
				unset( $item );
				continue;
			}

			$rel   = $files[ $state['file'] ];
			$path  = self::is_file_component( $item['root'] ) ? $item['root'] : $item['root'] . '/' . $rel;
			$scan  = 'scan' === $state['phase'];
			$code  = null;
			if ( isset( $state['failed'][ $state['item'] . ':' . $rel ] ) ) {
				if ( $scan ) {
					$item['skipped'][] = array( 'file' => $rel, 'reason' => 'failed' );
				}
			} else {
				$size = @filesize( $path ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
				if ( false !== $size && $size > self::RISKY_BYTES && $size <= self::MAX_FILE_BYTES && $this->checkpoint ) {
					$state['inflight'] = $state['item'] . ':' . $state['phase'] . ':' . $state['file'];
					call_user_func( $this->checkpoint, $state );
				}
				$code = $this->read( $path, $item, $rel, $scan );
			}

			if ( null !== $code ) {
				if ( 'declare' === $state['phase'] ) {
					$state['declared'] += Scanner::declared_functions( $code );
				} else {
					$this->record( $item, $rel, $this->scanner->scan_code( $code, $state['target'], array( 'declared_functions' => $state['declared'] ) ) );
				}
			}
			$state['inflight'] = null;
			if ( 'scan' === $state['phase'] ) {
				$state['files_done']++;
			}
			$state['file']++;
			$did = true;
			unset( $item );
		}
		return $state;
	}

	/** Summary verdict for one component: 'breaks' | 'deprecations' | 'ok' (+ 'pending' while scanning). */
	public static function verdict( array $item ) {
		if ( empty( $item['done'] ) ) {
			return 'pending';
		}
		if ( $item['errors'] > 0 ) {
			return 'breaks';
		}
		// Guarded findings only run on other PHP versions or when the symbol exists: no errors, no notices.
		return $item['warnings'] > 0 ? 'deprecations' : 'ok';
	}

	/** Relative paths of PHP files under $root (sorted, stable), or [basename] for a single-file plugin. */
	public static function php_files( $root ) {
		if ( self::is_file_component( $root ) ) {
			return is_file( $root ) ? array( basename( $root ) ) : array();
		}
		if ( ! is_dir( $root ) || ! is_readable( $root ) ) {
			return array();
		}
		$out = array();
		try {
			$dir = new \RecursiveDirectoryIterator( $root, \FilesystemIterator::SKIP_DOTS | \FilesystemIterator::UNIX_PATHS );
			$filter = new \RecursiveCallbackFilterIterator(
				$dir,
				static function ( $file ) {
					if ( $file->isDir() ) {
						return ! $file->isLink() && ! in_array( $file->getFilename(), Job::SKIP_DIRS, true );
					}
					return (bool) preg_match( '/\.(php|phtml|inc)$/i', $file->getFilename() );
				}
			);
			$len = strlen( rtrim( str_replace( '\\', '/', $root ), '/' ) ) + 1;
			foreach ( new \RecursiveIteratorIterator( $filter, \RecursiveIteratorIterator::LEAVES_ONLY, \RecursiveIteratorIterator::CATCH_GET_CHILD ) as $file ) {
				$out[] = substr( str_replace( '\\', '/', $file->getPathname() ), $len );
			}
		} catch ( \Exception $e ) {
			return $out; // Unreadable directory: scan what we found.
		}
		sort( $out, SORT_STRING );
		return $out;
	}

	// ---------------------------------------------------------------------------------------------

	private static function is_file_component( $root ) {
		return (bool) preg_match( '/\.php$/i', $root ) && ! is_dir( $root );
	}

	/** Read a file defensively; records skips (only once, during the scan phase). */
	private function read( $path, array &$item, $rel, $record_skips ) {
		$size = @filesize( $path ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
		if ( false === $size ) {
			if ( $record_skips ) {
				$item['skipped'][] = array( 'file' => $rel, 'reason' => 'unreadable' );
			}
			return null;
		}
		if ( $size > self::MAX_FILE_BYTES ) {
			if ( $record_skips ) {
				$item['skipped'][] = array( 'file' => $rel, 'reason' => 'too_large' );
			}
			return null;
		}
		$available = call_user_func( $this->memory );
		if ( null !== $available && $size * self::MEMORY_PER_BYTE + self::MEMORY_HEADROOM > $available ) {
			if ( $record_skips ) {
				$item['skipped'][] = array( 'file' => $rel, 'reason' => 'memory' );
			}
			return null;
		}
		$code = @file_get_contents( $path ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged, WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents
		if ( false === $code ) {
			if ( $record_skips ) {
				$item['skipped'][] = array( 'file' => $rel, 'reason' => 'unreadable' );
			}
			return null;
		}
		return $code;
	}

	/** Bytes of memory this request can still use, or null when unlimited/unknown. */
	public static function available_memory() {
		$limit = self::parse_bytes( (string) ini_get( 'memory_limit' ) );
		return null === $limit ? null : max( 0, $limit - memory_get_usage() );
	}

	/** php.ini size ("256M", "1G", "512k", "134217728", "-1") → bytes, or null for unlimited/unparseable. */
	public static function parse_bytes( $value ) {
		$value = trim( $value );
		if ( ! preg_match( '/^(\d+)\s*([kmg]?)b?$/i', $value, $m ) ) {
			return null; // "-1" (unlimited), empty, or garbage: don't block scanning on a guess.
		}
		$n    = (float) $m[1];
		$unit = strtolower( $m[2] );
		$mult = array( '' => 1, 'k' => 1024, 'm' => 1048576, 'g' => 1073741824 );
		$n   *= $mult[ $unit ];
		return $n > 0 ? (int) min( $n, PHP_INT_MAX ) : null;
	}

	private function record( array &$item, $rel, array $findings ) {
		foreach ( $findings as $f ) {
			if ( $f['guarded'] ) {
				$item['guarded']++;
			} elseif ( Scanner::SEVERITY_ERROR === $f['severity'] ) {
				$item['errors']++;
			} else {
				$item['warnings']++;
			}
			if ( count( $item['findings'] ) < self::MAX_FINDINGS_PER_ITEM ) {
				$f['file']          = $rel;
				$item['findings'][] = $f;
			}
		}
	}

	private function now() {
		$clock = $this->clock;
		return 'microtime' === $clock ? microtime( true ) : (float) $clock();
	}
}
