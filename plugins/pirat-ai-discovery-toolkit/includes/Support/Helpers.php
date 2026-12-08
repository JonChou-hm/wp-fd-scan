<?php
// Copyright (c) 2026 Ilja Hynek / P-I-R-@-T™
namespace AIST\Support;

use AIST\Core\AdminLanguage;

use AIST\Services\LargeSitemaps;
use AIST\Services\ClassicSitemap;

if (!defined('ABSPATH')) {
    exit;
}

final class Helpers
{
    private const STORAGE_MARKER = '.aist-storage-marker.json';
    private const DOWNLOAD_CHUNK_BYTES = 1048576;
	/**
	 * Request-local permission for the alternative ownership marker bootstrap.
	 *
	 * @var bool
	 */
	private static bool $alternative_marker_write = false;
	/**
	 * Request-local selection scoped to canonical uploads and site identity.
	 *
	 * @var array
	 */
	private static array $selected_layouts = array();
	/**
	 * Request-local canonical storage candidates keyed by site and uploads.
	 *
	 * @var array
	 */
	private static array $candidate_cache = array();
	private const DENY_APACHE             = "Options -Indexes\n<IfModule mod_authz_core.c>\nRequire all denied\n</IfModule>\n<IfModule !mod_authz_core.c>\nDeny from all\n</IfModule>\n";
	private const DENY_IIS                = "<?xml version=\"1.0\" encoding=\"UTF-8\"?>\n<configuration><system.webServer><security><authorization><remove users=\"*\" roles=\"\" verbs=\"\"/><add accessType=\"Deny\" users=\"*\"/></authorization></security><directoryBrowse enabled=\"false\"/></system.webServer></configuration>\n";

	/** Preserve the A5 directory name so an existing verified store is not abandoned. */
	private const ALTERNATIVE_PREFIX = 'private-qa-v1-';

	/** Canonical roots are derived locally, never from an option-supplied path. */
	private static function storage_candidates(): array {
		$upload = wp_upload_dir( null, false );
		if ( ! is_array( $upload ) || ! empty( $upload['error'] ) || empty( $upload['basedir'] ) ) {
			return array();
		}
		$base = realpath( (string) $upload['basedir'] );
		$salt = function_exists( 'wp_salt' ) ? (string) wp_salt( 'auth' ) : ( defined( 'AUTH_SALT' ) ? (string) AUTH_SALT : '' );
		if ( ! is_string( $base ) || ! is_dir( $base ) || '' === $salt ) {
			return array();
		}
		// home_url() can change its scheme with is_ssl(). Use the configured
		// scheme, but retain an owned historical root under the other scheme.
		$base   = wp_normalize_path( $base );
		$site   = home_url( '/' );
		$scheme = wp_parse_url( (string) get_option( 'home', '' ), PHP_URL_SCHEME );
		if ( in_array( $scheme, array( 'http', 'https' ), true ) ) {
			$site = home_url( '/', $scheme );
		}
		$cache_key = hash( 'sha256', $base . "\0" . $site . "\0" . $salt );
		if ( isset( self::$candidate_cache[ $cache_key ] ) ) {
			return self::$candidate_cache[ $cache_key ]; }
		$make  = static function ( string $identity ) use ( $base, $salt ): array {
			$key    = substr( hash_hmac( 'sha256', $identity, $salt ), 0, 24 );
			$parent = trailingslashit( $base ) . 'pirat-ai-discovery-toolkit/';
			return array(
				'site'        => $identity,
				'standard'    => $parent . '.pirat-tools-private-' . $key . '/ai-seo-toolkit',
				'alternative' => $parent . self::ALTERNATIVE_PREFIX . $key . '/ai-seo-toolkit',
			);
		};
		$paths = $make( $site );
		$owns  = static function ( array $candidate ): bool {
			return self::marker_matches_site( $candidate['standard'], $candidate['site'] )
				|| self::marker_matches_site( $candidate['alternative'], $candidate['site'] );
		};
		if ( in_array( $scheme, array( 'http', 'https' ), true ) && ! $owns( $paths ) ) {
			$other = $make( home_url( '/', 'https' === $scheme ? 'http' : 'https' ) );
			if ( $other['site'] !== $paths['site'] && $owns( $other ) ) {
				$paths = $other;
			}
		}
		self::$candidate_cache[ $cache_key ] = $paths;
		return $paths;
	}

	/**
	 * Keep an owned alternative selected after the initial failure disappears.
	 *
	 * @param array $paths Canonical candidate paths.
	 * @return string
	 */
	private static function selected_storage( array $paths ): string {
		if ( ! $paths ) {
			return ''; }
		$key = $paths['standard'];
		if ( ! isset( self::$selected_layouts[ $key ] ) ) {
			$status   = self::storage_setup_status();
			$previous = $status['context']['path'] ?? null;
			// Existing status is only a layout hint, never a permission grant.
			// Do not silently abandon a previously selected alternative if damaged.
			// A present but invalid marker selects the same root and then fails
			// ownership checks; it cannot silently switch customer data elsewhere.
			$marker                         = $paths['alternative'] . '/' . self::STORAGE_MARKER;
			$alternative                    = ( self::storage_directory_path_safe( $paths['alternative'] ) && ( is_file( $marker ) || is_link( $marker ) ) )
				|| ( true === ( $status['ok'] ?? false ) && $previous === $paths['alternative'] );
			self::$selected_layouts[ $key ] = $alternative ? $paths['alternative'] : $key;
		}
		return self::$selected_layouts[ $key ];
	}

	/**
	 * Determine whether the selected storage is the alternative layout.
	 *
	 * @return bool
	 */
	public static function alternative_storage(): bool {
		if ( defined( 'DEV203C_QA_MODE' ) && true === DEV203C_QA_MODE ) {
			return false; }
		$paths = self::storage_candidates();
		return $paths && self::selected_storage( $paths ) === $paths['alternative'];
	}

	/** Old internal callers may still use the name from A5. No opt-in is read. */
	public static function alternative_storage_qa(): bool {
		return self::alternative_storage();
	}

	/**
	 * Return the selected storage layout identifier.
	 *
	 * @return string
	 */
	public static function storage_layout(): string {
		return self::alternative_storage() ? 'ALTERNATIVE_V1' : 'STANDARD';
	}

	/** Retain historical roots; do not copy private data from an unverified origin. */
	public static function retained_standard_storage(): bool {
		$paths = self::storage_candidates();
		return $paths && self::alternative_storage() && is_dir( $paths['standard'] )
			&& self::storage_directory_path_safe( $paths['standard'] );
	}

	/** Only the previous public 6.19.9 layout, with this site's owner marker. */
	public static function previous_standard_storage(): string {
		$paths = self::storage_candidates();
		if ( ! $paths || ! self::alternative_storage() || ! self::retained_standard_storage() ) {
			return ''; }
		$source = $paths['standard'];
		return self::storage_marker_valid( $source ) ? $source : '';
	}

	/**
	 * Classify the locally derived standard root without adopting or modifying it.
	 *
	 * @return string Migration status; never grants permission to copy data.
	 */
	public static function unverified_standard_status(): string {
		$paths = self::storage_candidates();
		if ( ! $paths || ! self::alternative_storage() ) {
			return 'SOURCE_UNVERIFIED';
		}
		$root = $paths['standard'];
		clearstatcache( true );
		if ( ! self::storage_directory_path_safe( $root ) ) {
			return 'SOURCE_UNVERIFIED';
		}
		if ( ! file_exists( $root ) && ! is_link( $root ) ) {
			return 'NO_SOURCE';
		}
		$guards = array(
			'index.html' => '',
			'index.php'  => '',
			'.htaccess'  => self::DENY_APACHE,
			'web.config' => self::DENY_IIS,
		);
		// Inspect at most the root and two known subdirectories. Any other
		// entry, marker, alias or unreadable file means the source is unverified.
		$directories = array( $root );
		try {
			while ( $directories ) {
				$directory = array_shift( $directories );
				if ( ! self::storage_directory_path_safe( $directory ) || ! is_dir( $directory ) || ! is_readable( $directory ) ) {
					return 'SOURCE_UNVERIFIED';
				}
				$entries = 0;
				foreach ( new \DirectoryIterator( $directory ) as $item ) {
					if ( $item->isDot() ) {
						continue;
					}
					if ( ++$entries > 6 || $item->isLink() ) {
						return 'SOURCE_UNVERIFIED';
					}
					$name = $item->getFilename();
					$path = $directory . '/' . $name;
					if ( $directory === $root && in_array( $name, array( 'logs', 'backups' ), true ) && $item->isDir() ) {
						$directories[] = $path;
						continue;
					}
					if ( ! array_key_exists( $name, $guards ) || ! $item->isFile() || ! self::exact_guard_snapshot( $path, $guards[ $name ] ) ) {
						return 'SOURCE_UNVERIFIED';
					}
				}
			}
		} catch ( \Throwable $e ) {
			return 'SOURCE_UNVERIFIED';
		}
		return 'NO_DATA_TO_MIGRATE';
	}

	/**
	 * Compare a regular single-link guard file using only a bounded read.
	 *
	 * @param string $path Absolute candidate file path.
	 * @param string $expected Exact known placeholder or guard bytes.
	 * @return bool
	 */
	private static function exact_guard_snapshot( string $path, string $expected ): bool {
		clearstatcache( true, $path );
		if ( ! self::storage_directory_path_safe( dirname( $path ) ) || is_link( $path ) || ! is_file( $path ) || ! is_readable( $path ) ) {
			return false;
		}
		$size   = strlen( $expected );
		$before = SafeCall::invoke( static fn() => lstat( $path ), false );
		if ( ! is_array( $before ) || 1 !== ( $before['nlink'] ?? 0 ) || ! isset( $before['size'] ) || $size !== $before['size'] ) {
			return false;
		}
		$stream = Filesystem::open( $path, 'rb' );
		if ( ! is_resource( $stream ) ) {
			return false;
		}
		try {
			if ( ! Filesystem::lock( $stream, LOCK_SH | LOCK_NB ) ) {
				return false;
			}
			$opened = SafeCall::invoke( static fn() => fstat( $stream ), false );
			if ( ! is_array( $opened ) || $before['dev'] !== $opened['dev'] || $before['ino'] !== $opened['ino'] || 1 !== $opened['nlink'] || $size !== $opened['size'] ) {
				return false;
			}
			$bytes = Filesystem::read( $stream, $size + 1 );
			clearstatcache( true, $path );
			$after = SafeCall::invoke( static fn() => lstat( $path ), false );
			return $expected === $bytes && is_array( $after ) && $before['dev'] === $after['dev'] && $before['ino'] === $after['ino']
				&& 1 === $after['nlink'] && $size === $after['size'] && $before['mtime'] === $after['mtime'] && $before['ctime'] === $after['ctime']
				&& ! is_link( $path ) && self::storage_directory_path_safe( dirname( $path ) );
		} finally {
			Filesystem::close( $stream );
		}
	}

	/**
	 * Recognize only the isolated, explicitly verified HTML 466 case.
	 *
	 * @param array $result Technical privacy-guard result.
	 * @return bool
	 */
	private static function alternative_eligible( array $result ): bool {
		return false === ( $result['ok'] ?? null )
			&& 'STORAGE_HTTP_WAF_466_UNVERIFIED' === ( $result['code'] ?? null )
			&& 'private' === ( $result['stage'] ?? null )
			&& '.html' === ( $result['extension'] ?? null )
			&& 466 === ( $result['http'] ?? null )
			&& array( '.html' ) === ( $result['extensions_466'] ?? null )
			&& true === ( $result['html_public_ok'] ?? false )
			&& in_array( $result['html_valid_code'] ?? '', array( 'STORAGE_HTTP_DENIED', 'STORAGE_HTTP_WAF_466_UNVERIFIED' ), true )
			&& in_array( $result['private_checks'] ?? 0, array( 11, 22 ), true );
	}

	/**
	 * Whether a WordPress post is appropriate for public AI discovery.
	 *
	 * Do not expose password-protected content, private post types or Woo
	 * transaction/account pages even if their WordPress status is publish.
	 *
	 * @param \WP_Post $post WordPress post.
	 * @return bool
	 */
	public static function is_discoverable_post( \WP_Post $post ): bool {
		if ( 'publish' !== $post->post_status || '' !== (string) $post->post_password ) {
			return false;
		}

		if ( ! is_post_publicly_viewable( $post ) ) {
			return false;
		}

		if ( 'page' === $post->post_type && function_exists( 'wc_get_page_id' ) ) {
			foreach ( array( 'cart', 'checkout', 'myaccount' ) as $woo_page ) {
				$page_id = (int) wc_get_page_id( $woo_page );
				if ( $page_id > 0 && $page_id === (int) $post->ID ) {
					return false;
				}
			}
		}

		return true;
	}

    /**
     * @return array<mixed>
     */
    public static function file_list(): array
    {
        return [
            'llms.txt',
            'llms-full.txt',
            'ai-sitemap.xml',
            'ai-products.xml',
            'ai-categories.xml',
            'ai-pages.xml',
            'ai-posts.xml',
            'ai-faq.xml',
            'ai-product-feed.xml',
            'ai-faq-feed.xml',
            'ai-knowledge-graph.json',
            'ai-export-chatgpt.json',
            'ai-export-claude.json',
            'ai-export-perplexity.json',
            'ai-feed.json',
            'ai-index.xml',
        ];
    }

    /**
     * @return array<mixed>
     */
    public static function all_file_list(): array
    {
        $files = self::file_list();
        if (ClassicSitemap::enabled() && ClassicSitemap::effective()['generate']) {
            $files[] = ClassicSitemap::INDEX_FILE;
            $files = array_merge($files, ClassicSitemap::dynamic_files());
        }
        return array_values(array_unique(array_merge($files, LargeSitemaps::dynamic_files())));
    }

    public static function is_allowed_generated_file(string $filename): bool
    {
        return in_array($filename, self::all_file_list(), true) || LargeSitemaps::is_dynamic_filename($filename) || ClassicSitemap::is_dynamic_filename($filename);
    }

    public static function legacy_storage_dir(): string
    {
        $upload = wp_upload_dir(null, false);
		$base_dir = empty( $upload['error'] ) && ! empty( $upload['basedir'] )
            ? (string) $upload['basedir']
			: '';

		return '' !== $base_dir ? trailingslashit( $base_dir ) . 'ai-seo-toolkit' : '';
    }

    public static function storage_dir(): string
    {
		// Explicit QA fixture only: public releases must not create customer
		// data outside the runtime uploads directory.
		if ( defined( 'DEV203C_QA_MODE' ) && true === DEV203C_QA_MODE
			&& defined( 'AIST_PRIVATE_STORAGE_DIR' ) && trim( (string) AIST_PRIVATE_STORAGE_DIR ) !== '' ) {
            return rtrim((string) AIST_PRIVATE_STORAGE_DIR, "/\\");
        }

		return self::selected_storage( self::storage_candidates() );
    }

    /**
     * Pure path eligibility check before probing a proposed storage directory.
     * Do not resolve the candidate with realpath(): an open_basedir warning can
     * be raised by the resolution itself when the path is outside the sandbox.
     */
    private static function path_within_open_basedir(string $path): bool
    {
        $restriction = ini_get('open_basedir');
        if (!is_string($restriction) || trim($restriction) === '') {
            return true;
        }

        $normalizedCandidate = wp_normalize_path($path);
        $candidate = $normalizedCandidate === '/' ? '/' : rtrim($normalizedCandidate, '/');

        foreach (explode(PATH_SEPARATOR, $restriction) as $entry) {
            $entry = trim($entry);
            if ($entry === '') {
                continue;
            }
            if ($entry === '.' || !str_starts_with(wp_normalize_path($entry), '/')) {
                $cwd = getcwd();
                if (!is_string($cwd)) {
                    continue;
                }
                $entry = rtrim(wp_normalize_path($cwd), '/') . ($entry === '.' ? '' : '/' . $entry);
            }

            // Conservative normalization: do not let a relative/traversal basedir
            // entry authorize a parent-directory probe on a restricted host.
            if (str_contains('/' . trim(wp_normalize_path($entry), '/') . '/', '/../')
                || str_contains('/' . trim(wp_normalize_path($entry), '/') . '/', '/./')) {
                continue;
            }
            $allowed = rtrim(wp_normalize_path($entry), '/');
            if ($allowed === '') {
                $allowed = '/';
            }
            if ($allowed === '/' || $candidate === $allowed || str_starts_with($candidate, $allowed . '/')) {
                return true;
            }
        }
        return false;
    }

    public static function logs_dir(): string
    {
		$storage_root = self::storage_dir();
		return '' !== $storage_root ? trailingslashit( $storage_root ) . 'logs' : '';
    }

    public static function backups_dir(): string
    {
		$storage_root = self::storage_dir();
		return '' !== $storage_root ? trailingslashit( $storage_root ) . 'backups' : '';
    }

    public static function ensure_storage_dir(): bool
    {
		$http_failure = array();
		if ( self::ensure_selected_storage( $http_failure ) ) {
			return true; }
		// Do not select or create a new backend on unauthenticated public requests.
		if ( self::alternative_storage() || ( defined( 'DEV203C_QA_MODE' ) && true === DEV203C_QA_MODE )
			|| ! is_admin() || ! current_user_can( 'manage_options' ) ) {
			return false; }
		$paths = self::storage_candidates();
		if ( ! $paths || self::storage_dir() !== $paths['standard'] ) {
			return false; }
		if ( ! self::alternative_eligible( $http_failure ) ) {
			return false; }
		// The failure is NOT accepted as proof of privacy. Test an independent
		// root from scratch; if it fails, do not write private data anywhere.
		self::$selected_layouts[ $paths['standard'] ] = $paths['alternative'];
		return self::ensure_selected_storage( $http_failure );
	}

	/**
	 * Initialize only the currently selected storage and report an HTTP failure.
	 *
	 * @param array $http_failure Privacy-guard failure details, by reference.
	 * @return bool
	 */
	private static function ensure_selected_storage( array &$http_failure ): bool {
		$http_failure = array();

        $dir = self::storage_dir();
		if ( '' === $dir ) {
			return false;
		}
        $logs = trailingslashit($dir) . 'logs';
        $backups = trailingslashit($dir) . 'backups';
        $warnings = [];

		// Never create directories through an existing symlink or aliased ancestor.
		foreach ( array( $dir, $logs, $backups ) as $folder ) {
			if ( ! self::storage_directory_path_safe( $folder ) ) {
				self::save_storage_status( false, 'STORAGE_DIRECTORY_ALIAS_UNVERIFIED', array( 'path' => $folder ) );
				return false;
			}
		}

		// Never overwrite an existing marker that does not belong to this site.
		$marker = trailingslashit( $dir ) . self::STORAGE_MARKER;
		if ( ( file_exists( $marker ) || is_link( $marker ) ) && ! self::storage_marker_valid( $dir ) ) {
			self::save_storage_status( false, 'STORAGE_MARKER_OWNERSHIP_UNVERIFIED', array( 'path' => $dir ) );
			return false;
		}

		// Refuse to adopt an existing unowned alternative directory containing customer files,
		// unknown guards or symlinks. A failed earlier probe may leave our neutral guards.
		if ( self::alternative_storage() && ! self::alternative_layout_owned_or_empty( $dir, self::DENY_APACHE, self::DENY_IIS ) ) {
			self::save_storage_status( false, 'STORAGE_ALTERNATIVE_LAYOUT_NOT_OWNED', array( 'path' => $dir ) );
			return false;
		}

        foreach ([$dir, $logs, $backups] as $folder) {
            if (file_exists($folder) && !is_dir($folder)) {
                self::save_storage_status(false, AdminLanguage::text('storage_path_not_dir'), ['path' => $folder]);
                return false;
            }
            if (!is_dir($folder) && !wp_mkdir_p($folder)) {
                self::save_storage_status(false, AdminLanguage::text('storage_create_failed'), ['path' => $folder]);
                return false;
            }
        }

		if ( ! self::storage_directory_path_safe( $dir ) || ! self::storage_directory_path_safe( $logs ) || ! self::storage_directory_path_safe( $backups ) ) {
			self::save_storage_status( false, 'STORAGE_DIRECTORY_ALIAS_UNVERIFIED', array( 'path' => $dir ) );
			return false;
		}

        if (!wp_is_writable($dir) || !wp_is_writable($logs) || !wp_is_writable($backups)) {
            self::save_storage_status(false, AdminLanguage::text('storage_not_writable'), ['path' => $dir]);
            return false;
        }

		// FREE 6.19.8 is the storage-history baseline. Do not import or delete
		// pre-6.19.8 data automatically while preparing this storage root.

		$deny_apache = self::DENY_APACHE;
		$deny_iis    = self::DENY_IIS;

        foreach ([$dir, $logs, $backups] as $folder) {
            self::write_placeholder_if_missing(trailingslashit($folder) . 'index.html', '');
			$index_path = trailingslashit( $folder ) . 'index.php';
			// A directory listing placeholder must be empty, never PHP code.
			self::write_placeholder_if_missing( $index_path, '' );
			// Replace ONLY our own exact legacy guard; never overwrite a
			// user-owned index.php or unrelated historical files.
			if ( is_link( $index_path ) ) {
				return false;
			}
			if ( is_file( $index_path )
				&& "<?php\nhttp_response_code(403);\nexit;\n" === \AIST\Support\Filesystem::readFile( $index_path )
				&& false === \AIST\Support\Filesystem::writeFile( $index_path, '', LOCK_EX ) ) {
				return false;
			}
            if (\AIST\Support\Filesystem::writeFile(trailingslashit($folder) . '.htaccess', $deny_apache, LOCK_EX) === false) {
                $warnings[] = AdminLanguage::text('htaccess_write_failed') . $folder;
            }
            if (\AIST\Support\Filesystem::writeFile(trailingslashit($folder) . 'web.config', $deny_iis, LOCK_EX) === false) {
                $warnings[] = AdminLanguage::text('webconfig_write_failed') . $folder;
            }
        }

		if ( self::alternative_storage() && ! self::alternative_guards_ready( $dir ) ) {
			self::save_storage_status( false, 'STORAGE_ALTERNATIVE_GUARD_FILES_NOT_READY', array( 'path' => $dir ) );
			return false;
		}

		// Protection files must exist before we test actual HTTP access. No
		// private report or log is written unless this verification succeeds.
		if ( ! self::private_storage_http_safe( $dir ) ) {
			$http         = self::storage_http_diagnostic( $dir );
			$http_failure = $http;
			$upload       = wp_upload_dir( null, false );
			self::save_storage_status(
				false,
				StorageHttpGuard::describe( $http ),
				array(
					'path'           => $dir,
					'site'           => home_url( '/' ),
					'build'          => AIST_BUILD,
					'upload_baseurl' => (string) ( $upload['baseurl'] ?? '' ),
					'http_result'    => $http,
				)
			);
			return false;
		}

		self::$alternative_marker_write = self::alternative_storage();
		try {
			$marker_ready = self::write_storage_marker( $dir );
		} finally {
			self::$alternative_marker_write = false;
		}
		if ( ! $marker_ready ) {
            self::save_storage_status(false, AdminLanguage::text('storage_marker_failed'), ['path' => $dir]);
            return false;
        }

        self::save_storage_status(true, AdminLanguage::text('storage_ready'), ['path' => $dir, 'warnings' => $warnings]);
        return true;
	}

	/**
     * Check writes through the public FREE/PRO filesystem bridge without
     * changing method signatures or storing reports in WordPress options.
     *
     * @param string      $path    Destination path.
     * @param string|null $content Optional setup guard bytes.
     * @return bool
     */
	public static function private_storage_write_allowed( string $path, ?string $content = null ): bool {
		$storage_root = self::storage_dir();
		if ( '' === $storage_root ) {
			return false;
		}
		$root = rtrim( wp_normalize_path( $storage_root ), '/' );
		$file = wp_normalize_path( $path );
		$name = basename( $file );
		if ( preg_match( '/\.(?:php[0-9]*|phtml|phar)(?:\.|$)/i', $name ) ) {
			$empty_private_index = 'index.php' === $name
				&& '' === $content
				&& in_array( dirname( $file ), array( $root, $root . '/logs', $root . '/backups' ), true );
			if ( ! $empty_private_index ) {
				return false;
			}
		}
		if ( '' === $file || ( $file !== $root && ! str_starts_with( $file, $root . '/' ) ) ) {
			return false;
		}
		// Reject traversals and symlinked subdirectories: otherwise a caller
		// could redirect private audit data into publicly served storage.
		$relative = substr( $file, strlen( $root ) + 1 );
		$segments = explode( '/', $relative );
		foreach ( $segments as $segment ) {
			if ( '' === $segment || '.' === $segment || '..' === $segment ) {
				return false;
			}
		}
		if ( is_link( $file ) ) {
			return false;
		}
		$canonical_root   = realpath( $root );
		$canonical_parent = realpath( dirname( $file ) );
		if ( ! is_string( $canonical_root ) || ! is_string( $canonical_parent ) ) {
			return false;
		}
		$canonical_root   = rtrim( wp_normalize_path( $canonical_root ), '/' );
		$canonical_parent = rtrim( wp_normalize_path( $canonical_parent ), '/' );
		if ( $canonical_root !== $root || rtrim( wp_normalize_path( dirname( $file ) ), '/' ) !== $canonical_parent ) {
			return false;
		}
		if ( $canonical_parent !== $canonical_root
			&& ! str_starts_with( $canonical_parent, $canonical_root . '/' ) ) {
			return false;
		}
		// Setup guards contain no customer data and are needed before probing.
		if ( is_string( $content ) && in_array( dirname( $file ), array( $root, $root . '/logs', $root . '/backups' ), true ) ) {
			$guard = basename( $file );
			if ( ( 'index.html' === $guard && '' === $content )
				|| ( 'index.php' === $guard && '' === $content )
				|| ( '.htaccess' === $guard && "Options -Indexes\n<IfModule mod_authz_core.c>\nRequire all denied\n</IfModule>\n<IfModule !mod_authz_core.c>\nDeny from all\n</IfModule>\n" === $content )
				|| ( 'web.config' === $guard && "<?xml version=\"1.0\" encoding=\"UTF-8\"?>\n<configuration><system.webServer><security><authorization><remove users=\"*\" roles=\"\" verbs=\"\"/><add accessType=\"Deny\" users=\"*\"/></authorization></security><directoryBrowse enabled=\"false\"/></system.webServer></configuration>\n" === $content ) ) {
				return ! self::alternative_storage()
					|| self::alternative_layout_owned_or_empty( $root, self::DENY_APACHE, self::DENY_IIS );
			}
		}
		if ( self::alternative_storage() ) {
			// No operational writes before the root is owned and fully verified.
			// Only our marker transaction may create the initial marker.
			if ( ! self::storage_marker_valid( $root ) && ! ( self::$alternative_marker_write
				&& dirname( $file ) === $root
				&& preg_match( '/^\.aist-storage-marker\.json(?:\.tmp-[A-Za-z0-9]{8})?$/D', $name ) ) ) {
				return false;
			}
			if ( ! self::private_storage_http_safe( $root ) ) {
				return false;
			}
			// Extra subdirectories do not inherit an assumed PASS: verify actual parent.
			if ( ! in_array( $canonical_parent, array( $root, $root . '/logs', $root . '/backups' ), true ) ) {
				return self::private_storage_http_safe( $canonical_parent );
			}
			return true;
		}
		return self::private_storage_http_safe( $root );
	}

	/**
	 * Accept only an owned alternative or exact neutral bootstrap files.
	 *
	 * @param string $root Canonical alternative root.
	 * @param string $apache Expected Apache guard bytes.
	 * @param string $iis Expected IIS guard bytes.
	 * @return bool
	 */
	private static function alternative_layout_owned_or_empty( string $root, string $apache, string $iis ): bool {
		if ( ! self::storage_directory_path_safe( $root ) ) {
			return false; }
		if ( ! file_exists( $root ) && ! is_link( $root ) ) {
			return true; }
		$marker = trailingslashit( $root ) . self::STORAGE_MARKER;
		if ( file_exists( $marker ) || is_link( $marker ) ) {
			return self::storage_marker_valid( $root );
		}
		$guards = array(
			'index.html' => '',
			'index.php'  => '',
			'.htaccess'  => $apache,
			'web.config' => $iis,
		);
		foreach ( array( $root, $root . '/logs', $root . '/backups' ) as $directory ) {
			if ( ! self::storage_directory_path_safe( $directory ) ) {
				return false; }
			if ( ! file_exists( $directory ) && ! is_link( $directory ) ) {
				continue; }
			$items = Filesystem::scanDirectory( $directory );
			if ( ! is_array( $items ) ) {
				return false; }
			foreach ( $items as $item ) {
				if ( in_array( $item, array( '.', '..' ), true ) ) {
					continue; }
				$path = $directory . '/' . $item;
				if ( is_link( $path ) ) {
					return false; }
				if ( $directory === $root && in_array( $item, array( 'logs', 'backups' ), true ) && is_dir( $path ) ) {
					continue; }
				if ( ! array_key_exists( $item, $guards ) || ! is_file( $path )
					|| Filesystem::readFile( $path ) !== $guards[ $item ] ) {
					return false; }
			}
		}
		return true;
	}

	/**
	 * Verify the exact guard files for the alternative root and FREE subdirectories.
	 *
	 * @param string $root Canonical alternative root.
	 * @return bool
	 */
	private static function alternative_guards_ready( string $root ): bool {
		$guards = array(
			'index.html' => '',
			'index.php'  => '',
			'.htaccess'  => self::DENY_APACHE,
			'web.config' => self::DENY_IIS,
		);
		foreach ( array( $root, $root . '/logs', $root . '/backups' ) as $directory ) {
			if ( ! self::storage_directory_path_safe( $directory ) ) {
				return false; }
			foreach ( $guards as $name => $bytes ) {
				$path = $directory . '/' . $name;
				if ( is_link( $path ) || ! is_file( $path ) || Filesystem::readFile( $path ) !== $bytes ) {
					return false; }
			}
		}
		return true;
	}

	/**
     * One test per request, with no database cache. Verify real static HTTP
     * responses to random disposable bytes, never a user file. Unknown = deny.
     * This checks known URLs, not unknown webserver aliases or CDN mappings.
     *
     * @param string $directory Private storage path.
     * @return bool
     */
	private static function private_storage_http_safe( string $directory ): bool {
		return ! empty( self::storage_http_diagnostic( $directory )['ok'] );
	}

	/**
	 * Return a request-local privacy verdict independent of the operational log.
	 *
	 * @param string|null $directory Optional canonical storage directory.
	 * @return array
	 */
	public static function storage_http_diagnostic( ?string $directory = null ): array {
		static $checked = array();
		$directory      = $directory ?? self::storage_dir();
		// Cache by site, configured URL and path; multisite contexts must not share a verdict.
		$upload = wp_upload_dir( null, false );
		$key    = hash( 'sha256', home_url( '/' ) . "\0" . (string) ( $upload['baseurl'] ?? '' ) . "\0" . $directory );
		if ( ! array_key_exists( $key, $checked ) ) {
			$checked[ $key ] = array(
				'ok'   => false,
				'code' => 'STORAGE_HTTP_CHECK_IN_PROGRESS',
			);
			try {
				if ( self::alternative_storage() ) {
					$root = self::storage_dir();
					if ( ! self::alternative_layout_owned_or_empty( $root, self::DENY_APACHE, self::DENY_IIS )
						|| ! self::alternative_guards_ready( $root ) ) {
						unset( $checked[ $key ] );
						return array(
							'ok'   => false,
							'code' => 'STORAGE_ALTERNATIVE_LAYOUT_OR_GUARDS_UNVERIFIED',
						);
					}
					// A shared time budget across root and both FREE private subdirectories.
					$deadline = microtime( true ) + 24.0;
					$folders  = self::storage_dir() === $directory
						? array( $directory, $directory . '/logs', $directory . '/backups' ) : array( $directory );
					foreach ( $folders as $folder ) {
						$result = StorageHttpGuard::verify( $folder, true, $deadline );
						if ( empty( $result['ok'] ) ) {
							$result['storage_scope'] = $folder === $directory ? 'root' : basename( $folder );
							break;
						}
					}
					$checked[ $key ] = $result;
				} else {
					// When a historical root is shared across schemes, verify
					// both transports rather than trusting the request's scheme.
					$scheme_changed  = wp_parse_url( self::storage_identity(), PHP_URL_SCHEME )
						!== wp_parse_url( home_url( '/' ), PHP_URL_SCHEME );
					$checked[ $key ] = StorageHttpGuard::verify( $directory, $scheme_changed );
				}
			} catch ( \Throwable $e ) {
				$checked[ $key ] = array(
					'ok'   => false,
					'code' => 'STORAGE_HTTP_CHECK_EXCEPTION',
				);
			}
		}
		return $checked[ $key ];
	}

    /**
     * @return array<mixed>
     */
    private static function storage_marker_payload(): array
    {
        return [
            'plugin' => 'ai-seo-toolkit',
			'site_hash'          => hash( 'sha256', self::storage_identity() ),
            'created_by_version' => defined('AIST_VERSION') ? (string) AIST_VERSION : '',
        ];
    }

    private static function write_storage_marker(string $directory): bool
    {
        $marker = trailingslashit($directory) . self::STORAGE_MARKER;
        $payload = wp_json_encode(self::storage_marker_payload(), JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES);
        if (!is_string($payload)) {
            return false;
        }

        if (is_file($marker)) {
            $current = \AIST\Support\Filesystem::readFile($marker);
            $decoded = is_string($current) ? json_decode($current, true) : null;
            if (is_array($decoded) && ($decoded['plugin'] ?? '') === 'ai-seo-toolkit' && hash_equals((string)($decoded['site_hash'] ?? ''), (string)self::storage_marker_payload()['site_hash'])) {
                return true;
            }
        }

        return self::write_path_atomic($marker, $payload);
    }

    public static function storage_marker_valid(string $directory): bool
    {
		return self::marker_matches_site( $directory, self::storage_identity() );
	}

	/**
	 * Return the site identity used for the selected ownership marker.
	 *
	 * @return string
	 */
	private static function storage_identity(): string {
		if ( defined( 'DEV203C_QA_MODE' ) && true === DEV203C_QA_MODE ) {
			return home_url( '/' ); }
		return (string) ( self::storage_candidates()['site'] ?? home_url( '/' ) );
	}

	/**
	 * Verify the bounded ownership marker against the exact site identity.
	 *
	 * @param string $directory Canonical storage directory.
	 * @param string $site Site identity.
	 * @return bool
	 */
	private static function marker_matches_site( string $directory, string $site ): bool {
		if ( '' === $directory || ! self::storage_directory_path_safe( $directory ) ) {
			return false; }
        $marker = trailingslashit($directory) . self::STORAGE_MARKER;
		if ( ! is_file( $marker ) || is_link( $marker ) ) {
			return false; }
		$size = Filesystem::fileSize( $marker );
		if ( ! is_int( $size ) || $size < 1 || $size > 4096 ) {
			return false; }
		$raw     = Filesystem::readFile( $marker );
        $decoded = is_string($raw) ? json_decode($raw, true) : null;
		return is_array( $decoded ) && 'ai-seo-toolkit' === ( $decoded['plugin'] ?? '' )
            && is_string($decoded['site_hash'] ?? null)
			&& hash_equals( hash( 'sha256', $site ), $decoded['site_hash'] );
    }

    private static function copy_tree(string $source, string $target): bool
    {
        if (!is_dir($source)) return true;
        if (!is_dir($target) && !wp_mkdir_p($target)) return false;
        $items = \AIST\Support\Filesystem::scanDirectory($source);
        if (!is_array($items)) return false;
        foreach ($items as $item) {
            if ($item === '.' || $item === '..') continue;
			// Re-create neutral protection files in the new store rather
			// than copying executable index.php or host-specific ACLs.
			if ( in_array( $item, array( 'index.php', 'index.html', '.htaccess', 'web.config', self::STORAGE_MARKER ), true ) ) {
				continue;
			}
            $from = trailingslashit($source) . $item;
            $to = trailingslashit($target) . $item;
			if ( is_link( $from ) ) {
				return false;
			}
            if (is_dir($from)) {
                if (!self::copy_tree($from, $to)) return false;
            } elseif (is_file($from)) {
				// T3: copy ONLY known data formats, never executable plugin code.
				$ext = strtolower( (string) pathinfo( $from, PATHINFO_EXTENSION ) );
				if ( ! in_array( $ext, array( 'json', 'jsonl', 'log', 'txt', 'html', 'xml', 'csv', 'lock', 'bak', 'config' ), true ) ) {
					return false;
				}
                if (is_file($to)) {
                    $a = \AIST\Support\Filesystem::hashFile('sha256', $from); $b = \AIST\Support\Filesystem::hashFile('sha256', $to);
                    if (is_string($a) && is_string($b) && hash_equals($a, $b)) continue;
					// A conflict is not an invitation to overwrite or
					// silently shadow either version of customer history.
					return false;
                }
                if (!\AIST\Support\Filesystem::copy($from, $to)) return false;
				$old_hash = \AIST\Support\Filesystem::hashFile( 'sha256', $from );
				$new_hash = \AIST\Support\Filesystem::hashFile( 'sha256', $to );
				if ( ! is_string( $old_hash ) || ! is_string( $new_hash ) || ! hash_equals( $old_hash, $new_hash ) ) {
					return false;
				}
            }
        }
        return true;
    }

    private static function remove_tree(string $directory, string $ownedRoot): void
    {
        $directory = untrailingslashit(wp_normalize_path($directory));
        $ownedRoot = untrailingslashit(wp_normalize_path($ownedRoot));
        if ($directory === '' || $ownedRoot === '' || ($directory !== $ownedRoot && !str_starts_with($directory . '/', $ownedRoot . '/'))) return;
        if (is_link($directory)) { self::delete_file_compat($directory); return; }
        if (!is_dir($directory)) return;
        // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_scandir -- Known legacy plugin-owned storage migration.
        $items = \AIST\Support\Filesystem::scanDirectory($directory);
        if (!is_array($items)) return;
        foreach ($items as $item) {
            if ($item === '.' || $item === '..') continue;
            $rawPath = trailingslashit($directory) . $item;
            if (is_link($rawPath) || is_file($rawPath)) self::delete_file_compat($rawPath);
            elseif (is_dir($rawPath)) self::remove_tree($rawPath, $ownedRoot);
        }
        // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_rmdir -- Empty known legacy plugin-owned directory.
        \AIST\Support\Filesystem::removeDir($directory);
    }

    /**
     * Delete a file without depending on the wp_delete_file() return value,
     * which is unavailable on older supported WordPress releases.
     */
    private static function delete_file_compat(string $path): bool
    {
        if (!file_exists($path) && !is_link($path)) {
            return true;
        }
        wp_delete_file($path);
        clearstatcache(true, $path);
        return !file_exists($path) && !is_link($path);
    }

    private static function write_path_atomic(string $target, string $content): bool
    {
        $tmp = $target . '.tmp-' . wp_generate_password(8, false, false);
        // The centralized adapter preserves the locked temporary write and atomic same-filesystem move.
        $written = \AIST\Support\Filesystem::writeFile($tmp, $content, LOCK_EX);
        if ($written === false) {
            return false;
        }
		// Atomic move replaces a valid existing marker only on success.
        if (!\AIST\Support\Filesystem::move($tmp, $target)) {
            self::delete_file_compat($tmp);
            return false;
        }
        return true;
    }

    /**
     * Output an already encoded JSON/XML/CSV payload or strictly controlled markup.
     * Callers must use an exact Content-Type or an internally escaped/allow-listed
     * report generator. This helper never accepts raw request data.
     */
    public static function output_raw(string $content): void
    {
        // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Encoded payload or internally escaped/allow-listed markup.
        echo $content;
    }

    /**
     * Stream a validated local file in bounded chunks without loading it into memory.
     */
    public static function stream_file(string $path): bool
    {
        if (!is_file($path) || is_link($path) || !is_readable($path)) {
            return false;
        }

        $realPath = realpath($path);
        $storageRoot = realpath(self::storage_dir());
        if (!is_string($realPath) || !is_string($storageRoot)) {
            return false;
        }
        $realPath = wp_normalize_path($realPath);
        $storageRoot = untrailingslashit(wp_normalize_path($storageRoot));
        if ($realPath !== $storageRoot && !str_starts_with($realPath, $storageRoot . '/')) {
            return false;
        }

        // Streaming is required for multi-megabyte reports and split sitemaps.
        // phpcs:disable WordPress.WP.AlternativeFunctions.file_system_operations_fopen,WordPress.WP.AlternativeFunctions.file_system_operations_fread,WordPress.WP.AlternativeFunctions.file_system_operations_fclose,WordPress.Security.EscapeOutput.OutputNotEscaped
        $handle = \AIST\Support\Filesystem::open($path, 'rb');
        if ($handle === false) {
            return false;
        }
        while (!feof($handle)) {
            $chunk = \AIST\Support\Filesystem::read($handle, self::DOWNLOAD_CHUNK_BYTES);
            if ($chunk === false) {
                \AIST\Support\Filesystem::close($handle);
                return false;
            }
            echo $chunk;
        }
        \AIST\Support\Filesystem::close($handle);
        return true;
    }

    private static function write_placeholder_if_missing(string $path, string $content): bool
    {
        if (file_exists($path)) {
            return is_file($path);
        }

        return \AIST\Support\Filesystem::writeFile($path, $content, LOCK_EX) !== false;
    }

    /**
     * @param array<mixed> $context
     */
    private static function save_storage_status(bool $ok, string $message, array $context = []): void
    {
        update_option('aist_storage_setup_status', [
            'ok' => $ok,
            'message' => $message,
            'context' => $context,
            'time' => current_time('mysql'),
        ], false);
    }

    /**
     * @return array<mixed>
     */
    public static function storage_setup_status(): array
    {
        $status = get_option('aist_storage_setup_status', []);

        return is_array($status) ? $status : [];
    }

	/**
	 * Check the nearest existing ancestor before and after directory creation.
	 *
	 * @param string $directory Absolute directory path.
	 * @return bool
	 */
	private static function storage_directory_path_safe( string $directory ): bool {
		$current = rtrim( wp_normalize_path( $directory ), '/' );
		if ( '' === $current || preg_match( '~(?:^|/)\.\.?(?:/|$)~', $current ) ) {
			return false;
		}
		while ( ! file_exists( $current ) && ! is_link( $current ) ) {
			$parent = wp_normalize_path( dirname( $current ) );
			if ( $parent === $current || '' === $parent || '.' === $parent ) {
				return false;
			}
			$current = $parent;
		}
		$canonical = realpath( $current );
		return ! is_link( $current ) && is_dir( $current ) && is_string( $canonical )
			&& wp_normalize_path( $canonical ) === $current;
	}

    public static function is_writable_storage(): bool
    {
        if (!is_dir(self::storage_dir()) && !self::ensure_storage_dir()) {
            return false;
        }

		$directory = self::storage_dir();
		return self::storage_permissions_ok() && self::private_storage_http_safe( $directory ) && self::storage_marker_valid( $directory );
	}

	/** Read-only local directory eligibility; never creates a folder or authorizes a write. */
	public static function storage_permissions_ok(): bool {
		$directory = self::storage_dir();
		foreach ( array( $directory, self::logs_dir(), self::backups_dir() ) as $folder ) {
			if ( '' === $folder || ! is_dir( $folder ) || ! wp_is_writable( $folder ) || ! self::storage_directory_path_safe( $folder ) ) {
				return false;
			}
		}
		return true;
    }

    public static function file_path(string $filename): string
    {
		$storage_root = self::storage_dir();
		return '' !== $storage_root ? trailingslashit( $storage_root ) . sanitize_file_name( $filename ) : '';
    }

    public static function log_path(string $filename): string
    {
		$directory = self::logs_dir();
		return '' !== $directory ? trailingslashit( $directory ) . sanitize_file_name( $filename ) : '';
    }

    public static function backup_path(string $filename): string
    {
		$directory = self::backups_dir();
		return '' !== $directory ? trailingslashit( $directory ) . sanitize_file_name( $filename ) : '';
    }

    public static function write_backup_atomic(string $filename, string $content): bool
    {
        if (!self::ensure_storage_dir()) {
            return false;
        }
        return self::write_path_atomic(self::backup_path($filename), $content);
    }

    public static function read_file(string $filename): ?string
    {
        $path = self::file_path($filename);
        if (!is_file($path) || !is_readable($path)) {
            return null;
        }
        $content = \AIST\Support\Filesystem::readFile($path);
        return is_string($content) ? $content : null;
    }

    public static function write_atomic(string $filename, string $content, bool $log = false): bool
    {
        if (!self::ensure_storage_dir()) {
            return false;
        }
        $target = $log ? self::log_path($filename) : self::file_path($filename);
        return self::write_path_atomic($target, $content);
    }

    /**
     * @return array<mixed>
     */
    public static function file_status(string $filename): array
    {
        $path = self::file_path($filename);
        $exists = file_exists($path);
        $validation = $exists ? Validator::validate_export_file($path, $filename) : null;

        return [
            'exists' => $exists,
            'size' => $exists ? (int) \AIST\Support\Filesystem::fileSize($path) : 0,
            'size_human' => $exists ? size_format((int) \AIST\Support\Filesystem::fileSize($path), 2) : '-',
            'modified' => $exists ? date_i18n('Y-m-d H:i:s', (int) \AIST\Support\Filesystem::modifiedTime($path)) : '',
            'valid_xml' => str_ends_with($filename, '.xml') && is_array($validation) ? (bool) $validation['ok'] : null,
            'valid' => is_array($validation) ? (bool) $validation['ok'] : false,
            'validation_message' => is_array($validation) ? (string) $validation['message'] : AdminLanguage::text('file_not_generated'),
            'validation' => $validation,
        ];
    }

    /**
     * Remove code points forbidden by XML 1.0 while preserving TAB, LF and CR.
     *
     * Allowed XML 1.0 characters:
     * #x9, #xA, #xD, #x20-#xD7FF, #xE000-#xFFFD, #x10000-#x10FFFF.
     */
    public static function sanitize_xml_content(string $text): string
    {
        if (function_exists('wp_check_invalid_utf8')) {
            $text = wp_check_invalid_utf8($text, true);
        }

        if (
            function_exists('mb_check_encoding')
            && function_exists('mb_convert_encoding')
            && !mb_check_encoding($text, 'UTF-8')
        ) {
            $text = mb_convert_encoding($text, 'UTF-8', 'UTF-8');
        }

        $clean = preg_replace(
            '/[^\x{0009}\x{000A}\x{000D}\x{0020}-\x{D7FF}\x{E000}-\x{FFFD}\x{10000}-\x{10FFFF}]/u',
            '',
            $text
        );

        if ($clean === null) {
            $clean = preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/', '', $text);
        }

        return is_string($clean) ? $clean : '';
    }

    public static function clean_text(string $text): string
    {
        // Clean before stripping HTML and again after entity decoding because
        // a numeric HTML entity may decode into a forbidden control character.
        $text = self::sanitize_xml_content($text);
        $text = wp_strip_all_tags($text);
        $text = html_entity_decode($text, ENT_QUOTES | ENT_HTML5, get_bloginfo('charset'));
        $text = self::sanitize_xml_content($text);

        // Normalise ordinary whitespace and Unicode separator characters such
        // as NBSP/NNBSP. This prevents invisible leading/trailing spaces from
        // leaking into AI titles, summaries and Markdown link labels.
        $normalised = preg_replace('/[\p{Z}\s]+/u', ' ', $text);
        if ($normalised === null) {
            $normalised = preg_replace('/\s+/', ' ', $text);
        }
        return trim((string) $normalised);
    }

    public static function excerpt_from_post(\WP_Post $post, int $limit = 500): string
    {
        $text = !empty($post->post_excerpt) ? $post->post_excerpt : $post->post_content;
        $text = strip_shortcodes($text);
        $text = self::clean_text($text);
        return function_exists('mb_substr') ? mb_substr($text, 0, $limit) : substr($text, 0, $limit);
    }

    /**
     * Create an AI-facing excerpt without cutting the final word. When a
     * sensible sentence ending is available near the limit it is preferred;
     * otherwise the last whitespace boundary is used.
     */
    public static function excerpt_from_post_safe(\WP_Post $post, int $limit = 500): string
    {
        $text = !empty($post->post_excerpt) ? $post->post_excerpt : $post->post_content;
        $text = strip_shortcodes($text);
        return self::truncate_text(self::clean_text($text), $limit);
    }

    public static function truncate_text(string $text, int $limit = 500, string $suffix = '…'): string
    {
        $text = self::clean_text($text);
        if ($text === '' || $limit <= 0) {
            return '';
        }

        $length = function_exists('mb_strlen') ? mb_strlen($text) : strlen($text);
        if ($length <= $limit) {
            return $text;
        }

        $suffixLength = function_exists('mb_strlen') ? mb_strlen($suffix) : strlen($suffix);
        $target = max(1, $limit - $suffixLength);
        $candidate = function_exists('mb_substr') ? mb_substr($text, 0, $target) : substr($text, 0, $target);
        $minimumBoundary = (int) floor($target * 0.60);

        $sentencePosition = -1;
        foreach (['.', '!', '?'] as $punctuation) {
            $position = function_exists('mb_strrpos')
                ? mb_strrpos($candidate, $punctuation)
                : strrpos($candidate, $punctuation);
            if ($position !== false && $position > $sentencePosition) {
                $sentencePosition = (int) $position;
            }
        }

        if ($sentencePosition >= $minimumBoundary) {
            $candidate = function_exists('mb_substr')
                ? mb_substr($candidate, 0, $sentencePosition + 1)
                : substr($candidate, 0, $sentencePosition + 1);
        } else {
            $spacePosition = function_exists('mb_strrpos')
                ? mb_strrpos($candidate, ' ')
                : strrpos($candidate, ' ');
            if ($spacePosition !== false && $spacePosition >= $minimumBoundary) {
                $candidate = function_exists('mb_substr')
                    ? mb_substr($candidate, 0, (int) $spacePosition)
                    : substr($candidate, 0, (int) $spacePosition);
            }
        }

        $candidate = rtrim($candidate, " \t\n\r\0\x0B.,!?;:-");
        return $candidate !== '' ? $candidate . $suffix : '';
    }

    /**
     * Return a stable non-empty title for machine-facing exports. The method
     * never fetches public HTML and therefore remains safe for large batches.
     */
    public static function title_from_post(\WP_Post $post): string
    {
        $title = self::clean_text((string) get_the_title($post));
        if ($title !== '') {
            return $title;
        }

        if (function_exists('get_post_meta')) {
            foreach (['_yoast_wpseo_title', 'rank_math_title', '_aioseo_title'] as $metaKey) {
                $rawMeta = get_post_meta($post->ID, $metaKey, true);
                $candidate = is_scalar($rawMeta) ? self::clean_text((string) $rawMeta) : '';
                if (
                    $candidate !== ''
                    && !preg_match('/%%[^%]+%%|%[a-z0-9_]+%|\{\{[^}]+\}\}/iu', $candidate)
                ) {
                    return $candidate;
                }
            }
        }

        $slug = self::clean_text(str_replace(['-', '_'], ' ', $post->post_name));
        if ($slug !== '' && !ctype_digit(str_replace(' ', '', $slug))) {
            return function_exists('mb_convert_case')
                ? mb_convert_case($slug, MB_CASE_TITLE, 'UTF-8')
                : ucwords($slug);
        }

        $contentLead = self::excerpt_from_post_safe($post, 100);
        if ($contentLead !== '') {
            return $contentLead;
        }

        $language = function_exists('get_locale') ? strtolower(substr((string) get_locale(), 0, 2)) : 'en';
        $type = $post->post_type;
        $labels = [
            'cs' => ['page' => 'Stránka bez názvu', 'product' => 'Produkt bez názvu', 'post' => 'Příspěvek bez názvu'],
            'sk' => ['page' => 'Stránka bez názvu', 'product' => 'Produkt bez názvu', 'post' => 'Príspevok bez názvu'],
            'de' => ['page' => 'Seite ohne Titel', 'product' => 'Produkt ohne Titel', 'post' => 'Beitrag ohne Titel'],
            'en' => ['page' => 'Untitled page', 'product' => 'Untitled product', 'post' => 'Untitled post'],
        ];
        $languageLabels = $labels[$language] ?? $labels['en'];
        $label = $languageLabels[$type] ?? $languageLabels['post'];
        return $label . ' #' . (int) $post->ID;
    }

    public static function markdown_link(string $title, string $url): string
    {
        return '- [' . self::clean_text($title) . '](' . esc_url_raw($url) . ')';
    }

    public static function xml_header(bool $ai = false): string
    {
        $xml = '<?xml version="1.0" encoding="UTF-8"?>' . PHP_EOL;
        $xml .= $ai
            ? '<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9" xmlns:ai="https://www.example.com/ai-sitemap/1.0">' . PHP_EOL
            : '<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">' . PHP_EOL;
        return $xml;
    }

    public static function xml_footer(): string
    {
        return '</urlset>' . PHP_EOL;
    }

    public static function xml_url(string $loc, string $lastmod = '', string $changefreq = 'weekly', string $priority = '0.8'): string
    {
        $xml  = "  <url>\n";
        $xml .= "    <loc>" . esc_url($loc) . "</loc>\n";
        if ($lastmod !== '') {
            $xml .= "    <lastmod>" . esc_html($lastmod) . "</lastmod>\n";
        }
        $xml .= "    <changefreq>" . esc_html($changefreq) . "</changefreq>\n";
        $xml .= "    <priority>" . esc_html($priority) . "</priority>\n";
        $xml .= "  </url>\n";
        return $xml;
    }

    public static function batch_size(): int
    {
        $size = (int) get_option('aist_batch_size', 100);
        if ($size < 25) return 25;
        if ($size > 500) return 500;
        return $size;
    }

    public static function generation_mode_label(string $mode): string
    {
        return match ($mode) {
            'daily' => AdminLanguage::text('daily'),
            'weekly' => AdminLanguage::text('weekly'),
            'monthly' => AdminLanguage::text('monthly'),
            default => AdminLanguage::text('manual_only'),
        };
    }

    public static function safe_memory_note(): string
    {
        $mode = (string) get_option('aist_generation_mode', 'manual');
        return AdminLanguage::text('safe_memory_mode_prefix') . self::generation_mode_label($mode) . ', batch: ' . self::batch_size() . AdminLanguage::text('safe_memory_sitemap_part') . LargeSitemaps::urls_per_file() . ' URL, PHP memory_limit: ' . ini_get('memory_limit');
    }

    public static function current_site_url(string $path = '/'): string
    {
        /*
         * Generated discovery files must always use the configured canonical
         * WordPress home URL. Request headers and is_ssl() can describe a proxy,
         * an alternate www host or an internal HTTP request and must not leak
         * into persistent sitemap output.
         */
        $path = '/' . ltrim($path, '/');
        return esc_url_raw(home_url($path));
    }

    public static function root_files_allowed(string $filename = ''): bool
    {
        if (!function_exists('is_multisite') || !is_multisite()) return true;
        if (function_exists('is_main_site') && is_main_site()) return true;

        // These filenames are physically shared by all sites in a network.
        return !in_array(sanitize_file_name($filename), ['robots.txt', 'ai-sitemap.xml', 'ai-index.xml'], true);
    }

    public static function write_root_file(string $filename, string $content): bool
    {
        $filename = sanitize_file_name($filename);
        if (!self::root_files_allowed($filename)) {
            return false;
        }

        $target = \AIST\Support\Filesystem::publicRootPath($filename);

        // T3: generated AI URLs are virtual. Never modify root files of
        // another plugin or the website owner, even with a legacy opt-in.
        if ( '' !== $target && ( file_exists( $target ) || is_link( $target ) ) ) {
            Logger::warning(
                'Existing physical public file shadows the virtual output; administrator review required.',
                array( 'file' => $filename )
            );
            return false;
        }

        return true;
    }
}
