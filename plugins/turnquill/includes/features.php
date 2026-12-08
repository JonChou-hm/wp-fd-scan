<?php
/**
 * Reader extras: translated reader strings, the view counter and share images.
 *
 * @package Turnquill
 */

declare( strict_types=1 );

namespace Turnquill;

defined( 'ABSPATH' ) || exit;

const VIEWS_META_KEY = '_turnquill_views';

function counts_views( int $book_id ): bool {
	/**
	 * Filters whether reader opens are counted.
	 *
	 * @param bool $count   Site setting, off by default.
	 * @param int  $book_id The book being shown.
	 */
	return (bool) apply_filters( 'turnquill_count_views', get_site_settings()['count_views'], $book_id );
}

/**
 * Every string the reader shows or announces, in the site's language.
 *
 * Placeholders in braces are filled in by the reader and must be kept as they are.
 *
 * @return array<string,string>
 */
function viewer_labels(): array {
	$labels = array(
		'previous'       => __( 'Previous page', 'turnquill' ),
		'next'           => __( 'Next page', 'turnquill' ),
		'pages'          => __( 'Pages', 'turnquill' ),
		'contents'       => __( 'Contents', 'turnquill' ),
		'close'          => __( 'Close', 'turnquill' ),
		'zoomIn'         => __( 'Zoom in', 'turnquill' ),
		'zoomOut'        => __( 'Zoom out', 'turnquill' ),
		'share'          => __( 'Share', 'turnquill' ),
		'download'       => __( 'Download PDF', 'turnquill' ),
		'fullscreen'     => __( 'Full screen', 'turnquill' ),
		'exitFullscreen' => __( 'Exit full screen', 'turnquill' ),
		'page'           => __( 'Page', 'turnquill' ),
		/* translators: Keep {page} and {total} unchanged; they become page numbers. */
		'pageOf'         => __( 'Page {page} of {total}', 'turnquill' ),
		'goToPage'       => __( 'Go to page', 'turnquill' ),
		'scrubber'       => __( 'Browse pages', 'turnquill' ),
		'loading'        => __( 'Loading…', 'turnquill' ),
		'error'          => __( 'This publication could not be loaded.', 'turnquill' ),
		'retry'          => __( 'Try again', 'turnquill' ),
		'shareTitle'     => __( 'Share this publication', 'turnquill' ),
		'shareLink'      => __( 'Share link', 'turnquill' ),
		'copy'           => __( 'Copy link', 'turnquill' ),
		'copied'         => __( 'Copied', 'turnquill' ),
		'shareNative'    => __( 'More…', 'turnquill' ),
		'shareFromPage'  => __( 'Start at the current page', 'turnquill' ),
		'find'           => __( 'Find', 'turnquill' ),
		'searchTitle'    => __( 'Search publication', 'turnquill' ),
		'searchSubmit'   => __( 'Search', 'turnquill' ),
		/* translators: Keep {page} and {total} unchanged; they become page numbers. */
		'searching'      => __( 'Searching {page} / {total}', 'turnquill' ),
		/* translators: Keep {count} unchanged; it becomes the number of pages that match. */
		'searchMatches'  => __( '{count} matching pages', 'turnquill' ),
		'searchFailed'   => __( 'Search could not finish. Please try again.', 'turnquill' ),
		'print'          => __( 'Print', 'turnquill' ),
		'printTitle'     => __( 'Print publication', 'turnquill' ),
		'printBlocked'   => __( 'Allow popups to print this publication.', 'turnquill' ),
		/* translators: Keep {page} and {total} unchanged; they become page numbers. */
		'printPreparing' => __( 'Preparing page {page} / {total}', 'turnquill' ),
		'printFailed'    => __( 'Print could not finish. Close this window and try again.', 'turnquill' ),
		'password'       => __( 'PDF password', 'turnquill' ),
		'passwordWrong'  => __( 'Incorrect password. Try again', 'turnquill' ),
		'passwordOpen'   => __( 'Open PDF', 'turnquill' ),
		'cancel'         => __( 'Cancel', 'turnquill' ),
		'openLink'       => __( 'Open link', 'turnquill' ),
		/* translators: Keep {host} unchanged; it becomes a domain name such as example.com. */
		'openLinkOn'     => __( 'Open link on {host}', 'turnquill' ),
		'website'        => __( 'Website', 'turnquill' ),
		'publication'    => __( 'Publication', 'turnquill' ),
		'pageFailed'     => __( 'Page could not load. Retry', 'turnquill' ),
		'playVideo'      => __( 'Play video', 'turnquill' ),
	);

	/**
	 * Filters the strings handed to the reader.
	 *
	 * @param array<string,string> $labels Label key => text.
	 */
	return array_map( 'strval', (array) apply_filters( 'turnquill_viewer_labels', $labels ) );
}

/**
 * The address the reader reports an open to, or an empty string when counting is off.
 */
function view_url( int $book_id ): string {
	if ( ! counts_views( $book_id ) ) {
		return '';
	}
	return add_query_arg(
		array(
			'action' => 'turnquill_view',
			'book'   => $book_id,
		),
		admin_url( 'admin-ajax.php' )
	);
}

/**
 * Counts one reader open. The count is approximate: an address and browser
 * pair is counted once per book every 30 minutes.
 */
function record_view(): void {
	// A nonce cannot be used here: the reader runs for logged-out visitors on cached pages. The request only increments a counter.
	// phpcs:ignore WordPress.Security.NonceVerification.Recommended
	$id     = isset( $_GET['book'] ) ? absint( wp_unslash( $_GET['book'] ) ) : 0;
	$book   = $id ? get_post( $id ) : null;
	$method = isset( $_SERVER['REQUEST_METHOD'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REQUEST_METHOD'] ) ) : '';

	if ( 'POST' !== $method || ! $book instanceof \WP_Post || ! can_view( $book ) || ! counts_views( $id ) ) {
		wp_send_json_error( null, 403 );
	}

	$address = isset( $_SERVER['REMOTE_ADDR'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) ) : '';
	$agent   = isset( $_SERVER['HTTP_USER_AGENT'] ) ? sanitize_text_field( wp_unslash( $_SERVER['HTTP_USER_AGENT'] ) ) : '';
	// Only a salted hash is kept, and only for the 30 minutes it is needed.
	$key = 'turnquill_view_' . hash_hmac( 'sha256', $id . '|' . $address . '|' . $agent, wp_salt() );

	if ( ! get_transient( $key ) ) {
		set_transient( $key, 1, 30 * MINUTE_IN_SECONDS );
		add_post_meta( $id, VIEWS_META_KEY, 0, true );

		global $wpdb;
		// One atomic statement, so two readers opening a book together are both counted.
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- The post meta cache is cleared below.
		$wpdb->query(
			$wpdb->prepare(
				"UPDATE {$wpdb->postmeta} SET meta_value = CAST(meta_value AS UNSIGNED) + 1 WHERE post_id = %d AND meta_key = %s",
				$id,
				VIEWS_META_KEY
			)
		);
		wp_cache_delete( $id, 'post_meta' );
	}
	wp_send_json_success();
}

/**
 * Uses a book's featured image as its social sharing image.
 */
function share_image(): void {
	if ( ! is_singular( POST_TYPE ) ) {
		return;
	}
	$book = get_queried_object();
	if ( ! $book instanceof \WP_Post || ! can_view( $book ) ) {
		return;
	}
	$url = get_the_post_thumbnail_url( $book, 'full' );
	if ( $url ) {
		printf(
			'<meta property="og:image" content="%1$s">' . "\n" . '<meta name="twitter:image" content="%1$s">' . "\n",
			esc_url( $url )
		);
	}
}

/**
 * Suggests privacy policy wording for the view counter.
 */
function privacy_policy_content(): void {
	if ( ! function_exists( 'wp_add_privacy_policy_content' ) ) {
		return;
	}
	$content = '<p>' . esc_html__( 'If view counting is enabled, this site counts flipbook opens. It uses a salted hash of your IP address and browser information to avoid counting repeat opens within 30 minutes. The counter runs on this site.', 'turnquill' ) . '</p>';
	wp_add_privacy_policy_content( 'Turnquill', wp_kses_post( $content ) );
}
