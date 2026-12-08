<?php

namespace SearchDesk;

defined( 'ABSPATH' ) || exit;

class Results_Query {

	const FLAG = 'search_desk_ranked';

	private $searcher;

	private $main_ids = null;

	public function __construct( Searcher $searcher ) {
		$this->searcher = $searcher;
	}

	public function init() {
		add_action( 'pre_get_posts', array( $this, 'pre_get_posts' ), 20 );
		add_filter( 'posts_search', array( $this, 'posts_search' ), 20, 2 );
		add_filter( 'woocommerce_get_filtered_term_product_counts_query', array( $this, 'filter_counts' ) );
		add_filter( 'woocommerce_price_filter_sql', array( $this, 'price_filter_sql' ) );
		add_action( 'woocommerce_no_products_found', array( $this, 'no_results' ), 5 );
		add_filter( 'render_block_woocommerce/product-collection-no-results', array( $this, 'no_results_block' ), 10, 1 );
		$query_id = (string) Settings::get( 'elementor_query_id' );
		if ( '' !== $query_id ) {
			add_action( 'elementor/query/' . $query_id, array( $this, 'elementor_query' ), 10, 1 );
		}
	}

	public function pre_get_posts( $query ) {
		if ( ! $query instanceof \WP_Query || $query->get( 'search_desk_internal' ) || $query->get( 'suppress_filters' ) ) {
			return;
		}
		$rest = defined( 'REST_REQUEST' ) && REST_REQUEST;
		if ( is_admin() && ( ! wp_doing_ajax() || self::from_admin_screen() ) ) {
			return;
		}
		$search = $query->get( 's' );
		if ( $rest ) {
			$store_search = $query->get( 'search' );
			if ( is_string( $store_search ) && '' !== trim( $store_search ) && self::includes_products( $query ) && self::is_store_api() ) {
				$this->apply( $query, $store_search, 'store' );
			}
			return;
		}
		if ( ! is_string( $search ) || '' === trim( $search ) ) {
			return;
		}
		if ( $query->is_main_query() && $query->is_search() ) {
			if ( Settings::get( 'results_products_only' ) ) {
				$query->set( 'post_type', 'product' );
			} elseif ( ! self::includes_products( $query ) || 'product' !== $query->get( 'post_type' ) ) {
				return;
			}
			$this->apply( $query, $search, 'main' );
			return;
		}
		if ( self::includes_products( $query ) ) {
			$this->apply( $query, $search, 'secondary' );
		}
	}

	public function elementor_query( $query ) {
		if ( ! $query instanceof \WP_Query ) {
			return;
		}
		$search = $query->get( 's' );
		if ( ! is_string( $search ) || '' === trim( $search ) ) {
			$search = get_search_query( false );
		}
		if ( '' !== trim( (string) $search ) ) {
			$query->set( 'post_type', 'product' );
			$this->apply( $query, (string) $search, 'elementor' );
		}
	}

	private function apply( \WP_Query $query, $search, $kind ) {
		$q = Query::from_input( $search, 'results' );
		if ( $q->is_empty() ) {
			return;
		}
		$ids = $this->searcher->search( $q )->ids;

		$include = array_values( array_filter( array_map( 'intval', (array) $query->get( 'post__in' ) ) ) );
		$exclude = array_values( array_filter( array_map( 'intval', (array) $query->get( 'post__not_in' ) ) ) );
		if ( ! empty( $include ) && ! $query->get( self::FLAG ) ) {
			$ids = array_values( array_intersect( $ids, $include ) );
		}
		if ( ! empty( $exclude ) ) {
			$ids = array_values( array_diff( $ids, $exclude ) );
		}
		if ( 'main' === $kind ) {
			$this->main_ids = $ids;
		}

		$query->set( self::FLAG, 1 );
		$query->set( 'post__in', empty( $ids ) ? array( 0 ) : $ids );
		$query->set( 'post_parent', 0 );
		if ( 'store' === $kind ) {
			$query->set( 'search', '' );
		}
		if ( $this->is_relevance( $query, $kind ) ) {
			$query->set( 'orderby', 'post__in' );
			$query->set( 'order', 'ASC' );
		} elseif ( 'main' === $kind && 'store' === Settings::get( 'default_sort' ) && self::no_sort_requested() && function_exists( 'WC' ) && WC()->query ) {
			$args = WC()->query->get_catalog_ordering_args( (string) apply_filters( 'woocommerce_default_catalog_orderby', get_option( 'woocommerce_default_catalog_orderby', 'menu_order' ) ) ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound
			$query->set( 'orderby', $args['orderby'] );
			$query->set( 'order', $args['order'] );
			if ( ! empty( $args['meta_key'] ) ) {
				$query->set( 'meta_key', $args['meta_key'] );
			}
		}
	}

	private function is_relevance( \WP_Query $query, $kind ) {
		$orderby = $query->get( 'orderby' );
		$orderby = is_array( $orderby ) ? '' : strtolower( (string) $orderby );
		if ( 'main' === $kind ) {
			if ( ! self::no_sort_requested() ) {
				return 'relevance' === self::requested_sort();
			}
			return 'relevance' === Settings::get( 'default_sort' );
		}
		return in_array( $orderby, array( '', 'relevance', 'post__in' ), true );
	}

	private static function no_sort_requested() {
		return '' === self::requested_sort();
	}

	private static function requested_sort() {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		return isset( $_GET['orderby'] ) && is_string( $_GET['orderby'] ) ? sanitize_key( wp_unslash( $_GET['orderby'] ) ) : '';
	}

	public function posts_search( $sql, $query ) {
		if ( $query instanceof \WP_Query && $query->get( self::FLAG ) ) {
			$query->set( 'search_terms', array() );
			$query->set( 'search_terms_count', 0 );
			return '';
		}
		return $sql;
	}

	public function filter_counts( $sql ) {
		global $wpdb;
		if ( is_array( $sql ) && null !== $this->main_ids && isset( $sql['where'] ) ) {
			$sql['where'] .= ' AND ' . $wpdb->posts . '.ID IN (' . implode( ',', array_map( 'intval', empty( $this->main_ids ) ? array( 0 ) : $this->main_ids ) ) . ')';
		}
		return $sql;
	}

	public function price_filter_sql( $sql ) {
		if ( ! is_string( $sql ) || null === $this->main_ids ) {
			return $sql;
		}
		$ids = implode( ',', array_map( 'intval', empty( $this->main_ids ) ? array( 0 ) : $this->main_ids ) );
		$out = preg_replace( '/\bWHERE\s+product_id\s+IN\s*\(/i', 'WHERE product_id IN (' . $ids . ') AND product_id IN (', $sql, 1, $done );
		return is_string( $out ) && $done ? $out : $sql;
	}

	public function no_results() {
		if ( is_search() && ! self::main_query_found_posts() ) {
			do_action( 'search_desk_no_results', Query::from_input( get_search_query( false ), 'results' ) );
		}
	}

	public function no_results_block( $content ) {
		if ( is_search() ) {
			ob_start();
			$this->no_results();
			$content .= (string) ob_get_clean();
		}
		return $content;
	}

	private static function main_query_found_posts() {
		$main = isset( $GLOBALS['wp_the_query'] ) ? $GLOBALS['wp_the_query'] : null;
		return $main instanceof \WP_Query && ( (int) $main->found_posts > 0 || (int) $main->post_count > 0 );
	}

	private static function from_admin_screen() {
		$referer = wp_get_raw_referer();
		return is_string( $referer ) && 0 === strpos( $referer, admin_url() );
	}

	private static function includes_products( \WP_Query $query ) {
		$type = $query->get( 'post_type' );
		return 'product' === $type || ( is_array( $type ) && in_array( 'product', $type, true ) );
	}

	private static function is_store_api() {
		global $wp;
		$route = isset( $wp->query_vars['rest_route'] ) ? (string) $wp->query_vars['rest_route'] : '';
		if ( '' === $route && isset( $_SERVER['REQUEST_URI'] ) ) {
			$route = (string) wp_parse_url( esc_url_raw( wp_unslash( $_SERVER['REQUEST_URI'] ) ), PHP_URL_PATH );
		}
		return false !== strpos( $route, '/wc/store/' );
	}
}
