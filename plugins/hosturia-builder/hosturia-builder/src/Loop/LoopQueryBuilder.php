<?php
/**
 * Builds the query of a Loop Grid.
 *
 * @package Hosturia\Builder
 */

declare(strict_types=1);

namespace Hosturia\Builder\Loop;

use WP_Query;

defined( 'ABSPATH' ) || exit;

/**
 * Turns Loop Grid settings into a WP_Query.
 *
 * - "current" uses WordPress's main query (archive and search templates):
 *   no extra query, real pagination, SEO plugins see the same posts.
 * - "custom" runs one query with the widget's filters. Only published,
 *   public content is ever queried, at most 50 posts per page, and
 *   no_found_rows is used when no pagination is shown (one query less).
 * - With an offset, pagination stays correct (WordPress drops paging when
 *   an offset is set, so the offset is computed per page).
 * - "Avoid duplicates" skips posts already shown by earlier grids on the page.
 *
 * Developers can change the arguments with the hosturia_builder/loop/query_args filter.
 */
final class LoopQueryBuilder {

	public const MAX_PER_PAGE = 50;

	public const ORDERBY = array( 'date', 'modified', 'title', 'menu_order', 'comment_count', 'rand' );

	/**
	 * Post ids already shown on this page (for "avoid duplicates").
	 *
	 * @var int[]
	 */
	private static array $shown = array();

	/**
	 * The query for a widget's settings and page number.
	 *
	 * @param array<string, mixed> $settings Widget settings.
	 * @param int                  $page     Page number (1 = first).
	 * @param string               $node_id  Widget node id (filter context).
	 */
	public function query( array $settings, int $page, string $node_id ): WP_Query {
		global $wp_query;

		if ( 'current' === ( $settings['source'] ?? 'custom' ) ) {
			return $wp_query instanceof WP_Query ? $wp_query : new WP_Query();
		}

		$query = new WP_Query( $this->args( $settings, $page, $node_id ) );

		$offset = $this->int( $settings['offset'] ?? 0, 0, 100 );
		if ( $offset > 0 && ! empty( $query->found_posts ) ) {
			$query->found_posts   = max( 0, (int) $query->found_posts - $offset );
			$query->max_num_pages = (int) ceil( $query->found_posts / max( 1, (int) $query->get( 'posts_per_page' ) ) );
		}

		// Every grid records what it showed; grids with "avoid duplicates" skip those posts.
		self::$shown = array_merge( self::$shown, array_map( 'intval', wp_list_pluck( (array) $query->posts, 'ID' ) ) );

		return $query;
	}

	/**
	 * WP_Query arguments of a custom loop.
	 *
	 * @param array<string, mixed> $settings Widget settings.
	 * @param int                  $page     Page number.
	 * @param string               $node_id  Widget node id.
	 * @return array<string, mixed>
	 */
	public function args( array $settings, int $page, string $node_id ): array {
		$per_page   = $this->int( $settings['per_page'] ?? 6, 1, self::MAX_PER_PAGE );
		$offset     = $this->int( $settings['offset'] ?? 0, 0, 100 );
		$paginated  = 'none' !== ( $settings['pagination'] ?? 'none' );
		$post_type  = sanitize_key( (string) ( $settings['post_type'] ?? 'post' ) );
		$orderby    = in_array( $settings['orderby'] ?? '', self::ORDERBY, true ) ? (string) $settings['orderby'] : 'date';
		$not_in     = $this->ids( $settings['exclude'] ?? '' );
		$current_id = (int) get_queried_object_id();

		if ( ! empty( $settings['exclude_current'] ) && is_singular() && $current_id > 0 ) {
			$not_in[] = $current_id;
		}
		if ( ! empty( $settings['avoid_duplicates'] ) ) {
			$not_in = array_merge( $not_in, self::$shown );
		}

		$args = array(
			'post_type'           => post_type_exists( $post_type ) && is_post_type_viewable( $post_type ) ? $post_type : 'post',
			'post_status'         => 'publish',
			'posts_per_page'      => $per_page,
			'orderby'             => $orderby,
			'order'               => 'asc' === ( $settings['order'] ?? 'desc' ) ? 'ASC' : 'DESC',
			'ignore_sticky_posts' => true,
			'has_password'        => false,
			'no_found_rows'       => ! $paginated,
			'offset'              => $offset + ( max( 1, $page ) - 1 ) * $per_page,
		);

		$include = $this->ids( $settings['include'] ?? '' );
		if ( array() !== $include ) {
			// WordPress ignores post__not_in when post__in is set: remove exclusions here.
			$include          = array_values( array_diff( $include, $not_in ) );
			$args['post__in'] = array() === $include ? array( 0 ) : $include;
		} elseif ( array() !== $not_in ) {
			$args['post__not_in'] = array_values( array_unique( $not_in ) ); // phpcs:ignore WordPressVIPMinimum.Performance.WPQueryParams.PostNotIn_post__not_in -- Small, user-chosen list.
		}

		$authors = $this->ids( $settings['authors'] ?? '' );
		if ( array() !== $authors ) {
			$args['author__in'] = $authors;
		}

		$taxonomy = sanitize_key( (string) ( $settings['taxonomy'] ?? '' ) );
		$terms    = $this->ids( $settings['terms'] ?? '' );
		if ( '' !== $taxonomy && taxonomy_exists( $taxonomy ) && is_taxonomy_viewable( $taxonomy ) && array() !== $terms ) {
			$args['tax_query'] = array( // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_tax_query -- The point of a filtered loop.
				array(
					'taxonomy' => $taxonomy,
					'terms'    => $terms,
				),
			);
		}

		if ( 'product' === $args['post_type'] ) {
			$args = $this->product_filters( $args, (string) ( $settings['product_filter'] ?? 'all' ) );
		}

		/**
		 * Change the query of a Loop Grid.
		 *
		 * @param array<string, mixed> $args     WP_Query arguments.
		 * @param array<string, mixed> $settings Widget settings.
		 * @param string               $node_id  Widget node id.
		 */
		$args = (array) apply_filters( 'hosturia_builder/loop/query_args', $args, $settings, $node_id ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- The builder's public loop hook (documented in docs/hooks.md).

		// Never more than the limit, and never drafts, private or protected posts
		// or post types visitors cannot view, whatever a filter returns (Load more is public).
		$args['posts_per_page'] = $this->int( $args['posts_per_page'] ?? $per_page, 1, self::MAX_PER_PAGE );
		$args['post_status']    = 'publish';
		$args['has_password']   = false;
		$types                  = array_filter( (array) ( $args['post_type'] ?? 'post' ), static fn( $type ): bool => is_string( $type ) && post_type_exists( $type ) && is_post_type_viewable( $type ) );
		$args['post_type']      = 1 < count( $types ) ? array_values( $types ) : ( reset( $types ) ? reset( $types ) : 'post' );

		return $args;
	}

	/**
	 * WooCommerce rules for product loops: never products hidden from the
	 * catalog, plus the chosen filter (on sale, featured, in stock).
	 *
	 * @param array<string, mixed> $args   Query arguments.
	 * @param string               $filter all|on_sale|featured|in_stock.
	 * @return array<string, mixed>
	 */
	private function product_filters( array $args, string $filter ): array {
		$hidden = array( 'exclude-from-catalog' );
		if ( 'in_stock' === $filter || 'yes' === get_option( 'woocommerce_hide_out_of_stock_items' ) ) {
			$hidden[] = 'outofstock';
		}

		$tax   = (array) ( $args['tax_query'] ?? array() );
		$tax[] = array(
			'taxonomy' => 'product_visibility',
			'field'    => 'name',
			'terms'    => $hidden,
			'operator' => 'NOT IN',
		);
		if ( 'featured' === $filter ) {
			$tax[] = array(
				'taxonomy' => 'product_visibility',
				'field'    => 'name',
				'terms'    => array( 'featured' ),
			);
		}
		$args['tax_query'] = $tax; // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_tax_query -- WooCommerce's visibility rules.

		if ( 'on_sale' === $filter && function_exists( 'wc_get_product_ids_on_sale' ) ) {
			$on_sale          = array_map( 'intval', wc_get_product_ids_on_sale() );
			$current          = (array) ( $args['post__in'] ?? array() );
			$allowed          = array() === $current ? $on_sale : array_values( array_intersect( $current, $on_sale ) );
			$args['post__in'] = array() === $allowed ? array( 0 ) : $allowed;
		}

		return $args;
	}

	/**
	 * Forget the posts shown so far (tests, new requests in long processes).
	 */
	public static function reset(): void {
		self::$shown = array();
	}

	/**
	 * Positive integer ids from "1, 2, 3".
	 *
	 * @param mixed $value Raw list.
	 * @return int[]
	 */
	private function ids( mixed $value ): array {
		$parts = preg_split( '/[\s,]+/', (string) $value );

		return array_slice( array_values( array_filter( array_map( 'absint', false === $parts ? array() : $parts ) ) ), 0, 100 );
	}

	/**
	 * Integer clamped to a range.
	 *
	 * @param mixed $value Raw value.
	 * @param int   $min   Minimum.
	 * @param int   $max   Maximum.
	 */
	private function int( mixed $value, int $min, int $max ): int {
		return max( $min, min( $max, (int) $value ) );
	}
}
