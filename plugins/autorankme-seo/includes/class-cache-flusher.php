<?php
/**
 * Cache Flusher — clears page cache after fixes, publishes, and schema injection.
 *
 * Phase 5: Supports WP Rocket, W3 Total Cache, WP Super Cache, LiteSpeed Cache,
 * and the native WP object cache. Automatically detects which caching plugin is
 * active and calls the appropriate flush function.
 *
 * Usage:
 *   Autorankme_Cache_Flusher::flush_post( $post_id );  // Flush a specific page
 *   Autorankme_Cache_Flusher::flush_all();               // Flush entire cache
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Autorankme_Cache_Flusher {

	/**
	 * Flush cache for a specific post/page.
	 *
	 * Tries each known caching plugin in order. Falls back to WordPress
	 * clean_post_cache() which handles object cache invalidation.
	 *
	 * @param int $post_id WordPress post ID
	 * @return array { flushed: bool, plugin: string, message: string }
	 */
	public static function flush_post( int $post_id ): array {
		$url = get_permalink( $post_id );
		$flushed = false;
		$plugin = 'none';

		// WP Rocket
		if ( function_exists( 'rocket_clean_post' ) ) {
			rocket_clean_post( $post_id );
			$flushed = true;
			$plugin = 'wp-rocket';
		}

		// W3 Total Cache
		if ( ! $flushed && function_exists( 'w3tc_flush_post' ) ) {
			w3tc_flush_post( $post_id );
			$flushed = true;
			$plugin = 'w3-total-cache';
		}

		// WP Super Cache
		if ( ! $flushed && function_exists( 'wp_cache_post_change' ) ) {
			wp_cache_post_change( $post_id );
			$flushed = true;
			$plugin = 'wp-super-cache';
		}

		// LiteSpeed Cache
		if ( ! $flushed && class_exists( 'LiteSpeed\Purge' ) ) {
			do_action( 'litespeed_purge_post', $post_id );
			$flushed = true;
			$plugin = 'litespeed-cache';
		}

		// Autoptimize (clear HTML cache)
		if ( class_exists( 'autoptimizeCache' ) && method_exists( 'autoptimizeCache', 'clearall' ) ) {
			// Autoptimize doesn't have per-post flush, but if it's active
			// we note it in the response
		}

		// SG Optimizer (SiteGround)
		if ( ! $flushed && function_exists( 'sg_cachepress_purge_cache' ) ) {
			sg_cachepress_purge_cache( $url );
			$flushed = true;
			$plugin = 'sg-optimizer';
		}

		// Cloudflare APO (via "Super Page Cache for Cloudflare" plugin).
		//
		// `swcfpc_purge_cache` is the PUBLIC ACTION HOOK published by
		// the third-party plugin Super Page Cache for Cloudflare
		// (slug: wp-cloudflare-super-page-cache). It is intentionally
		// NOT prefixed with our plugin's `autorankme_` namespace —
		// matching the upstream plugin's hook name is the entire
		// point of this integration. has_action() above guards the
		// call so we only fire it when that plugin is actually
		// installed and has registered the listener.
		if ( ! $flushed && has_action( 'swcfpc_purge_cache' ) ) {
			do_action( 'swcfpc_purge_cache' );
			$flushed = true;
			$plugin  = 'cloudflare-super-page-cache';
		}

		// Always clean WP's internal object/post cache
		clean_post_cache( $post_id );

		if ( ! $flushed ) {
			return array(
				'flushed' => true,
				'plugin'  => 'wp-core',
				'message' => 'WP object cache cleared (no caching plugin detected)',
			);
		}

		return array(
			'flushed' => true,
			'plugin'  => $plugin,
			'message' => "Cache flushed via {$plugin} for post {$post_id}",
		);
	}

	/**
	 * Flush the entire site cache.
	 *
	 * Use sparingly — prefer flush_post() for targeted invalidation.
	 *
	 * @return array { flushed: bool, plugin: string }
	 */
	public static function flush_all(): array {
		$flushed = false;
		$plugin = 'none';

		// WP Rocket
		if ( function_exists( 'rocket_clean_domain' ) ) {
			rocket_clean_domain();
			$flushed = true;
			$plugin = 'wp-rocket';
		}

		// W3 Total Cache
		if ( ! $flushed && function_exists( 'w3tc_flush_all' ) ) {
			w3tc_flush_all();
			$flushed = true;
			$plugin = 'w3-total-cache';
		}

		// WP Super Cache
		if ( ! $flushed && function_exists( 'wp_cache_clear_cache' ) ) {
			wp_cache_clear_cache();
			$flushed = true;
			$plugin = 'wp-super-cache';
		}

		// LiteSpeed Cache
		if ( ! $flushed && class_exists( 'LiteSpeed\Purge' ) ) {
			do_action( 'litespeed_purge_all' );
			$flushed = true;
			$plugin = 'litespeed-cache';
		}

		// SG Optimizer
		if ( ! $flushed && function_exists( 'sg_cachepress_purge_cache' ) ) {
			sg_cachepress_purge_cache();
			$flushed = true;
			$plugin = 'sg-optimizer';
		}

		// WordPress core
		wp_cache_flush();

		if ( ! $flushed ) {
			$plugin = 'wp-core';
		}

		return array(
			'flushed' => true,
			'plugin'  => $plugin,
			'message' => "Full cache flush via {$plugin}",
		);
	}

	/**
	 * Detect which caching plugin is active.
	 *
	 * @return array { plugin: string, detected: bool }
	 */
	public static function detect(): array {
		if ( function_exists( 'rocket_clean_domain' ) ) {
			return array( 'plugin' => 'wp-rocket', 'detected' => true );
		}
		if ( function_exists( 'w3tc_flush_all' ) ) {
			return array( 'plugin' => 'w3-total-cache', 'detected' => true );
		}
		if ( function_exists( 'wp_cache_clear_cache' ) ) {
			return array( 'plugin' => 'wp-super-cache', 'detected' => true );
		}
		if ( class_exists( 'LiteSpeed\Purge' ) ) {
			return array( 'plugin' => 'litespeed-cache', 'detected' => true );
		}
		if ( function_exists( 'sg_cachepress_purge_cache' ) ) {
			return array( 'plugin' => 'sg-optimizer', 'detected' => true );
		}
		return array( 'plugin' => 'none', 'detected' => false );
	}
}
