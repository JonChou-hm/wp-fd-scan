<?php
/**
 * Page-cache detection.
 *
 * @package Nabitrix
 */

namespace Nabitrix;

defined( 'ABSPATH' ) || exit;

/**
 * Looks for page-cache plugins from inside WordPress. A cache in front of WordPress (Cloudflare, a
 * server-level cache) cannot be seen from PHP, so an empty result does not prove there is no cache.
 *
 * Constant and class names were read from each plugin's own source on 2026-10-30.
 */
final class Cache_Detector {

	/**
	 * Cache plugins that are active in this request.
	 *
	 * @return array Plugin key => label. Empty when none is detected.
	 */
	public static function detect() {
		$found = array();

		if ( defined( 'WP_ROCKET_VERSION' ) ) {
			$found['wp-rocket'] = 'WP Rocket';
		}
		if ( defined( 'LSCWP_V' ) ) {
			$found['litespeed-cache'] = 'LiteSpeed Cache';
		}
		if ( defined( 'WPSC_VERSION_ID' ) ) {
			$found['wp-super-cache'] = 'WP Super Cache';
		}
		if ( class_exists( 'WpFastestCache', false ) ) {
			$found['wp-fastest-cache'] = 'WP Fastest Cache';
		}
		// W3 Total Cache defines no constant, so look at the active plugin list instead.
		if ( in_array( 'w3-total-cache/w3-total-cache.php', (array) get_option( 'active_plugins', array() ), true ) ) {
			$found['w3-total-cache'] = 'W3 Total Cache';
		}
		// Generic page-cache drop-in, reported only when no known plugin explains it.
		if ( empty( $found ) && defined( 'WP_CACHE' ) && WP_CACHE ) {
			$found['wp-cache-dropin'] = 'Page cache (WP_CACHE)';
		}

		return $found;
	}

	/**
	 * How AI referrals are counted for the current settings.
	 *
	 * 'server' counts in PHP; 'beacon' counts with the small front-end script. Never both, which would double count.
	 * In 'auto', a detected page cache selects the beacon because PHP does not run for cached pages.
	 *
	 * @param array $settings Plugin settings.
	 * @return string 'server' or 'beacon'.
	 */
	public static function effective_referral_mode( array $settings ) {
		$mode = $settings['referral_mode'] ?? 'auto';
		if ( 'server' === $mode || 'beacon' === $mode ) {
			return $mode;
		}
		return empty( self::detect() ) ? 'server' : 'beacon';
	}
}
