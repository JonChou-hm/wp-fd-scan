<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * One-time steps when the plugin is updated from an older version.
 */
class Colchis_CC_Upgrade {

	const VERSION_OPTION = 'colchis_cc_version';

	public static function maybe_run() {
		$stored = get_option( self::VERSION_OPTION, '' );
		if ( COLCHIS_CC_VERSION === $stored ) {
			return;
		}
		if ( '' === $stored ) {
			self::from_before_0_7_0();
		}
		self::from_before_0_8_0();
		// The old daily download job no longer exists; its leftover schedule is only noise.
		wp_clear_scheduled_hook( Colchis_CC_Assets::LEGACY_CRON );
		update_option( self::VERSION_OPTION, COLCHIS_CC_VERSION, false );
		if ( '' !== $stored ) {
			// This runs early (plugins_loaded), and some cache plugins attach their purge actions only while they start
			// up (init). `wp_loaded` comes later in this same request, when every plugin has finished starting.
			if ( did_action( 'wp_loaded' ) ) {
				self::purge_page_caches();
			} else {
				add_action( 'wp_loaded', array( __CLASS__, 'purge_page_caches' ) );
			}
		}
	}

	/**
	 * The blocking script is written into every page (Colchis_CC_Assets::inline_core), so a page cache keeps the
	 * old one until the page is cached again. After an update the common page caches are asked to start afresh,
	 * so that a fix in the script reaches every page at once. Caches the plugin does not know keep their own schedule.
	 *
	 * Each cache plugin is asked on its own, and an error inside one of them is caught: the first request after an
	 * update may be a visitor's, and someone else's purge must never break that page or stop the others.
	 */
	public static function purge_page_caches() {
		$steps = array(
			// WP Rocket, W3 Total Cache, WP Super Cache, SiteGround Optimizer: their public purge functions.
			function () {
				if ( function_exists( 'rocket_clean_domain' ) ) {
					rocket_clean_domain();
				}
			},
			function () {
				if ( function_exists( 'w3tc_flush_all' ) ) {
					w3tc_flush_all();
				}
			},
			function () {
				if ( function_exists( 'wp_cache_clear_cache' ) ) {
					wp_cache_clear_cache();
				}
			},
			function () {
				if ( function_exists( 'sg_cachepress_purge_cache' ) ) {
					sg_cachepress_purge_cache();
				}
			},
			// WP-Optimize: its page cache object.
			function () {
				if ( class_exists( 'WP_Optimize' ) && function_exists( 'WP_Optimize' ) && method_exists( WP_Optimize(), 'get_page_cache' ) ) {
					$pc = WP_Optimize()->get_page_cache();
					if ( $pc && method_exists( $pc, 'purge' ) ) {
						$pc->purge();
					}
				}
			},
			// Autoptimize.
			function () {
				if ( class_exists( 'autoptimizeCache' ) && method_exists( 'autoptimizeCache', 'clearall' ) ) {
					autoptimizeCache::clearall();
				}
			},
			// Cloudflare's own plugin has no purge action; it keeps its hooks object in a global and purges the pages it
			// caches (APO / its page-cache option) with this method. Without that plugin, or with neither option on, nothing.
			function () {
				$cloudflare = isset( $GLOBALS['cloudflareHooks'] ) ? $GLOBALS['cloudflareHooks'] : null;
				if ( is_object( $cloudflare ) && method_exists( $cloudflare, 'purgeCacheEverything' ) ) {
					$cloudflare->purgeCacheEverything();
				}
			},
			// LiteSpeed Cache, Breeze, Cache Enabler, Hummingbird: each plugin's own documented "purge everything" action.
			// These hooks belong to those plugins (this plugin only calls them, it defines none of them), so their names
			// carry those plugins' prefixes, not this one's. Without the plugin the call does nothing.
			// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- other plugins' public purge actions, see above.
			function () {
				do_action( 'litespeed_purge_all' );
			},
			function () {
				do_action( 'breeze_clear_all_cache' );
			},
			function () {
				do_action( 'cache_enabler_clear_complete_cache' );
			},
			function () {
				do_action( 'wphb_clear_page_cache' );
			},
			// phpcs:enable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound
		);
		foreach ( $steps as $step ) {
			try {
				$step();
			} catch ( \Throwable $e ) { // phpcs:ignore Generic.CodeAnalysis.EmptyStatement.DetectedCatch -- another plugin's error; the next cache is still asked.
			}
		}
		do_action( 'colchis_cc_purged_page_caches' );
	}

	/**
	 * Before 0.8.0 "connected to the Colchis service" was a tick box among the settings. It is its own option now
	 * (Colchis_CC_Settings::CONNECTION), which no settings form can write. A site whose owner had ticked the box keeps
	 * working exactly as before; a site that had not ticked it stays offline. The update never connects anything.
	 */
	private static function from_before_0_8_0() {
		$saved = get_option( COLCHIS_CC_OPTION, false );
		if ( ! is_array( $saved ) || ! array_key_exists( 'connect', $saved ) ) {
			return;
		}
		if ( ! empty( $saved['connect'] ) && ! Colchis_CC_Settings::is_connected() ) {
			Colchis_CC_Settings::set_connection( 'legacy', Colchis_CC_Settings::site_host(), 0 );
		}
		unset( $saved['connect'] );
		update_option( COLCHIS_CC_OPTION, $saved );
	}

	/**
	 * Before 0.7.0 the plugin kept a downloaded copy of the banner script in the uploads folder.
	 * That copy is removed a week later (pages cached before the update may still point at it).
	 *
	 * The update never switches the Colchis connection on: every site, old or new, starts with it
	 * off, and only the site owner can switch it on from the settings page.
	 */
	private static function from_before_0_7_0() {
		$was_in = false !== get_option( Colchis_CC_Assets::LEGACY_META, false ) // the old versions saved this on activation
			|| false !== wp_next_scheduled( Colchis_CC_Assets::LEGACY_CRON );
		if ( $was_in ) {
			Colchis_CC_Assets::schedule_legacy_cleanup();
		}
	}
}
