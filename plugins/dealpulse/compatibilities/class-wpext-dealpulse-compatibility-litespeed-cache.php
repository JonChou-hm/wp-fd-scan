<?php
/**
 * LiteSpeed Cache compatibility.
 *
 * Plugin: LiteSpeed Cache
 * URL:    https://wordpress.org/plugins/litespeed-cache/
 *
 * Purges the LiteSpeed page cache (public `litespeed_purge_all` action)
 * when a deal is saved, deleted, starts or finishes, so cached pages do not
 * show stale countdown timers or prices.
 *
 * @package WPEXT_Dealpulse
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * LiteSpeed Cache compatibility.
 */
class WPEXT_Dealpulse_Compatibility_LiteSpeed_Cache extends WPEXT_Dealpulse_Compatibility {

	/**
	 * {@inheritDoc}
	 */
	public function is_active(): bool {
		return defined( 'LSCWP_V' );
	}

	/**
	 * {@inheritDoc}
	 */
	public function init(): void {
		$this->purge_on_deal_change( array( $this, 'purge' ) );
	}

	/**
	 * Purge all LiteSpeed cache.
	 *
	 * @return void
	 */
	public function purge() {
		do_action( 'litespeed_purge_all' ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- Action provided by LiteSpeed Cache.
	}
}
