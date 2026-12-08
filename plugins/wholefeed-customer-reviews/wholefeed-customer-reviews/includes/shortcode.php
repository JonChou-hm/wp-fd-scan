<?php
/**
 * The [wholefeed_reviews] shortcode: data gathering, summary header and layouts.
 *
 * The block and the smaller shortcodes ([wholefeed_review], [wholefeed_rating])
 * reuse the helpers here, so every rendering path behaves the same.
 *
 * @package Wholefeed
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Build the plain array for one review.
 *
 * @param int        $id      Review post ID.
 * @param array|null $options Plugin options (loaded if omitted).
 * @return array
 */
function wholefeed_build_review( $id, $options = null ) {

	if ( null === $options ) {
		$options = wholefeed_get_options();
	}

	$rating = (int) get_post_meta( $id, '_wholefeed_rating', true );

	if ( $rating < 1 || $rating > 5 ) {
		$rating = 5;
	}

	$display = get_post_meta( $id, '_wholefeed_display_on_website', true );
	$date    = (string) get_post_meta( $id, '_wholefeed_review_date', true );
	$name    = (string) get_post_meta( $id, '_wholefeed_reviewer_name', true );

	$timestamp = '' !== $date ? strtotime( $date ) : false;

	if ( false === $timestamp ) {
		$timestamp = (int) get_post_timestamp( $id );
	}

	// Reviews created before the setting existed stay visible. A hidden
	// review always has a moderation reason (see wholefeed_hide_reasons()).
	$shown  = ( '' === $display || '1' === $display );
	$reason = $shown ? '' : (string) get_post_meta( $id, '_wholefeed_hidden_reason', true );

	if ( ! $shown && ! isset( wholefeed_hide_reasons()[ $reason ] ) ) {
		$reason = WHOLEFEED_REASON_NEEDED;
	}

	$terms      = get_the_terms( $id, 'wholefeed_review_category' );
	$categories = is_array( $terms ) ? wp_list_pluck( $terms, 'slug' ) : array();

	return array(
		'id'             => $id,
		'name'           => $name,
		'initials'       => wholefeed_get_initials( $name ),
		'date'           => $date,
		'timestamp'      => (int) $timestamp,
		'rating'         => $rating,
		'text'           => (string) get_post_meta( $id, '_wholefeed_review_text', true ),
		'url'            => wholefeed_sanitize_url( get_post_meta( $id, '_wholefeed_review_url', true ) ),
		'display'        => $shown,
		'hidden_reason'  => $reason,
		'pinned'         => ( '1' === get_post_meta( $id, '_wholefeed_pinned', true ) ),
		'categories'     => array_values( $categories ),
		'source'         => wholefeed_slim_source( wholefeed_get_review_source( $id ) ),
		'synced'         => '' !== (string) get_post_meta( $id, '_wholefeed_google_review_id', true ),
	);
}

/**
 * The part of a source worth caching with each review: its key and label.
 * Icons and descriptions are looked up when a card is rendered.
 *
 * @param array $source Full source definition.
 * @return array{key:string,label:string}
 */
function wholefeed_slim_source( $source ) {
	return array(
		'key'   => (string) $source['key'],
		'label' => (string) $source['label'],
	);
}

/**
 * The full source definition (icon, description) for a review, keeping the
 * review's own label (custom "Other" labels).
 *
 * @param array $review Review array.
 * @return array
 */
function wholefeed_review_source( $review ) {
	$source          = wholefeed_get_source( $review['source']['key'] );
	$source['label'] = $review['source']['label'];
	return $source;
}

/**
 * Load every published review as a plain array.
 *
 * All reviews are returned, including hidden ones, because the summary
 * header must describe the complete set. Callers filter for display.
 *
 * @return array[]
 */
function wholefeed_get_reviews() {

	/**
	 * Filter the loaded reviews before stats and display.
	 *
	 * @param array[] $reviews Review arrays.
	 */
	return apply_filters( 'wholefeed_reviews', wholefeed_get_reviews_cached() );
}

/**
 * Reviews from the cache, or loaded and cached.
 *
 * The cache holds the built review arrays so pages showing reviews do not
 * load every review's data on each view. It is cleared whenever a review,
 * its details or its categories change, and its key covers the settings,
 * language, date format and sources the arrays depend on.
 *
 * @return array[]
 */
function wholefeed_get_reviews_cached() {

	$memo = wholefeed_review_memo();
	$key  = wholefeed_cache_key();

	if ( null !== $memo && $memo['key'] === $key ) {
		return $memo['reviews'];
	}

	$cached = get_transient( 'wholefeed_review_cache' );

	if ( is_array( $cached ) && isset( $cached['key'], $cached['reviews'] ) && $cached['key'] === $key ) {
		$reviews = $cached['reviews'];
	} else {
		$reviews = wholefeed_load_reviews();
		set_transient( 'wholefeed_review_cache', array( 'key' => $key, 'reviews' => $reviews ), DAY_IN_SECONDS );
		wholefeed_flush_review_cache( 'built' );
	}

	wholefeed_review_memo( array( 'key' => $key, 'reviews' => $reviews ) );

	return $reviews;
}

/**
 * What the cached review arrays depend on, besides the reviews themselves.
 *
 * @return string
 */
function wholefeed_cache_key() {
	return md5(
		wp_json_encode(
			array(
				WHOLEFEED_VERSION,
				wholefeed_get_options(),
				get_locale(),
				array_keys( wholefeed_get_sources() ),
			)
		)
	);
}

/**
 * The reviews already loaded in this request, so several widgets on one
 * page read the cache once.
 *
 * @param array|false|null $set Array to store, false to clear, null to read.
 * @return array|null
 */
function wholefeed_review_memo( $set = null ) {
	static $memo = null;

	if ( false === $set ) {
		$memo = null;
	} elseif ( null !== $set ) {
		$memo = $set;
	}

	return $memo;
}

/**
 * Count, average and sources for one source/category selection, cached so
 * the rating badge and headers do not need every review loaded.
 *
 * Sites that change reviews with the wholefeed_reviews filter get the
 * stats worked out from the filtered reviews every time.
 *
 * @param string[] $sources    Source keys; empty = all.
 * @param string[] $categories Category slugs; empty = all.
 * @return array From wholefeed_calculate_stats().
 */
function wholefeed_get_stats( $sources = array(), $categories = array() ) {

	if ( has_filter( 'wholefeed_reviews' ) ) {
		return wholefeed_calculate_stats( wholefeed_filter_reviews( wholefeed_get_reviews(), $sources, $categories ) );
	}

	$key    = wholefeed_cache_key();
	$which  = implode( ',', $sources ) . '|' . implode( ',', $categories );
	$cached = get_transient( 'wholefeed_stats_cache' );
	$cached = ( is_array( $cached ) && isset( $cached['key'], $cached['stats'] ) && $cached['key'] === $key ) ? $cached : array( 'key' => $key, 'stats' => array() );

	if ( isset( $cached['stats'][ $which ] ) ) {
		return $cached['stats'][ $which ];
	}

	$stats = wholefeed_calculate_stats( wholefeed_filter_reviews( wholefeed_get_reviews_cached(), $sources, $categories ) );

	// A handful of selections per site; cap it so it cannot grow unbounded.
	if ( count( $cached['stats'] ) >= 50 ) {
		$cached['stats'] = array();
	}
	$cached['stats'][ $which ] = $stats;
	set_transient( 'wholefeed_stats_cache', $cached, DAY_IN_SECONDS );

	return $stats;
}

/**
 * Clear the review caches. Called on every change to reviews; clears at
 * most once until the cache is next rebuilt, so bulk imports stay fast, and
 * once more at the end of the request, in case a visitor rebuilt the cache
 * from half-finished changes in the meantime.
 *
 * @param string $state 'built' after the cache is rebuilt; anything else clears.
 */
function wholefeed_flush_review_cache( $state = '' ) {
	static $clean = null;

	if ( 'built' === $state ) {
		$clean = true;
		return;
	}

	if ( false !== $clean ) {
		wholefeed_delete_review_caches();
		$clean = false;
	}

	if ( ! has_action( 'shutdown', 'wholefeed_delete_review_caches' ) ) {
		add_action( 'shutdown', 'wholefeed_delete_review_caches' );
	}
}

/**
 * Delete the cached reviews and stats.
 */
function wholefeed_delete_review_caches() {
	delete_transient( 'wholefeed_review_cache' );
	delete_transient( 'wholefeed_stats_cache' );
	wholefeed_review_memo( false );
}

/**
 * Clear the review cache when a review is trashed, restored or deleted.
 *
 * @param int $post_id Post ID.
 */
function wholefeed_flush_on_post( $post_id ) {
	if ( 'wholefeed_review' === get_post_type( $post_id ) ) {
		wholefeed_flush_review_cache();
	}
}
add_action( 'save_post_wholefeed_review', 'wholefeed_flush_review_cache' );
add_action( 'before_delete_post', 'wholefeed_flush_on_post' );
add_action( 'trashed_post', 'wholefeed_flush_on_post' );
add_action( 'untrashed_post', 'wholefeed_flush_on_post' );

/**
 * Clear the cache when any of the plugin's review meta changes (bulk
 * actions and the Google sync update meta without saving the post).
 *
 * @param int    $meta_id   Meta ID.
 * @param int    $object_id Post ID.
 * @param string $meta_key  Meta key.
 */
function wholefeed_flush_on_meta( $meta_id, $object_id, $meta_key ) {
	if ( 0 === strpos( (string) $meta_key, '_wholefeed_' ) ) {
		wholefeed_flush_review_cache();
	}
}
add_action( 'added_post_meta', 'wholefeed_flush_on_meta', 10, 3 );
add_action( 'updated_post_meta', 'wholefeed_flush_on_meta', 10, 3 );
add_action( 'deleted_post_meta', 'wholefeed_flush_on_meta', 10, 3 );

/**
 * Clear the cache when review categories are assigned, renamed or deleted.
 *
 * @param mixed  $a        Object or term ID (unused).
 * @param mixed  $b        Terms or term taxonomy ID (unused).
 * @param mixed  $c        Unused.
 * @param string $taxonomy Taxonomy.
 */
function wholefeed_flush_on_terms( $a, $b = null, $c = null, $taxonomy = '' ) {
	if ( 'wholefeed_review_category' === $taxonomy ) {
		wholefeed_flush_review_cache();
	}
}
add_action( 'set_object_terms', 'wholefeed_flush_on_terms', 10, 4 );
add_action( 'edited_wholefeed_review_category', 'wholefeed_flush_review_cache' );
add_action( 'delete_wholefeed_review_category', 'wholefeed_flush_review_cache' );
add_action( 'update_option_wholefeed_options', 'wholefeed_flush_review_cache' );

/**
 * Load every published review from the database.
 *
 * @return array[]
 */
function wholefeed_load_reviews() {

	$ids = get_posts(
		array(
			'post_type'              => 'wholefeed_review',
			'post_status'            => 'publish',
			'posts_per_page'         => -1,
			'fields'                 => 'ids',
			'orderby'                => 'date',
			'order'                  => 'DESC',
			'no_found_rows'          => true,
			'update_post_term_cache' => false,
		)
	);

	if ( empty( $ids ) ) {
		return array();
	}

	// One query each for all the posts, meta and terms (without the posts
	// primed, get_the_terms() would load each post on its own).
	_prime_post_caches( $ids, false, false );
	update_meta_cache( 'post', $ids );
	update_object_term_cache( $ids, 'wholefeed_review' );

	$options = wholefeed_get_options();
	$reviews = array();

	foreach ( $ids as $id ) {
		$reviews[] = wholefeed_build_review( $id, $options );
	}

	return $reviews;
}

/**
 * Split a comma-separated attribute into a clean list.
 *
 * @param string $value     Raw attribute.
 * @param string $sanitizer Callback for each item.
 * @return string[]
 */
function wholefeed_parse_list( $value, $sanitizer = 'sanitize_key' ) {

	return array_values(
		array_filter(
			array_map( $sanitizer, array_map( 'trim', explode( ',', (string) $value ) ) )
		)
	);
}

/**
 * Keep only reviews matching the given sources and/or categories.
 *
 * @param array[]  $reviews    Review arrays.
 * @param string[] $sources    Source keys; empty = all.
 * @param string[] $categories Category slugs; empty = all.
 * @return array[]
 */
function wholefeed_filter_reviews( $reviews, $sources = array(), $categories = array() ) {

	if ( ! empty( $sources ) ) {
		$reviews = array_filter(
			$reviews,
			function ( $review ) use ( $sources ) {
				return in_array( $review['source']['key'], $sources, true );
			}
		);
	}

	if ( ! empty( $categories ) ) {
		$reviews = array_filter(
			$reviews,
			function ( $review ) use ( $categories ) {
				return count( array_intersect( $review['categories'], $categories ) ) > 0;
			}
		);
	}

	return array_values( $reviews );
}

/**
 * Hidden reviews in a set, counted by reason.
 *
 * @param array[] $reviews Review arrays.
 * @return array<string, int> reason => count
 */
function wholefeed_withheld_counts( $reviews ) {

	$counts = array();

	foreach ( $reviews as $review ) {
		if ( ! $review['display'] ) {
			$reason            = ! empty( $review['hidden_reason'] ) ? $review['hidden_reason'] : WHOLEFEED_REASON_NEEDED;
			$counts[ $reason ] = isset( $counts[ $reason ] ) ? $counts[ $reason ] + 1 : 1;
		}
	}

	return $counts;
}

/**
 * Tell visitors when a limit leaves out reviews they cannot load:
 * "Showing 5 of 24 reviews."
 *
 * @param int $shown Cards in the widget.
 * @param int $total Reviews it could show.
 */
function wholefeed_render_limit_note( $shown, $total ) {
	?>
	<p class="if-reviews-withheld if-reviews-limit">
		<?php
		echo esc_html(
			sprintf(
				/* translators: 1: number of reviews shown, 2: total number of reviews */
				_n( 'Showing %1$s of %2$s review.', 'Showing %1$s of %2$s reviews.', $total, 'wholefeed-customer-reviews' ),
				number_format_i18n( $shown ),
				number_format_i18n( $total )
			)
		);
		?>
	</p>
	<?php
}

/**
 * Tell visitors how many reviews are not shown and why, whenever any are
 * hidden: "2 reviews are not shown: 1 spam or fake, 1 duplicate. The
 * rating and review count include them."
 *
 * @param array<string, int> $withheld From wholefeed_withheld_counts().
 */
function wholefeed_render_withheld_note( $withheld ) {

	$total = array_sum( $withheld );

	if ( $total < 1 ) {
		return;
	}

	$phrases = array(
		'spam'      => __( 'spam or fake', 'wholefeed-customer-reviews' ),
		'abusive'   => __( 'abusive or offensive', 'wholefeed-customer-reviews' ),
		'personal'  => __( 'containing personal information', 'wholefeed-customer-reviews' ),
		'unrelated' => __( 'not about this business', 'wholefeed-customer-reviews' ),
		'duplicate' => __( 'duplicate', 'wholefeed-customer-reviews' ),
	);

	// Same order every time: the reasons as listed, "reason needed" last.
	$order    = array_merge( array_keys( $phrases ), array( WHOLEFEED_REASON_NEEDED ) );
	$withheld = array_merge( array_intersect_key( array_flip( $order ), $withheld ), $withheld );

	$phrases[ WHOLEFEED_REASON_NEEDED ] = __( 'awaiting a moderation reason', 'wholefeed-customer-reviews' );

	// One reason: "1 review is not shown: spam or fake." Several: "3 reviews
	// are not shown: 2 spam or fake and 1 duplicate."
	$parts = array();
	foreach ( $withheld as $reason => $count ) {
		$phrase  = isset( $phrases[ $reason ] ) ? $phrases[ $reason ] : $phrases[ WHOLEFEED_REASON_NEEDED ];
		$parts[] = 1 === count( $withheld )
			? $phrase
			/* translators: 1: number of reviews, 2: reason, e.g. "spam or fake" */
			: sprintf( __( '%1$d %2$s', 'wholefeed-customer-reviews' ), $count, $phrase );
	}
	?>
	<p class="if-reviews-withheld">
		<?php
		echo esc_html(
			sprintf(
				/* translators: 1: number of reviews not shown, 2: list of reasons with counts */
				_n( '%1$d review is not shown: %2$s.', '%1$d reviews are not shown: %2$s.', $total, 'wholefeed-customer-reviews' ),
				$total,
				wp_sprintf( '%l', $parts )
			) . ' ' . _n( 'The rating and review count include it.', 'The rating and review count include them.', $total, 'wholefeed-customer-reviews' )
		);
		?>
	</p>
	<?php
}

/**
 * Count, average and source breakdown for a set of reviews.
 *
 * @param array[] $reviews Review arrays.
 * @return array{count:int, average:float, sources:array}
 */
function wholefeed_calculate_stats( $reviews ) {

	$count   = count( $reviews );
	$sum     = 0;
	$sources = array();

	foreach ( $reviews as $review ) {

		$sum += $review['rating'];

		$source = $review['source'];
		$group  = $source['key'];

		// "Other" with different custom labels are different sources.
		if ( 'other' === $group ) {
			$group .= ':' . $source['label'];
		}

		if ( ! isset( $sources[ $group ] ) ) {
			$sources[ $group ] = array(
				'source' => $source,
				'count'  => 0,
			);
		}

		$sources[ $group ]['count']++;
	}

	// Most common source first.
	uasort(
		$sources,
		function ( $a, $b ) {
			return $b['count'] <=> $a['count'];
		}
	);

	return array(
		'count'   => $count,
		'average' => $count > 0 ? $sum / $count : 0.0,
		'sources' => $sources,
	);
}

/**
 * Sort reviews for display. Pinned reviews always come first, in the same
 * order among themselves.
 *
 * @param array[] $reviews Review arrays.
 * @param string  $order   newest | oldest | highest | random.
 * @param int     $seed    For "random": the same seed gives the same order,
 *                         so "Show more" batches and page numbers never
 *                         repeat or skip reviews. 0 picks a fresh one.
 * @return array[]
 */
function wholefeed_sort_reviews( $reviews, $order, $seed = 0 ) {

	switch ( $order ) {

		case 'random':
			$seed = $seed ? (int) $seed : wp_rand( 1, PHP_INT_MAX );
			usort(
				$reviews,
				function ( $a, $b ) use ( $seed ) {
					return crc32( $seed . ':' . $a['id'] ) <=> crc32( $seed . ':' . $b['id'] );
				}
			);
			break;

		case 'oldest':
			usort(
				$reviews,
				function ( $a, $b ) {
					return ( $a['timestamp'] <=> $b['timestamp'] ) ?: ( $a['id'] <=> $b['id'] );
				}
			);
			break;

		case 'highest':
			usort(
				$reviews,
				function ( $a, $b ) {
					return ( $b['rating'] <=> $a['rating'] )
						?: ( $b['timestamp'] <=> $a['timestamp'] )
						?: ( $b['id'] <=> $a['id'] );
				}
			);
			break;

		case 'newest':
		default:
			usort(
				$reviews,
				function ( $a, $b ) {
					return ( $b['timestamp'] <=> $a['timestamp'] ) ?: ( $b['id'] <=> $a['id'] );
				}
			);
			break;
	}

	$pinned = array();
	$rest   = array();

	foreach ( $reviews as $review ) {
		if ( ! empty( $review['pinned'] ) ) {
			$pinned[] = $review;
		} else {
			$rest[] = $review;
		}
	}

	return array_merge( $pinned, $rest );
}

/**
 * Current page number for paginated widgets (?wholefeed_page=N).
 *
 * @return int
 */
function wholefeed_current_page() {

	// Read-only paging parameter on a public page: no nonce applies.
	$page = isset( $_GET['wholefeed_page'] ) ? absint( $_GET['wholefeed_page'] ) : 1; // phpcs:ignore WordPress.Security.NonceVerification.Recommended

	return max( 1, $page );
}

/**
 * Shortcode handler.
 *
 * @param array|string $atts Shortcode attributes.
 * @return string
 */
function wholefeed_shortcode( $atts = array() ) {

	$options = wholefeed_get_options();

	$atts = shortcode_atts(
		array(
			'layout'      => $options['layout'],
			'columns'     => $options['columns'],
			'limit'       => $options['limit'],
			'show_more'   => $options['show_more'],
			'order'       => $options['order'],
			'source'      => '',
			'category'    => '',
			'show_header' => $options['show_header'],
			'title'       => $options['header_title'],
			'buttons'     => $options['cta_enabled'],
			'paginate'    => 0,
			'autoplay'    => $options['carousel_autoplay'],
			'scheme'      => '',
			'card_style'  => '',
			'density'     => '',
			'summary'     => '',
			'summary_align' => '',
			'card_align'  => '',
		),
		$atts,
		'wholefeed_reviews'
	);

	$layout       = array_key_exists( $atts['layout'], wholefeed_get_layouts() ) ? $atts['layout'] : 'grid';
	$order        = array_key_exists( $atts['order'], wholefeed_get_orders() ) ? $atts['order'] : 'newest';
	$columns      = max( 1, min( 4, absint( $atts['columns'] ) ) );
	$limit        = max( 0, absint( $atts['limit'] ) );
	$paginate     = ( 'carousel' !== $layout ) ? max( 0, min( 100, absint( $atts['paginate'] ) ) ) : 0;
	$autoplay     = ( 'carousel' === $layout ) ? max( 0, min( 60, absint( $atts['autoplay'] ) ) ) : 0;
	$show_more    = wholefeed_to_bool( $atts['show_more'] );
	$show_header  = wholefeed_to_bool( $atts['show_header'] );
	$show_buttons = wholefeed_to_bool( $atts['buttons'] );
	$title        = sanitize_text_field( $atts['title'] );

	$reviews = wholefeed_filter_reviews(
		wholefeed_get_reviews(),
		wholefeed_parse_list( $atts['source'] ),
		wholefeed_parse_list( $atts['category'], 'sanitize_title' )
	);

	if ( empty( $reviews ) ) {
		return '';
	}

	$stats    = wholefeed_calculate_stats( $reviews );
	$withheld = wholefeed_withheld_counts( $reviews );

	// Random order: a fresh seed per page view, carried into "Show more"
	// requests; with page numbers, one seed per day so pages stay consistent.
	$seed = 0;
	if ( 'random' === $order ) {
		$seed = $paginate > 0 ? (int) gmdate( 'Ymd' ) : wp_rand( 1, 2147483647 );
	}

	$displayed       = wholefeed_display_list( $reviews, $order, $seed, $options, 'grid' === $layout ? $columns : 1 );
	$total_displayed = count( $displayed );
	$total_pages     = 1;
	$current_page    = 1;
	$step            = 0; // Cards per "Show more" batch; 0 = no more to load.
	$batch           = wholefeed_batch_size();
	$cut_off         = false; // A limit with no way to reach the rest.

	if ( $paginate > 0 ) {

		// Real pages replace the limit / "Show more" behaviour.
		$total_pages  = max( 1, (int) ceil( $total_displayed / $paginate ) );
		$current_page = min( $total_pages, wholefeed_current_page() );
		$displayed    = array_slice( $displayed, ( $current_page - 1 ) * $paginate, $paginate );

	} elseif ( $limit > 0 && ( ! $show_more || 'carousel' === $layout ) && 'highest' !== $order ) {

		// A fixed number of reviews. Not with "highest rating first": a
		// fixed cut-off there would show only the best reviews, so that
		// order always lets visitors load the rest.
		$displayed = array_slice( $displayed, 0, $limit );
		$cut_off   = $total_displayed > $limit;

	} else {

		// "Show more" (or every review, for limit 0): only the first batch is
		// in the page; the rest is fetched when asked for, so a site with
		// thousands of reviews does not send them all on every view.
		$step      = $limit > 0 ? $limit : $batch;
		$displayed = array_slice( $displayed, 0, $step );

		if ( $total_displayed <= $step ) {
			$step = 0;
		}
	}

	wholefeed_enqueue_assets();

	static $instance = 0;
	$instance++;

	$id        = 'if-reviews-' . $instance;
	$overrides = array(
		'color_scheme'     => sanitize_key( $atts['scheme'] ),
		'card_style'       => sanitize_key( $atts['card_style'] ),
		'density'          => sanitize_key( $atts['density'] ),
		'summary_position' => sanitize_key( $atts['summary'] ),
		'summary_align'    => sanitize_key( $atts['summary_align'] ),
		'card_align'       => sanitize_key( $atts['card_align'] ),
	);
	$position  = wholefeed_style_value( $options, $overrides, 'summary_position' );
	$side      = $show_header && in_array( $position, array( 'left', 'right' ), true );
	$classes   = array_merge(
		array(
			'if-reviews-wrap',
			'if-layout-' . $layout,
			'if-columns-' . $columns,
		),
		wholefeed_style_classes( $options, $overrides ),
		$side ? array( 'if-has-side-summary' ) : array()
	);

	ob_start();
	?>

	<div
		id="<?php echo esc_attr( $id ); ?>"
		class="<?php echo esc_attr( implode( ' ', $classes ) ); ?>"
		<?php if ( $autoplay > 0 ) : ?>
			data-autoplay="<?php echo (int) $autoplay; ?>"
		<?php endif; ?>
		<?php if ( $step > 0 ) : ?>
			data-more-url="<?php echo esc_url( rest_url( 'wholefeed/v1/cards' ) ); ?>"
			data-more-query="<?php echo esc_attr( wp_json_encode( array( 'layout' => $layout, 'columns' => $columns, 'order' => $order, 'seed' => $seed, 'source' => implode( ',', wholefeed_parse_list( $atts['source'] ) ), 'category' => implode( ',', wholefeed_parse_list( $atts['category'], 'sanitize_title' ) ) ) ) ); ?>"
			data-more-offset="<?php echo (int) count( $displayed ); ?>"
			data-more-step="<?php echo (int) $step; ?>"
			data-more-total="<?php echo (int) $total_displayed; ?>"
		<?php endif; ?>
	>

		<?php
		// The summary goes above, beside (in a column next to the rest) or
		// below the reviews.
		if ( $show_header && 'bottom' !== $position ) {
			wholefeed_render_header( $stats, $title, $options );
		}

		if ( $side ) {
			echo '<div class="if-reviews-main">';
		}
		?>

		<?php if ( ! empty( $displayed ) ) : ?>

			<div class="if-cards-outer">

				<?php if ( 'carousel' === $layout ) : ?>
					<button type="button" class="if-carousel-btn if-carousel-prev" aria-controls="<?php echo esc_attr( $id ); ?>-track" aria-label="<?php esc_attr_e( 'Previous reviews', 'wholefeed-customer-reviews' ); ?>">
						<svg viewBox="0 0 20 20" aria-hidden="true" focusable="false"><path d="M12.5 4l-6 6 6 6" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"/></svg>
					</button>
				<?php endif; ?>

				<div
					id="<?php echo esc_attr( $id ); ?>-track"
					class="if-cards"
					<?php if ( 'carousel' === $layout ) : ?>
						role="region"
						aria-label="<?php esc_attr_e( 'Reviews', 'wholefeed-customer-reviews' ); ?>"
						tabindex="0"
					<?php endif; ?>
				>
					<?php
					foreach ( $displayed as $review ) {
						wholefeed_render_card( $review, $options );
					}
					?>
				</div>

				<?php if ( 'carousel' === $layout ) : ?>
					<button type="button" class="if-carousel-btn if-carousel-next" aria-controls="<?php echo esc_attr( $id ); ?>-track" aria-label="<?php esc_attr_e( 'Next reviews', 'wholefeed-customer-reviews' ); ?>">
						<svg viewBox="0 0 20 20" aria-hidden="true" focusable="false"><path d="M7.5 4l6 6-6 6" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"/></svg>
					</button>
					<?php if ( $autoplay > 0 ) : ?>
						<button type="button" class="if-carousel-btn if-carousel-pause" aria-label="<?php esc_attr_e( 'Pause automatic scrolling', 'wholefeed-customer-reviews' ); ?>" data-label-pause="<?php esc_attr_e( 'Pause automatic scrolling', 'wholefeed-customer-reviews' ); ?>" data-label-play="<?php esc_attr_e( 'Resume automatic scrolling', 'wholefeed-customer-reviews' ); ?>">
							<svg class="if-icon-pause" viewBox="0 0 20 20" aria-hidden="true" focusable="false"><path d="M6 4h3v12H6zM11 4h3v12h-3z" fill="currentColor"/></svg>
							<svg class="if-icon-play" viewBox="0 0 20 20" aria-hidden="true" focusable="false"><path d="M7 4l9 6-9 6z" fill="currentColor"/></svg>
						</button>
					<?php endif; ?>
				<?php endif; ?>

			</div>

			<?php if ( $step > 0 && 'carousel' !== $layout ) : ?>
				<p class="if-show-more-wrap">
					<button type="button" class="if-show-more" data-loading="<?php esc_attr_e( 'Loading…', 'wholefeed-customer-reviews' ); ?>" data-error="<?php esc_attr_e( 'Could not load more reviews. Try again.', 'wholefeed-customer-reviews' ); ?>" data-loaded-one="<?php /* translators: %d: number of reviews just added (keep %d) */ echo esc_attr( _n( '%d more review loaded', '%d more reviews loaded', 1, 'wholefeed-customer-reviews' ) ); ?>" data-loaded="<?php /* translators: %d: number of reviews just added (keep %d) */ echo esc_attr( _n( '%d more review loaded', '%d more reviews loaded', 2, 'wholefeed-customer-reviews' ) ); ?>">
						<?php
						/**
						 * Filter the "Show more" button label.
						 *
						 * @param string $label Default "Show more reviews".
						 */
						echo esc_html( apply_filters( 'wholefeed_show_more_label', __( 'Show more reviews', 'wholefeed-customer-reviews' ) ) );
						?>
					</button>
				</p>
			<?php endif; ?>

			<?php
			if ( $total_pages > 1 ) {
				wholefeed_render_pagination( $current_page, $total_pages, $id );
			}
			?>

		<?php endif; ?>

		<?php
		if ( $cut_off ) {
			wholefeed_render_limit_note( count( $displayed ), $total_displayed );
		}

		wholefeed_render_withheld_note( $withheld );

		if ( $show_header && 'bottom' === $position ) {
			wholefeed_render_header( $stats, $title, $options );
		}

		if ( $show_buttons ) {
			wholefeed_render_cta( $options );
		}

		if ( $side ) {
			echo '</div>';
		}
		?>

	</div>

	<?php
	return ob_get_clean();
}
add_shortcode( 'wholefeed_reviews', 'wholefeed_shortcode' );

/**
 * The reviews a widget shows, in order, with neighbour-aware avatar colours.
 *
 * Colours are worked out over the whole list, so a card gets the same
 * colour whether it arrives with the page or in a later batch.
 *
 * @param array[] $reviews Filtered review arrays.
 * @param string  $order   Sort order.
 * @param int     $seed    Seed for random order.
 * @param array   $options Plugin options.
 * @param int     $window  Neighbours to keep apart (columns in a grid, else 1).
 * @return array[]
 */
function wholefeed_display_list( $reviews, $order, $seed, $options, $window ) {

	$displayed = array_values(
		array_filter(
			$reviews,
			function ( $review ) {
				return $review['display'];
			}
		)
	);

	$displayed = wholefeed_sort_reviews( $displayed, $order, $seed );
	$colors    = wholefeed_assign_avatar_colors( $displayed, $options, $window );

	foreach ( $displayed as $i => $review ) {
		$displayed[ $i ]['avatar_index'] = isset( $colors[ $review['id'] ] ) ? $colors[ $review['id'] ] : null;
	}

	return $displayed;
}

/**
 * Cards sent with the page, and per "Show more" batch, when a widget shows
 * every review (limit 0) or is a carousel without a limit.
 *
 * @return int
 */
function wholefeed_batch_size() {
	/**
	 * Filter the number of review cards loaded at a time.
	 *
	 * @param int $size Default 24.
	 */
	return max( 1, min( 100, (int) apply_filters( 'wholefeed_batch_size', 24 ) ) );
}

/**
 * Public, read-only endpoint that returns the next batch of rendered cards
 * for "Show more" and carousels. It only ever returns reviews that are
 * published and shown on the site, exactly as the page itself would.
 */
function wholefeed_register_rest_routes() {
	register_rest_route(
		'wholefeed/v1',
		'/cards',
		array(
			'methods'             => 'GET',
			'callback'            => 'wholefeed_rest_cards',
			'permission_callback' => '__return_true',
			'args'                => array(
				'layout'   => array( 'type' => 'string', 'default' => 'grid' ),
				'columns'  => array( 'type' => 'integer', 'default' => 3 ),
				'order'    => array( 'type' => 'string', 'default' => 'newest' ),
				'seed'     => array( 'type' => 'integer', 'default' => 0 ),
				'source'   => array( 'type' => 'string', 'default' => '' ),
				'category' => array( 'type' => 'string', 'default' => '' ),
				'offset'   => array( 'type' => 'integer', 'default' => 0, 'minimum' => 0 ),
				'count'    => array( 'type' => 'integer', 'default' => 24, 'minimum' => 1, 'maximum' => 100 ),
			),
		)
	);
}
add_action( 'rest_api_init', 'wholefeed_register_rest_routes' );

/**
 * Render one batch of cards.
 *
 * @param WP_REST_Request $request Request.
 * @return WP_REST_Response
 */
function wholefeed_rest_cards( $request ) {

	$options = wholefeed_get_options();
	$layout  = array_key_exists( $request['layout'], wholefeed_get_layouts() ) ? $request['layout'] : 'grid';
	$order   = array_key_exists( $request['order'], wholefeed_get_orders() ) ? $request['order'] : 'newest';
	$columns = max( 1, min( 4, absint( $request['columns'] ) ) );
	$offset  = max( 0, (int) $request['offset'] );
	$count   = max( 1, min( 100, (int) $request['count'] ) );

	$reviews = wholefeed_filter_reviews(
		wholefeed_get_reviews(),
		wholefeed_parse_list( $request['source'] ),
		wholefeed_parse_list( $request['category'], 'sanitize_title' )
	);

	$displayed = wholefeed_display_list( $reviews, $order, 'random' === $order ? max( 1, (int) $request['seed'] ) : 0, $options, 'grid' === $layout ? $columns : 1 );
	$total     = count( $displayed );

	ob_start();
	foreach ( array_slice( $displayed, $offset, $count ) as $review ) {
		wholefeed_render_card( $review, $options );
	}

	return rest_ensure_response(
		array(
			'html'   => ob_get_clean(),
			'offset' => min( $total, $offset + $count ),
			'total'  => $total,
			'more'   => ( $offset + $count ) < $total,
		)
	);
}

/**
 * Numbered page links for a paginated widget.
 *
 * @param int    $current     Current page.
 * @param int    $total_pages Number of pages.
 * @param string $anchor_id   Widget element ID, appended as a fragment.
 */
function wholefeed_render_pagination( $current, $total_pages, $anchor_id ) {

	$links = paginate_links(
		array(
			'base'         => add_query_arg( 'wholefeed_page', '%#%' ),
			'format'       => '',
			'current'      => $current,
			'total'        => $total_pages,
			'prev_text'    => __( '‹ Previous', 'wholefeed-customer-reviews' ),
			'next_text'    => __( 'Next ›', 'wholefeed-customer-reviews' ),
			'type'         => 'list',
			'add_fragment' => '#' . $anchor_id,
		)
	);

	if ( ! $links ) {
		return;
	}
	?>
	<nav class="if-pagination" aria-label="<?php esc_attr_e( 'Review pages', 'wholefeed-customer-reviews' ); ?>">
		<?php echo $links; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- paginate_links() escapes its output. ?>
	</nav>
	<?php
}

/**
 * Summary header: title, average, stars and an honest description of
 * where the reviews came from.
 *
 * @param array  $stats   From wholefeed_calculate_stats().
 * @param string $title   Custom title, or '' for automatic.
 * @param array  $options Plugin options.
 */
function wholefeed_render_header( $stats, $title, $options ) {

	$sources = $stats['sources'];
	$count   = (int) $stats['count'];
	$average = (float) $stats['average'];

	$single          = null;
	$single_platform = false;

	if ( 1 === count( $sources ) ) {
		$first           = reset( $sources );
		$single          = array_merge( wholefeed_get_source( $first['source']['key'] ), array( 'label' => $first['source']['label'] ) );
		$single_platform = ( 'direct' !== $single['key'] );
	}

	if ( '' !== $title ) {
		$heading = $title;
	} elseif ( $single_platform ) {
		/* translators: %s: platform name, e.g. Google */
		$heading = sprintf( __( '%s Reviews', 'wholefeed-customer-reviews' ), $single['label'] );
	} else {
		$heading = __( 'Reviews', 'wholefeed-customer-reviews' );
	}

	$icon = ( $single_platform && $options['show_source_icons'] ) ? wholefeed_source_icon_html( $single ) : '';

	if ( count( $sources ) > 1 ) {

		$labels = array();

		foreach ( $sources as $entry ) {
			$labels[] = ( 'direct' === $entry['source']['key'] )
				? __( 'direct feedback', 'wholefeed-customer-reviews' )
				: $entry['source']['label'];
		}

		$meta = wp_sprintf(
			/* translators: 1: number of reviews, 2: list of sources, e.g. "Google, Facebook, and direct feedback" */
			_n( '%1$s review from %2$l', '%1$s reviews from %2$l', $count, 'wholefeed-customer-reviews' ),
			number_format_i18n( $count ),
			$labels
		);

	} else {

		/* translators: %s: number of reviews */
		$meta = sprintf( _n( '%s review', '%s reviews', $count, 'wholefeed-customer-reviews' ), number_format_i18n( $count ) );
	}
	?>

	<div class="if-reviews-header">

		<?php if ( '' !== $icon ) : ?>
			<span class="if-header-icon"><?php echo $icon; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- sanitised with wp_kses in wholefeed_source_icon_html(). ?></span>
		<?php endif; ?>

		<div class="if-header-body">
			<p class="if-reviews-title"><?php echo esc_html( $heading ); ?></p>
			<div class="if-reviews-summary">
				<span class="if-reviews-score"><?php echo esc_html( number_format_i18n( $average, 1 ) ); ?></span>
				<?php wholefeed_render_stars( $average, 'if-stars', 1 ); ?>
			</div>
			<p class="if-reviews-meta"><?php echo esc_html( $meta ); ?></p>
		</div>

	</div>

	<?php
}

/**
 * Star row with a fractional fill (4.8 shows 96% of the stars coloured).
 *
 * @param float  $value    0..5.
 * @param string $class    CSS class(es) for the wrapper.
 * @param int    $decimals Decimals in the accessible label.
 */
function wholefeed_render_stars( $value, $class = 'if-stars', $decimals = 1 ) {

	$value   = max( 0, min( 5, (float) $value ) );
	$percent = round( $value / 5 * 100, 1 );

	/* translators: %s: rating, e.g. 4.8 */
	$label = sprintf( __( 'Rated %s out of 5', 'wholefeed-customer-reviews' ), number_format_i18n( $value, $decimals ) );
	?>
	<span class="<?php echo esc_attr( $class ); ?>" role="img" aria-label="<?php echo esc_attr( $label ); ?>"><span class="if-stars-base" aria-hidden="true">★★★★★</span><span class="if-stars-fill" aria-hidden="true" style="width:<?php echo esc_attr( $percent ); ?>%">★★★★★</span></span>
	<?php
}

/**
 * One review card.
 *
 * @param array  $review      Review array.
 * @param array  $options     Plugin options.
 * @param bool   $hidden      Render with the `hidden` attribute (revealed by "Show more").
 * @param string $extra_class Additional class for the card, e.g. for the featured layout.
 */
function wholefeed_render_card( $review, $options, $hidden = false, $extra_class = '' ) {

	$source = wholefeed_review_source( $review );
	$badge  = ! empty( $options['show_source_badge'] ) && wholefeed_source_has_badge( $source );
	$date   = ! empty( $options['show_date'] ) ? wholefeed_format_date( $review['date'] ) : '';

	$avatar_index = isset( $review['avatar_index'] ) && null !== $review['avatar_index']
		? (int) $review['avatar_index']
		: wholefeed_avatar_index( $review['name'], count( wholefeed_get_avatar_colors( $options ) ) );

	$avatar_class = 'if-avatar if-avatar-color-' . $avatar_index;

	$card_class = 'if-review-card';

	if ( ! empty( $review['pinned'] ) ) {
		$card_class .= ' if-pinned';
	}

	if ( '' !== $extra_class ) {
		$card_class .= ' ' . $extra_class;
	}
	?>

	<article class="<?php echo esc_attr( $card_class ); ?>" aria-label="<?php echo esc_attr( sprintf( /* translators: %s: reviewer name */ __( 'Review by %s', 'wholefeed-customer-reviews' ), '' !== $review['name'] ? $review['name'] : __( 'a customer', 'wholefeed-customer-reviews' ) ) ); ?>"<?php echo $hidden ? ' hidden' : ''; ?>>

		<div class="if-card-top">

			<?php if ( 'none' !== $options['avatar_shape'] ) : ?>
				<div class="<?php echo esc_attr( $avatar_class ); ?>" aria-hidden="true"><?php echo esc_html( $review['initials'] ); ?></div>
			<?php endif; ?>

			<div class="if-card-meta">

				<p class="if-reviewer-name"><?php echo esc_html( $review['name'] ); ?></p>

				<?php if ( '' !== $date || $badge ) : ?>
				<p class="if-review-date">
					<?php if ( '' !== $date ) : ?>
						<span class="if-review-date-text"><?php echo esc_html( $date ); ?></span>
					<?php endif; ?>

					<?php if ( $badge ) : ?>
						<span class="if-source-badge if-source-<?php echo esc_attr( $source['key'] ); ?>">
							<span class="if-sr-only"><?php esc_html_e( 'Source:', 'wholefeed-customer-reviews' ); ?></span>
							<?php
							if ( $options['show_source_icons'] ) {
								echo wholefeed_source_icon_html( $source ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- sanitised with wp_kses.
							}
							?>
							<span class="if-source-label"><?php echo esc_html( $source['label'] ); ?></span>
						</span>
					<?php endif; ?>
				</p>
				<?php endif; ?>

			</div>

		</div>

		<div class="if-card-stars">
			<?php wholefeed_render_stars( $review['rating'], 'if-stars if-stars-small', 0 ); ?>
		</div>

		<?php
		list( $short, $rest ) = wholefeed_split_text( $review['text'], (int) $options['excerpt_length'] );

		if ( '' === $rest ) :
			?>
			<p class="if-review-text"><?php echo esc_html( $review['text'] ); ?></p>
			<?php
		else :
			// Kept on one line on purpose: the text uses white-space: pre-line,
			// so a newline between these spans would render as a line break.
			?>
			<p class="if-review-text if-has-more"><span class="if-text-short"><?php echo esc_html( $short ); ?></span><span class="if-text-ellipsis" aria-hidden="true">…</span><span class="if-text-rest" hidden><?php echo esc_html( $rest ); ?></span> <button type="button" class="if-read-more" aria-expanded="false" data-more="<?php esc_attr_e( 'Read more', 'wholefeed-customer-reviews' ); ?>" data-less="<?php esc_attr_e( 'Read less', 'wholefeed-customer-reviews' ); ?>"><span class="if-read-more-label"><?php esc_html_e( 'Read more', 'wholefeed-customer-reviews' ); ?></span><?php if ( '' !== trim( $review['name'] ) ) : ?><span class="if-sr-only"><?php echo esc_html( sprintf( /* translators: %s: reviewer name */ __( ', review by %s', 'wholefeed-customer-reviews' ), $review['name'] ) ); ?></span><?php endif; ?></button></p>
			<?php
		endif;

		if ( $options['show_review_links'] && '' !== $review['url'] ) :
			$link_label = ( 'direct' === $source['key'] )
				? __( 'View original review', 'wholefeed-customer-reviews' )
				/* translators: %s: platform name, e.g. Google */
				: sprintf( __( 'View on %s', 'wholefeed-customer-reviews' ), $source['label'] );
			?>
			<p class="if-review-link">
				<a href="<?php echo esc_url( $review['url'] ); ?>" target="_blank" rel="noopener">
					<?php
					echo esc_html( $link_label );
					// Screen readers list links by name, so say whose review
					// each one opens. The visible words come first, so voice
					// control still matches "View on Google".
					if ( '' !== trim( $review['name'] ) ) :
						?>
<span class="if-sr-only"><?php echo esc_html( sprintf( /* translators: %s: reviewer name */ __( ', review by %s', 'wholefeed-customer-reviews' ), $review['name'] ) ); ?></span><?php endif; ?><span aria-hidden="true"> ↗</span><span class="if-sr-only"> <?php esc_html_e( '(opens in a new tab)', 'wholefeed-customer-reviews' ); ?></span>
				</a>
			</p>
		<?php endif; ?>

		<?php if ( ! empty( $options['show_import_label'] ) && ! empty( $review['synced'] ) ) : ?>
			<p class="if-review-provenance"><?php esc_html_e( 'Imported from Google', 'wholefeed-customer-reviews' ); ?></p>
		<?php endif; ?>

	</article>

	<?php
}
