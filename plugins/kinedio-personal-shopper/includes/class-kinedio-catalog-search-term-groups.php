<?php
/**
 * Search term groups normalization and OR text matching for search_catalog.
 *
 * The model supplies morphological variants and synonyms per concept; PHP performs
 * substring matching only (no stemming). When the exact `query` returns zero matches,
 * all terms from every group are flattened and OR-matched against title/excerpt/content.
 *
 * @package Kinedio
 */

defined( 'ABSPATH' ) || exit;

/**
 * Class Kinedio_Catalog_Search_Term_Groups
 */
class Kinedio_Catalog_Search_Term_Groups {

	/**
	 * WP_Query var holding flat OR terms for posts_where.
	 */
	const QUERY_VAR = 'kinedio_search_term_or';

	/**
	 * Maximum concept groups accepted from the model.
	 */
	const MAX_GROUPS = 10;

	/**
	 * Maximum terms per group.
	 */
	const MAX_TERMS_PER_GROUP = 8;

	/**
	 * Maximum total distinct terms after flattening.
	 */
	const MAX_TOTAL_TERMS = 32;

	/**
	 * Minimum term length (characters).
	 */
	const MIN_TERM_LENGTH = 2;

	/**
	 * Whether the posts_where filter is registered.
	 *
	 * @var bool
	 */
	private static $filters_active = false;

	/**
	 * Normalize search_term_groups from tool input.
	 *
	 * @param array<string,mixed> $input search_catalog input.
	 * @return array{groups:array<int,array<int,string>>,flat_terms:array<int,string>}
	 */
	public static function normalize_from_input( array $input ) {
		$groups = array();
		if ( empty( $input['search_term_groups'] ) || ! is_array( $input['search_term_groups'] ) ) {
			return array(
				'groups'     => array(),
				'flat_terms' => array(),
			);
		}

		$flat = array();
		foreach ( array_slice( $input['search_term_groups'], 0, self::MAX_GROUPS ) as $group ) {
			if ( ! is_array( $group ) ) {
				continue;
			}
			$normalized_group = array();
			foreach ( array_slice( $group, 0, self::MAX_TERMS_PER_GROUP ) as $term ) {
				if ( ! is_string( $term ) && ! is_numeric( $term ) ) {
					continue;
				}
				$clean = self::sanitize_term( (string) $term );
				if ( '' === $clean ) {
					continue;
				}
				if ( in_array( $clean, $normalized_group, true ) ) {
					continue;
				}
				$normalized_group[] = $clean;
				if ( ! in_array( $clean, $flat, true ) ) {
					$flat[] = $clean;
				}
				if ( count( $flat ) >= self::MAX_TOTAL_TERMS ) {
					break 2;
				}
			}
			if ( ! empty( $normalized_group ) ) {
				$groups[] = $normalized_group;
			}
		}

		return array(
			'groups'     => $groups,
			'flat_terms' => $flat,
		);
	}

	/**
	 * Sanitize one search term from the model.
	 *
	 * @param string $term Raw term.
	 * @return string Empty when too short or invalid.
	 */
	public static function sanitize_term( $term ) {
		$term = trim( sanitize_text_field( $term ) );
		if ( '' === $term ) {
			return '';
		}
		if ( function_exists( 'mb_strlen' ) ) {
			if ( mb_strlen( $term ) < self::MIN_TERM_LENGTH ) {
				return '';
			}
		} elseif ( strlen( $term ) < self::MIN_TERM_LENGTH ) {
			return '';
		}
		return $term;
	}

	/**
	 * Attach OR terms to WP_Query args (clears core `s` search).
	 *
	 * @param array<string,mixed> $args       WP_Query args.
	 * @param array<int,string>   $flat_terms Distinct OR terms.
	 * @return array<string,mixed>
	 */
	public static function with_or_terms( array $args, array $flat_terms ) {
		unset( $args['s'] );
		if ( ! empty( $flat_terms ) ) {
			$args[ self::QUERY_VAR ] = array_values( $flat_terms );
		} else {
			unset( $args[ self::QUERY_VAR ] );
		}
		return $args;
	}

	/**
	 * Fetch one catalog page using flattened OR term matching.
	 *
	 * @param Kinedio_Catalog_Price_Query $price_query Price query runner.
	 * @param array<string,mixed>         $args        Base WP_Query args (without `s`).
	 * @param array<string,mixed>         $bounds      Price bounds.
	 * @param int                         $limit       Page size.
	 * @param int                         $offset      Offset.
	 * @param array<int,string>           $flat_terms  OR terms.
	 * @return array{ids:int[],has_more:bool}
	 */
	public static function fetch_page( Kinedio_Catalog_Price_Query $price_query, array $args, array $bounds, $limit, $offset, array $flat_terms ) {
		if ( empty( $flat_terms ) ) {
			return array(
				'ids'      => array(),
				'has_more' => false,
			);
		}

		$query_args = self::with_or_terms( $args, $flat_terms );
		self::add_query_filters();
		try {
			return Kinedio_Catalog_Query_Pagination::fetch_page( $price_query, $query_args, $bounds, $limit, $offset );
		} finally {
			self::remove_query_filters();
		}
	}

	/**
	 * Count products matching OR term groups.
	 *
	 * @param Kinedio_Catalog_Price_Query $price_query Price query runner.
	 * @param array<string,mixed>         $args        Base WP_Query args.
	 * @param array<string,mixed>         $bounds      Price bounds.
	 * @param array<int,string>           $flat_terms  OR terms.
	 * @return int
	 */
	public static function count_matching( Kinedio_Catalog_Price_Query $price_query, array $args, array $bounds, array $flat_terms ) {
		if ( empty( $flat_terms ) ) {
			return 0;
		}

		$query_args = self::with_or_terms( $args, $flat_terms );
		self::add_query_filters();
		try {
			return $price_query->count_matching( $query_args, $bounds );
		} finally {
			self::remove_query_filters();
		}
	}

	/**
	 * Register posts_where filter for OR term matching.
	 *
	 * @return void
	 */
	public static function add_query_filters() {
		if ( self::$filters_active ) {
			return;
		}
		self::$filters_active = true;
		add_filter( 'posts_where', array( __CLASS__, 'filter_posts_where_or_terms' ), 10, 2 );
	}

	/**
	 * Remove posts_where filter.
	 *
	 * @return void
	 */
	public static function remove_query_filters() {
		if ( ! self::$filters_active ) {
			return;
		}
		remove_filter( 'posts_where', array( __CLASS__, 'filter_posts_where_or_terms' ), 10 );
		self::$filters_active = false;
	}

	/**
	 * Append OR LIKE clauses for catalog text search.
	 *
	 * @param string   $where SQL WHERE fragment.
	 * @param WP_Query $query Query.
	 * @return string
	 */
	public static function filter_posts_where_or_terms( $where, $query ) {
		if ( ! $query instanceof WP_Query ) {
			return $where;
		}

		$terms = $query->get( self::QUERY_VAR );
		if ( empty( $terms ) || ! is_array( $terms ) ) {
			return $where;
		}

		if ( ! self::is_product_query( $query ) ) {
			return $where;
		}

		global $wpdb;

		$clauses = array();
		foreach ( $terms as $term ) {
			if ( ! is_string( $term ) || '' === $term ) {
				continue;
			}
			$like      = '%' . $wpdb->esc_like( $term ) . '%';
			$clauses[] = $wpdb->prepare(
				"({$wpdb->posts}.post_title LIKE %s OR {$wpdb->posts}.post_excerpt LIKE %s OR {$wpdb->posts}.post_content LIKE %s)",
				$like,
				$like,
				$like
			);
		}

		if ( empty( $clauses ) ) {
			return $where;
		}

		$where .= ' AND (' . implode( ' OR ', $clauses ) . ')';

		return $where;
	}

	/**
	 * Whether the query targets product posts.
	 *
	 * @param WP_Query $query Query.
	 * @return bool
	 */
	private static function is_product_query( WP_Query $query ) {
		$qpt = $query->get( 'post_type' );
		if ( 'product' === $qpt ) {
			return true;
		}
		return is_array( $qpt ) && in_array( 'product', $qpt, true );
	}
}
