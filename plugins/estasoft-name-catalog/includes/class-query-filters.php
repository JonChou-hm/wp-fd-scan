<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Handles the ?wpned_letter=X (A-Z navigation) and ?wpned_orderby=popularity
 * query vars on the Names archive and gender/origin taxonomy pages.
 */
class WPNED_Query_Filters {

	private static $instance = null;

	public static function instance() {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}
		return self::$instance;
	}

	private function __construct() {
		add_action( 'pre_get_posts', array( $this, 'filter_by_letter' ) );
		add_action( 'pre_get_posts', array( $this, 'order_by_popularity' ) );
		add_action( 'pre_get_posts', array( $this, 'apply_default_page_size' ) );
	}

	/**
	 * The Names archive and gender/origin pages otherwise inherit
	 * WordPress's unrelated "Blog pages show at most" Reading setting
	 * (often 10), while the AJAX search/load-more system defaults to
	 * the "Results per page" value from this plugin's own Settings
	 * screen (20 by default). That mismatch meant the first, server-
	 * rendered view of a page could show a different count than every
	 * subsequent AJAX-driven view of the same page. Both now read from
	 * the same setting.
	 *
	 * @param WP_Query $query
	 */
	public function apply_default_page_size( $query ) {
		if ( is_admin() || ! $query->is_main_query() ) {
			return;
		}

		if ( 'wpned_name' !== $query->get( 'post_type' ) && ! $this->is_relevant_taxonomy_query( $query ) ) {
			return;
		}

		if ( class_exists( 'WPNED_Settings' ) ) {
			$query->set( 'posts_per_page', (int) WPNED_Settings::get( 'results_per_page', 20 ) );
		}
	}

	/**
	 * Supports ?wpned_orderby=popularity, sorting by the
	 * "_wpned_popularity_rank" meta value (ascending - rank 1 is most
	 * popular).
	 *
	 * Bug fix: setting only 'meta_key' + orderby=meta_value_num makes
	 * WP_Query implicitly INNER JOIN on that meta key, which silently
	 * excludes every post that has no popularity_rank set at all -
	 * unranked names would vanish from the archive entirely instead of
	 * just sorting last. We use an explicit meta_query with an
	 * EXISTS/NOT EXISTS branch instead, so every post keeps showing:
	 * ranked names first (ascending), then unranked names by title.
	 *
	 * @param WP_Query $query
	 */
	public function order_by_popularity( $query ) {
		if ( is_admin() || ! $query->is_main_query() ) {
			return;
		}

		if ( 'wpned_name' !== $query->get( 'post_type' ) && ! $this->is_relevant_taxonomy_query( $query ) ) {
			return;
		}

		if ( empty( $_GET['wpned_orderby'] ) || 'popularity' !== sanitize_key( wp_unslash( $_GET['wpned_orderby'] ) ) ) {
			return;
		}

		$query->set(
			'meta_query', // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query
			array(
				'relation'    => 'OR',
				'has_rank'    => array(
					'key'     => '_wpned_popularity_rank',
					'compare' => 'EXISTS',
					'type'    => 'NUMERIC',
				),
				array(
					'key'     => '_wpned_popularity_rank',
					'compare' => 'NOT EXISTS',
				),
			)
		);

		$query->set(
			'orderby',
			array(
				'has_rank' => 'ASC',
				'title'    => 'ASC',
			)
		);
	}

	/**
	 * Supports ?wpned_letter=X, restricting results to names starting
	 * with that letter.
	 *
	 * Bug fix: the previous version added an anonymous posts_where
	 * filter with add_filter() and never removed it. Since posts_where
	 * is a global hook, that closure stayed registered for the rest of
	 * the request and would incorrectly apply the same "starts with
	 * letter X" condition to any later, unrelated WP_Query on the same
	 * page load (widgets, related-post queries, etc). We now gate the
	 * closure on the exact WP_Query object instance it was meant for,
	 * so it only ever affects the query that requested it.
	 *
	 * @param WP_Query $query
	 */
	public function filter_by_letter( $query ) {
		if ( is_admin() || ! $query->is_main_query() ) {
			return;
		}

		if ( 'wpned_name' !== $query->get( 'post_type' ) && ! $this->is_relevant_taxonomy_query( $query ) ) {
			return;
		}

		if ( empty( $_GET['wpned_letter'] ) ) {
			return;
		}

		// Strict allow-list: only a letter from the chosen alphabet preset gets through.
		$letter = WPNED_Alphabet::normalize_letter( sanitize_text_field( wp_unslash( $_GET['wpned_letter'] ) ) );
		if ( '' === $letter ) {
			return;
		}

		add_filter(
			'posts_where',
			function ( $where, $wp_query ) use ( $letter, $query ) {
				if ( $wp_query !== $query ) {
					return $where;
				}

				return $where . WPNED_Alphabet::where_sql( $letter );
			},
			10,
			2
		);
	}

	/**
	 * The gender/origin taxonomy archives query wpned_name posts but
	 * report their own taxonomy as the "post_type" query var context,
	 * so we detect them via is_tax() rather than post_type alone.
	 *
	 * @param WP_Query $query
	 * @return bool
	 */
	private function is_relevant_taxonomy_query( $query ) {
		return $query->is_tax( WPNED_Taxonomies::browse_taxonomies() );
	}
}
