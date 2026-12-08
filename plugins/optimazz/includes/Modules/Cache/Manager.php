<?php
/**
 * Cache manager — the plugin-side coordinator for the page cache.
 *
 * Chooses the active storage engine, keeps the on-disk engine config and the
 * advanced-cache.php drop-in in sync with the saved settings, and exposes
 * purge operations to the rest of the plugin.
 *
 * @package Optimazz
 */

namespace Optimazz\Modules\Cache;

use Optimazz\Modules\Cache\Storage\DiskStorage;
use Optimazz\Modules\Cache\Storage\StorageInterface;

defined( 'ABSPATH' ) || exit;

class Manager {

	/**
	 * @var StorageInterface|null
	 */
	private static $storage = null;

	/**
	 * Resolve the active storage engine. Disk by default; filterable so a
	 * future Redis/.htaccess engine can take over.
	 *
	 * @return StorageInterface
	 */
	public static function storage() {
		if ( null === self::$storage ) {
			/**
			 * Filter the active cache storage engine.
			 *
			 * @param StorageInterface $storage Default disk storage.
			 */
			self::$storage = apply_filters( 'optimazz_cache_storage', new DiskStorage() );
		}
		return self::$storage;
	}

	/**
	 * Reconcile drop-in + engine config with the given cache settings.
	 * Called whenever settings are saved (regardless of toggle state).
	 *
	 * @param array $cache_settings The "cache" sub-array of settings.
	 * @return void
	 */
	public static function sync( array $cache_settings ) {
		if ( ! class_exists( '\Optimazz_Cache_Engine' ) ) {
			require_once OPTIMAZZ_DIR . 'includes/Modules/Cache/engine.php';
		}

		// Multisite: the drop-in, WP_CACHE, the engine config and .htaccess are
		// shared by the whole network and only Network::sync() (a network admin
		// action) writes them. A site writes just its own rules file and keeps
		// its own preload schedule in step with the network settings.
		if ( is_multisite() && ! \Optimazz\Core\Network::is_writing() ) {
			\Optimazz\Core\Network::write_current_site_rules();
			$on = ! empty( $cache_settings['enabled'] );
			Preloader::schedule( $on && ! empty( $cache_settings['preload'] ), isset( $cache_settings['preload_interval'] ) ? (string) $cache_settings['preload_interval'] : 'twicedaily' );
			if ( ! $on ) {
				wp_clear_scheduled_hook( Preloader::HOOK . '_once' );
				wp_clear_scheduled_hook( Preloader::REBUILD_HOOK );
				wp_clear_scheduled_hook( 'optimazz_purge_expired' );
			}
			Preloader::sync_due();
			return;
		}

		// The engine config is a trimmed, disk-readable copy of the settings.
		\Optimazz_Cache_Engine::write_config(
			array(
				'enabled'            => ! empty( $cache_settings['enabled'] ),
				'cache_logged_in'    => ! empty( $cache_settings['cache_logged_in'] ),
				'cache_mobile'       => ! empty( $cache_settings['cache_mobile'] ),
				'ignored_query_args'   => isset( $cache_settings['ignored_query_args'] ) ? (array) $cache_settings['ignored_query_args'] : array(),
				'excluded_uris'        => isset( $cache_settings['excluded_uris'] ) ? (array) $cache_settings['excluded_uris'] : array(),
				'excluded_cookies'     => isset( $cache_settings['excluded_cookies'] ) ? (array) $cache_settings['excluded_cookies'] : array(),
				'excluded_user_agents' => isset( $cache_settings['excluded_user_agents'] ) ? (array) $cache_settings['excluded_user_agents'] : array(),
				'vary_cookies'         => isset( $cache_settings['vary_cookies'] ) ? (array) $cache_settings['vary_cookies'] : array(),
				'lifespan_hours'       => isset( $cache_settings['lifespan_hours'] ) ? (int) $cache_settings['lifespan_hours'] : 0,
				// Canonical host — the engine bails on requests with a foreign Host
				// header so a spoofed Host can't spawn unbounded cache directories.
				'site_host'            => (string) wp_parse_url( home_url(), PHP_URL_HOST ),
			)
		);

		if ( ! empty( $cache_settings['enabled'] ) ) {
			Dropin::ensure_installed();
		} else {
			Dropin::uninstall();
			self::storage()->purge_all();
		}

		// Keep the auto-preload schedule in step with the settings right away
		// (interval changes, preloading or caching switched off).
		Preloader::schedule(
			! empty( $cache_settings['enabled'] ) && ! empty( $cache_settings['preload'] ),
			isset( $cache_settings['preload_interval'] ) ? (string) $cache_settings['preload_interval'] : 'twicedaily'
		);
		if ( empty( $cache_settings['enabled'] ) ) {
			wp_clear_scheduled_hook( Preloader::HOOK . '_once' );
			wp_clear_scheduled_hook( Preloader::REBUILD_HOOK );
			Preloader::sync_due();
		}

		// Browser cache headers (.htaccess) — on when caching + browser_cache are.
		$browser = ! empty( $cache_settings['enabled'] ) && ! empty( $cache_settings['browser_cache'] );
		BrowserCache::apply( $browser );
	}

	/**
	 * Purge every cached page and, when page caching and preloading are on,
	 * queue a rebuild right away.
	 *
	 * Use this whenever a SETTINGS change forces a full purge (switching a
	 * module on/off, changing an option, Undo, Reset, the post-update
	 * reconciliation, the safety guard). A bare purge leaves the cache empty
	 * until each page happens to get a visitor or the twice-daily preload runs,
	 * so the site looks uncached — and slow — after every change.
	 *
	 * @return void
	 */
	public static function purge_and_rewarm() {
		if ( is_multisite() && ! \Optimazz\Core\Network::cache_enabled() ) {
			return; // Page caching is off for this network — nothing to rebuild.
		}
		self::storage()->purge_all(); // On multisite: this site's pages only.

		$cache = ( new \Optimazz\Core\Settings() )->for_module( 'cache' );
		if ( ! empty( $cache['enabled'] ) && ! empty( $cache['preload'] ) ) {
			Preloader::queue_soon();
		}
	}

	/**
	 * Lightweight per-request readiness check (no disk writes unless needed).
	 * Writes the engine config only if it is missing, and makes sure the
	 * drop-in is present while caching is enabled.
	 *
	 * @param array $cache_settings The "cache" sub-array of settings.
	 * @return void
	 */
	public static function ensure( array $cache_settings ) {
		if ( ! class_exists( '\Optimazz_Cache_Engine' ) ) {
			require_once OPTIMAZZ_DIR . 'includes/Modules/Cache/engine.php';
		}

		if ( is_multisite() ) {
			// A new site has no rules file yet; write its own.
			if ( ! is_readable( \Optimazz_Cache_Engine::site_rules_file( get_current_blog_id() ) ) ) {
				\Optimazz\Core\Network::write_current_site_rules();
			}
			// Network caching is on but the shared drop-in or engine config is
			// missing/stale (plugin folder moved, a host tool emptied the cache
			// folder): heal it for the whole network — at most every 10 minutes,
			// so a drop-in that can't be installed (another plugin owns it, the
			// folder isn't writable) never makes every request run a full sync.
			if ( ! empty( $cache_settings['enabled'] )
				&& null === Dropin::conflict_owner() // Another plugin's drop-in: nothing to heal (Network screen offers take-over).
				&& ( ! Dropin::is_current() || ! is_readable( \Optimazz_Cache_Engine::config_file() ) )
				&& ! get_site_transient( 'optimazz_heal' ) ) {
				set_site_transient( 'optimazz_heal', 1, 10 * MINUTE_IN_SECONDS );
				\Optimazz\Core\Network::queue_sync();
			}
			return;
		}

		if ( ! is_readable( \Optimazz_Cache_Engine::config_file() ) ) {
			self::sync( $cache_settings );
			return;
		}

		if ( ! empty( $cache_settings['enabled'] ) ) {
			Dropin::ensure_installed();
		}
	}
}
