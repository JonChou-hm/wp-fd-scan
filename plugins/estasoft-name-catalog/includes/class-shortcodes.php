<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Registers all front-end shortcodes and their AJAX endpoints.
 *
 * Architecture note: [wpned_search] and [wpned_az]
 * can either run standalone (each manages its own small results box -
 * useful if you drop just a search box somewhere) or, when given a
 * matching `target` attribute, they drive a single shared results
 * container together with any A-Z nav that shares the same target.
 * The archive/taxonomy templates use the shared-target mode so there
 * is exactly one results area on the page - search text, gender/origin
 * filters, letter, and sort all combine into one query against that
 * one container, instead of a separate "search results" panel sitting
 * next to a separate "browse all" list (which is what produced
 * duplicate-looking results and filters that seemed to fight each other).
 */
class WPNED_Shortcodes {

	private static $instance = null;

	const AJAX_ACTION           = 'wpned_search_names';
	const FAVORITES_AJAX_ACTION = 'wpned_get_favorites';
	const SWIPE_ACTION          = 'wpned_swipe_batch';
	const SWIPE_BATCH           = 8;
	const SWIPE_MAX_SEEN        = 500;
	const AUTOCOMPLETE_ACTION   = 'wpned_autocomplete';
	const SIBLINGS_ACTION       = 'wpned_sibling_suggestions';
	const SEARCH_NONCE          = 'wpned_search_nonce';
	const DEFAULT_LIMIT         = 20;
	const LIMIT_STEP            = 20;
	const MAX_LIMIT             = 2000; // Safety ceiling per request, not a design limit on directory size.
	const MAX_FAVORITES         = 300;
	const AUTOCOMPLETE_LIMIT    = 8;
	const SIBLING_LIMIT         = 9;
	// Keep in sync with WPNED_Settings::MAX_COLUMNS (a test asserts they match).
	const MAX_COLUMNS           = 6;

	public static function instance() {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}
		return self::$instance;
	}

	/**
	 * @return int The configured "results per page" setting, or the
	 *             original hardcoded default if Settings isn't loaded.
	 */
	private static function get_default_limit() {
		if ( class_exists( 'WPNED_Settings' ) ) {
			return (int) WPNED_Settings::get( 'results_per_page', self::DEFAULT_LIMIT );
		}
		return self::DEFAULT_LIMIT;
	}

	/**
	 * @return int The configured "default grid columns" setting, or 3
	 *             if Settings isn't loaded.
	 */
	private static function get_default_columns() {
		if ( class_exists( 'WPNED_Settings' ) ) {
			return (int) WPNED_Settings::get( 'default_columns', 3 );
		}
		return 3;
	}

	private function __construct() {
		add_shortcode( 'wpned_search', array( $this, 'render_search' ) );
		add_shortcode( 'wpned_az', array( $this, 'render_az' ) );
		add_shortcode( 'wpned_of_day', array( $this, 'render_name_of_day' ) );
		add_shortcode( 'wpned_popular', array( $this, 'render_popular' ) );
		add_shortcode( 'wpned_ranked_list', array( $this, 'render_ranked_list' ) );
		add_shortcode( 'wpned_favorites', array( $this, 'render_favorites' ) );
		add_shortcode( 'wpned_name_combo', array( $this, 'render_name_combo' ) );
		add_shortcode( 'wpned_swipe', array( $this, 'render_swipe' ) );
		add_filter( 'wp_robots', array( $this, 'noindex_shared_lists' ) );
		add_shortcode( 'wpned_compare', array( $this, 'render_compare' ) );
		add_shortcode( 'wpned_sibling_generator', array( $this, 'render_sibling_generator' ) );
		add_shortcode( 'wpned_random', array( $this, 'render_random_button' ) );
		add_shortcode( 'wpned_roots', array( $this, 'render_roots_index' ) );

		add_action( 'wp_ajax_' . self::AJAX_ACTION, array( $this, 'ajax_search_names' ) );
		add_action( 'wp_ajax_nopriv_' . self::AJAX_ACTION, array( $this, 'ajax_search_names' ) );

		add_action( 'wp_ajax_' . self::SWIPE_ACTION, array( $this, 'ajax_swipe_batch' ) );
		add_action( 'wp_ajax_nopriv_' . self::SWIPE_ACTION, array( $this, 'ajax_swipe_batch' ) );
		add_action( 'wp_ajax_' . self::FAVORITES_AJAX_ACTION, array( $this, 'ajax_get_favorites' ) );
		add_action( 'wp_ajax_nopriv_' . self::FAVORITES_AJAX_ACTION, array( $this, 'ajax_get_favorites' ) );

		add_action( 'wp_ajax_' . self::AUTOCOMPLETE_ACTION, array( $this, 'ajax_autocomplete' ) );
		add_action( 'wp_ajax_nopriv_' . self::AUTOCOMPLETE_ACTION, array( $this, 'ajax_autocomplete' ) );

		add_action( 'wp_ajax_' . self::SIBLINGS_ACTION, array( $this, 'ajax_sibling_suggestions' ) );
		add_action( 'wp_ajax_nopriv_' . self::SIBLINGS_ACTION, array( $this, 'ajax_sibling_suggestions' ) );

		// Bust the cached "name of the day" if that post is edited.
		add_action( 'save_post_wpned_name', array( $this, 'maybe_clear_name_of_day_cache' ) );
	}

	/* --------------------------------------------------------------
	 * [wpned_search gender="" origin="" target="" columns="3"]
	 *
	 * - No `target`: fully self-contained, own little results panel.
	 * - With `target`: renders results into the element matching that
	 *   CSS selector instead (used by the archive/taxonomy templates so
	 *   there is one shared results area - see class note above).
	 * - `fixed_gender` / `fixed_origin`: lock the query to a taxonomy
	 *   term (used on a gender/origin archive page itself, so you don't
	 *   get a redundant "Gender" dropdown on the Boy Names page that
	 *   could contradict the page you're already on) - hides that
	 *   dropdown and always sends that term with every request.
	 * ------------------------------------------------------------ */

	public function render_search( $atts ) {
		$atts = shortcode_atts(
			array(
				'gender'       => '',
				'origin'       => '',
				'target'       => '',
				'fixed_gender' => '',
				'fixed_origin' => '',
				'fixed_root'   => '',
				'columns'      => self::get_default_columns(),
			),
			$atts,
			'wpned_search'
		);

		$fixed_gender = sanitize_key( $atts['fixed_gender'] );
		$fixed_origin = sanitize_key( $atts['fixed_origin'] );
		$fixed_root   = sanitize_key( $atts['fixed_root'] );
		$target       = sanitize_text_field( $atts['target'] );
		$columns      = max( 1, min( self::MAX_COLUMNS, absint( $atts['columns'] ) ) );

		$genders = ( '' === $fixed_gender ) ? get_terms( array( 'taxonomy' => 'wpned_gender', 'hide_empty' => false ) ) : array();
		$origins = ( '' === $fixed_origin ) ? get_terms( array( 'taxonomy' => 'wpned_origin', 'hide_empty' => false ) ) : array();

		ob_start();
		?>
		<div
			class="wpned-search-widget"
			data-nonce="<?php echo esc_attr( wp_create_nonce( self::SEARCH_NONCE ) ); ?>"
			<?php if ( '' !== $target ) : ?>data-target="<?php echo esc_attr( $target ); ?>"<?php endif; ?>
			<?php if ( '' !== $fixed_gender ) : ?>data-fixed-gender="<?php echo esc_attr( $fixed_gender ); ?>"<?php endif; ?>
			<?php if ( '' !== $fixed_origin ) : ?>data-fixed-origin="<?php echo esc_attr( $fixed_origin ); ?>"<?php endif; ?>
			<?php if ( '' !== $fixed_root ) : ?>data-fixed-root="<?php echo esc_attr( $fixed_root ); ?>"<?php endif; ?>
			data-columns="<?php echo esc_attr( $columns ); ?>"
		>
			<form class="wpned-search-form" role="search" autocomplete="off" onsubmit="return false;">
				<label class="screen-reader-text" for="wpned-search-input"><?php esc_html_e( 'Search names', 'estasoft-name-catalog' ); ?></label>
				<input
					type="text"
					id="wpned-search-input"
					class="wpned-search-input"
					dir="auto"
					placeholder="<?php esc_attr_e( 'Search names…', 'estasoft-name-catalog' ); ?>"
				/>

				<?php if ( '' === $fixed_gender && ! is_wp_error( $genders ) && ! empty( $genders ) ) : ?>
					<label class="screen-reader-text" for="wpned-filter-gender"><?php esc_html_e( 'Filter by gender', 'estasoft-name-catalog' ); ?></label>
					<select id="wpned-filter-gender" class="wpned-filter-gender">
						<option value=""><?php esc_html_e( 'Any gender', 'estasoft-name-catalog' ); ?></option>
						<?php foreach ( $genders as $term ) : ?>
							<option value="<?php echo esc_attr( $term->slug ); ?>" <?php selected( $atts['gender'], $term->slug ); ?>><?php echo esc_html( $term->name ); ?></option>
						<?php endforeach; ?>
					</select>
				<?php endif; ?>

				<?php if ( '' === $fixed_origin && ! is_wp_error( $origins ) && ! empty( $origins ) ) : ?>
					<label class="screen-reader-text" for="wpned-filter-origin"><?php esc_html_e( 'Filter by origin', 'estasoft-name-catalog' ); ?></label>
					<select id="wpned-filter-origin" class="wpned-filter-origin">
						<option value=""><?php esc_html_e( 'Any origin', 'estasoft-name-catalog' ); ?></option>
						<?php foreach ( $origins as $term ) : ?>
							<option value="<?php echo esc_attr( $term->slug ); ?>" <?php selected( $atts['origin'], $term->slug ); ?>><?php echo esc_html( $term->name ); ?></option>
						<?php endforeach; ?>
					</select>
				<?php endif; ?>
			</form>
			<?php if ( '' === $target ) : ?>
				<div class="wpned-search-results" aria-live="polite"></div>
			<?php endif; ?>
		</div>
		<?php
		return ob_get_clean();
	}

	/**
	 * AJAX handler backing the live search box, the A-Z nav, and the
	 * archive/taxonomy "Load more" button - all in one place, since
	 * they're all really just "give me names matching these filters".
	 *
	 * Security: nonce-verified, every input sanitized/allow-listed,
	 * WP_Query used throughout (search + tax_query + meta_query), and
	 * the one prepared SQL fragment (letter prefix) is scoped to this
	 * specific query instance so it cannot leak into any other query
	 * running later in the same request.
	 */
	public function ajax_search_names() {
		check_ajax_referer( self::SEARCH_NONCE, 'nonce' );

		$search       = isset( $_POST['search'] ) ? sanitize_text_field( wp_unslash( $_POST['search'] ) ) : '';
		$gender       = isset( $_POST['gender'] ) ? sanitize_key( wp_unslash( $_POST['gender'] ) ) : '';
		$origin       = isset( $_POST['origin'] ) ? sanitize_key( wp_unslash( $_POST['origin'] ) ) : '';
		$fixed_gender = isset( $_POST['fixed_gender'] ) ? sanitize_key( wp_unslash( $_POST['fixed_gender'] ) ) : '';
		$fixed_origin = isset( $_POST['fixed_origin'] ) ? sanitize_key( wp_unslash( $_POST['fixed_origin'] ) ) : '';
		$fixed_root   = isset( $_POST['fixed_root'] ) ? sanitize_key( wp_unslash( $_POST['fixed_root'] ) ) : '';
		$orderby      = isset( $_POST['orderby'] ) ? sanitize_key( wp_unslash( $_POST['orderby'] ) ) : '';
		$columns      = isset( $_POST['columns'] ) ? absint( $_POST['columns'] ) : 3;
		$limit        = isset( $_POST['limit'] ) ? absint( $_POST['limit'] ) : self::get_default_limit();

		// A fixed_* value (set on a gender/origin archive page) always
		// wins over the adjustable dropdown for that same taxonomy, so a
		// crafted request can't be used to escape the page's own scope.
		$gender = ( '' !== $fixed_gender ) ? $fixed_gender : $gender;
		$origin = ( '' !== $fixed_origin ) ? $fixed_origin : $origin;

		$letter = '';
		if ( ! empty( $_POST['letter'] ) ) {
			$letter = WPNED_Alphabet::normalize_letter( sanitize_text_field( wp_unslash( $_POST['letter'] ) ) );
		}

		$columns = max( 1, min( self::MAX_COLUMNS, $columns ) );
		$limit   = max( 1, min( self::MAX_LIMIT, $limit ) );

		$args = self::build_query_args(
			array(
				'search'  => '', // handled below via combined name+meaning search instead
				'gender'  => $gender,
				'origin'  => $origin,
				'root'    => $fixed_root,
				'orderby' => $orderby,
				'limit'   => $limit,
			)
		);

		// WP_Query's constructor runs the query immediately if given
		// args directly, which would be too late to attach our
		// query-scoped letter/search filters below. Constructing it
		// empty and calling ->query() afterwards defers execution
		// until the filters (when needed) are already in place - one
		// query, not two.
		$query = new WP_Query();

		if ( '' !== $letter ) {
			self::apply_letter_filter_once( $query, $letter );
		}

		if ( '' !== $search ) {
			self::apply_name_or_meaning_search_once( $query, $search );
		}

		$query->query( $args );

		$rows = array();
		if ( $query->have_posts() ) {
			while ( $query->have_posts() ) {
				$query->the_post();
				$rows[] = array(
					'id'    => get_the_ID(),
					'title' => get_the_title(),
					'link'  => get_permalink(),
				);
			}
			wp_reset_postdata();
		}

		$total = (int) $query->found_posts;
		$html  = self::render_ranked_grid( $rows, $columns );

		if ( '' === $html ) {
			$html = '<p class="wpned-no-results">' . esc_html__( 'No names found.', 'estasoft-name-catalog' ) . '</p>';
		}

		wp_send_json_success(
			array(
				'html'     => $html,
				'total'    => $total,
				'has_more' => $total > $limit,
			)
		);
	}

	/**
	 * Shared query-arg builder for the search/letter/sort combination,
	 * used by the AJAX handler above.
	 *
	 * @param array $filters search, gender, origin, orderby, limit.
	 * @return array WP_Query args.
	 */
	private static function build_query_args( array $filters ) {
		$args = array(
			'post_type'              => 'wpned_name',
			'post_status'            => 'publish',
			'posts_per_page'         => $filters['limit'],
			'no_found_rows'          => false,
			'update_post_meta_cache' => false,
			'update_post_term_cache' => false,
		);

		// Note: search text is intentionally NOT set here via WP_Query's
		// core 's' parameter - core search only matches post_title and
		// post_content, not postmeta, so it can't match a name's meaning.
		// See apply_name_or_meaning_search_once() for the real search logic.

		if ( 'popularity' === $filters['orderby'] ) {
			$args['meta_query'] = array( // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query
				'relation' => 'OR',
				'has_rank' => array(
					'key'     => '_wpned_popularity_rank',
					'compare' => 'EXISTS',
					'type'    => 'NUMERIC',
				),
				array(
					'key'     => '_wpned_popularity_rank',
					'compare' => 'NOT EXISTS',
				),
			);
			$args['orderby'] = array(
				'has_rank' => 'ASC',
				'title'    => 'ASC',
			);
		} elseif ( 'views' === $filters['orderby'] && class_exists( 'WPNED_Popularity' ) ) {
			$views_args         = WPNED_Popularity::get_views_query_args();
			$args['meta_query'] = $views_args['meta_query']; // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query
			$args['orderby']    = $views_args['orderby'];
		} else {
			$args['orderby'] = 'title';
			$args['order']   = 'ASC';
		}

		$tax_query = array();
		if ( '' !== $filters['gender'] ) {
			$tax_query[] = array(
				'taxonomy' => 'wpned_gender',
				'field'    => 'slug',
				'terms'    => $filters['gender'],
			);
		}
		if ( '' !== $filters['origin'] ) {
			$tax_query[] = array(
				'taxonomy' => 'wpned_origin',
				'field'    => 'slug',
				'terms'    => $filters['origin'],
			);
		}
		// isset() guard: other callers (e.g. the ranked-list shortcode)
		// build this array without a 'root' key at all.
		if ( isset( $filters['root'] ) && '' !== $filters['root'] ) {
			$tax_query[] = array(
				'taxonomy' => 'wpned_root',
				'field'    => 'slug',
				'terms'    => $filters['root'],
			);
		}
		if ( ! empty( $tax_query ) ) {
			if ( count( $tax_query ) > 1 ) {
				$tax_query['relation'] = 'AND';
			}
			$args['tax_query'] = $tax_query; // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_tax_query
		}

		return $args;
	}

	/**
	 * Attaches a posts_where filter that only ever applies to this one
	 * $query object (compared by identity), so it can never leak onto
	 * an unrelated query running later in the same request - the same
	 * fix applied to the A-Z archive filter in class-query-filters.php.
	 *
	 * @param WP_Query $query
	 * @param string   $letter Single A-Z character, already validated.
	 */
	private static function apply_letter_filter_once( $query, $letter ) {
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
	 * Makes the search box match a name's meaning as well as its
	 * title - e.g. searching "sun" finds "Roj" if its meaning is "sun,
	 * day", not just names literally spelled "sun". WP_Query's own 's'
	 * parameter only reaches post_title/post_content, never postmeta,
	 * so this adds a LEFT JOIN to postmeta (scoped to the "_wpned_meaning"
	 * key only) and an OR'd WHERE clause - both fully prepared, and
	 * both gated to this exact $query object so they can never affect
	 * any other query running later in the same request (same fix
	 * pattern as apply_letter_filter_once()).
	 *
	 * When the optional FULLTEXT index (class-fulltext.php) is enabled
	 * and the search term is long enough to actually be indexed, the
	 * title half of this match uses MATCH()...AGAINST() instead of a
	 * leading-wildcard LIKE, which lets MySQL use a real index instead
	 * of scanning every row - the meaning half always stays LIKE-based,
	 * since postmeta isn't FULLTEXT-indexed. Anything shorter than the
	 * indexable minimum transparently falls back to the original
	 * LIKE-only behavior, so search never gets worse, only faster once
	 * it's safe to be.
	 *
	 * @param WP_Query $query
	 * @param string   $search_term Raw user search text (not yet escaped).
	 */
	private static function apply_name_or_meaning_search_once( $query, $search_term ) {
		add_filter(
			'posts_join',
			function ( $join, $wp_query ) use ( $query ) {
				if ( $wp_query !== $query ) {
					return $join;
				}
				global $wpdb;
				$join .= " LEFT JOIN {$wpdb->postmeta} AS wpned_meaning_search ON ( {$wpdb->posts}.ID = wpned_meaning_search.post_id AND wpned_meaning_search.meta_key = '_wpned_meaning' )";
				return $join;
			},
			10,
			2
		);

		add_filter(
			'posts_where',
			function ( $where, $wp_query ) use ( $query, $search_term ) {
				if ( $wp_query !== $query ) {
					return $where;
				}
				global $wpdb;
				$like = '%' . $wpdb->esc_like( $search_term ) . '%';

				$boolean_query = '';
				if ( class_exists( 'WPNED_Fulltext' ) && WPNED_Fulltext::should_use_fulltext( $search_term ) ) {
					$boolean_query = WPNED_Fulltext::build_boolean_query( $search_term );
				}

				if ( '' !== $boolean_query ) {
					$where .= $wpdb->prepare(
						" AND ( MATCH( {$wpdb->posts}.post_title ) AGAINST ( %s IN BOOLEAN MODE ) OR wpned_meaning_search.meta_value LIKE %s )",
						$boolean_query,
						$like
					);
				} else {
					$where .= $wpdb->prepare(
						" AND ( {$wpdb->posts}.post_title LIKE %s OR wpned_meaning_search.meta_value LIKE %s )",
						$like,
						$like
					);
				}
				return $where;
			},
			10,
			2
		);

		// A JOIN can otherwise produce duplicate rows if a name ever
		// had more than one "_wpned_meaning" row (it shouldn't, but costs
		// nothing to guard against defensively).
		add_filter(
			'posts_distinct',
			function ( $distinct, $wp_query ) use ( $query ) {
				if ( $wp_query !== $query ) {
					return $distinct;
				}
				return 'DISTINCT';
			},
			10,
			2
		);
	}

	/* --------------------------------------------------------------
	 * [wpned_az target=""]
	 * ------------------------------------------------------------ */

	public function render_az( $atts ) {
		$atts = shortcode_atts(
			array( 'target' => '' ),
			$atts,
			'wpned_az'
		);

		$target        = sanitize_text_field( $atts['target'] );
		$archive_link  = get_post_type_archive_link( 'wpned_name' );
		$active_letter = '';

		if ( ! empty( $_GET['wpned_letter'] ) ) {
			$active_letter = WPNED_Alphabet::normalize_letter( sanitize_text_field( wp_unslash( $_GET['wpned_letter'] ) ) );
		}

		if ( ! $archive_link ) {
			return '';
		}

		ob_start();
		?>
		<nav
			class="wpned-az-nav"
			aria-label="<?php esc_attr_e( 'Browse names alphabetically', 'estasoft-name-catalog' ); ?>"
			<?php echo WPNED_Alphabet::is_rtl() ? 'dir="rtl"' : ''; ?>
			<?php if ( '' !== $target ) : ?>data-target="<?php echo esc_attr( $target ); ?>"<?php endif; ?>
		>
			<?php foreach ( WPNED_Alphabet::letters() as $letter ) : ?>
				<a
					href="<?php echo esc_url( add_query_arg( 'wpned_letter', rawurlencode( $letter ), $archive_link ) ); ?>"
					data-letter="<?php echo esc_attr( $letter ); ?>"
					<?php echo ( $letter === $active_letter ) ? ' class="is-active" aria-current="true"' : ''; ?>
				>
					<?php echo esc_html( $letter ); ?>
				</a>
			<?php endforeach; ?>
		</nav>
		<?php
		return ob_get_clean();
	}

	/* --------------------------------------------------------------
	 * [wpned_of_day]
	 * ------------------------------------------------------------ */

	public function render_name_of_day( $atts ) {
		$cache_key = 'wpned_name_of_day_' . current_time( 'Y-m-d' );
		$name_id   = get_transient( $cache_key );

		if ( false === $name_id ) {
			$query = new WP_Query(
				array(
					'post_type'              => 'wpned_name',
					'post_status'            => 'publish',
					'posts_per_page'         => 1,
					'orderby'                => 'rand',
					'fields'                 => 'ids',
					'no_found_rows'          => true,
					'update_post_meta_cache' => false,
					'update_post_term_cache' => false,
				)
			);

			if ( empty( $query->posts ) ) {
				return '';
			}

			$name_id = (int) $query->posts[0];
			set_transient( $cache_key, $name_id, DAY_IN_SECONDS );
		}

		// The cached ID might belong to a post that was since trashed/deleted.
		if ( 'publish' !== get_post_status( $name_id ) ) {
			delete_transient( $cache_key );
			return '';
		}

		$meaning = get_post_meta( $name_id, '_wpned_meaning', true );

		ob_start();
		?>
		<div class="wpned-name-of-day">
			<span class="wpned-nod-label"><?php esc_html_e( 'Name of the day', 'estasoft-name-catalog' ); ?></span>
			<a class="wpned-nod-title" href="<?php echo esc_url( get_permalink( $name_id ) ); ?>">
				<?php echo esc_html( get_the_title( $name_id ) ); ?>
			</a>
			<?php if ( $meaning ) : ?>
				<p class="wpned-nod-meaning"><?php echo esc_html( $meaning ); ?></p>
			<?php endif; ?>
		</div>
		<?php
		return ob_get_clean();
	}

	/**
	 * If today's featured name is edited or unpublished, drop the cache
	 * so visitors don't keep seeing stale/unpublished content.
	 */
	public function maybe_clear_name_of_day_cache( $post_id ) {
		$cache_key = 'wpned_name_of_day_' . current_time( 'Y-m-d' );
		if ( (int) get_transient( $cache_key ) === (int) $post_id ) {
			delete_transient( $cache_key );
		}
	}

	/* --------------------------------------------------------------
	 * [wpned_random label="Show me a random name"]
	 * A direct link to one random published name, picked fresh every
	 * time this shortcode renders (unlike [wpned_of_day],
	 * which is deliberately cached for a whole day).
	 *
	 * Deliberately does NOT use WP_Query's orderby=rand: that runs
	 * ORDER BY RAND() under the hood, which forces MySQL to compute a
	 * random value for and sort every single matching row - a full
	 * table scan that gets slower in direct proportion to how many
	 * names exist, exactly the wrong trade-off for a button meant to
	 * be clicked often on a large directory. Instead this picks a
	 * random ID within the table's actual ID range and asks for the
	 * next real, published name at or after it (falling back to
	 * before it, for the rare case the random point landed past the
	 * last real row) - both queries use the primary key index, so the
	 * cost stays flat regardless of how many names exist.
	 * ------------------------------------------------------------ */

	public function render_random_button( $atts ) {
		$atts = shortcode_atts(
			array( 'label' => __( 'Show me a random name', 'estasoft-name-catalog' ) ),
			$atts,
			'wpned_random'
		);

		$post_id = self::get_random_published_id();
		if ( ! $post_id ) {
			return '';
		}

		return sprintf(
			'<a class="wpned-random-button" href="%s">%s</a>',
			esc_url( get_permalink( $post_id ) ),
			esc_html( $atts['label'] )
		);
	}

	/**
	 * Deliberately does NOT use WP_Query's orderby=rand: that runs
	 * ORDER BY RAND() under the hood, which forces MySQL to compute a
	 * random value for and sort every single matching row - a full
	 * table scan that gets slower in direct proportion to how many
	 * names exist, exactly the wrong trade-off for a button meant to
	 * be clicked often on a large directory.
	 *
	 * Also deliberately does NOT pick a random ID within the table's
	 * min/max ID range and jump to the "nearest real row" - that
	 * approach seems reasonable but is actually badly biased: a name
	 * following a large gap in the ID sequence (which is inevitable in
	 * a real WordPress database, since IDs are shared across every
	 * post type, revisions, and trashed posts) becomes far more likely
	 * to be picked than one following a small gap. Testing this
	 * directly against a real database with deliberately uneven ID
	 * gaps caught exactly that: one name was selected under 1% of the
	 * time, another over 95% of the time, from the same shortcode.
	 *
	 * Instead, this counts how many published names exist, picks a
	 * uniformly random OFFSET into that count, and asks for the name
	 * at that position ordered by ID - genuinely uniform regardless of
	 * how the IDs are distributed, while still walking the primary key
	 * index rather than sorting the whole table.
	 *
	 * @return int 0 if the directory has no published names at all.
	 */
	public static function get_random_published_id() {
		global $wpdb;

		$total = (int) $wpdb->get_var(
			$wpdb->prepare(
				"SELECT COUNT(*) FROM {$wpdb->posts} WHERE post_type = %s AND post_status = %s",
				'wpned_name',
				'publish'
			)
		);

		if ( $total < 1 ) {
			return 0;
		}

		$offset = wp_rand( 0, $total - 1 );

		return (int) $wpdb->get_var(
			$wpdb->prepare(
				"SELECT ID FROM {$wpdb->posts} WHERE post_type = %s AND post_status = %s ORDER BY ID ASC LIMIT 1 OFFSET %d",
				'wpned_name',
				'publish',
				$offset
			)
		);
	}

	/* --------------------------------------------------------------
	 * [wpned_roots orderby="name" limit="500" min_count="1"]
	 * The Root Dictionary: every linguistic root that at least one name
	 * is built from, grouped alphabetically, each linking to a page of
	 * every name that shares it. Fully automatic - it's generated from
	 * whatever roots are assigned to names, with nothing to maintain.
	 * ------------------------------------------------------------ */

	public function render_roots_index( $atts ) {
		$atts = shortcode_atts(
			array(
				'orderby'   => 'name',
				'limit'     => 500,
				'min_count' => 1,
			),
			$atts,
			'wpned_roots'
		);

		$orderby   = ( 'count' === $atts['orderby'] ) ? 'count' : 'name';
		$limit     = max( 1, min( 2000, absint( $atts['limit'] ) ) );
		$min_count = max( 1, absint( $atts['min_count'] ) );

		$terms = get_terms(
			array(
				'taxonomy'   => 'wpned_root',
				'hide_empty' => true,
				'orderby'    => $orderby,
				'order'      => ( 'count' === $orderby ) ? 'DESC' : 'ASC',
				'number'     => $limit,
			)
		);

		if ( is_wp_error( $terms ) || empty( $terms ) ) {
			return '<p class="wpned-no-results">' . esc_html__( 'No roots have been added yet.', 'estasoft-name-catalog' ) . '</p>';
		}

		$items = array();
		foreach ( $terms as $term ) {
			if ( (int) $term->count < $min_count ) {
				continue;
			}
			$link = get_term_link( $term );
			if ( is_wp_error( $link ) ) {
				continue;
			}
			$items[] = array(
				'name'  => $term->name,
				'url'   => $link,
				'count' => (int) $term->count,
			);
		}

		if ( empty( $items ) ) {
			return '<p class="wpned-no-results">' . esc_html__( 'No roots have been added yet.', 'estasoft-name-catalog' ) . '</p>';
		}

		$html = '<div class="wpned-roots-index">';

		// Alphabetical listings get a heading per initial letter, like a
		// printed dictionary; a by-popularity listing is one flat list.
		$groups = ( 'name' === $orderby ) ? self::group_terms_by_initial( $items ) : array( '' => $items );

		foreach ( $groups as $initial => $group_items ) {
			if ( '' !== $initial ) {
				$html .= '<h3 class="wpned-roots-letter">' . esc_html( $initial ) . '</h3>';
			}
			$html .= '<ul class="wpned-roots-list">';
			foreach ( $group_items as $item ) {
				$html .= sprintf(
					'<li><a href="%1$s"><span class="wpned-root-name">%2$s</span> <span class="wpned-root-count">%3$s</span></a></li>',
					esc_url( $item['url'] ),
					esc_html( $item['name'] ),
					esc_html( number_format_i18n( $item['count'] ) )
				);
			}
			$html .= '</ul>';
		}

		return $html . '</div>';
	}

	/**
	 * Groups already-sorted items under their uppercase first letter.
	 * Multi-byte aware, so roots that start with letters like "Ê" or
	 * "Ş" get a proper heading of their own rather than a broken byte.
	 *
	 * @param array $items Each: array('name'=>string,'url'=>string,'count'=>int).
	 * @return array<string, array> Initial letter => items, in the input order.
	 */
	public static function group_terms_by_initial( array $items ) {
		$groups = array();

		foreach ( $items as $item ) {
			$first   = wpned_safe_substr( trim( $item['name'] ), 0, 1 );
			$initial = function_exists( 'mb_strtoupper' ) ? mb_strtoupper( $first ) : strtoupper( $first );
			if ( '' === $initial ) {
				$initial = '#';
			}
			$groups[ $initial ][] = $item;
		}

		return $groups;
	}

	/**
	 * Other published names that share at least one of the given
	 * roots - powers the "names sharing this root" section on a
	 * name's page.
	 *
	 * @param int   $post_id       The name being viewed (excluded from results).
	 * @param int[] $root_term_ids
	 * @param int   $limit
	 * @return array Rows in the shape render_ranked_grid() expects.
	 */
	public static function get_names_sharing_roots( $post_id, array $root_term_ids, $limit = 12 ) {
		$root_term_ids = array_filter( array_map( 'absint', $root_term_ids ) );
		if ( empty( $root_term_ids ) ) {
			return array();
		}

		$query = new WP_Query(
			array(
				'post_type'              => 'wpned_name',
				'post_status'            => 'publish',
				'post__not_in'           => array( absint( $post_id ) ),
				'posts_per_page'         => max( 1, min( 50, absint( $limit ) ) ),
				'orderby'                => 'title',
				'order'                  => 'ASC',
				'tax_query'              => array( // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_tax_query
					array(
						'taxonomy' => 'wpned_root',
						'field'    => 'term_id',
						'terms'    => array_values( $root_term_ids ),
					),
				),
				'no_found_rows'          => true,
				'update_post_meta_cache' => false,
				'update_post_term_cache' => false,
			)
		);

		$rows = array();
		while ( $query->have_posts() ) {
			$query->the_post();
			$rows[] = array(
				'id'    => get_the_ID(),
				'title' => get_the_title(),
				'link'  => get_permalink(),
			);
		}
		wp_reset_postdata();

		return $rows;
	}

	/* --------------------------------------------------------------
	 * [wpned_popular]
	 * ------------------------------------------------------------ */

	public function render_popular( $atts ) {
		$atts = shortcode_atts(
			array(
				'gender' => '',
				'count'  => 5,
				'title'  => '',
			),
			$atts,
			'wpned_popular'
		);

		$count = absint( $atts['count'] );
		$count = max( 1, min( 50, $count ) );

		$args = array(
			'post_type'              => 'wpned_name',
			'post_status'            => 'publish',
			'posts_per_page'         => $count,
			'orderby'                => 'title',
			'order'                  => 'ASC',
			'no_found_rows'          => true,
			'update_post_meta_cache' => false,
			'update_post_term_cache' => false,
		);

		if ( '' !== $atts['gender'] ) {
			$args['tax_query'] = array( // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_tax_query
				array(
					'taxonomy' => 'wpned_gender',
					'field'    => 'slug',
					'terms'    => sanitize_key( $atts['gender'] ),
				),
			);
		}

		$query = new WP_Query( $args );

		if ( ! $query->have_posts() ) {
			return '';
		}

		ob_start();
		?>
		<div class="wpned-popular-list">
			<?php if ( ! empty( $atts['title'] ) ) : ?>
				<h3 class="wpned-popular-title"><?php echo esc_html( $atts['title'] ); ?></h3>
			<?php endif; ?>
			<ol>
				<?php
				while ( $query->have_posts() ) :
					$query->the_post();
					?>
					<li><a href="<?php echo esc_url( get_permalink() ); ?>"><?php echo esc_html( get_the_title() ); ?></a></li>
					<?php
				endwhile;
				?>
			</ol>
		</div>
		<?php
		wp_reset_postdata();
		return ob_get_clean();
	}

	/* --------------------------------------------------------------
	 * [wpned_ranked_list]
	 * ------------------------------------------------------------ */

	public function render_ranked_list( $atts ) {
		$atts = shortcode_atts(
			array(
				'gender'  => '',
				'origin'  => '',
				'count'   => 20,
				'columns' => self::get_default_columns(),
				'orderby' => 'popularity',
				'title'   => '',
			),
			$atts,
			'wpned_ranked_list'
		);

		$count   = max( 1, min( 100, absint( $atts['count'] ) ) );
		$columns = max( 1, min( self::MAX_COLUMNS, absint( $atts['columns'] ) ) );

		$args = self::build_query_args(
			array(
				'search'  => '',
				'gender'  => sanitize_key( $atts['gender'] ),
				'origin'  => sanitize_key( $atts['origin'] ),
				'orderby' => sanitize_key( $atts['orderby'] ),
				'limit'   => $count,
			)
		);
		$args['no_found_rows'] = true;

		$query = new WP_Query( $args );

		if ( ! $query->have_posts() ) {
			return '';
		}

		$rows = array();
		while ( $query->have_posts() ) {
			$query->the_post();
			$rows[] = array(
				'id'    => get_the_ID(),
				'title' => get_the_title(),
				'link'  => get_permalink(),
			);
		}
		wp_reset_postdata();

		ob_start();
		if ( ! empty( $atts['title'] ) ) {
			echo '<h2 class="wpned-ranked-list-title">' . esc_html( $atts['title'] ) . '</h2>';
		}
		echo wp_kses( self::render_ranked_grid( $rows, $columns ), WPNED_Kses::allowed_html() );
		return ob_get_clean();
	}

	/* --------------------------------------------------------------
	 * [wpned_favorites columns="3"]
	 * Renders the current visitor's saved names. Favorites are stored
	 * client-side only (localStorage, see script.js), so this shortcode
	 * outputs an empty shell plus a nonce; JS reads the saved IDs and
	 * asks ajax_get_favorites() to render them. Put this shortcode on
	 * its own page (e.g. "My Namelist") and add that page to your site's
	 * navigation menu under Appearance > Menus to get a header link.
	 * ------------------------------------------------------------ */

	/**
	 * [wpned_swipe gender="" origin="" favorites_url=""]
	 *
	 * One name at a time: swipe right (or press Save) to add it to the visitor's Namelist, left (or Skip) to move on.
	 * Buttons and arrow keys do everything a swipe does, so it works without a touchscreen.
	 */
	public function render_swipe( $atts ) {
		$atts = shortcode_atts(
			array(
				'gender'        => '',
				'origin'        => '',
				'favorites_url' => '',
			),
			$atts,
			'wpned_swipe'
		);

		ob_start();
		?>
		<div
			class="wpned-swipe"
			data-nonce="<?php echo esc_attr( wp_create_nonce( self::SEARCH_NONCE ) ); ?>"
			data-gender="<?php echo esc_attr( sanitize_title( $atts['gender'] ) ); ?>"
			data-origin="<?php echo esc_attr( sanitize_title( $atts['origin'] ) ); ?>"
		>
			<div class="wpned-swipe-stage"><p class="wpned-swipe-loading"><?php esc_html_e( 'Finding names…', 'estasoft-name-catalog' ); ?></p></div>
			<div class="wpned-swipe-actions">
				<button type="button" class="wpned-swipe-skip" disabled><span aria-hidden="true">&#10005;</span> <?php esc_html_e( 'Skip', 'estasoft-name-catalog' ); ?></button>
				<button type="button" class="wpned-swipe-undo" disabled><?php esc_html_e( 'Undo', 'estasoft-name-catalog' ); ?></button>
				<button type="button" class="wpned-swipe-save" disabled><span aria-hidden="true">&#9825;</span> <?php esc_html_e( 'Save', 'estasoft-name-catalog' ); ?></button>
			</div>
			<p class="wpned-swipe-hint"><?php esc_html_e( 'Swipe right to save a name and left to skip it, or use the buttons or the left and right arrow keys.', 'estasoft-name-catalog' ); ?></p>
			<p class="wpned-swipe-status" role="status" aria-live="polite"></p>
			<p class="wpned-swipe-summary">
				<?php esc_html_e( 'Saved this visit:', 'estasoft-name-catalog' ); ?> <span class="wpned-swipe-count">0</span>
				<?php if ( '' !== $atts['favorites_url'] ) : ?>
					- <a href="<?php echo esc_url( $atts['favorites_url'] ); ?>"><?php esc_html_e( 'See my list', 'estasoft-name-catalog' ); ?></a>
				<?php endif; ?>
			</p>
		</div>
		<?php
		return ob_get_clean();
	}

	/**
	 * Unique random offsets into a result set of $total names.
	 *
	 * Picking positions (rather than "the next ID after a random ID") keeps every name equally likely even when IDs
	 * have uneven gaps - the bias that once made one name come up 95% of the time in the random-name button.
	 *
	 * @param int $total Names available.
	 * @param int $count How many to pick.
	 * @return int[] Offsets in [0, $total), no repeats.
	 */
	public static function swipe_pick_offsets( $total, $count ) {
		$total = max( 0, (int) $total );
		$count = max( 0, (int) $count );
		if ( 0 === $total || 0 === $count ) {
			return array();
		}
		if ( $total <= $count ) {
			$all = range( 0, $total - 1 );
			shuffle( $all );
			return $all;
		}

		$picked = array();
		while ( count( $picked ) < $count ) {
			$picked[ wp_rand( 0, $total - 1 ) ] = true;
		}
		return array_keys( $picked );
	}

	/**
	 * Returns a batch of random names the visitor has not seen, as plain data (never HTML).
	 */
	public function ajax_swipe_batch() {
		check_ajax_referer( self::SEARCH_NONCE, 'nonce' );

		$seen = array();
		if ( ! empty( $_POST['seen'] ) && is_array( $_POST['seen'] ) ) {
			foreach ( array_slice( wp_unslash( $_POST['seen'] ), 0, self::SWIPE_MAX_SEEN ) as $raw ) { // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- each value is cast with absint().
				// Plain whole numbers only: absint() would turn -5 into 5 and [1] into 1, quietly making junk look like a real ID.
				$raw = is_scalar( $raw ) ? trim( (string) $raw ) : '';
				if ( '' !== $raw && ctype_digit( $raw ) && (int) $raw > 0 ) {
					$seen[ (int) $raw ] = (int) $raw;
				}
			}
		}
		$seen = array_values( $seen );

		$tax_query = array();
		foreach ( array( 'gender' => 'wpned_gender', 'origin' => 'wpned_origin' ) as $field => $taxonomy ) {
			$slug = isset( $_POST[ $field ] ) ? sanitize_title( wp_unslash( $_POST[ $field ] ) ) : '';
			if ( '' !== $slug ) {
				$tax_query[] = array( 'taxonomy' => $taxonomy, 'field' => 'slug', 'terms' => $slug );
			}
		}

		$base = array(
			'post_type'              => 'wpned_name',
			'post_status'            => 'publish',
			'fields'                 => 'ids',
			'posts_per_page'         => 1,
			'orderby'                => 'ID',
			'order'                  => 'ASC',
			'update_post_meta_cache' => false,
			'update_post_term_cache' => false,
		);
		if ( $seen ) {
			$base['post__not_in'] = $seen;
		}
		if ( $tax_query ) {
			$base['tax_query'] = $tax_query;
		}

		$counter = new WP_Query( $base + array( 'no_found_rows' => false ) );
		$total   = (int) $counter->found_posts;

		$ids = array();
		foreach ( self::swipe_pick_offsets( $total, self::SWIPE_BATCH ) as $offset ) {
			$one = new WP_Query( $base + array( 'no_found_rows' => true, 'offset' => $offset ) );
			if ( ! empty( $one->posts ) ) {
				$ids[] = (int) $one->posts[0];
			}
		}
		$ids = array_values( array_unique( $ids ) );

		if ( $ids ) {
			update_meta_cache( 'post', $ids );
			update_object_term_cache( $ids, 'wpned_name' );
		}

		$names = array();
		foreach ( $ids as $id ) {
			$terms = function ( $taxonomy ) use ( $id ) {
				$list = get_the_terms( $id, $taxonomy );
				return ( $list && ! is_wp_error( $list ) ) ? implode( ', ', wp_list_pluck( $list, 'name' ) ) : '';
			};
			$names[] = array(
				'id'      => $id,
				'title'   => get_the_title( $id ),
				'link'    => get_permalink( $id ),
				'meaning' => (string) get_post_meta( $id, '_wpned_meaning', true ),
				'gender'  => $terms( 'wpned_gender' ),
				'origin'  => $terms( 'wpned_origin' ),
			);
		}

		wp_send_json_success(
			array(
				'names'     => $names,
				'remaining' => max( 0, $total - count( $names ) ),
			)
		);
	}

	/**
	 * [wpned_name_combo]
	 *
	 * A light-hearted first / middle / last name checker (initials, syllables,
	 * rhythm, how the names hand off). Everything is worked out in the visitor's
	 * browser: nothing is sent to or stored on the server.
	 */
	public function render_name_combo( $atts ) {
		static $counter = 0;
		++$counter;
		$id = 'wpned-combo-' . $counter;

		$fields = array(
			'first'  => __( 'First name', 'estasoft-name-catalog' ),
			'middle' => __( 'Middle name (optional)', 'estasoft-name-catalog' ),
			'last'   => __( 'Last name', 'estasoft-name-catalog' ),
		);

		ob_start();
		?>
		<div class="wpned-combo">
			<p class="wpned-combo-intro"><?php esc_html_e( 'Try out how a full name sounds. This is a light-hearted guide, not a science - trust your ear.', 'estasoft-name-catalog' ); ?></p>
			<div class="wpned-combo-fields">
				<?php foreach ( $fields as $part => $label ) : ?>
					<p class="wpned-combo-field">
						<label for="<?php echo esc_attr( $id . '-' . $part ); ?>"><?php echo esc_html( $label ); ?></label>
						<input type="text" id="<?php echo esc_attr( $id . '-' . $part ); ?>" class="wpned-combo-input" data-part="<?php echo esc_attr( $part ); ?>" dir="auto" maxlength="40" autocomplete="off" />
					</p>
				<?php endforeach; ?>
			</div>
			<div class="wpned-combo-results" aria-live="polite"></div>
			<p class="wpned-combo-note"><?php esc_html_e( 'Syllable counts are estimates: each group of vowels counts as one, which suits Kurdish and other phonetic spellings. English silent letters can add one.', 'estasoft-name-catalog' ); ?></p>
		</div>
		<?php
		return ob_get_clean();
	}

	/**
	 * A shared-list link (?wpned_list=...) is personal, endlessly variable and
	 * has nothing worth indexing, so keep it out of search results. Links on
	 * it can still be followed.
	 *
	 * @param array $robots
	 * @return array
	 */
	public function noindex_shared_lists( $robots ) {
		if ( isset( $_GET['wpned_list'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only presence check.
			unset( $robots['index'] );
			$robots['noindex'] = true;
			$robots['follow']  = true;
		}
		return $robots;
	}

	public function render_favorites( $atts ) {
		$atts = shortcode_atts(
			array( 'columns' => self::get_default_columns() ),
			$atts,
			'wpned_favorites'
		);

		$columns = max( 1, min( self::MAX_COLUMNS, absint( $atts['columns'] ) ) );

		ob_start();
		?>
		<div
			class="wpned-favorites-widget"
			data-nonce="<?php echo esc_attr( wp_create_nonce( self::SEARCH_NONCE ) ); ?>"
			data-columns="<?php echo esc_attr( $columns ); ?>"
		>
			<div class="wpned-favorites-toolbar">
				<button type="button" class="wpned-favorites-print" style="display:none" hidden>
					<?php esc_html_e( 'Print this list', 'estasoft-name-catalog' ); ?>
				</button>
				<button type="button" class="wpned-favorites-share" style="display:none" hidden>
					<?php esc_html_e( 'Share my list', 'estasoft-name-catalog' ); ?>
				</button>
				<span class="wpned-favorites-share-status" role="status" aria-live="polite"></span>
				<input type="text" class="wpned-favorites-share-link" dir="ltr" readonly hidden aria-label="<?php esc_attr_e( 'Link to your list', 'estasoft-name-catalog' ); ?>" />
			</div>
			<div class="wpned-favorites-results" aria-live="polite">
				<p class="wpned-favorites-loading"><?php esc_html_e( 'Loading your saved names…', 'estasoft-name-catalog' ); ?></p>
			</div>
		</div>
		<?php
		return ob_get_clean();
	}

	/**
	 * Looks up whichever post IDs the visitor's browser has saved as
	 * favorites and returns them rendered as the same ranked-grid HTML
	 * used everywhere else.
	 *
	 * Security: nonce-verified; IDs are cast to integers and capped at
	 * MAX_FAVORITES before ever reaching a query, so this cannot be
	 * used to dump the whole directory or run an unbounded query.
	 */
	public function ajax_get_favorites() {
		check_ajax_referer( self::SEARCH_NONCE, 'nonce' );

		$columns = isset( $_POST['columns'] ) ? absint( $_POST['columns'] ) : 3;
		$columns = max( 1, min( self::MAX_COLUMNS, $columns ) );

		$raw_ids = array();
		if ( ! empty( $_POST['ids'] ) && is_array( $_POST['ids'] ) ) {
			// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.MissingUnslash, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- every element is cast with absint() in the loop immediately below, which can only ever produce a non-negative integer.
			$raw_ids = wp_unslash( $_POST['ids'] );
		}

		$ids = array();
		foreach ( (array) $raw_ids as $raw_id ) {
			$id = absint( $raw_id );
			if ( $id > 0 ) {
				$ids[] = $id;
			}
		}
		$favorites_cap = class_exists( 'WPNED_Settings' ) ? (int) WPNED_Settings::get( 'favorites_cap', self::MAX_FAVORITES ) : self::MAX_FAVORITES;
		$ids = array_slice( array_unique( $ids ), 0, $favorites_cap );

		if ( empty( $ids ) ) {
			wp_send_json_success(
				array(
					'html'  => '<p class="wpned-favorites-empty">' . esc_html__( "You haven't saved any names yet.", 'estasoft-name-catalog' ) . '</p>',
					'total' => 0,
				)
			);
		}

		$query = new WP_Query(
			array(
				'post_type'              => 'wpned_name',
				'post_status'            => 'publish',
				'post__in'               => $ids,
				'orderby'                => 'post__in',
				'posts_per_page'         => count( $ids ),
				'no_found_rows'          => true,
				'update_post_meta_cache' => false,
				'update_post_term_cache' => false,
			)
		);

		$rows = array();
		if ( $query->have_posts() ) {
			while ( $query->have_posts() ) {
				$query->the_post();
				$rows[] = array(
					'id'    => get_the_ID(),
					'title' => get_the_title(),
					'link'  => get_permalink(),
				);
			}
			wp_reset_postdata();
		}

		$html = self::render_ranked_grid( $rows, $columns );
		if ( '' === $html ) {
			$html = '<p class="wpned-favorites-empty">' . esc_html__( "You haven't saved any names yet.", 'estasoft-name-catalog' ) . '</p>';
		}

		wp_send_json_success(
			array(
				'html'  => $html,
				'total' => count( $rows ),
			)
		);
	}

	/* --------------------------------------------------------------
	 * Shared autocomplete lookup, used by [wpned_compare]
	 * and [wpned_sibling_generator] to let a visitor find an
	 * existing name by typing a few letters.
	 * ------------------------------------------------------------ */

	public function ajax_autocomplete() {
		check_ajax_referer( self::SEARCH_NONCE, 'nonce' );

		$term = isset( $_POST['term'] ) ? sanitize_text_field( wp_unslash( $_POST['term'] ) ) : '';
		$term = trim( $term );

		if ( '' === $term ) {
			wp_send_json_success( array( 'results' => array() ) );
		}

		$query = new WP_Query();
		self::apply_name_or_meaning_search_once( $query, $term );
		$query->query(
			array(
				'post_type'              => 'wpned_name',
				'post_status'            => 'publish',
				'posts_per_page'         => self::AUTOCOMPLETE_LIMIT,
				'orderby'                => 'title',
				'order'                  => 'ASC',
				'no_found_rows'          => true,
				'update_post_meta_cache' => true,
				'update_post_term_cache' => false,
			)
		);

		$results = array();
		if ( $query->have_posts() ) {
			while ( $query->have_posts() ) {
				$query->the_post();
				$results[] = self::describe_post_for_compare( get_the_ID() );
			}
			wp_reset_postdata();
		}

		wp_send_json_success( array( 'results' => $results ) );
	}

	/**
	 * Full detail set for one name, used by the compare table and the
	 * autocomplete dropdown. All text values are already safe to drop
	 * into the page via textContent on the JS side (nothing here is
	 * pre-rendered HTML).
	 *
	 * @param int $post_id
	 * @return array
	 */
	private static function describe_post_for_compare( $post_id ) {
		$genders = get_the_terms( $post_id, 'wpned_gender' );
		$origins = get_the_terms( $post_id, 'wpned_origin' );

		return array(
			'id'            => $post_id,
			'title'         => get_the_title( $post_id ),
			'link'          => get_permalink( $post_id ),
			'meaning'       => get_post_meta( $post_id, '_wpned_meaning', true ),
			'pronunciation' => get_post_meta( $post_id, '_wpned_pronunciation', true ),
			'gender'        => ( $genders && ! is_wp_error( $genders ) && ! empty( $genders ) ) ? $genders[0]->name : '',
			'origin'        => ( $origins && ! is_wp_error( $origins ) && ! empty( $origins ) ) ? $origins[0]->name : '',
		);
	}

	/* --------------------------------------------------------------
	 * [wpned_compare columns="3"]
	 * Lets a visitor pick 2-3 existing names and see them side by
	 * side. Entirely client-driven after the initial shell renders -
	 * see initCompareWidget() in script.js.
	 * ------------------------------------------------------------ */

	public function render_compare( $atts ) {
		$atts = shortcode_atts(
			array( 'slots' => 3 ),
			$atts,
			'wpned_compare'
		);

		$slots = max( 2, min( 3, absint( $atts['slots'] ) ) );

		ob_start();
		?>
		<div
			class="wpned-compare-widget"
			data-nonce="<?php echo esc_attr( wp_create_nonce( self::SEARCH_NONCE ) ); ?>"
			data-slots="<?php echo esc_attr( $slots ); ?>"
		>
			<p class="wpned-widget-intro">
				<?php
				printf(
					/* translators: %d: number of names that can be compared, e.g. 3 */
					esc_html__( 'Type up to %d names below to compare them side by side.', 'estasoft-name-catalog' ),
					(int) $slots
				);
				?>
			</p>
			<div class="wpned-compare-pickers">
				<?php for ( $i = 0; $i < $slots; $i++ ) : ?>
					<div class="wpned-compare-picker" data-slot="<?php echo esc_attr( $i ); ?>">
						<label class="screen-reader-text" for="wpned-compare-input-<?php echo esc_attr( $i ); ?>">
							<?php esc_html_e( 'Search for a name to compare', 'estasoft-name-catalog' ); ?>
						</label>
						<input
							type="text"
							id="wpned-compare-input-<?php echo esc_attr( $i ); ?>"
							class="wpned-compare-input"
					dir="auto"
							placeholder="<?php esc_attr_e( 'Type a name…', 'estasoft-name-catalog' ); ?>"
							autocomplete="off"
						/>
						<div class="wpned-compare-suggestions" role="listbox"></div>
					</div>
				<?php endfor; ?>
			</div>
			<div class="wpned-compare-table-wrap"></div>
		</div>
		<?php
		return ob_get_clean();
	}

	/* --------------------------------------------------------------
	 * [wpned_sibling_generator columns="3"]
	 * Pick one existing name, get suggestions that share its origin
	 * and/or gender - a lightweight "goes well with" tool that needs
	 * no extra data beyond what every name already has.
	 * ------------------------------------------------------------ */

	public function render_sibling_generator( $atts ) {
		$atts = shortcode_atts(
			array( 'columns' => self::get_default_columns() ),
			$atts,
			'wpned_sibling_generator'
		);

		$columns = max( 1, min( self::MAX_COLUMNS, absint( $atts['columns'] ) ) );

		ob_start();
		?>
		<div
			class="wpned-sibling-widget"
			data-nonce="<?php echo esc_attr( wp_create_nonce( self::SEARCH_NONCE ) ); ?>"
			data-columns="<?php echo esc_attr( $columns ); ?>"
		>
			<p class="wpned-widget-intro">
				<?php esc_html_e( 'Type a name you already like below to find others that share its origin or gender.', 'estasoft-name-catalog' ); ?>
			</p>
			<div class="wpned-sibling-picker">
				<label class="screen-reader-text" for="wpned-sibling-input">
					<?php esc_html_e( 'Type an existing name to find names that pair well with it', 'estasoft-name-catalog' ); ?>
				</label>
				<input
					type="text"
					id="wpned-sibling-input"
					class="wpned-sibling-input"
					dir="auto"
					placeholder="<?php esc_attr_e( 'Type a name you already have or like…', 'estasoft-name-catalog' ); ?>"
					autocomplete="off"
				/>
				<div class="wpned-sibling-suggestions" role="listbox"></div>
			</div>
			<div class="wpned-sibling-results" aria-live="polite"></div>
		</div>
		<?php
		return ob_get_clean();
	}

	/**
	 * Given one base name, finds other names sharing its origin and/or
	 * gender - a simple, explainable "pairs well with" heuristic that
	 * needs no additional data entry from the site owner.
	 */
	public function ajax_sibling_suggestions() {
		check_ajax_referer( self::SEARCH_NONCE, 'nonce' );

		$base_id = isset( $_POST['id'] ) ? absint( $_POST['id'] ) : 0;
		$columns = isset( $_POST['columns'] ) ? absint( $_POST['columns'] ) : 3;
		$columns = max( 1, min( self::MAX_COLUMNS, $columns ) );

		if ( ! $base_id || 'wpned_name' !== get_post_type( $base_id ) || 'publish' !== get_post_status( $base_id ) ) {
			wp_send_json_error( array( 'message' => __( 'Please pick a name first.', 'estasoft-name-catalog' ) ) );
		}

		$genders = get_the_terms( $base_id, 'wpned_gender' );
		$origins = get_the_terms( $base_id, 'wpned_origin' );

		$gender_ids = ( $genders && ! is_wp_error( $genders ) ) ? wp_list_pluck( $genders, 'term_id' ) : array();
		$origin_ids = ( $origins && ! is_wp_error( $origins ) ) ? wp_list_pluck( $origins, 'term_id' ) : array();

		if ( empty( $gender_ids ) && empty( $origin_ids ) ) {
			wp_send_json_success(
				array(
					'html'  => '<p class="wpned-no-results">' . esc_html__( 'This name has no gender or origin set yet, so no suggestions are available.', 'estasoft-name-catalog' ) . '</p>',
					'total' => 0,
				)
			);
		}

		$tax_query = self::build_sibling_tax_query( $gender_ids, $origin_ids );

		$query = new WP_Query(
			array(
				'post_type'              => 'wpned_name',
				'post_status'            => 'publish',
				'post__not_in'           => array( $base_id ),
				'posts_per_page'         => self::SIBLING_LIMIT,
				'orderby'                => 'rand',
				'tax_query'              => $tax_query, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_tax_query
				'no_found_rows'          => true,
				'update_post_meta_cache' => false,
				'update_post_term_cache' => false,
			)
		);

		$rows = array();
		if ( $query->have_posts() ) {
			while ( $query->have_posts() ) {
				$query->the_post();
				$rows[] = array(
					'id'    => get_the_ID(),
					'title' => get_the_title(),
					'link'  => get_permalink(),
				);
			}
			wp_reset_postdata();
		}

		$html = self::render_ranked_grid( $rows, $columns );
		if ( '' === $html ) {
			$html = '<p class="wpned-no-results">' . esc_html__( 'No matching names found yet.', 'estasoft-name-catalog' ) . '</p>';
		}

		wp_send_json_success(
			array(
				'html'  => $html,
				'total' => count( $rows ),
			)
		);
	}

	/**
	 * Builds the tax_query for sibling suggestions: match either the
	 * base name's origin OR its gender (an OR relation, not AND), so a
	 * name with both still gets a reasonable pool of candidates rather
	 * than an overly narrow intersection. Pulled out as its own pure
	 * method so the logic can be unit-tested without a real WP_Query.
	 *
	 * @param array $gender_ids Term IDs (possibly empty).
	 * @param array $origin_ids Term IDs (possibly empty).
	 * @return array
	 */
	private static function build_sibling_tax_query( array $gender_ids, array $origin_ids ) {
		$tax_query = array( 'relation' => 'OR' );

		if ( ! empty( $origin_ids ) ) {
			$tax_query[] = array(
				'taxonomy' => 'wpned_origin',
				'field'    => 'term_id',
				'terms'    => $origin_ids,
			);
		}
		if ( ! empty( $gender_ids ) ) {
			$tax_query[] = array(
				'taxonomy' => 'wpned_gender',
				'field'    => 'term_id',
				'terms'    => $gender_ids,
			);
		}

		return $tax_query;
	}

	/**
	 * Renders the multi-column ranked-list row markup shared by
	 * [wpned_ranked_list], the live search/A-Z/load-more
	 * results, the favorites list, and the archive/taxonomy templates.
	 * Every value is escaped individually before concatenation, so the
	 * final implode/echo is safe - and since this is the one renderer
	 * used everywhere, results always look identical no matter which
	 * feature produced them.
	 *
	 * @param array $rows    Each item: array( 'id' => int, 'title' => string, 'link' => string ).
	 * @param int   $columns 1-4.
	 * @return string
	 */
	public static function render_ranked_grid( array $rows, $columns = 3, $style = null ) {
		if ( empty( $rows ) ) {
			return '';
		}

		$columns = max( 1, min( self::MAX_COLUMNS, absint( $columns ) ) );

		// Never ask the grid for more columns than there are rows to fill -
		// otherwise a single result sits in the first column with empty,
		// visually broken-looking space beside it.
		$effective_columns = max( 1, min( $columns, count( $rows ) ) );

		if ( null === $style ) {
			$style = self::resolve_display_style();
		}

		// The List layout is a table, not a grid, so the column count doesn't apply.
		if ( 'list' === $style ) {
			return self::render_name_table( $rows );
		}

		$detailed = ( 'detailed' === $style );

		if ( $detailed ) {
			// One batched query each for every card's meaning and gender/
			// origin, instead of a separate lookup per card.
			$ids = array_map( 'absint', wp_list_pluck( $rows, 'id' ) );
			if ( function_exists( 'update_meta_cache' ) ) {
				update_meta_cache( 'post', $ids );
			}
			if ( function_exists( 'update_object_term_cache' ) ) {
				update_object_term_cache( $ids, 'wpned_name' );
			}
		}

		$label_add   = class_exists( 'WPNED_Settings' ) ? WPNED_Settings::get( 'namelist_label_add' ) : __( 'Add to my Namelist', 'estasoft-name-catalog' );
		$label_added = class_exists( 'WPNED_Settings' ) ? WPNED_Settings::get( 'namelist_label_added' ) : __( 'Added to my Namelist', 'estasoft-name-catalog' );

		$html = '<div class="wpned-ranked-grid" data-cols="' . esc_attr( $effective_columns ) . '" style="--wpned-rank-cols:' . esc_attr( $effective_columns ) . '">';
		foreach ( $rows as $row ) {
			$inner = '<span class="wpned-ranked-name">' . esc_html( $row['title'] ) . '</span>';
			if ( $detailed ) {
				$inner .= self::render_card_details( (int) $row['id'] );
			}

			$html .= sprintf(
				'<div class="wpned-ranked-row%6$s">' .
					'<a class="wpned-ranked-row-link" href="%1$s">%2$s</a>' .
					'<button type="button" class="wpned-favorite-button wpned-rank-favorite" data-id="%3$s" ' .
						'data-label-add="%4$s" data-label-remove="%5$s" aria-pressed="false">' .
						'<span class="wpned-favorite-icon" aria-hidden="true">&#9825;</span>' .
						'<span class="wpned-favorite-label screen-reader-text">%4$s</span>' .
					'</button>' .
				'</div>',
				esc_url( $row['link'] ),
				$inner, // already escaped above
				esc_attr( $row['id'] ),
				esc_attr( $label_add ),
				esc_attr( $label_added ),
				$detailed ? ' wpned-ranked-row--detailed' : ''
			);
		}
		$html .= '</div>';

		return $html;
	}

	/**
	 * How names are displayed site-wide: 'list' (a table), or the grid's
	 * 'simple' / 'detailed' cards.
	 *
	 * @return string
	 */
	private static function resolve_display_style() {
		if ( ! class_exists( 'WPNED_Settings' ) ) {
			return 'simple';
		}
		if ( 'list' === WPNED_Settings::get( 'list_layout' ) ) {
			return 'list';
		}
		return WPNED_Settings::get( 'card_style' );
	}

	/**
	 * The List layout: a real <table> (so screen readers get row and column
	 * headers) with a save button, name, gender, origin and meaning per row.
	 * Rows keep the .wpned-ranked-row class and the same heart button as the grid
	 * cards, so favoriting, un-favoriting and result counting work unchanged.
	 * On narrow screens the stylesheet stacks each row; the data-label
	 * attributes supply the field names for that stacked view.
	 *
	 * @param array $rows Each: array('id'=>int,'title'=>string,'link'=>string).
	 * @return string Escaped HTML.
	 */
	public static function render_name_table( array $rows ) {
		if ( empty( $rows ) ) {
			return '';
		}

		// One batched query each for every row's meaning and gender/origin.
		$ids = array_map( 'absint', wp_list_pluck( $rows, 'id' ) );
		if ( function_exists( 'update_meta_cache' ) ) {
			update_meta_cache( 'post', $ids );
		}
		if ( function_exists( 'update_object_term_cache' ) ) {
			update_object_term_cache( $ids, 'wpned_name' );
		}

		$label_add   = class_exists( 'WPNED_Settings' ) ? WPNED_Settings::get( 'namelist_label_add' ) : __( 'Add to my Namelist', 'estasoft-name-catalog' );
		$label_added = class_exists( 'WPNED_Settings' ) ? WPNED_Settings::get( 'namelist_label_added' ) : __( 'Added to my Namelist', 'estasoft-name-catalog' );

		$l_gender  = __( 'Gender', 'estasoft-name-catalog' );
		$l_origin  = __( 'Origin', 'estasoft-name-catalog' );
		$l_meaning = __( 'Meaning', 'estasoft-name-catalog' );

		$html  = '<div class="wpned-name-list-wrap"><table class="wpned-name-list">';
		$html .= '<caption class="screen-reader-text">' . esc_html__( 'Names', 'estasoft-name-catalog' ) . '</caption>';
		$html .= '<thead><tr>' .
			'<th scope="col" class="wpned-col-fav">' . esc_html__( 'Save', 'estasoft-name-catalog' ) . '</th>' .
			'<th scope="col" class="wpned-col-name">' . esc_html__( 'Name', 'estasoft-name-catalog' ) . '</th>' .
			'<th scope="col" class="wpned-col-gender">' . esc_html( $l_gender ) . '</th>' .
			'<th scope="col" class="wpned-col-origin">' . esc_html( $l_origin ) . '</th>' .
			'<th scope="col" class="wpned-col-meaning">' . esc_html( $l_meaning ) . '</th>' .
			'</tr></thead><tbody>';

		foreach ( $rows as $row ) {
			$id      = (int) $row['id'];
			$gender  = self::first_term_name( $id, 'wpned_gender' );
			$origin  = self::first_term_name( $id, 'wpned_origin' );
			$meaning = trim( (string) get_post_meta( $id, '_wpned_meaning', true ) );

			$html .= '<tr class="wpned-ranked-row wpned-list-row">';
			$html .= sprintf(
				'<td class="wpned-col-fav"><button type="button" class="wpned-favorite-button wpned-rank-favorite" data-id="%1$s" data-label-add="%2$s" data-label-remove="%3$s" aria-pressed="false">' .
					'<span class="wpned-favorite-icon" aria-hidden="true">&#9825;</span><span class="wpned-favorite-label screen-reader-text">%2$s</span></button></td>',
				esc_attr( $id ),
				esc_attr( $label_add ),
				esc_attr( $label_added )
			);
			$html .= sprintf(
				'<th scope="row" class="wpned-col-name"><a class="wpned-ranked-row-link" href="%1$s"><span class="wpned-ranked-name">%2$s</span></a></th>',
				esc_url( $row['link'] ),
				esc_html( $row['title'] )
			);
			$html .= self::render_table_cell( 'wpned-col-gender', $l_gender, $gender, true, false );
			$html .= self::render_table_cell( 'wpned-col-origin', $l_origin, $origin, false, false );
			// dir="auto": a meaning may be written in a right-to-left script.
			$html .= self::render_table_cell( 'wpned-col-meaning', $l_meaning, $meaning, false, true );
			$html .= '</tr>';
		}

		return $html . '</tbody></table></div>';
	}

	/**
	 * One data cell. A missing value renders as a muted dash (so the columns
	 * stay aligned) and is flagged so the stacked mobile view can hide it.
	 *
	 * @param string $class    Column class.
	 * @param string $label    Field name, shown before the value on mobile.
	 * @param string $value    Plain text (escaped here).
	 * @param bool   $as_tag   Show the value as a small pill.
	 * @param bool   $dir_auto Let the browser pick text direction (right-to-left scripts).
	 * @return string
	 */
	private static function render_table_cell( $class, $label, $value, $as_tag, $dir_auto ) {
		$label_attr = esc_attr( $label );

		if ( '' === $value ) {
			return '<td class="' . esc_attr( $class ) . ' wpned-cell-empty" data-label="' . $label_attr . '">&mdash;</td>';
		}

		$inner = $as_tag ? '<span class="wpned-tag">' . esc_html( $value ) . '</span>' : esc_html( $value );

		return '<td class="' . esc_attr( $class ) . '" data-label="' . $label_attr . '"' . ( $dir_auto ? ' dir="auto"' : '' ) . '>' . $inner . '</td>';
	}

	/**
	 * The extra lines on a detailed card: a gender tag, the origin, and the
	 * meaning. Anything the name doesn't have is simply left out.
	 *
	 * @param int $post_id
	 * @return string Escaped HTML ('' if the name has none of these).
	 */
	private static function render_card_details( $post_id ) {
		$gender = self::first_term_name( $post_id, 'wpned_gender' );
		$origin = self::first_term_name( $post_id, 'wpned_origin' );
		$mean   = trim( (string) get_post_meta( $post_id, '_wpned_meaning', true ) );

		$html = '';
		if ( '' !== $gender || '' !== $origin ) {
			$html .= '<span class="wpned-ranked-meta">';
			if ( '' !== $gender ) {
				$html .= '<span class="wpned-tag">' . esc_html( $gender ) . '</span>';
			}
			if ( '' !== $origin ) {
				$html .= '<span class="wpned-ranked-origin">' . esc_html( $origin ) . '</span>';
			}
			$html .= '</span>';
		}
		if ( '' !== $mean ) {
			// dir="auto": a meaning may be written in a right-to-left script.
			$html .= '<span class="wpned-ranked-meaning" dir="auto">' . esc_html( $mean ) . '</span>';
		}

		return $html;
	}

	/**
	 * @param int    $post_id
	 * @param string $taxonomy
	 * @return string The first term's name, or ''.
	 */
	private static function first_term_name( $post_id, $taxonomy ) {
		$terms = get_the_terms( $post_id, $taxonomy );
		if ( ! $terms || is_wp_error( $terms ) ) {
			return '';
		}
		$first = reset( $terms );
		return $first ? (string) $first->name : '';
	}
}
