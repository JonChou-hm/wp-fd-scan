<?php
/**
 * Activation / deactivation lifecycle.
 *
 * @package Optimazz
 */

namespace Optimazz\Core;

use Optimazz\Modules\Cache\Dropin;

defined( 'ABSPATH' ) || exit;

class Lifecycle {

	/**
	 * On activation: seed default settings.
	 * The advanced-cache.php drop-in is only installed when the user
	 * actually enables page caching (handled by the Cache module).
	 *
	 * @param bool $network_wide Whether this is a network-wide activation.
	 * @return void
	 */
	public static function activate( $network_wide = false ) {
		// Multisite: add this site (or every site) to the cache site map. The
		// activated_plugin listener isn't registered yet in the activation
		// request, so queue the sync here.
		if ( is_multisite() ) {
			Network::queue_sync();
		}
		// Network activation: every site starts from the defaults the first time
		// its settings are read, and the shared cache files follow the network
		// settings (Network::on_plugin_change() re-syncs the site map).

		if ( false === get_option( Settings::OPTION_KEY, false ) ) {
			add_option( Settings::OPTION_KEY, Settings::defaults() );
		}

		// Record the installed version so the post-update reconciliation
		// (maybe_upgrade) does not treat a fresh install as an upgrade.
		update_option( self::VERSION_KEY, OPTIMAZZ_VERSION, true ); // Autoloaded: read on every request.

		// Flag a one-time redirect to the settings page after activation, so a
		// new user lands on Optimazz instead of the Plugins list. Consumed (and
		// deleted) on the next admin request; skipped for bulk activation.
		set_transient( 'optimazz_activation_redirect', 1, 30 );
	}

	/**
	 * Option that records the version of Optimazz that last ran, so an update
	 * can be detected regardless of how it was applied (auto-update, dashboard,
	 * or manual FTP — none of which fire the activation hook).
	 */
	const VERSION_KEY = 'optimazz_version';

	/**
	 * One-time reconciliation after the plugin files change to a new version.
	 *
	 * A plugin UPDATE never re-runs activation, so anything that must happen
	 * once per new version lives here. Critically, it clears the page cache:
	 * cached HTML written by an older version embeds combined-CSS filenames that
	 * a pre-1.0.20 purge may have already deleted, which left those pages loading
	 * unstyled (404 stylesheets) until something purged them by hand. Running it
	 * automatically means auto-updated sites heal themselves. The generated
	 * CSS/JS assets are preserved (see Optimazz_Cache_Engine::purge_all), so the
	 * regenerated pages come back styled on the very next visit.
	 *
	 * @param Settings $settings Shared settings store.
	 * @return void
	 */
	public static function maybe_upgrade( Settings $settings ) {
		$stored = (string) get_option( self::VERSION_KEY, '' );
		if ( OPTIMAZZ_VERSION === $stored ) {
			return; // Same version — nothing to do (the common path).
		}

		// One request at a time does the work (concurrent requests skip it).
		// The new version is recorded only AFTER the work finished: if this
		// request dies half-way (timeout while clearing a big cache, a fatal
		// error, a host killing a slow request), the next request simply runs
		// it again, instead of leaving the old drop-in / config / cached pages
		// in place until someone turns the page cache off and on by hand.
		// Three failed attempts give up, so a hopeless setup can't make
		// requests retry forever.
		if ( get_transient( self::UPGRADE_LOCK ) ) {
			return; // Another request is on it right now.
		}
		$attempt = (int) get_transient( self::UPGRADE_TRIES ) + 1;
		if ( $attempt > 3 ) {
			update_option( self::VERSION_KEY, OPTIMAZZ_VERSION, true );
			delete_transient( self::UPGRADE_TRIES );
			return;
		}
		// The lock expires on its own, so a request that died lets the next
		// one (after 2 minutes) try again.
		set_transient( self::UPGRADE_LOCK, 1, 2 * MINUTE_IN_SECONDS );
		set_transient( self::UPGRADE_TRIES, $attempt, DAY_IN_SECONDS );

		self::run_upgrade( $settings );

		update_option( self::VERSION_KEY, OPTIMAZZ_VERSION, true ); // Autoloaded: read on every request.
		delete_transient( self::UPGRADE_LOCK );
		delete_transient( self::UPGRADE_TRIES );
	}

	/**
	 * Transient set while an upgrade runs (see maybe_upgrade()).
	 */
	const UPGRADE_LOCK = 'optimazz_upgrading';

	/**
	 * Transient counting upgrade attempts for the current version.
	 */
	const UPGRADE_TRIES = 'optimazz_upgrade_tries';

	/**
	 * The post-update work: exactly what turning the page cache off and on
	 * again does, so an update leaves the site in the same clean state.
	 *
	 * @param Settings $settings Shared settings store.
	 * @return void
	 */
	private static function run_upgrade( Settings $settings ) {
		// Multisite: the shared files follow the network settings. Sync them once
		// per network per version (this also removes a drop-in that a pre-1.1.0
		// site installed, unless the network turned caching on); then bring this
		// site's own rules and schedule up to date and rebuild its cache.
		if ( is_multisite() ) {
			if ( OPTIMAZZ_VERSION !== get_site_option( Network::VERSION_KEY ) ) {
				Network::sync();
				\Optimazz_Cache_Engine::remove_mixed_case_hosts(); // Orphans of pre-1.1.0 mixed-case Host folders.
			}
			if ( class_exists( '\Optimazz\Modules\Cache\Manager' ) ) {
				\Optimazz\Modules\Cache\Manager::sync( $settings->for_module( 'cache' ) );
				\Optimazz\Modules\Cache\Manager::purge_and_rewarm();
			}
			if ( Network::cache_enabled() && class_exists( '\Optimazz\Core\Guard' ) ) {
				Guard::schedule(); // Same post-update self-check as on a single site.
			}
			return;
		}

		// Only touch caching when the user actually has it enabled.
		$cache = $settings->for_module( 'cache' );
		if ( empty( $cache['enabled'] ) || ! class_exists( '\Optimazz\Modules\Cache\Manager' ) ) {
			return;
		}

		// The new engine must run from the first request: drop any compiled copy
		// of the old one the opcode cache may still hold (hosts that never
		// re-check file times keep running it otherwise).
		if ( ! class_exists( '\Optimazz_Cache_Engine' ) ) {
			require_once OPTIMAZZ_DIR . 'includes/Modules/Cache/engine.php';
		}
		\Optimazz_Cache_Engine::forget_compiled( OPTIMAZZ_DIR . 'includes/Modules/Cache/engine.php' );

		// Re-align the on-disk config with these plugin files, then rewrite our
		// drop-in from the new template (ensure_installed() alone keeps an old
		// drop-in whose path still matches), then clear the cached HTML left by
		// the previous version.
		\Optimazz\Modules\Cache\Manager::sync( $cache );
		if ( Dropin::is_ours() ) {
			Dropin::install();
		}
		\Optimazz\Modules\Cache\Manager::purge_and_rewarm();

		// Schedule the safety self-check: shortly after the cache re-warms, Guard
		// verifies the front page's CSS actually loads and, if not, protects the
		// site by pausing the risky transforms (Safe Mode) automatically.
		if ( class_exists( '\Optimazz\Core\Guard' ) ) {
			Guard::schedule();
		}
	}

	/**
	 * On deactivation: remove the cache drop-in and clear scheduled events,
	 * so a disabled plugin never serves stale cached pages.
	 *
	 * @param bool $network_wide Whether this is a network-wide deactivation.
	 * @return void
	 */
	public static function deactivate( $network_wide = false ) {
		// Multisite, one site: the shared drop-in still serves the other sites.
		// Clear this site's cache and jobs; Network::on_plugin_change() drops it
		// from the site map so the engine stops caching it.
		if ( is_multisite() && ! $network_wide ) {
			if ( class_exists( '\Optimazz\Modules\Cache\Manager' ) ) {
				\Optimazz\Modules\Cache\Manager::storage()->purge_all();
			}
			self::clear_events();
			return;
		}
		Network::with_shared_writes(
			static function () {
				if ( class_exists( '\Optimazz\Modules\Cache\Dropin' ) ) {
					Dropin::uninstall();
				}
				if ( class_exists( '\Optimazz\Modules\Cache\BrowserCache' ) ) {
					\Optimazz\Modules\Cache\BrowserCache::apply( false );
				}
			}
		);
		// Scheduled events live per site. A network deactivation runs once, so
		// clear every site.
		if ( is_multisite() && $network_wide ) {
			foreach ( get_sites( array( 'fields' => 'ids', 'number' => 0 ) ) as $site_id ) {
				switch_to_blog( $site_id );
				self::clear_events();
				restore_current_blog();
			}
		} else {
			self::clear_events();
		}
	}

	/**
	 * Remove this site's Optimazz scheduled events.
	 *
	 * @return void
	 */
	private static function clear_events() {
		foreach ( array( 'optimazz_preload_cache', 'optimazz_preload_cache_once', 'optimazz_rebuild_stale', 'optimazz_purge_expired', 'optimazz_db_cleanup', 'optimazz_health_check' ) as $hook ) {
			wp_clear_scheduled_hook( $hook );
		}
	}
}
