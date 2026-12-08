<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Tracks how many times each name's page has actually been viewed,
 * so "popularity" can reflect real visitor behavior instead of only
 * whatever rank a site owner manually typed in. The manual
 * "_wpned_popularity_rank" field (and its "?wpned_orderby=popularity")
 * still works exactly as before - this adds a second, independent
 * "_wpned_view_count" figure and a second "?wpned_orderby=views" option,
 * without touching the existing one.
 */
class WPNED_Popularity {

	private static $instance = null;

	const VIEW_COUNT_META = '_wpned_view_count';
	const DEBOUNCE_TTL     = HOUR_IN_SECONDS;

	public static function instance() {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}
		return self::$instance;
	}

	private function __construct() {
		add_action( 'template_redirect', array( $this, 'maybe_count_view' ) );
		add_action( 'pre_get_posts', array( $this, 'order_by_views' ) );
		add_action( 'pre_get_posts', array( $this, 'handle_admin_views_sorting' ) );
		add_filter( 'manage_wpned_name_posts_columns', array( $this, 'add_views_column' ) );
		add_action( 'manage_wpned_name_posts_custom_column', array( $this, 'render_views_column' ), 10, 2 );
		add_filter( 'manage_edit-wpned_name_sortable_columns', array( $this, 'sortable_views_column' ) );
	}

	/**
	 * Makes the admin list table's "Views" column header actually
	 * sortable when clicked (the sortable_views_column() filter above
	 * only registers it as clickable - WordPress still needs to be
	 * told how to translate that into a real meta-based sort).
	 *
	 * @param WP_Query $query
	 */
	public function handle_admin_views_sorting( $query ) {
		if ( ! is_admin() || ! $query->is_main_query() ) {
			return;
		}

		if ( 'wpned_name' !== $query->get( 'post_type' ) ) {
			return;
		}

		if ( 'wpned_views' === $query->get( 'orderby' ) ) {
			$query->set( 'meta_key', self::VIEW_COUNT_META );
			$query->set( 'orderby', 'meta_value_num' );
		}
	}

	/* ================================================================
	 * Counting a view
	 * ============================================================== */

	/**
	 * Increments the view counter for the name currently being viewed
	 * - once per visitor per hour, so repeated refreshes or a slow
	 * connection retrying the page don't inflate the count. Skipped
	 * entirely for logged-in users who can edit the post (so the site
	 * owner previewing/editing a name doesn't count as a "view"), and
	 * for anything that isn't a real single-name page.
	 */
	public function maybe_count_view() {
		if ( class_exists( 'WPNED_Settings' ) && ! WPNED_Settings::get( 'view_tracking_enabled', true ) ) {
			return;
		}

		if ( ! is_singular( 'wpned_name' ) ) {
			return;
		}

		$post_id = get_queried_object_id();
		if ( ! $post_id ) {
			return;
		}

		if ( current_user_can( 'edit_post', $post_id ) ) {
			return;
		}

		$debounce_key = 'wpned_viewed_' . $post_id . '_' . self::get_visitor_fingerprint();
		if ( false !== get_transient( $debounce_key ) ) {
			return;
		}
		set_transient( $debounce_key, 1, self::DEBOUNCE_TTL );

		self::increment_view_count( $post_id );
	}

	/**
	 * A lightweight, privacy-conscious "is this the same visitor"
	 * check - a hash of the IP and user agent, never stored or
	 * exposed anywhere, used only as a transient key so the same
	 * visitor can't inflate a name's count by refreshing repeatedly.
	 * This intentionally is not precise (shared IPs, VPNs, etc. can
	 * collide) since the goal is debouncing obvious repeats, not
	 * precise unique-visitor analytics.
	 *
	 * @return string
	 */
	private static function get_visitor_fingerprint() {
		$ip         = isset( $_SERVER['REMOTE_ADDR'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) ) : '';
		$user_agent = isset( $_SERVER['HTTP_USER_AGENT'] ) ? sanitize_text_field( wp_unslash( $_SERVER['HTTP_USER_AGENT'] ) ) : '';
		return substr( md5( $ip . '|' . $user_agent ), 0, 12 );
	}

	/**
	 * Increments the view count meta for a post. Kept as its own
	 * method (rather than inline) so it can be unit-tested directly
	 * and reused elsewhere if needed.
	 *
	 * @param int $post_id
	 */
	public static function increment_view_count( $post_id ) {
		$current = (int) get_post_meta( $post_id, self::VIEW_COUNT_META, true );
		update_post_meta( $post_id, self::VIEW_COUNT_META, $current + 1 );
	}

	/* ================================================================
	 * Sorting by views
	 * ============================================================== */

	/**
	 * Supports ?wpned_orderby=views on the archive/gender/origin pages,
	 * alongside the existing ?wpned_orderby=popularity (manual rank).
	 * Same EXISTS/NOT-EXISTS pattern as popularity sorting, so a name
	 * with zero views yet still shows (sorted last) instead of vanishing.
	 *
	 * @param WP_Query $query
	 */
	public function order_by_views( $query ) {
		if ( is_admin() || ! $query->is_main_query() ) {
			return;
		}

		$is_relevant = 'wpned_name' === $query->get( 'post_type' ) || $query->is_tax( WPNED_Taxonomies::browse_taxonomies() );
		if ( ! $is_relevant ) {
			return;
		}

		if ( empty( $_GET['wpned_orderby'] ) || 'views' !== sanitize_key( wp_unslash( $_GET['wpned_orderby'] ) ) ) {
			return;
		}

		$query->set(
			'meta_query', // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query
			array(
				'relation' => 'OR',
				'has_views' => array(
					'key'     => self::VIEW_COUNT_META,
					'compare' => 'EXISTS',
					'type'    => 'NUMERIC',
				),
				array(
					'key'     => self::VIEW_COUNT_META,
					'compare' => 'NOT EXISTS',
				),
			)
		);

		$query->set(
			'orderby',
			array(
				'has_views' => 'DESC', // most-viewed first
				'title'     => 'ASC',
			)
		);
	}

	/**
	 * Same view-ordering support for the AJAX search/load-more system,
	 * mirroring how "popularity" (manual rank) already works in
	 * WPNED_Shortcodes::build_query_args(). Called from there
	 * so both sort options live in one place conceptually, without
	 * duplicating the meta_query shape by hand in two files.
	 *
	 * @return array meta_query + orderby arrays for WP_Query.
	 */
	public static function get_views_query_args() {
		return array(
			'meta_query' => array( // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query
				'relation'  => 'OR',
				'has_views' => array(
					'key'     => self::VIEW_COUNT_META,
					'compare' => 'EXISTS',
					'type'    => 'NUMERIC',
				),
				array(
					'key'     => self::VIEW_COUNT_META,
					'compare' => 'NOT EXISTS',
				),
			),
			'orderby'    => array(
				'has_views' => 'DESC',
				'title'     => 'ASC',
			),
		);
	}

	/* ================================================================
	 * Admin column
	 * ============================================================== */

	/**
	 * Inserts "Views" right before Date (same positioning approach as
	 * the Meaning column in class-admin-columns.php), rather than
	 * simply appending it - a plain append would land Views AFTER
	 * Date if this filter runs after that one, which reads oddly for
	 * an engagement metric that belongs near the other name details.
	 *
	 * @param array $columns
	 * @return array
	 */
	public function add_views_column( $columns ) {
		$new_columns = array();
		$inserted    = false;

		foreach ( $columns as $key => $label ) {
			if ( ! $inserted && in_array( $key, array( 'date', 'comments' ), true ) ) {
				$new_columns['wpned_views'] = __( 'Views', 'estasoft-name-catalog' );
				$inserted                = true;
			}
			$new_columns[ $key ] = $label;
		}

		if ( ! $inserted ) {
			$new_columns['wpned_views'] = __( 'Views', 'estasoft-name-catalog' );
		}

		return $new_columns;
	}

	public function render_views_column( $column, $post_id ) {
		if ( 'wpned_views' === $column ) {
			$count = (int) get_post_meta( $post_id, self::VIEW_COUNT_META, true );
			echo esc_html( number_format_i18n( $count ) );
		}
	}

	public function sortable_views_column( $columns ) {
		$columns['wpned_views'] = 'wpned_views';
		return $columns;
	}
}
