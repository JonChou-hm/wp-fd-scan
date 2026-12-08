<?php

namespace SearchDesk;

defined( 'ABSPATH' ) || exit;

class Visibility {

	public static function hidden_term_ids() {
		if ( ! function_exists( 'wc_get_product_visibility_term_ids' ) ) {
			return array();
		}
		$terms = wc_get_product_visibility_term_ids();
		$out   = array();
		if ( ! empty( $terms['exclude-from-search'] ) ) {
			$out[] = (int) $terms['exclude-from-search'];
		}
		if ( Settings::get( 'respect_out_of_stock' ) && 'yes' === get_option( 'woocommerce_hide_out_of_stock_items', 'no' ) && ! empty( $terms['outofstock'] ) ) {
			$out[] = (int) $terms['outofstock'];
		}
		return $out;
	}

	public static function filter_ids( array $ids, $context = 'results' ) {
		$ids = array_values( array_unique( array_filter( array_map( 'intval', $ids ) ) ) );
		if ( empty( $ids ) || 'admin' === $context ) {
			return $ids;
		}
		$args   = array(
			'post_type'              => 'product',
			'post_status'            => 'publish',
			'post__in'               => $ids,
			'orderby'                => 'post__in',
			'posts_per_page'         => count( $ids ),
			'fields'                 => 'ids',
			'no_found_rows'          => true,
			'ignore_sticky_posts'    => true,
			'suppress_filters'       => false,
			'update_post_meta_cache' => false,
			'update_post_term_cache' => false,
			'search_desk_internal'   => 1,
		);
		$hidden = self::hidden_term_ids();
		if ( ! empty( $hidden ) ) {
			$args['tax_query'] = array( // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_tax_query
				array(
					'taxonomy' => 'product_visibility',
					'field'    => 'term_taxonomy_id',
					'terms'    => $hidden,
					'operator' => 'NOT IN',
				),
			);
		}
		if ( ! apply_filters( 'search_desk_index_password_protected', false ) ) {
			$args['has_password'] = false;
		}
		$query = new \WP_Query( $args );
		return array_map( 'intval', (array) $query->posts );
	}
}
