<?php
/**
 * Fetching and rendering of the Checked Lab recall feed.
 *
 * @package CheckedLabRecallFeed
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Cache lifetime (seconds) for the feed. Applied only while we fetch our feed.
 *
 * @return int
 */
function checkedlab_recall_cache_lifetime() {
	return HOUR_IN_SECONDS;
}

/**
 * Fetch the feed with WordPress's fetch_feed() (SimplePie, cached in transients).
 *
 * @param int $count Number of items wanted.
 * @return array[] List of arrays with title, link and timestamp.
 */
function checkedlab_recall_get_items( $count ) {
	$count = max( 1, min( 20, (int) $count ) );

	if ( ! function_exists( 'fetch_feed' ) ) {
		require_once ABSPATH . WPINC . '/feed.php';
	}

	add_filter( 'wp_feed_cache_transient_lifetime', 'checkedlab_recall_cache_lifetime' );
	$feed = fetch_feed( CHECKEDLAB_RECALL_FEED_URL );
	remove_filter( 'wp_feed_cache_transient_lifetime', 'checkedlab_recall_cache_lifetime' );

	if ( is_wp_error( $feed ) ) {
		return array();
	}

	$out = array();
	foreach ( $feed->get_items( 0, 60 ) as $item ) {
		$link = esc_url_raw( (string) $item->get_permalink(), array( 'https' ) );
		$host = wp_parse_url( $link, PHP_URL_HOST );
		// Only show items that link to checkedlab.com articles.
		if ( empty( $link ) || CHECKEDLAB_RECALL_FEED_HOST !== $host ) {
			continue;
		}
		$title = wp_strip_all_tags( html_entity_decode( (string) $item->get_title(), ENT_QUOTES, 'UTF-8' ) );
		if ( '' === trim( $title ) ) {
			continue;
		}
		$out[] = array(
			'title' => $title,
			'link'  => $link,
			'time'  => (int) $item->get_date( 'U' ),
		);
	}

	usort(
		$out,
		function ( $a, $b ) {
			return $b['time'] <=> $a['time'];
		}
	);

	return array_slice( $out, 0, $count );
}

/**
 * Build the list HTML. All dynamic values are escaped here.
 *
 * @param int  $count     Number of items.
 * @param bool $show_date Whether to show the date.
 * @return string
 */
function checkedlab_recall_render( $count = 5, $show_date = true ) {
	$items = checkedlab_recall_get_items( $count );

	if ( empty( $items ) ) {
		return '<p class="checkedlab-recalls checkedlab-recalls--empty">' . esc_html__( 'Recall news is temporarily unavailable.', 'checked-lab-recall-feed' ) . ' <a href="' . esc_url( 'https://www.checkedlab.com/recalls/' ) . '">' . esc_html__( 'See recalls at Checked Lab', 'checked-lab-recall-feed' ) . '</a></p>';
	}

	$html = '<div class="checkedlab-recalls"><ul class="checkedlab-recalls__list">';
	foreach ( $items as $item ) {
		$html .= '<li class="checkedlab-recalls__item"><a href="' . esc_url( $item['link'] ) . '">' . esc_html( $item['title'] ) . '</a>';
		if ( $show_date && $item['time'] > 0 ) {
			$html .= ' <span class="checkedlab-recalls__date">' . esc_html( wp_date( get_option( 'date_format' ), $item['time'] ) ) . '</span>';
		}
		$html .= '</li>';
	}
	$html .= '</ul><p class="checkedlab-recalls__credit"><a href="' . esc_url( 'https://www.checkedlab.com/recall-news/' ) . '">' . esc_html__( 'Recall news by Checked Lab', 'checked-lab-recall-feed' ) . '</a></p></div>';

	return $html;
}
