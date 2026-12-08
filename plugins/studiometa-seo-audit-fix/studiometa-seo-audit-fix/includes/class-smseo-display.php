<?php
/**
 * Two things a theme may leave out, shown by the plugin when the site owner
 * switches them on (Settings, On your pages). Both are off by default: a
 * theme that already shows them would show them twice.
 *
 *   byline          "By {author}" at the top of each article. Search engines
 *                   and AI answers trust a page with a named person behind it;
 *                   the studiometa theme shows the category and the date only.
 *   archive header  the title (an H1) and the description at the top of a
 *                   category or tag page; the studiometa theme shows neither.
 *
 * @package StudioMeta_SEO_Audit_Fix
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class SMSEO_Display {

	const OPTION_BYLINE  = 'smseo_show_byline';
	const OPTION_ARCHIVE = 'smseo_archive_header';

	/** Whether the archive header was printed on this request. */
	private static $archive_done = false;

	public static function register_public() {
		if ( get_option( self::OPTION_BYLINE, 0 ) ) {
			add_filter( 'the_content', array( __CLASS__, 'byline' ), 5 );
		}
		if ( get_option( self::OPTION_ARCHIVE, 0 ) ) {
			add_action( 'loop_start', array( __CLASS__, 'archive_header' ) );
		}
	}

	/** The author's name before an article's text, on its own page only. */
	public static function byline( $content ) {
		if ( ! is_singular( 'post' ) || ! in_the_loop() || ! is_main_query() || get_the_ID() !== get_queried_object_id() ) {
			return $content;
		}
		$post = get_post();
		$name = $post ? get_the_author_meta( 'display_name', $post->post_author ) : '';
		if ( '' === trim( (string) $name ) ) {
			return $content;
		}
		$author = '<a href="' . esc_url( get_author_posts_url( $post->post_author ) ) . '" rel="author">' . esc_html( $name ) . '</a>';
		/* translators: %s: the author's name, linked to their articles */
		$line = sprintf( esc_html__( 'By %s', 'studiometa-seo-audit-fix' ), $author );
		// Shown only when it says something the published date does not.
		$modified = (int) get_post_modified_time( 'U', true, $post );
		$posted   = (int) get_post_time( 'U', true, $post );
		if ( $modified - $posted > DAY_IN_SECONDS ) {
			$line .= ' &middot; ' . sprintf(
				/* translators: %s: date the article was last updated */
				esc_html__( 'Updated %s', 'studiometa-seo-audit-fix' ),
				'<time datetime="' . esc_attr( get_the_modified_date( 'c', $post ) ) . '">' . esc_html( get_the_modified_date( '', $post ) ) . '</time>'
			);
		}
		return '<p class="smseo-byline" style="font-size:.9em;opacity:.8">' . $line . '</p>' . $content;
	}

	/** The title and description, once, before the posts of a category or tag. */
	public static function archive_header( $query ) {
		if ( self::$archive_done || ! $query instanceof WP_Query || ! $query->is_main_query() ) {
			return;
		}
		if ( ! ( is_category() || is_tag() || is_tax() ) ) {
			return;
		}
		self::$archive_done = true;
		$title       = single_term_title( '', false );
		$description = is_paged() ? '' : term_description();
		echo '<header class="smseo-archive-header">';
		echo '<h1 class="smseo-archive-title">' . esc_html( $title ) . '</h1>';
		if ( $description ) {
			echo '<div class="smseo-archive-description">' . wp_kses_post( $description ) . '</div>';
		}
		echo '</header>';
	}
}
