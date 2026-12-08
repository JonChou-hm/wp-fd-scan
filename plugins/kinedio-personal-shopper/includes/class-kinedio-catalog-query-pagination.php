<?php
/**
 * Search catalog pagination without SQL_CALC_FOUND_ROWS on every page fetch.
 *
 * Uses limit+1 to detect has_more; exact total_found is computed only when needed
 * (first page with more results, or when a cached total is unavailable on page 2+).
 *
 * @package Kinedio
 */

defined( 'ABSPATH' ) || exit;

/**
 * Class Kinedio_Catalog_Query_Pagination
 */
class Kinedio_Catalog_Query_Pagination {

	/**
	 * Fetch one page of product IDs (limit+1 probe, no FOUND_ROWS).
	 *
	 * @param Kinedio_Catalog_Price_Query $price_query Price/lookup query runner.
	 * @param array<string,mixed>         $args        Base WP_Query args (pagination fields overridden).
	 * @param array<string,mixed>         $bounds      Lookup/meta bounds.
	 * @param int                         $limit       Page size.
	 * @param int                         $offset      Page offset.
	 * @return array{ids:int[],has_more:bool}
	 */
	public static function fetch_page( Kinedio_Catalog_Price_Query $price_query, array $args, array $bounds, $limit, $offset ) {
		$limit  = max( 1, (int) $limit );
		$offset = max( 0, (int) $offset );

		$query_args                   = $args;
		$query_args['posts_per_page'] = $limit + 1;
		$query_args['offset']         = $offset;
		$query_args['no_found_rows']  = true;
		$query_args['fields']         = 'ids';
		$query_args['paged']          = 1;

		$q   = $price_query->run( $query_args, $bounds );
		$ids = array_values(
			array_filter(
				array_map( 'absint', (array) $q->posts ),
				static function ( $id ) {
					return $id > 0;
				}
			)
		);

		$has_more = count( $ids ) > $limit;
		if ( $has_more ) {
			$ids = array_slice( $ids, 0, $limit );
		}

		return array(
			'ids'      => $ids,
			'has_more' => $has_more,
		);
	}

	/**
	 * Resolve total_found for the tool payload.
	 *
	 * @param int                        $offset        Current offset.
	 * @param int                        $returned      Mapped rows on this page.
	 * @param bool                       $has_more      Whether another page exists.
	 * @param string                     $filters_json  Canonical filter signature (no cursor).
	 * @param Kinedio_Agent_Context|null $context       Turn context (reuse total on page 2+).
	 * @param callable                   $count_callback Invoked when an exact COUNT is required: int total.
	 * @return int
	 */
	public static function resolve_total_found( $offset, $returned, $has_more, $filters_json, $context, callable $count_callback ) {
		$offset   = max( 0, (int) $offset );
		$returned = max( 0, (int) $returned );

		if ( ! $has_more ) {
			return $offset + $returned;
		}

		if ( $context instanceof Kinedio_Agent_Context ) {
			$cached = $context->get_catalog_total_for_filters( $filters_json );
			if ( null !== $cached && $cached >= $offset + $returned ) {
				return $cached;
			}
		}

		/**
		 * Whether to run a COUNT query when limit+1 shows more pages exist.
		 *
		 * @param bool   $count       Default true.
		 * @param int    $offset      Current offset.
		 * @param string $filters_json Canonical filters JSON.
		 */
		$should_count = (bool) apply_filters( 'kinedio_search_catalog_count_total', true, $offset, $filters_json );
		if ( ! $should_count ) {
			return $offset + $returned + 1;
		}

		return max( $offset + $returned + 1, (int) $count_callback() );
	}
}
