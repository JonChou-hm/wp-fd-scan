<?php
/**
 * Smart Search results page.
 *
 * @package KeyideasUniversalFilterSearch
 */

namespace KeyideasUniversalFilterSearch\Frontend;

use KeyideasUniversalFilterSearch\Admin\SmartSearchPage;
use KeyideasUniversalFilterSearch\Core\SearchEngine;
use KeyideasUniversalFilterSearch\Core\SearchForms;

defined( 'ABSPATH' ) || exit;

/**
 * Shows Smart Search results on the shop page or WooCommerce product search.
 *
 * A results request is:
 * - shop target: a product archive with ?kufs_search=term (filters keep working beside it);
 * - woocommerce target: ?s=term&post_type=product sent by a Smart Search box (?kufs_form=N).
 *
 * The products come from SearchEngine, the same as the dropdown, so both always agree.
 */
class SearchResults {

	/**
	 * Request parameter holding the search term on the shop page.
	 */
	const TERM_PARAM = 'kufs_search';

	/**
	 * Request parameter holding the ID of the search form that sent the search.
	 */
	const FORM_PARAM = 'kufs_form';

	/**
	 * The resolved request: null before resolve(), false when this is not a results request.
	 *
	 * @var array<string,mixed>|false|null
	 */
	private static $request = null;

	/**
	 * Return the product IDs of the current results request, best first, or null when there is none.
	 *
	 * Filter sets call this so their own queries (also over AJAX) stay inside the search results.
	 *
	 * @return array<int,int>|null
	 */
	public static function get_ids() {
		$request = self::resolve();

		return $request ? $request['ids'] : null;
	}

	/**
	 * Whether the current request is a Smart Search results request.
	 *
	 * @return bool
	 */
	public static function is_active() {
		return (bool) self::resolve();
	}

	/**
	 * Read the request once: the term, the form settings and the search result.
	 *
	 * @return array<string,mixed>|false
	 */
	private static function resolve() {
		if ( null !== self::$request ) {
			return self::$request;
		}

		self::$request = false;

		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- Read-only search request.
		$form_id = FilterRequest::get_int( self::FORM_PARAM );
		$term    = FilterRequest::get_string( self::TERM_PARAM );
		$target  = 'shop';

		// WooCommerce product search sent by a Smart Search box, or any product search when a form replaces theme search.
		if ( '' === $term && ( $form_id || LiveSearch::get_replacement_form() ) && isset( $_GET['s'], $_GET['post_type'] ) && 'product' === $_GET['post_type'] ) {
			$term   = sanitize_text_field( wp_unslash( $_GET['s'] ) );
			$target = 'woocommerce';
		}
		// phpcs:enable WordPress.Security.NonceVerification.Recommended

		$settings = SmartSearchPage::get_settings();

		if ( '' === trim( $term ) || empty( $settings['enabled'] ) || ! function_exists( 'wc_get_product' ) ) {
			return self::$request;
		}

		$config = self::get_config( $form_id );

		if ( null === $config ) {
			return self::$request;
		}

		$result = SearchEngine::search( $term, $config );

		// A term shorter than the minimum is no search; the page shows as usual.
		if ( '' === $result['term'] || ( empty( $result['ids'] ) && '' === $result['redirect'] && self::length( $result['term'] ) < max( 1, (int) $config['minChars'] ) ) ) {
			return self::$request;
		}

		$ids      = $result['ids'];
		$fallback = false;
self::$request = array(
			'term'     => $result['term'],
			'typed'    => $term,
			'target'   => $target,
			'config'   => $config,
			'result'   => $result,
			'ids'      => empty( $ids ) ? array( 0 ) : array_map( 'intval', $ids ),
			'fallback' => $fallback,
		);

		return self::$request;
	}

	/**
	 * Return the settings of the form that sent the search. Without a usable form ID, the form that
	 * replaces theme search is used, then the first active form, then default settings.
	 *
	 * @param int $form_id Form ID from the request.
	 * @return array<string,mixed>|null Null when the requested form is inactive.
	 */
	private static function get_config( $form_id ) {
		if ( $form_id ) {
			$form = SearchForms::get( $form_id );

			return ! empty( $form ) && 'active' === $form['status'] ? SearchForms::get_config( $form ) : null;
		}

		$active = array_values(
			array_filter(
				SearchForms::get_all(),
				static function ( $form ) {
					return 'active' === $form['status'];
				}
			)
		);

		foreach ( $active as $form ) {
			if ( ! empty( $form['is_theme_replacement'] ) ) {
				return SearchForms::get_config( $form );
			}
		}

		return isset( $active[0] ) ? SearchForms::get_config( $active[0] ) : SearchForms::get_default_config();
	}

	/**
	 * Register the hooks of the results page.
	 *
	 * @return void
	 */
	public static function register() {
// After filter sets (priority 10), so the search narrows what they already set.
		add_action( 'pre_get_posts', array( __CLASS__, 'filter_query' ), 20 );
		add_filter( 'posts_search', array( __CLASS__, 'remove_core_search' ), 20, 2 );
		add_filter( 'woocommerce_page_title', array( __CLASS__, 'filter_title' ) );
		add_action( 'woocommerce_before_shop_loop', array( __CLASS__, 'render_notice' ), 5 );
		add_action( 'woocommerce_no_products_found', array( __CLASS__, 'render_no_results' ), 1 );
		add_filter( 'wp_robots', array( __CLASS__, 'filter_robots' ) );
}

/**
	 * Limit the main product query to the search results, best first unless the shopper picked a sort.
	 *
	 * @param \WP_Query $query Query.
	 * @return void
	 */
	public static function filter_query( $query ) {
		if ( is_admin() || ! $query->is_main_query() ) {
			return;
		}

		$request = self::resolve();

		if ( ! $request || ! self::is_target_query( $query, $request['target'] ) ) {
			return;
		}

		$existing = array_filter( array_map( 'absint', (array) $query->get( 'post__in' ) ) );
		$ids      = empty( $existing ) ? $request['ids'] : array_values( array_intersect( $request['ids'], $existing ) );

		$query->set( 'post__in', empty( $ids ) ? array( 0 ) : $ids );

		if ( ! self::has_chosen_sort() ) {
			$query->set( 'orderby', 'post__in' );
			$query->set( 'order', 'ASC' );
		}
	}

	/**
	 * Drop WordPress's own LIKE search from Smart Search product searches; post__in already holds the results.
	 *
	 * @param string    $search SQL.
	 * @param \WP_Query $query  Query.
	 * @return string
	 */
	public static function remove_core_search( $search, $query ) {
		$request = self::resolve();

		if ( $request && 'woocommerce' === $request['target'] && $query->is_main_query() && $query->is_search() ) {
			return '';
		}

		return $search;
	}

	/**
	 * Use the form's results heading as the page title.
	 *
	 * @param string $title Title.
	 * @return string
	 */
	public static function filter_title( $title ) {
		$request = self::resolve();

		if ( ! $request || '' === trim( (string) $request['config']['resultsHeading'] ) ) {
			return $title;
		}

		return str_replace( '{term}', esc_html( self::shown_term( $request ) ), esc_html( (string) $request['config']['resultsHeading'] ) );
	}

	/**
	 * Show notes above the products: a fixed typo, a "did you mean", or that these are other products.
	 *
	 * @return void
	 */
	public static function render_notice() {
		$request = self::resolve();

		if ( ! $request ) {
			return;
		}

		if ( $request['fallback'] ) {
			echo '<div class="woocommerce-info kufs-search-note">' . esc_html( self::no_results_text( $request ) );
			self::render_suggestion( $request );
			echo ' ' . esc_html__( 'You may like these products:', 'keyideas-universal-filter-search' ) . '</div>';
			return;
		}

		if ( '' !== $request['result']['corrected'] ) {
			echo '<div class="woocommerce-info kufs-search-note">' . esc_html(
				/* translators: %s: corrected search term. */
				sprintf( __( 'Showing results for "%s".', 'keyideas-universal-filter-search' ), $request['result']['corrected'] )
			) . '</div>';
		}
	}

	/**
	 * Replace WooCommerce's "No products were found" with the form's message.
	 *
	 * @return void
	 */
	public static function render_no_results() {
		$request = self::resolve();

		if ( ! $request ) {
			return;
		}

		remove_action( 'woocommerce_no_products_found', 'wc_no_products_found' );

		echo '<div class="woocommerce-info woocommerce-no-products-found kufs-search-note">' . esc_html( self::no_results_text( $request ) );
		self::render_suggestion( $request );
		echo '</div>';
	}

	/**
	 * Print " Did you mean <link>?" when the search engine has a suggestion.
	 *
	 * @param array<string,mixed> $request Request.
	 * @return void
	 */
	private static function render_suggestion( $request ) {
		if ( '' === $request['result']['suggestion'] ) {
			return;
		}

		$url = 'woocommerce' === $request['target']
			? add_query_arg( 's', rawurlencode( $request['result']['suggestion'] ) )
			: add_query_arg( self::TERM_PARAM, rawurlencode( $request['result']['suggestion'] ) );

		echo ' ';
		printf(
			/* translators: %s: link to the suggested search. */
			esc_html__( 'Did you mean %s?', 'keyideas-universal-filter-search' ),
			'<a href="' . esc_url( $url ) . '">' . esc_html( $request['result']['suggestion'] ) . '</a>'
		);
	}

	/**
	 * Keep search results out of search engines. Always on: each search term is its own URL.
	 *
	 * @param array<string,bool> $robots Robots directives.
	 * @return array<string,bool>
	 */
	public static function filter_robots( $robots ) {
		if ( self::resolve() ) {
			$robots['noindex'] = true;
		}

		return $robots;
	}

	/**
	 * Whether a query is the product listing of the results request.
	 *
	 * @param \WP_Query $query  Query.
	 * @param string    $target shop or woocommerce.
	 * @return bool
	 */
	private static function is_target_query( $query, $target ) {
		if ( 'woocommerce' === $target ) {
			return $query->is_search();
		}

		if ( $query->is_post_type_archive( 'product' ) ) {
			return true;
		}

		foreach ( get_object_taxonomies( 'product' ) as $taxonomy ) {
			if ( $query->is_tax( $taxonomy ) ) {
				return true;
			}
		}

		return false;
	}

	/**
	 * Whether the shopper picked a sort order (WooCommerce's ?orderby= or a filter set's sort).
	 *
	 * @return bool
	 */
	public static function has_chosen_sort() {
		return ! empty( FilterRequest::get( 'orderby' ) ) || ! empty( FilterRequest::get( 'kufs_sort' ) );
	}

	/**
	 * Return the form's no-results message for this term.
	 *
	 * @param array<string,mixed> $request Request.
	 * @return string
	 */
	private static function no_results_text( $request ) {
		return str_replace( '{term}', self::shown_term( $request ), (string) $request['config']['noResultsMessage'] );
	}

	/**
	 * Return the term to show: the corrected term when a typo was fixed, else what was typed.
	 *
	 * @param array<string,mixed> $request Request.
	 * @return string
	 */
	private static function shown_term( $request ) {
		return '' !== $request['result']['corrected'] ? $request['result']['corrected'] : $request['typed'];
	}

	/**
	 * Count characters, multibyte-safe.
	 *
	 * @param string $text Text.
	 * @return int
	 */
	private static function length( $text ) {
		return function_exists( 'mb_strlen' ) ? mb_strlen( $text ) : strlen( $text );
	}
}
