<?php
/**
 * The catalogue the till keeps a copy of in the browser.
 *
 * Without it the till is dead the moment the connection drops, which in a
 * shop is the difference between an annoyance and standing there apologising
 * to a queue. So every sellable article with a code is handed over once and
 * stored locally; scanning then works whether the line is up or not.
 *
 * @package CounterPOS
 */

defined( 'ABSPATH' ) || exit;

/**
 * Builds the downloadable catalogue.
 */
class CounterPOS_Catalogue {

	const PER_PAGE = 300;

	/**
	 * One page of the catalogue.
	 *
	 * @param int $page Page number, starting at 1.
	 * @return array
	 */
	public static function page( $page = 1 ) {
		global $wpdb;

		$page   = max( 1, (int) $page );
		$offset = ( $page - 1 ) * self::PER_PAGE;

		// Straight at the meta table: the articles worth caching are exactly
		// the ones carrying a code, and wc_get_products cannot ask that
		// question of variations without becoming very slow.
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$ids = $wpdb->get_col(
			$wpdb->prepare(
				"SELECT DISTINCT p.ID
				   FROM {$wpdb->posts} p
			 INNER JOIN {$wpdb->postmeta} m ON m.post_id = p.ID
				  WHERE m.meta_key IN ('_sku','_global_unique_id')
				    AND m.meta_value <> ''
				    AND p.post_type IN ('product','product_variation')
				    AND p.post_status IN ('publish','private')
			   ORDER BY p.ID ASC
				  LIMIT %d OFFSET %d",
				self::PER_PAGE,
				$offset
			)
		);

		$standaard = CounterPOS_Lookup::default_language();
		$rijen     = array();

		foreach ( (array) $ids as $id ) {
			$product = wc_get_product( (int) $id );
			if ( ! $product || $product->is_type( 'variable' ) ) {
				continue; // A parent is not sellable; its variations are listed separately.
			}
			if ( ! $product->is_purchasable() ) {
				continue;
			}
			// Only the language the till actually sells in, so one article is
			// not cached four times over.
			if ( $standaard && CounterPOS_Lookup::language_of( (int) $id ) !== $standaard ) {
				continue;
			}

			$regel = CounterPOS_Lookup::to_line( $product );

			$codes = array();
			foreach ( array( $product->get_sku(), $product->get_meta( '_global_unique_id' ) ) as $code ) {
				$code = CounterPOS_Lookup::clean( (string) $code );
				if ( '' === $code ) {
					continue;
				}
				foreach ( CounterPOS_Lookup::candidates( $code ) as $variant ) {
					$codes[ $variant ] = true;
				}
			}
			if ( ! $codes ) {
				continue;
			}

			// strval matters: PHP turns an array key that looks like a number
			// into an integer, those arrive in the browser as JSON numbers,
			// and IndexedDB then stores a numeric key that a string lookup
			// will never match. Only codes with a leading zero would be found.
			$regel['codes'] = array_map( 'strval', array_keys( $codes ) );
			$rijen[]        = $regel;
		}

		return array(
			'page'  => $page,
			'rows'  => $rijen,
			'more'  => count( (array) $ids ) === self::PER_PAGE,
			'total' => self::total(),
		);
	}

	/**
	 * Roughly how many articles the whole catalogue holds, for the progress bar.
	 *
	 * @return int
	 */
	public static function total() {
		global $wpdb;

		$getal = get_transient( 'counterpos_catalogue_total' );
		if ( false !== $getal ) {
			return (int) $getal;
		}

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$getal = (int) $wpdb->get_var(
			"SELECT COUNT(DISTINCT p.ID)
			   FROM {$wpdb->posts} p
		 INNER JOIN {$wpdb->postmeta} m ON m.post_id = p.ID
			  WHERE m.meta_key IN ('_sku','_global_unique_id')
			    AND m.meta_value <> ''
			    AND p.post_type IN ('product','product_variation')
			    AND p.post_status IN ('publish','private')"
		);

		set_transient( 'counterpos_catalogue_total', $getal, HOUR_IN_SECONDS );
		return $getal;
	}
}
