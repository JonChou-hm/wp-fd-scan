<?php
/**
 * Multisite network support.
 *
 * On a network, page caching is one install-wide feature: wp-config.php
 * (WP_CACHE), wp-content/advanced-cache.php, the cache folder and .htaccess
 * are shared by every site. So its main switches live here, in a network
 * (site) option managed by the super admin, and this class is the only code
 * allowed to write those shared files on multisite. Each site keeps its own
 * settings for everything else, plus its own cache exclusions, which the
 * engine reads from a per-site rules file.
 *
 * @package Optimazz
 */

namespace Optimazz\Core;

use Optimazz\Modules\Cache\BrowserCache;
use Optimazz\Modules\Cache\Dropin;
use Optimazz\Modules\Cache\Manager;
use Optimazz\Modules\Cache\Preloader;

defined( 'ABSPATH' ) || exit;

class Network {

	/**
	 * Network option (wp_sitemeta) holding the network page-cache settings.
	 */
	const OPTION = 'optimazz_network';

	/**
	 * Network option recording the version that last synced the shared files.
	 */
	const VERSION_KEY = 'optimazz_network_version';

	/**
	 * True while a network action is writing the shared files (see
	 * Settings::server_features_allowed()).
	 *
	 * @var bool
	 */
	private static $writing = false;

	/**
	 * Whether a sync is already queued for the end of this request.
	 *
	 * @var bool
	 */
	private static $queued = false;

	/**
	 * Network page-cache settings and their defaults. These keys override the
	 * same keys of each site's "cache" settings on multisite.
	 *
	 * @return array
	 */
	public static function defaults() {
		return array(
			'enabled'          => false,
			'cache_mobile'     => true,
			'cache_logged_in'  => false,
			'lifespan_hours'   => 0,
			'serve_stale'      => true,
			'preload'          => true,
			'preload_interval' => 'twicedaily',
			'browser_cache'    => false,
		);
	}

	/**
	 * Current network settings (merged over defaults).
	 *
	 * @return array
	 */
	public static function settings() {
		$stored = get_site_option( self::OPTION, array() );
		return array_merge( self::defaults(), is_array( $stored ) ? array_intersect_key( $stored, self::defaults() ) : array() );
	}

	/**
	 * Whether page caching is switched on for the network.
	 *
	 * @return bool
	 */
	public static function cache_enabled() {
		return is_multisite() && ! empty( self::settings()['enabled'] );
	}

	/**
	 * Sanitize and store new network settings, then apply them.
	 *
	 * @param array $in Raw settings.
	 * @return array Stored settings.
	 */
	public static function save( array $in ) {
		$clean = array();
		foreach ( self::defaults() as $key => $default ) {
			$value = array_key_exists( $key, $in ) ? $in[ $key ] : $default;
			if ( is_bool( $default ) ) {
				$clean[ $key ] = (bool) rest_sanitize_boolean( $value );
			} elseif ( 'lifespan_hours' === $key ) {
				$clean[ $key ] = max( 0, min( 720, (int) $value ) );
			} else {
				$clean[ $key ] = in_array( $value, array( 'hourly', 'twicedaily', 'daily' ), true ) ? $value : $default;
			}
		}
		update_site_option( self::OPTION, $clean );
		self::sync();
		return $clean;
	}

	/**
	 * Change network settings (full or partial) and apply them: save and sync,
	 * then rebuild every site's cache when the change affects cached pages
	 * (on/off, mobile split, logged-in caching, lifetime). The preload schedule
	 * and browser-cache headers don't — the cache is kept then.
	 *
	 * @param array $in New values; keys left out keep their current value.
	 * @return array{settings:array,purged:bool}
	 */
	public static function update( array $in ) {
		$before = self::settings();
		$after  = self::save( array_merge( $before, $in ) );
		$purged = false;
		foreach ( array( 'enabled', 'cache_mobile', 'cache_logged_in', 'lifespan_hours' ) as $key ) {
			if ( $before[ $key ] !== $after[ $key ] ) {
				self::purge_sites( 0, false );
				$purged = true;
				break;
			}
		}
		return array(
			'settings' => $after,
			'purged'   => $purged,
		);
	}

	/**
	 * Whether shared files may be written right now (a network action is running).
	 *
	 * @return bool
	 */
	public static function is_writing() {
		return self::$writing;
	}

	/**
	 * Whether Optimazz is network-activated.
	 *
	 * @return bool
	 */
	public static function network_active() {
		if ( ! function_exists( 'is_plugin_active_for_network' ) ) {
			require_once ABSPATH . 'wp-admin/includes/plugin.php';
		}
		return is_multisite() && is_plugin_active_for_network( OPTIMAZZ_BASENAME );
	}

	/**
	 * Every site of the network, with whether Optimazz runs (and may cache) there.
	 * Archived, spam and deleted sites are listed as inactive.
	 *
	 * @return array<int,array{id:int,host:string,path:string,active:bool}>
	 */
	public static function sites() {
		$network = self::network_active();
		$out     = array();
		foreach ( get_sites( array( 'number' => 0 ) ) as $site ) {
			$public = ! $site->archived && ! $site->spam && ! $site->deleted;
			$active = $public && ( $network || in_array( OPTIMAZZ_BASENAME, (array) get_blog_option( (int) $site->blog_id, 'active_plugins', array() ), true ) );
			$out[]  = array(
				'id'     => (int) $site->blog_id,
				'host'   => strtolower( (string) $site->domain ),
				'path'   => '/' . trim( (string) $site->path, '/' ) . ( '/' === $site->path ? '' : '/' ),
				'active' => $active,
			);
		}
		return $out;
	}

	/**
	 * Purge cached pages and queue a rebuild where preloading is on.
	 *
	 * @param int  $site_id       One site, or 0 for every cached site.
	 * @param bool $force_preload Also preload when automatic preload is off.
	 * @return int Number of sites purged.
	 */
	public static function purge_sites( $site_id = 0, $force_preload = false ) {
		// Rebuild right away when automatic preload is on, or when asked to
		// ("Clear & Preload").
		$preload = self::cache_enabled() && ( $force_preload || ! empty( self::settings()['preload'] ) );
		$count   = 0;
		foreach ( self::sites() as $site ) {
			if ( ( $site_id && $site['id'] !== (int) $site_id ) || ! $site['active'] ) {
				continue;
			}
			switch_to_blog( $site['id'] );
			Manager::storage()->purge_all(); // This site's pages only.
			if ( $preload ) {
				Preloader::queue_soon();
			}
			restore_current_blog();
			++$count;
		}
		return $count;
	}

	/**
	 * Switch to a site so its own page addresses can be built (preloading it
	 * from Network Admin or WP-CLI). switch_to_blog() keeps the CURRENT site's
	 * link rules, so without this a subsite's category, tag and custom post
	 * type links get the main site's "/blog/" prefix and return 404.
	 *
	 * @param int $id Site ID.
	 * @return void
	 */
	public static function switch_to( $id ) {
		switch_to_blog( (int) $id );
		self::reload_link_rules();
	}

	/**
	 * Switch back after switch_to().
	 *
	 * @return void
	 */
	public static function restore() {
		restore_current_blog();
		self::reload_link_rules();
	}

	/**
	 * Rebuild the in-memory link rules for the current site: its permalink
	 * structure, and the taxonomy / post type link formats built from it.
	 *
	 * @return void
	 */
	private static function reload_link_rules() {
		global $wp_rewrite;
		if ( ! $wp_rewrite instanceof \WP_Rewrite ) {
			return;
		}
		$wp_rewrite->init();
		foreach ( get_taxonomies( array(), 'objects' ) as $taxonomy ) {
			if ( ! empty( $taxonomy->rewrite ) && method_exists( $taxonomy, 'add_rewrite_rules' ) ) {
				$taxonomy->add_rewrite_rules();
			}
		}
		foreach ( get_post_types( array(), 'objects' ) as $type ) {
			if ( ! empty( $type->rewrite ) && method_exists( $type, 'add_rewrite_rules' ) ) {
				$type->add_rewrite_rules();
			}
		}
	}

	/**
	 * Whether Optimazz caches the given site.
	 *
	 * @param int $id Site ID.
	 * @return bool
	 */
	public static function is_cached_site( $id ) {
		foreach ( self::sites() as $site ) {
			if ( $site['id'] === (int) $id ) {
				return $site['active'];
			}
		}
		return false;
	}

	/**
	 * Cache rules of the current site (its own exclusions), for the engine.
	 *
	 * @return array
	 */
	public static function current_site_rules() {
		$cache = ( new Settings() )->for_module( 'cache' );
		$rules = array();
		foreach ( array( 'ignored_query_args', 'excluded_uris', 'excluded_cookies', 'excluded_user_agents', 'vary_cookies' ) as $key ) {
			$rules[ $key ] = isset( $cache[ $key ] ) ? array_values( (array) $cache[ $key ] ) : array();
		}
		return $rules;
	}

	/**
	 * Write the current site's own rules file (allowed for any site: it only
	 * touches that site's file).
	 *
	 * @return void
	 */
	public static function write_current_site_rules() {
		self::engine();
		\Optimazz_Cache_Engine::write_site_rules( get_current_blog_id(), self::current_site_rules() );
	}

	/**
	 * Apply the network settings to the shared files: the engine config with
	 * the map of cached sites, every site's rules file, the drop-in, WP_CACHE,
	 * the browser-cache rules, and each site's preload schedule.
	 *
	 * @return void
	 */
	public static function sync() {
		if ( ! is_multisite() ) {
			return;
		}
		self::engine();
		$net   = self::settings();
		$sites = self::sites();
		// Every site is in the map; one without Optimazz maps to 0 ("not
		// cached"). Otherwise, on a subdirectory network, its pages would match
		// the main site's shorter prefix and be cached — and never purged.
		$map    = array();
		$active = 0;
		foreach ( $sites as $site ) {
			$map[ $site['host'] . $site['path'] ] = $site['active'] ? $site['id'] : 0;
			$active += $site['active'] ? 1 : 0;
		}
		$on = ! empty( $net['enabled'] ) && $active > 0;

		self::$writing = true;
		try {
			\Optimazz_Cache_Engine::write_config(
				array(
					'enabled'         => $on,
					'cache_logged_in' => ! empty( $net['cache_logged_in'] ),
					'cache_mobile'    => ! empty( $net['cache_mobile'] ),
					'lifespan_hours'  => (int) $net['lifespan_hours'],
					'multisite'       => true,
					'sites'           => $map,
					'site_host'       => '', // Hosts are checked through the site map.
				)
			);
			foreach ( $sites as $site ) {
				switch_to_blog( $site['id'] );
				if ( $site['active'] ) {
					\Optimazz_Cache_Engine::write_site_rules( $site['id'], self::current_site_rules() );
				}
				$cache = ( new Settings() )->for_module( 'cache' );
				Preloader::schedule( $on && $site['active'] && ! empty( $cache['preload'] ), (string) $net['preload_interval'] );
				if ( ! $on || ! $site['active'] ) {
					wp_clear_scheduled_hook( Preloader::HOOK . '_once' );
					wp_clear_scheduled_hook( Preloader::REBUILD_HOOK );
					wp_clear_scheduled_hook( 'optimazz_purge_expired' );
				}
				restore_current_blog();
			}
			if ( $on ) {
				Dropin::ensure_installed();
			} else {
				Dropin::uninstall();
			}
			BrowserCache::apply( $on && ! empty( $net['browser_cache'] ) );
		} finally {
			self::$writing = false;
		}
		update_site_option( self::VERSION_KEY, OPTIMAZZ_VERSION );
	}

	/**
	 * Run a callback that needs to write the shared files (e.g. "take over
	 * caching" from Network Admin).
	 *
	 * @param callable $callback Callback.
	 * @return mixed Callback result.
	 */
	public static function with_shared_writes( callable $callback ) {
		self::$writing = true;
		try {
			return $callback();
		} finally {
			self::$writing = false;
		}
	}

	/**
	 * Queue one sync at the end of the request (site added/removed/changed,
	 * Optimazz activated or deactivated on a site).
	 *
	 * @return void
	 */
	public static function queue_sync() {
		if ( self::$queued || ! is_multisite() ) {
			return;
		}
		self::$queued = true;
		add_action( 'shutdown', array( __CLASS__, 'sync' ) );
	}

	/**
	 * Keep the site map current as the network changes.
	 *
	 * @return void
	 */
	public static function register() {
		if ( ! is_multisite() ) {
			return;
		}
		add_action( 'wp_initialize_site', array( __CLASS__, 'queue_sync' ) );
		add_action( 'wp_delete_site', array( __CLASS__, 'queue_sync' ) );
		add_action( 'wp_update_site', array( __CLASS__, 'queue_sync' ) );
		add_action( 'activated_plugin', array( __CLASS__, 'on_plugin_change' ) );
		add_action( 'deactivated_plugin', array( __CLASS__, 'on_plugin_change' ) );
	}

	/**
	 * Re-sync when Optimazz itself is (de)activated somewhere.
	 *
	 * @param string $plugin Plugin basename.
	 * @return void
	 */
	public static function on_plugin_change( $plugin ) {
		if ( OPTIMAZZ_BASENAME === $plugin ) {
			self::queue_sync();
		}
	}

	/**
	 * Load the cache engine (global class used by the drop-in).
	 *
	 * @return void
	 */
	private static function engine() {
		if ( ! class_exists( '\Optimazz_Cache_Engine' ) ) {
			require_once OPTIMAZZ_DIR . 'includes/Modules/Cache/engine.php';
		}
	}
}
