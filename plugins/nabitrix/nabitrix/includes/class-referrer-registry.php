<?php
/**
 * AI referrer registry loader.
 *
 * @package Nabitrix
 */

namespace Nabitrix;

defined( 'ABSPATH' ) || exit;

/**
 * Loads data/ai-referrers.php, applies the `nabitrix_ai_referrers` filter and drops malformed entries.
 */
final class Referrer_Registry {

	/**
	 * Per-request cache.
	 *
	 * @var array|null
	 */
	private static $cache = null;

	/**
	 * All valid referrer sources keyed by id.
	 *
	 * @return array
	 */
	public static function all() {
		if ( null !== self::$cache ) {
			return self::$cache;
		}

		$referrers = require NABITRIX_DIR . 'data/ai-referrers.php';

		/**
		 * Filters the AI referrer registry.
		 *
		 * Each entry: id (a-z, 0-9, dash, up to 40 chars), label, hosts (array of domains, subdomains match too),
		 * utm_sources (array of utm_source values).
		 *
		 * @param array $referrers Registry entries.
		 */
		$referrers = apply_filters( 'nabitrix_ai_referrers', $referrers );

		self::$cache = array();
		if ( is_array( $referrers ) ) {
			foreach ( $referrers as $entry ) {
				if ( self::is_valid( $entry ) ) {
					self::$cache[ $entry['id'] ] = $entry;
				}
			}
		}

		return self::$cache;
	}

	/**
	 * Forgets the cached registry (tests, or after the filter changes).
	 *
	 * @return void
	 */
	public static function reset() {
		self::$cache = null;
	}

	/**
	 * Whether an entry has everything the rest of the plugin relies on.
	 *
	 * @param mixed $entry Candidate entry.
	 * @return bool
	 */
	private static function is_valid( $entry ) {
		return is_array( $entry )
			&& isset( $entry['id'], $entry['label'] )
			&& is_string( $entry['id'] ) && 1 === preg_match( '/^[a-z0-9-]{1,40}$/', $entry['id'] )
			&& is_string( $entry['label'] );
	}
}
