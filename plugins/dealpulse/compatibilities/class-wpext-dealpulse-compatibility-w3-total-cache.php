<?php
/**
 * W3 Total Cache compatibility.
 *
 * Plugin: W3 Total Cache
 * URL:    https://wordpress.org/plugins/w3-total-cache/
 *
 * Flushes W3 Total Cache (public w3tc_flush_all()) when a deal is saved,
 * deleted, starts or finishes, so cached pages do not show stale countdown
 * timers or prices.
 *
 * @package WPEXT_Dealpulse
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * W3 Total Cache compatibility.
 */
class WPEXT_Dealpulse_Compatibility_W3_Total_Cache extends WPEXT_Dealpulse_Compatibility {

	/**
	 * {@inheritDoc}
	 */
	public function is_active(): bool {
		return defined( 'W3TC' ) && function_exists( 'w3tc_flush_all' );
	}

	/**
	 * {@inheritDoc}
	 */
	public function init(): void {
		$this->purge_on_deal_change( array( $this, 'purge' ) );
	}

	/**
	 * Flush all W3 Total Cache caches.
	 *
	 * @return void
	 */
	public function purge() {
		if ( function_exists( 'w3tc_flush_all' ) ) {
			w3tc_flush_all();
		}
	}
}
