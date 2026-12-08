<?php
/**
 * Page caches: find them and ask them to clear after the site's look changes.
 *
 * Every call is guarded with function_exists / defined, so a missing or renamed cache plugin
 * never breaks the save.
 *
 * @package Tajmeel
 */

defined( 'ABSPATH' ) || exit;

/**
 * Cache helper.
 */
class Tajmeel_Cache {

	/**
	 * Cache tools found on this site.
	 *
	 * @return string[] Names.
	 */
	public static function detected() {
		$found = array();
		if ( defined( 'LSCWP_V' ) ) {
			$found[] = 'LiteSpeed Cache';
		}
		if ( function_exists( 'rocket_clean_domain' ) ) {
			$found[] = 'WP Rocket';
		}
		if ( function_exists( 'w3tc_flush_all' ) ) {
			$found[] = 'W3 Total Cache';
		}
		if ( function_exists( 'wp_cache_clear_cache' ) ) {
			$found[] = 'WP Super Cache';
		}
		if ( function_exists( 'sg_cachepress_purge_cache' ) ) {
			$found[] = 'SiteGround Speed Optimizer';
		}
		if ( function_exists( 'wpfc_clear_all_cache' ) ) {
			$found[] = 'WP Fastest Cache';
		}
		if ( function_exists( 'fusion_reset_all_caches' ) ) {
			$found[] = 'Avada';
		}
		return $found;
	}

	/**
	 * Ask every cache found to clear.
	 *
	 * @return string[] Names that were asked.
	 */
	public static function purge() {
		$asked = array();
		if ( defined( 'LSCWP_V' ) ) {
			do_action( 'litespeed_purge_all' ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals -- LiteSpeed's own action.
			$asked[] = 'LiteSpeed Cache';
		}
		if ( function_exists( 'rocket_clean_domain' ) ) {
			rocket_clean_domain();
			$asked[] = 'WP Rocket';
		}
		if ( function_exists( 'w3tc_flush_all' ) ) {
			w3tc_flush_all();
			$asked[] = 'W3 Total Cache';
		}
		if ( function_exists( 'wp_cache_clear_cache' ) ) {
			wp_cache_clear_cache();
			$asked[] = 'WP Super Cache';
		}
		if ( function_exists( 'sg_cachepress_purge_cache' ) ) {
			sg_cachepress_purge_cache();
			$asked[] = 'SiteGround Speed Optimizer';
		}
		if ( function_exists( 'wpfc_clear_all_cache' ) ) {
			wpfc_clear_all_cache( true );
			$asked[] = 'WP Fastest Cache';
		}
		if ( function_exists( 'fusion_reset_all_caches' ) ) {
			fusion_reset_all_caches();
			$asked[] = 'Avada';
		}
		/** Other caches can clear here. */
		do_action( 'tajmeel_purge_caches' );
		return $asked;
	}

	/**
	 * Mark this response "do not cache" (admin previews).
	 */
	public static function no_cache() {
		if ( ! defined( 'DONOTCACHEPAGE' ) ) {
			define( 'DONOTCACHEPAGE', true ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals -- constant read by page-cache plugins.
		}
		if ( ! defined( 'DONOTCACHEOBJECT' ) ) {
			define( 'DONOTCACHEOBJECT', true ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals
		}
		if ( ! defined( 'DONOTCACHEDB' ) ) {
			define( 'DONOTCACHEDB', true ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals
		}
		if ( ! headers_sent() ) {
			nocache_headers();
			header( 'X-LiteSpeed-Cache-Control: no-cache' );
			header( 'Vary: Cookie', false );
		}
	}
}
