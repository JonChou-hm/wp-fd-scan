<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Clears page caches so the widget appears (or disappears) right away
 * after connecting, disconnecting or saving settings.
 */
class HTchat_Cache {

	/** Returns names of caching plugins detected on this site. */
	public static function detected() {
		$found = array();
		if ( function_exists( 'rocket_clean_domain' ) ) {
			$found[] = 'WP Rocket';
		}
		if ( defined( 'LSCWP_V' ) || class_exists( 'LiteSpeed_Cache_API' ) || has_action( 'litespeed_purge_all' ) ) {
			$found[] = 'LiteSpeed Cache';
		}
		if ( function_exists( 'wp_cache_clear_cache' ) ) {
			$found[] = 'WP Super Cache';
		}
		if ( function_exists( 'w3tc_flush_all' ) ) {
			$found[] = 'W3 Total Cache';
		}
		if ( function_exists( 'wpfc_clear_all_cache' ) || isset( $GLOBALS['wp_fastest_cache'] ) ) {
			$found[] = 'WP Fastest Cache';
		}
		if ( class_exists( 'autoptimizeCache' ) ) {
			$found[] = 'Autoptimize';
		}
		if ( class_exists( 'Swift_Performance_Cache' ) ) {
			$found[] = 'Swift Performance';
		}
		if ( function_exists( 'sg_cachepress_purge_cache' ) ) {
			$found[] = 'SiteGround Optimizer';
		}
		if ( class_exists( '\\WPaaS\\Plugin' ) || class_exists( 'WpeCommon' ) ) {
			$found[] = 'Host cache';
		}
		if ( has_action( 'breeze_clear_all_cache' ) ) {
			$found[] = 'Breeze';
		}
		if ( defined( 'CLOUDFLARE_PLUGIN_DIR' ) ) {
			$found[] = 'Cloudflare';
		}
		return $found;
	}

	/** Purges every supported cache. Safe to call when none are installed. */
	public static function purge_all() {
		try {
			if ( function_exists( 'rocket_clean_domain' ) ) {
				rocket_clean_domain();
			}
			if ( function_exists( 'rocket_clean_minify' ) ) {
				rocket_clean_minify();
			}
			do_action( 'litespeed_purge_all' );
			if ( class_exists( 'LiteSpeed_Cache_API' ) && method_exists( 'LiteSpeed_Cache_API', 'purge_all' ) ) {
				LiteSpeed_Cache_API::purge_all();
			}
			if ( function_exists( 'wp_cache_clear_cache' ) ) {
				wp_cache_clear_cache();
			}
			if ( function_exists( 'w3tc_flush_all' ) ) {
				w3tc_flush_all();
			}
			if ( function_exists( 'wpfc_clear_all_cache' ) ) {
				wpfc_clear_all_cache( true );
			}
			if ( class_exists( 'autoptimizeCache' ) && method_exists( 'autoptimizeCache', 'clearall' ) ) {
				autoptimizeCache::clearall();
			}
			if ( class_exists( 'Swift_Performance_Cache' ) && method_exists( 'Swift_Performance_Cache', 'clear_all_cache' ) ) {
				Swift_Performance_Cache::clear_all_cache();
			}
			if ( function_exists( 'sg_cachepress_purge_cache' ) ) {
				sg_cachepress_purge_cache();
			}
			if ( class_exists( 'WpeCommon' ) ) {
				if ( method_exists( 'WpeCommon', 'purge_memcached' ) ) {
					WpeCommon::purge_memcached();
				}
				if ( method_exists( 'WpeCommon', 'purge_varnish_cache' ) ) {
					WpeCommon::purge_varnish_cache();
				}
			}
			do_action( 'breeze_clear_all_cache' );
			// No Cloudflare purge-everything or object-cache flush: wiping every cache at once
			// sends all traffic to PHP/MySQL together and can overload the server (Cloudflare 520).
		} catch ( \Throwable $e ) {
			// Never break the admin screen because a cache plugin misbehaved.
		}
	}
}
