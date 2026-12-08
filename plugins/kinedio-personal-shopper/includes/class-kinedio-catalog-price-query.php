<?php
/**
 * Shared product price / sale filtering via wc_product_meta_lookup (fallback: postmeta / transient).
 *
 * Used by search_catalog and get_product_recommendations so price queries stay consistent
 * and performant on large catalogs.
 *
 * @package Kinedio
 */

defined( 'ABSPATH' ) || exit;

/**
 * Class Kinedio_Catalog_Price_Query
 */
class Kinedio_Catalog_Price_Query {

	/**
	 * SQL alias for the lookup join (must match existing search_catalog queries).
	 */
	const LOOKUP_JOIN_ALIAS = 'kinedio_catalog_pml';

	/**
	 * Active bounds for the current scoped query.
	 *
	 * @var array<string,mixed>|null
	 */
	private $active_bounds = null;

	/**
	 * Re-entrancy guard for filters.
	 *
	 * @var bool
	 */
	private $in_filter = false;

	/**
	 * Whether wc_product_meta_lookup is available.
	 *
	 * @return bool
	 */
	public static function is_lookup_available() {
		global $wpdb;

		return isset( $wpdb->wc_product_meta_lookup )
			&& is_string( $wpdb->wc_product_meta_lookup )
			&& '' !== $wpdb->wc_product_meta_lookup;
	}

	/**
	 * Run WP_Query with optional price bounds (lookup table when available).
	 *
	 * Bounds (all optional):
	 * - min (float): lower price bound on the product.
	 * - max (float): upper price bound on the product.
	 * - min_exclusive (bool): when true with min, use strict greater-than (upsell step-up).
	 * - orderby_price (string): 'asc' or 'desc' — orders by lookup min_price / max_price.
	 * - orderby_popularity (string): 'desc' — orders by lookup total_sales (best sellers first).
	 * - on_sale (bool): when true, only products with lookup onsale = 1.
	 *
	 * Inclusive range semantics when min_exclusive is false (aligned with WC Store API):
	 * - min: product max_price >= min (shopper can buy at or above min).
	 * - max: product min_price <= max.
	 *
	 * @param array<string,mixed> $wp_query_args WP_Query arguments.
	 * @param array<string,mixed> $bounds        Price bounds.
	 * @return WP_Query
	 */
	public function run( array $wp_query_args, array $bounds = array() ) {
		$bounds = $this->normalize_bounds( $bounds );

		if ( $this->should_use_lookup( $bounds ) ) {
			$this->active_bounds = $bounds;
			add_filter( 'posts_join', array( $this, 'filter_posts_join_price_lookup' ), 10, 2 );
			add_filter( 'posts_where', array( $this, 'filter_posts_where_price_lookup' ), 10, 2 );
			if ( $this->has_lookup_orderby( $bounds ) ) {
				add_filter( 'posts_orderby', array( $this, 'filter_posts_orderby_lookup' ), 10, 2 );
			}
			try {
				return new WP_Query( $wp_query_args );
			} finally {
				remove_filter( 'posts_join', array( $this, 'filter_posts_join_price_lookup' ), 10 );
				remove_filter( 'posts_where', array( $this, 'filter_posts_where_price_lookup' ), 10 );
				if ( $this->has_lookup_orderby( $bounds ) ) {
					remove_filter( 'posts_orderby', array( $this, 'filter_posts_orderby_lookup' ), 10 );
				}
				$this->active_bounds = null;
			}
		}

		self::apply_meta_fallback_to_args( $wp_query_args, $bounds );
		return new WP_Query( $wp_query_args );
	}

	/**
	 * Count published products matching the same filters (uses SQL_CALC_FOUND_ROWS once).
	 *
	 * @param array<string,mixed> $wp_query_args Base WP_Query args (pagination overridden).
	 * @param array<string,mixed> $bounds        Price bounds.
	 * @return int
	 */
	public function count_matching( array $wp_query_args, array $bounds = array() ) {
		$args                   = $wp_query_args;
		$args['posts_per_page'] = 1;
		$args['offset']         = 0;
		$args['paged']          = 1;
		$args['fields']         = 'ids';
		$args['no_found_rows']  = false;

		$q = $this->run( $args, $bounds );
		return (int) $q->found_posts;
	}

	/**
	 * Normalize price lookup bounds for catalog queries.
	 *
	 * @param array<string,mixed> $bounds Raw bounds.
	 * @return array<string,mixed>
	 */
	private function normalize_bounds( array $bounds ) {
		$min = array_key_exists( 'min', $bounds ) && is_numeric( $bounds['min'] ) ? (float) $bounds['min'] : null;
		$max = array_key_exists( 'max', $bounds ) && is_numeric( $bounds['max'] ) ? (float) $bounds['max'] : null;

		$orderby_price = isset( $bounds['orderby_price'] ) ? strtolower( (string) $bounds['orderby_price'] ) : '';
		if ( 'asc' !== $orderby_price && 'desc' !== $orderby_price ) {
			$orderby_price = '';
		}

		$orderby_popularity = isset( $bounds['orderby_popularity'] ) ? strtolower( (string) $bounds['orderby_popularity'] ) : '';
		if ( 'desc' !== $orderby_popularity ) {
			$orderby_popularity = '';
		}
		// Price sort wins when both are supplied (should not happen from callers).
		if ( '' !== $orderby_price ) {
			$orderby_popularity = '';
		}

		return array(
			'min'                => $min,
			'max'                => $max,
			'min_exclusive'      => ! empty( $bounds['min_exclusive'] ),
			'orderby_price'      => $orderby_price,
			'orderby_popularity' => $orderby_popularity,
			'on_sale'            => ! empty( $bounds['on_sale'] ),
		);
	}

	/**
	 * Whether normalized bounds request lookup-table ordering.
	 *
	 * @param array<string,mixed> $bounds Normalized bounds.
	 * @return bool
	 */
	private function has_lookup_orderby( array $bounds ) {
		return '' !== $bounds['orderby_price'] || '' !== $bounds['orderby_popularity'];
	}

	/**
	 * Whether the wc_product_meta_lookup table should be used for this query.
	 *
	 * @param array<string,mixed> $bounds Normalized bounds.
	 * @return bool
	 */
	private function should_use_lookup( array $bounds ) {
		if ( ! self::is_lookup_available() ) {
			return false;
		}
		$min_active  = null !== $bounds['min'] && $bounds['min'] > 0;
		$max_active  = null !== $bounds['max'] && $bounds['max'] > 0;
		$ob_active   = $this->has_lookup_orderby( $bounds );
		$sale_active = ! empty( $bounds['on_sale'] );

		return $min_active || $max_active || $ob_active || $sale_active;
	}

	/**
	 * Append _price meta_query / orderby to WP_Query args when lookup is unavailable.
	 *
	 * @param array<string,mixed> $args   WP_Query args (by reference).
	 * @param array<string,mixed> $bounds Normalized bounds.
	 * @return void
	 */
	public static function apply_meta_fallback_to_args( array &$args, array $bounds ) {
		$meta_query = isset( $args['meta_query'] ) && is_array( $args['meta_query'] ) ? $args['meta_query'] : array();
		if ( empty( $meta_query ) ) {
			$meta_query = array( 'relation' => 'AND' );
		} elseif ( ! isset( $meta_query['relation'] ) ) {
			$meta_query = array_merge( array( 'relation' => 'AND' ), $meta_query );
		}

		$min_active = null !== $bounds['min'] && $bounds['min'] > 0;
		$max_active = null !== $bounds['max'] && $bounds['max'] > 0;

		if ( $min_active ) {
			$meta_query[] = array(
				'key'     => '_price',
				'value'   => (string) $bounds['min'],
				'compare' => ! empty( $bounds['min_exclusive'] ) ? '>' : '>=',
				'type'    => 'NUMERIC',
			);
		}
		if ( $max_active ) {
			$meta_query[] = array(
				'key'     => '_price',
				'value'   => (string) $bounds['max'],
				'compare' => '<=',
				'type'    => 'NUMERIC',
			);
		}

		if ( count( $meta_query ) > 1 ) {
			// phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- Price filtering relies on WooCommerce's _price meta; there is no taxonomy alternative for numeric price bounds.
			$args['meta_query'] = $meta_query;
		}

		if ( '' !== $bounds['orderby_price'] ) {
			// phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- Ordering by price requires the WooCommerce _price meta key; this is intrinsic to the feature.
			$args['meta_key'] = '_price';
			$args['orderby']  = 'meta_value_num';
			$args['order']    = 'asc' === $bounds['orderby_price'] ? 'ASC' : 'DESC';
		} elseif ( '' !== $bounds['orderby_popularity'] ) {
			// phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- Ordering by popularity requires the WooCommerce total_sales meta key; this is intrinsic to the feature.
			$args['meta_key'] = 'total_sales';
			$args['orderby']  = 'meta_value_num';
			$args['order']    = 'DESC';
		}

		if ( ! empty( $bounds['on_sale'] ) ) {
			self::apply_on_sale_post_in_fallback( $args );
		}
	}

	/**
	 * Restrict WP_Query to on-sale product IDs when lookup table is unavailable.
	 *
	 * @param array<string,mixed> $args WP_Query args (by reference).
	 * @return void
	 */
	public static function apply_on_sale_post_in_fallback( array &$args ) {
		$on_sale_ids = function_exists( 'wc_get_product_ids_on_sale' ) ? wc_get_product_ids_on_sale() : array();
		$on_sale_ids = empty( $on_sale_ids ) ? array( 0 ) : array_map( 'absint', $on_sale_ids );

		if ( ! empty( $args['post__in'] ) && is_array( $args['post__in'] ) ) {
			$args['post__in'] = array_values( array_intersect( array_map( 'absint', $args['post__in'] ), $on_sale_ids ) );
			if ( empty( $args['post__in'] ) ) {
				$args['post__in'] = array( 0 );
			}
			return;
		}

		$args['post__in'] = $on_sale_ids;
	}

	/**
	 * Whether the active query targets product posts.
	 *
	 * @param WP_Query $query Active query.
	 * @return bool
	 */
	private function is_target_product_query( WP_Query $query ) {
		$qpt = $query->get( 'post_type' );
		if ( 'product' === $qpt ) {
			return true;
		}
		if ( is_array( $qpt ) && in_array( 'product', $qpt, true ) ) {
			return true;
		}

		return false;
	}

	/**
	 * JOIN wc_product_meta_lookup for price filters / orderby.
	 *
	 * @param string   $join  SQL join.
	 * @param WP_Query $query Query.
	 * @return string
	 */
	public function filter_posts_join_price_lookup( $join, $query ) {
		if ( null === $this->active_bounds || ! $query instanceof WP_Query ) {
			return $join;
		}
		if ( ! $this->is_target_product_query( $query ) ) {
			return $join;
		}
		if ( $this->in_filter ) {
			return $join;
		}

		global $wpdb;

		$this->in_filter = true;
		try {
			$alias = self::LOOKUP_JOIN_ALIAS;
			if ( false !== strpos( $join, $alias ) ) {
				return $join;
			}
			$table = $wpdb->wc_product_meta_lookup;
			$join .= " INNER JOIN {$table} AS {$alias} ON ( {$wpdb->posts}.ID = {$alias}.product_id )";

			return $join;
		} finally {
			$this->in_filter = false;
		}
	}

	/**
	 * WHERE on min_price / max_price (Store API overlap logic, plus exclusive min for upsell).
	 *
	 * @param string   $where SQL where.
	 * @param WP_Query $query Query.
	 * @return string
	 */
	public function filter_posts_where_price_lookup( $where, $query ) {
		if ( null === $this->active_bounds || ! $query instanceof WP_Query ) {
			return $where;
		}
		if ( ! $this->is_target_product_query( $query ) ) {
			return $where;
		}
		if ( $this->in_filter ) {
			return $where;
		}

		global $wpdb;
		$b     = $this->active_bounds;
		$alias = self::LOOKUP_JOIN_ALIAS;

		$this->in_filter = true;
		// $alias is the class constant self::LOOKUP_JOIN_ALIAS (no user input); only the float bounds are dynamic and are bound via prepare().
		// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		try {
			if ( null !== $b['min'] && $b['min'] > 0 ) {
				if ( ! empty( $b['min_exclusive'] ) ) {
					$where .= $wpdb->prepare( " AND {$alias}.min_price > %f ", (float) $b['min'] );
				} else {
					// Product has at least one purchasable price at or above the shopper minimum.
					$where .= $wpdb->prepare( " AND {$alias}.max_price >= %f ", (float) $b['min'] );
				}
			}
			if ( null !== $b['max'] && $b['max'] > 0 ) {
				$where .= $wpdb->prepare( " AND {$alias}.min_price <= %f ", (float) $b['max'] );
			}
			if ( ! empty( $b['on_sale'] ) ) {
				$where .= " AND {$alias}.onsale = 1 ";
			}

			return $where;
		} finally {
			$this->in_filter = false;
		}
		// phpcs:enable WordPress.DB.PreparedSQL.InterpolatedNotPrepared
	}

	/**
	 * ORDER BY lookup columns when orderby_price or orderby_popularity is set.
	 *
	 * @param string   $orderby SQL orderby.
	 * @param WP_Query $query   Query.
	 * @return string
	 */
	public function filter_posts_orderby_lookup( $orderby, $query ) {
		if ( null === $this->active_bounds || ! $query instanceof WP_Query ) {
			return $orderby;
		}
		if ( ! $this->is_target_product_query( $query ) ) {
			return $orderby;
		}
		if ( $this->in_filter ) {
			return $orderby;
		}

		$b     = $this->active_bounds;
		$alias = self::LOOKUP_JOIN_ALIAS;

		if ( ! $this->has_lookup_orderby( $b ) ) {
			return $orderby;
		}

		$this->in_filter = true;
		try {
			if ( '' !== $b['orderby_price'] ) {
				if ( 'asc' === $b['orderby_price'] ) {
					return "{$alias}.min_price ASC";
				}
				return "{$alias}.max_price DESC";
			}
			return "{$alias}.total_sales DESC";
		} finally {
			$this->in_filter = false;
		}
	}
}
