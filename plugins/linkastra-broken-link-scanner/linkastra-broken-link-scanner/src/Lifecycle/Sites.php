<?php
/**
 * Runs a callback once per site: on every site of a network, or just the
 * current site on single-site installs.
 *
 * @package Linkastra
 */

namespace Linkastra\BrokenLinkScanner\Lifecycle;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Multisite iteration helper.
 */
final class Sites {

	/** Sites fetched per query, so very large networks never load all IDs at once. */
	const PAGE_SIZE = 100;

	/**
	 * Run $callback for the current site, or for every site when $all_sites is
	 * true on a multisite network. The callback runs inside switch_to_blog().
	 *
	 * @param callable $callback  Called with no arguments.
	 * @param bool     $all_sites Iterate every site of the network.
	 * @return int Number of sites processed.
	 */
	public static function each( $callback, $all_sites ) {
		if ( ! $all_sites || ! is_multisite() ) {
			call_user_func( $callback );
			return 1;
		}

		$count  = 0;
		$offset = 0;

		do {
			$ids = get_sites(
				array(
					'fields'                 => 'ids',
					'number'                 => self::PAGE_SIZE,
					'offset'                 => $offset,
					'update_site_meta_cache' => false,
				)
			);

			foreach ( $ids as $site_id ) {
				switch_to_blog( (int) $site_id );

				try {
					call_user_func( $callback );
				} finally {
					restore_current_blog();
				}

				++$count;
			}

			$offset  += self::PAGE_SIZE;
			$has_more = count( $ids ) === self::PAGE_SIZE;
		} while ( $has_more );

		return $count;
	}
}
