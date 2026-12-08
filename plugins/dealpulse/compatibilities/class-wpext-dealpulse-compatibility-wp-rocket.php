<?php
/**
 * WP Rocket compatibility.
 *
 * Plugin: WP Rocket
 * URL:    https://wp-rocket.me/
 *
 * - Purges the page cache (rocket_clean_domain()) when a deal is saved,
 *   deleted, starts or finishes, so cached pages do not show stale timers.
 * - Registers the evergreen visitor cookie as a dynamic cookie so per-visitor
 *   evergreen deadlines are cached per visitor instead of shared.
 * - Never caches DealPulse REST routes.
 *
 * @package WPEXT_Dealpulse
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * WP Rocket compatibility.
 */
class WPEXT_Dealpulse_Compatibility_WP_Rocket extends WPEXT_Dealpulse_Compatibility {

	/**
	 * {@inheritDoc}
	 */
	public function is_active(): bool {
		return defined( 'WP_ROCKET_VERSION' );
	}

	/**
	 * {@inheritDoc}
	 */
	public function init(): void {
		add_filter( 'rocket_cache_reject_uri', array( $this, 'exclude_deal_rest_routes' ) );
		add_filter( 'rocket_cache_dynamic_cookies', array( $this, 'add_deal_cookies' ) );
		$this->purge_on_deal_change( array( $this, 'purge' ) );
	}

	/**
	 * Exclude DealPulse REST routes from the page cache.
	 *
	 * @param string[] $excluded URI patterns.
	 * @return string[]
	 */
	public function exclude_deal_rest_routes( $excluded ) {
		$excluded   = (array) $excluded;
		$excluded[] = '/' . rest_get_url_prefix() . '/wpext-dealpulse/v1/(.*)';

		return $excluded;
	}

	/**
	 * Vary the cache on the evergreen visitor cookie.
	 *
	 * @param string[] $cookies Cookie names.
	 * @return string[]
	 */
	public function add_deal_cookies( $cookies ) {
		$cookies   = (array) $cookies;
		$cookies[] = 'wpext_dealpulse_visitor';

		return $cookies;
	}

	/**
	 * Purge the whole domain cache.
	 *
	 * @return void
	 */
	public function purge() {
		if ( function_exists( 'rocket_clean_domain' ) ) {
			rocket_clean_domain();
		}
	}
}
