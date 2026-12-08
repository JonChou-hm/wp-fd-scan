<?php
/**
 * Manages the advanced-cache.php drop-in and the WP_CACHE constant.
 *
 * The drop-in runs before WordPress fully boots, so it can serve a cached
 * page in a few milliseconds. We copy a template into wp-content/ and flip
 * WP_CACHE on in wp-config.php.
 *
 * @package Optimazz
 */

namespace Optimazz\Modules\Cache;

defined( 'ABSPATH' ) || exit;

class Dropin {

	const DROPIN_PATH = WP_CONTENT_DIR . '/advanced-cache.php';

	/**
	 * Path to our template shipped inside the plugin.
	 *
	 * @return string
	 */
	private static function template() {
		return OPTIMAZZ_DIR . 'includes/Modules/Cache/dropin-template.php';
	}

	/**
	 * Install the drop-in if it is ours-or-absent, and enable WP_CACHE.
	 *
	 * @return bool True if the drop-in is in place after the call.
	 */
	public static function ensure_installed() {
		// Ours AND still pointing at a readable, current engine — nothing to do.
		if ( self::is_current() ) {
			return true;
		}
		// Refuse to clobber another caching plugin's drop-in.
		if ( file_exists( self::DROPIN_PATH ) && ! self::is_ours() ) {
			return false;
		}
		// Absent, or ours-but-stale (its baked-in engine path no longer resolves
		// because the plugin folder moved/was recreated by an update) — (re)write
		// it with the correct path so caching keeps engaging.
		return self::install();
	}

	/**
	 * Render the template (injecting the engine path) into wp-content/ and flip WP_CACHE.
	 *
	 * @return bool
	 */
	public static function install() {
		if ( ! \Optimazz\Core\Settings::server_features_allowed() ) {
			return false; // advanced-cache.php is shared by every site of a network.
		}
		$fs = self::filesystem();
		if ( ! $fs || ! $fs->is_readable( self::template() ) ) {
			return false;
		}
		$contents = $fs->get_contents( self::template() );
		if ( false === $contents ) {
			return false;
		}
		$engine   = OPTIMAZZ_DIR . 'includes/Modules/Cache/engine.php';
		$contents = str_replace( '%%OPTIMAZZ_ENGINE%%', $engine, $contents );

		$ok = $fs->put_contents( self::DROPIN_PATH, $contents );
		self::forget_compiled( self::DROPIN_PATH );
		if ( $ok ) {
			self::set_wp_cache( true );
		}
		return $ok;
	}

	/**
	 * Initialize and return the WP_Filesystem instance (direct method).
	 *
	 * @return \WP_Filesystem_Base|null
	 */
	private static function filesystem() {
		global $wp_filesystem;
		if ( ! function_exists( 'WP_Filesystem' ) ) {
			require_once ABSPATH . 'wp-admin/includes/file.php';
		}
		if ( ! $wp_filesystem ) {
			WP_Filesystem();
		}
		return $wp_filesystem instanceof \WP_Filesystem_Base ? $wp_filesystem : null;
	}

	/**
	 * Remove our drop-in (only if it is ours) and turn WP_CACHE off.
	 *
	 * @return void
	 */
	public static function uninstall() {
		$ours = self::is_ours();
		if ( $ours ) {
			wp_delete_file( self::DROPIN_PATH ); // phpcs:ignore WordPress.PHP.NoSilencedErrors
		}
		// Only switch WP_CACHE off when no OTHER plugin's drop-in is in place.
		// WP_CACHE is shared: if WP Rocket / LiteSpeed / W3TC … owns
		// advanced-cache.php, turning it off here would silently disable that
		// plugin's page cache whenever Optimazz's cache is switched off or
		// Optimazz is deactivated.
		if ( $ours || ! file_exists( self::DROPIN_PATH ) ) {
			self::set_wp_cache( false );
		}
	}

	/**
	 * Read the installed drop-in's contents for a read-only status check.
	 *
	 * Uses a plain file read on purpose: this runs on every cache MISS via
	 * Manager::ensure(), and spinning up WP_Filesystem (which loads
	 * wp-admin/includes/file.php and probes the FS) on the front end just to
	 * read our own file is needless per-request overhead. WP_Filesystem is
	 * still used for WRITES (install / set_wp_cache).
	 *
	 * @return string Drop-in contents, or '' if absent/unreadable.
	 */
	private static function read_dropin() {
		if ( ! is_readable( self::DROPIN_PATH ) ) {
			return '';
		}
		$c = @file_get_contents( self::DROPIN_PATH ); // phpcs:ignore WordPress.WP.AlternativeFunctions,WordPress.PHP.NoSilencedErrors -- read-only status check of our own drop-in on the request hot path.
		return false === $c ? '' : (string) $c;
	}

	/**
	 * Whether the installed drop-in belongs to Optimazz.
	 *
	 * @return bool
	 */
	public static function is_ours() {
		$head = self::read_dropin();
		return '' !== $head && false !== strpos( $head, 'OPTIMAZZ_DROPIN' );
	}

	/**
	 * Whether the installed drop-in is ours AND still wired to a readable,
	 * current engine. A drop-in whose baked-in engine path no longer resolves
	 * (plugin folder moved/renamed/recreated by an update) is "ours" but dead —
	 * WordPress keeps loading it while it silently caches nothing — so it must
	 * be rewritten. This is the check that repairs "caching stopped after an
	 * update".
	 *
	 * @return bool
	 */
	public static function is_current() {
		$head = self::read_dropin();
		if ( '' === $head || false === strpos( $head, 'OPTIMAZZ_DROPIN' ) ) {
			return false;
		}
		$engine = OPTIMAZZ_DIR . 'includes/Modules/Cache/engine.php';
		return false !== strpos( $head, $engine ) && is_readable( $engine );
	}

	/**
	 * Static status of the caching prerequisites, so the admin can see whether
	 * page caching can actually engage (a page cache that never installs its
	 * drop-in silently adds request overhead instead of speeding the site up).
	 *
	 * @return array<string,bool>
	 */
	public static function health() {
		$installed = file_exists( self::DROPIN_PATH );
		$ours      = self::is_ours();
		$config    = ABSPATH . 'wp-config.php';

		return array(
			'dropin_installed'  => $installed,
			'dropin_ours'       => $ours,
			'conflict'          => $installed && ! $ours, // another plugin owns advanced-cache.php.
			'conflict_name'     => ( $installed && ! $ours ) ? self::conflict_name() : '',
			'wp_cache'          => defined( 'WP_CACHE' ) && WP_CACHE,
			'wpconfig_writable' => is_writable( $config ), // phpcs:ignore WordPress.WP.AlternativeFunctions
			'content_writable'  => is_writable( WP_CONTENT_DIR ), // phpcs:ignore WordPress.WP.AlternativeFunctions
			'active_conflicts'  => self::active_cache_plugins(),
		);
	}

	/**
	 * Known page-caching plugins (main file => display name). Used to detect a
	 * conflicting cache plugin that is still active after a take-over (it can
	 * reclaim advanced-cache.php), and to allow deactivating only these.
	 *
	 * @return array<string,string>
	 */
	public static function known_cache_plugins() {
		return array(
			'wp-rocket/wp-rocket.php'                    => 'WP Rocket',
			'w3-total-cache/w3-total-cache.php'          => 'W3 Total Cache',
			'wp-super-cache/wp-cache.php'                => 'WP Super Cache',
			'litespeed-cache/litespeed-cache.php'        => 'LiteSpeed Cache',
			'wp-fastest-cache/wpFastestCache.php'        => 'WP Fastest Cache',
			'breeze/breeze.php'                          => 'Breeze',
			'cache-enabler/cache-enabler.php'            => 'Cache Enabler',
			'comet-cache/comet-cache.php'                => 'Comet Cache',
			'surge/surge.php'                            => 'Surge',
			'sg-cachepress/sg-cachepress.php'            => 'SiteGround Optimizer',
			'hummingbird-performance/wp-hummingbird.php' => 'Hummingbird',
			'swift-performance-lite/performance.php'     => 'Swift Performance',
			'swift-performance/performance.php'          => 'Swift Performance',
			'seraphinite-accelerator/plugin_root.php'    => 'Seraphinite Accelerator',
			'flying-press/flying-press.php'              => 'FlyingPress',
			'wp-optimize/wp-optimize.php'                => 'WP-Optimize',
			'nitropack/main.php'                         => 'NitroPack',
		);
	}

	/**
	 * Active known cache plugins (other than Optimazz) that may reclaim the
	 * drop-in — so the admin can be prompted to deactivate them.
	 *
	 * @return array<int,array{file:string,name:string}>
	 */
	public static function active_cache_plugins() {
		$active = (array) get_option( 'active_plugins', array() );
		if ( is_multisite() ) {
			$active = array_merge( $active, array_keys( (array) get_site_option( 'active_sitewide_plugins', array() ) ) );
		}
		$out = array();
		foreach ( $active as $file ) {
			$name = self::known_cache_plugin_name( (string) $file );
			if ( '' !== $name ) {
				$out[] = array(
					'file' => (string) $file,
					'name' => $name,
				);
			}
		}
		return $out;
	}

	/**
	 * Name of a known cache plugin for a plugin file, or '' if it isn't one.
	 *
	 * Tolerates a renamed folder with a suffix (e.g. "wp-rocket-main/wp-rocket.php"
	 * from a GitHub download, or Seraphinite's "-ext" full edition), but the main
	 * file name must match exactly, so an arbitrary plugin never qualifies.
	 *
	 * @param string $file Plugin file relative to the plugins dir.
	 * @return string
	 */
	public static function known_cache_plugin_name( $file ) {
		$known = self::known_cache_plugins();
		if ( isset( $known[ $file ] ) ) {
			return $known[ $file ];
		}
		$parts = explode( '/', $file );
		if ( 2 !== count( $parts ) ) {
			return '';
		}
		foreach ( $known as $known_file => $name ) {
			list( $dir, $main ) = explode( '/', $known_file );
			if ( $main === $parts[1] && 0 === strpos( $parts[0], $dir . '-' ) ) {
				return $name;
			}
		}
		return '';
	}

	/**
	 * Who owns advanced-cache.php when it isn't Optimazz.
	 *
	 * @return array{name:string,file:string}|null Null when there is no conflict.
	 *               'file' is the owner's active plugin file ('' if not active/known).
	 */
	public static function conflict_owner() {
		if ( ! file_exists( self::DROPIN_PATH ) || self::is_ours() ) {
			return null;
		}
		$name = self::conflict_name();
		$file = '';
		if ( '' !== $name ) {
			foreach ( self::active_cache_plugins() as $plugin ) {
				if ( $plugin['name'] === $name ) {
					$file = $plugin['file'];
					break;
				}
			}
		}
		return array(
			'name' => $name,
			'file' => $file,
		);
	}

	/**
	 * Best-effort name of the plugin that owns the foreign advanced-cache.php,
	 * read from the file's own header/markers, so the admin knows what it is.
	 *
	 * @return string
	 */
	private static function conflict_name() {
		$head = substr( self::read_dropin(), 0, 1500 );
		$known = array(
			'WP Rocket'          => 'wp-rocket',
			'LiteSpeed Cache'    => 'litespeed',
			'W3 Total Cache'     => 'w3-total-cache|w3tc',
			'WP Super Cache'     => 'wp-super-cache|wp_cache_',
			'WP Fastest Cache'   => 'wp-fastest-cache|wpfc',
			'Breeze'             => 'breeze',
			'Cache Enabler'      => 'cache-enabler|cache_enabler',
			'Comet Cache'        => 'comet-cache|comet_cache',
			'Surge'              => 'surge',
			'Hummingbird'        => 'hummingbird|wphb',
			'Swift Performance'  => 'swift-performance|swift_performance',
			'Autoptimize'        => 'autoptimize',
			'SiteGround Optimizer'=> 'sg-cachepress|siteground',
			'Seraphinite Accelerator' => 'seraphinite|seraph_accel',
			'FlyingPress'        => 'flying-press|flyingpress',
			'WP-Optimize'        => 'wp-optimize|wpo_cache',
			'NitroPack'          => 'nitropack',
		);
		foreach ( $known as $label => $needle ) {
			if ( preg_match( '#' . $needle . '#i', $head ) ) {
				return $label;
			}
		}
		return '';
	}

	/**
	 * Make PHP's opcode cache drop its compiled copy of a file we rewrote
	 * (wp-config.php, advanced-cache.php), so the change applies on the very
	 * next request instead of after the next timestamp check.
	 *
	 * @param string $file Absolute path.
	 * @return void
	 */
	private static function forget_compiled( $file ) {
		if ( function_exists( 'opcache_invalidate' ) ) {
			@opcache_invalidate( $file, true ); // phpcs:ignore WordPress.PHP.NoSilencedErrors -- may be restricted by opcache.restrict_api.
		}
	}

	/**
	 * Forcefully make Optimazz the caching drop-in — overwrite whatever
	 * advanced-cache.php is present and enable WP_CACHE. Used by the admin
	 * "Take over caching" action after an explicit confirmation, when another
	 * caching plugin's drop-in is blocking Optimazz from caching at all.
	 *
	 * @return bool True if our drop-in is now in place.
	 */
	public static function take_over() {
		return self::install(); // install() overwrites the file and flips WP_CACHE.
	}

	/**
	 * Live check: is the front page actually being served from cache? Fires a
	 * same-origin anonymous request and reads the X-Optimazz-Cache header. Two
	 * requests, because the first may only just warm a cold URL.
	 *
	 * @return string 'hit', 'miss', or 'unknown'.
	 */
	public static function live_check() {
		$home = home_url( '/' );
		// Same-origin only — home_url is the site itself, so no SSRF surface.
		for ( $i = 0; $i < 2; $i++ ) {
			$res = wp_remote_get(
				$home,
				array(
					'timeout'   => 6,
					'blocking'  => true,
					'sslverify' => false,
					'headers'   => array( 'X-Optimazz-HealthCheck' => '1' ),
				)
			);
			if ( is_wp_error( $res ) ) {
				return 'unknown';
			}
			$header = wp_remote_retrieve_header( $res, 'x-optimazz-cache' );
			if ( in_array( strtoupper( (string) $header ), array( 'HIT', 'STALE' ), true ) ) {
				return 'hit'; // STALE: served from the cache while the page is rebuilt.
			}
		}
		return 'miss';
	}

	/**
	 * Toggle the WP_CACHE constant in wp-config.php.
	 *
	 * @param bool $enabled Desired state.
	 * @return bool
	 */
	private static function set_wp_cache( $enabled ) {
		// Multisite: wp-config.php is shared by the whole network, so a subsite
		// never edits it — not even to turn WP_CACHE off. Removing our drop-in is
		// enough to stop caching (WordPress only loads advanced-cache.php if the
		// file exists).
		if ( ! \Optimazz\Core\Settings::server_features_allowed() ) {
			return false;
		}
		$config = ABSPATH . 'wp-config.php';
		if ( ! is_writable( $config ) ) { // phpcs:ignore WordPress.WP.AlternativeFunctions
			// Surface the problem; caching cannot engage without WP_CACHE.
			set_transient( 'optimazz_wpconfig_unwritable', 1, DAY_IN_SECONDS );
			return false;
		}
		delete_transient( 'optimazz_wpconfig_unwritable' );

		$fs = self::filesystem();
		if ( ! $fs ) {
			return false;
		}
		$contents = $fs->get_contents( $config );
		if ( false === $contents ) {
			return false;
		}
		$original = $contents;
		$line = "define( 'WP_CACHE', " . ( $enabled ? 'true' : 'false' ) . " ); // Added by Optimazz";

		// Replace our own previous line idempotently; else any existing WP_CACHE
		// define on its own line; else inject right after the opening tag.
		if ( preg_match( "/^\s*define\(\s*['\"]WP_CACHE['\"][^;]*\);\s*\/\/ Added by Optimazz.*$/m", $contents ) ) {
			$contents = preg_replace( "/^\s*define\(\s*['\"]WP_CACHE['\"][^;]*\);\s*\/\/ Added by Optimazz.*$/m", $line, $contents, 1 );
		} elseif ( preg_match( "/^\s*define\(\s*['\"]WP_CACHE['\"][^;]*\);.*$/m", $contents ) ) {
			// Consume the whole line, including any trailing comment left by
			// another caching plugin, so markers cannot accumulate.
			$contents = preg_replace( "/^\s*define\(\s*['\"]WP_CACHE['\"][^;]*\);.*$/m", $line, $contents, 1 );
		} else {
			$contents = preg_replace( '/^<\?php/', "<?php\n" . $line, $contents, 1 );
		}

		// Page caching cannot run unless WP_CACHE is defined in wp-config.php
		// (WordPress reads it before advanced-cache.php loads), so — like the
		// core caching plugins — we toggle that single line here via
		// WP_Filesystem. Nothing else in the file is touched — and the file is
		// not rewritten at all when the line is already right.
		if ( $contents === $original ) {
			return true;
		}
		$ok = $fs->put_contents( $config, $contents );
		self::forget_compiled( $config ); // WP_CACHE must take effect on the next request.
		return $ok;
	}
}
