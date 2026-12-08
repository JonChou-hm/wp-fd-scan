<?php
/**
 * Fiscal status of the catalog: which products still miss the NCM or the
 * origin. A variable product counts as complete when the product itself has
 * both (its variations only override them). Grouped and external products
 * and virtual simple products need no fiscal data.
 *
 * Products are always posts (HPOS only moves orders), so this works with the
 * order tables on or off.
 *
 * @package DotesFiscal
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Catalog status.
 */
class Dotes_Fiscal_Catalog {

	/**
	 * Status of every product, computed once per request.
	 *
	 * @var array<int,string>|null
	 */
	private static $statuses = null;

	/**
	 * Tax classification (IBS/CBS) and NCM of the same products (ID => [cclasstrib, ncm]).
	 *
	 * @var array<int,array{0:string,1:string}>
	 */
	private static $reform = array();

	/**
	 * Labels of the statuses.
	 *
	 * @return array<string,string>
	 */
	public static function labels() {
		return array(
			'ok'             => __( 'OK', 'dotes-fiscal' ),
			'missing_both'   => __( 'Missing NCM and origin', 'dotes-fiscal' ),
			'missing_ncm'    => __( 'Missing NCM', 'dotes-fiscal' ),
			'missing_origin' => __( 'Missing origin', 'dotes-fiscal' ),
			'invalid_ncm'    => __( 'Invalid NCM', 'dotes-fiscal' ),
			'not_needed'     => __( 'Not needed', 'dotes-fiscal' ),
		);
	}

	/**
	 * Status from the stored values.
	 *
	 * @param string $ncm    NCM.
	 * @param string $origin Origin.
	 * @return string
	 */
	public static function status_from_values( $ncm, $origin ) {
		$ncm    = (string) $ncm;
		$origin = (string) $origin;
		if ( '' === $ncm && '' === $origin ) {
			return 'missing_both';
		}
		if ( '' === $ncm ) {
			return 'missing_ncm';
		}
		if ( 'ok' !== Dotes_Fiscal_Ncm::check( $ncm ) ) {
			return 'invalid_ncm';
		}
		return '' === $origin ? 'missing_origin' : 'ok';
	}

	/**
	 * Status of one product.
	 *
	 * @param WC_Product $product Product.
	 * @return string
	 */
	public static function status( $product ) {
		if ( self::not_needed( $product ) ) {
			return 'not_needed';
		}
		return self::status_from_values( (string) $product->get_meta( Dotes_Fiscal_Fields::NCM ), (string) $product->get_meta( Dotes_Fiscal_Fields::ORIGEM ) );
	}

	/**
	 * Whether a product needs no fiscal data.
	 *
	 * @param WC_Product $product Product.
	 * @return bool
	 */
	public static function not_needed( $product ) {
		return $product->is_type( array( 'grouped', 'external' ) ) || ( $product->is_type( 'simple' ) && $product->is_virtual() );
	}

	/**
	 * Status of every product that needs fiscal data (ID => status).
	 *
	 * @return array<int,string>
	 */
	public static function statuses() {
		if ( null !== self::$statuses ) {
			return self::$statuses;
		}
		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- One aggregate read of the catalog, cached for the request.
		$rows = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT p.ID AS id, ncm.meta_value AS ncm, ori.meta_value AS origin, cct.meta_value AS cclasstrib
				FROM {$wpdb->posts} p
				LEFT JOIN {$wpdb->postmeta} ncm ON ncm.post_id = p.ID AND ncm.meta_key = %s
				LEFT JOIN {$wpdb->postmeta} ori ON ori.post_id = p.ID AND ori.meta_key = %s
				LEFT JOIN {$wpdb->postmeta} cct ON cct.post_id = p.ID AND cct.meta_key = %s
				LEFT JOIN {$wpdb->postmeta} virt ON virt.post_id = p.ID AND virt.meta_key = '_virtual'
				WHERE p.post_type = 'product'
				AND p.post_status NOT IN ( 'trash', 'auto-draft' )
				AND NOT ( COALESCE( virt.meta_value, 'no' ) = 'yes' AND p.ID NOT IN (
					SELECT tr.object_id FROM {$wpdb->term_relationships} tr
					INNER JOIN {$wpdb->term_taxonomy} tt ON tt.term_taxonomy_id = tr.term_taxonomy_id
					INNER JOIN {$wpdb->terms} t ON t.term_id = tt.term_id
					WHERE tt.taxonomy = 'product_type' AND t.slug = 'variable'
				) )
				AND p.ID NOT IN (
					SELECT tr.object_id FROM {$wpdb->term_relationships} tr
					INNER JOIN {$wpdb->term_taxonomy} tt ON tt.term_taxonomy_id = tr.term_taxonomy_id
					INNER JOIN {$wpdb->terms} t ON t.term_id = tt.term_id
					WHERE tt.taxonomy = 'product_type' AND t.slug IN ( 'grouped', 'external' )
				)",
				Dotes_Fiscal_Fields::NCM,
				Dotes_Fiscal_Fields::ORIGEM,
				Dotes_Fiscal_Fields::CCLASSTRIB
			)
		);

		self::$statuses = array();
		self::$reform   = array();
		foreach ( (array) $rows as $row ) {
			self::$statuses[ (int) $row->id ] = self::status_from_values( (string) $row->ncm, (string) $row->origin );
			self::$reform[ (int) $row->id ]   = array( (string) $row->cclasstrib, (string) $row->ncm );
		}
		return self::$statuses;
	}

	/**
	 * Forgets the computed statuses (after a bulk change).
	 */
	public static function flush() {
		self::$statuses = null;
		self::$reform   = array();
	}

	/**
	 * IDs of the products without a tax classification (IBS/CBS). Optional
	 * for now: it does not make a product incomplete.
	 *
	 * @return int[]
	 */
	public static function without_cclasstrib_ids() {
		self::statuses();
		return array_keys(
			array_filter(
				self::$reform,
				static function ( $pair ) {
					return '' === $pair[0];
				}
			)
		);
	}

	/**
	 * Tax reform counts: products that need fiscal data, how many have a
	 * tax classification and how many of those have a problem (code not in
	 * the table, for services only, or not valid for the NCM).
	 *
	 * @return array{total:int,filled:int,problems:int}
	 */
	public static function reform_summary() {
		self::statuses();
		$counts = array(
			'total'    => count( self::$reform ),
			'filled'   => 0,
			'problems' => 0,
		);
		foreach ( self::$reform as $pair ) {
			if ( '' === $pair[0] ) {
				continue;
			}
			++$counts['filled'];
			if ( '' !== Dotes_Fiscal_Cclasstrib::problem( $pair[0], $pair[1] ) ) {
				++$counts['problems'];
			}
		}
		return $counts;
	}

	/**
	 * IDs of the products that miss fiscal data (missing or invalid NCM, or missing origin).
	 *
	 * @return int[]
	 */
	public static function incomplete_ids() {
		return array_keys(
			array_filter(
				self::statuses(),
				static function ( $status ) {
					return 'ok' !== $status;
				}
			)
		);
	}

	/**
	 * Counts: total products that need fiscal data, complete, missing NCM,
	 * missing origin and invalid NCM.
	 *
	 * @return array{total:int,ok:int,incomplete:int,missing_ncm:int,missing_origin:int,invalid_ncm:int}
	 */
	public static function summary() {
		$counts = array(
			'total'          => 0,
			'ok'             => 0,
			'incomplete'     => 0,
			'missing_ncm'    => 0,
			'missing_origin' => 0,
			'invalid_ncm'    => 0,
		);
		foreach ( self::statuses() as $status ) {
			++$counts['total'];
			if ( 'ok' === $status ) {
				++$counts['ok'];
				continue;
			}
			++$counts['incomplete'];
			if ( 'missing_both' === $status || 'missing_ncm' === $status ) {
				++$counts['missing_ncm'];
			}
			if ( 'missing_both' === $status || 'missing_origin' === $status ) {
				++$counts['missing_origin'];
			}
			if ( 'invalid_ncm' === $status ) {
				++$counts['invalid_ncm'];
			}
		}
		return $counts;
	}

	/**
	 * URL of the product list filtered to the products that miss fiscal data.
	 *
	 * @return string
	 */
	public static function incomplete_url() {
		return admin_url( 'edit.php?post_type=product&dotes_fiscal_status=incomplete' );
	}
}
