<?php
/**
 * Smart Internal Link Suggestions — Matches unlinked body text against published posts.
 *
 * @package NeoTrends_SEO
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class NeoTrends_SEO_Internal_Links {

	/**
	 * Constructor.
	 */
	public function __construct() {
		add_action( 'wp_ajax_neotrends_seo_get_internal_links', array( $this, 'handle_ajax' ) );
	}

	/**
	 * AJAX handler for internal link suggestions.
	 */
	public function handle_ajax() {
		check_ajax_referer( 'neotrends_seo_nonce', 'nonce' );

		if ( ! current_user_can( 'edit_posts' ) ) {
			wp_send_json_error( array( 'message' => __( 'Permission denied.', 'neotrends-seo' ) ), 403 );
		}

		$post_id = isset( $_POST['post_id'] ) ? absint( wp_unslash( $_POST['post_id'] ) ) : 0;
		$title   = isset( $_POST['title'] ) ? sanitize_text_field( wp_unslash( $_POST['title'] ) ) : '';
		$content = isset( $_POST['content'] ) ? wp_kses_post( wp_unslash( $_POST['content'] ) ) : '';

		if ( empty( $content ) && $post_id > 0 ) {
			$post    = get_post( $post_id );
			$content = $post ? $post->post_content : '';
			$title   = ! empty( $title ) ? $title : ( $post ? $post->post_title : '' );
		}

		if ( empty( $content ) ) {
			wp_send_json_success( array( 'links' => array() ) );
		}

		$suggestions = $this->get_suggestions( $content, $post_id, $title );
		wp_send_json_success( array( 'links' => $suggestions ) );
	}

	/**
	 * Compute internal link opportunities using word-boundary matching in unlinked body text.
	 *
	 * @param string $content         Current post HTML.
	 * @param int    $current_post_id Current post ID.
	 * @param string $title           Current post title.
	 * @return array
	 */
	private function get_suggestions( $content, $current_post_id, $title ) {
		$suggestions    = array();
		$existing_links = array();

		if ( preg_match_all( '/href=["\']([^"\']+)["\']/', $content, $matches ) ) {
			$existing_links = $matches[1];
		}

		$posts = get_posts(
			array(
				'post_type'      => 'post',
				'post_status'    => 'publish',
				'posts_per_page' => 60,
				'orderby'        => 'date',
				'order'          => 'DESC',
				'no_found_rows'  => true,
			)
		);

		$linkable_text = preg_replace( '/<(?:a|h[1-6]|script|style)\b[^>]*>.*?<\/(?:a|h[1-6]|script|style)>/isu', ' ', $content );
		$plain_text    = trim( preg_replace( '/\s+/u', ' ', wp_strip_all_tags( $linkable_text ) ) );

		if ( empty( $plain_text ) ) {
			return array();
		}

		foreach ( $posts as $post ) {
			if ( (int) $post->ID === (int) $current_post_id ) {
				continue;
			}
			if ( mb_strtolower( $post->post_title ) === mb_strtolower( $title ) ) {
				continue;
			}

			$permalink       = get_permalink( $post->ID );
			$clean_permalink = rtrim( $permalink, '/' );
			$is_linked       = false;

			foreach ( $existing_links as $link ) {
				if ( empty( $link ) ) {
					continue;
				}
				$clean_link = rtrim( $link, '/' );
				if (
					$clean_link === $clean_permalink ||
					0 === strpos( $clean_link, $clean_permalink . '#' ) ||
					0 === strpos( $clean_link, $clean_permalink . '?' )
				) {
					$is_linked = true;
					break;
				}
			}

			if ( $is_linked ) {
				continue;
			}

			$keywords = array();
			$focus_kw = get_post_meta( $post->ID, '_neotrends_seo_focus_keyword', true );
			if ( ! empty( $focus_kw ) ) {
				$keywords[] = mb_strtolower( $focus_kw );
			}

			$tags = wp_get_post_tags( $post->ID );
			if ( ! empty( $tags ) && ! is_wp_error( $tags ) ) {
				foreach ( $tags as $tag ) {
					$keywords[] = mb_strtolower( $tag->name );
				}
			}

			if ( empty( $keywords ) ) {
				$clean_title = preg_replace( '/[^\w\s]/u', '', mb_strtolower( $post->post_title ) );
				$title_words = explode( ' ', $clean_title );
				$stop_words  = array( 'how', 'to', 'the', 'a', 'an', 'and', 'or', 'for', 'in', 'on', 'of', 'with', 'vs', 'real', 'best', 'review', 'guide' );
				$title_words = array_values( array_diff( $title_words, $stop_words ) );

				$count_words = count( $title_words );
				for ( $i = 0; $i < $count_words - 1; $i++ ) {
					$pair = $title_words[ $i ] . ' ' . $title_words[ $i + 1 ];
					if ( mb_strlen( $pair ) > 5 ) {
						$keywords[] = $pair;
					}
				}

				foreach ( $title_words as $word ) {
					if ( mb_strlen( $word ) > 5 ) {
						$keywords[] = $word;
					}
				}
			}

			$keywords = array_unique( $keywords );

			foreach ( $keywords as $kw ) {
				if ( empty( $kw ) || mb_strlen( $kw ) < 4 ) {
					continue;
				}

				$pattern = '/\b(' . preg_quote( $kw, '/' ) . ')\b/iu';
				if ( preg_match( $pattern, $plain_text, $kw_match, PREG_OFFSET_CAPTURE ) ) {
					$exact_phrase    = $kw_match[1][0];
					$byte_offset     = $kw_match[1][1];
					$char_offset     = mb_strlen( substr( $plain_text, 0, $byte_offset ) );
					$snippet_start   = max( 0, $char_offset - 35 );
					$snippet_raw     = mb_substr( $plain_text, $snippet_start, mb_strlen( $exact_phrase ) + 70 );
					$context_snippet = ( $snippet_start > 0 ? '…' : '' ) . trim( $snippet_raw ) . '…';

					$suggestions[] = array(
						'id'        => $post->ID,
						'title'     => $post->post_title,
						'url'       => $permalink,
						'keyword'   => $exact_phrase,
						'context'   => $context_snippet,
						'relevance' => ( ! empty( $focus_kw ) && mb_strtolower( $focus_kw ) === $kw ) ? 'High' : 'Medium',
					);
					break;
				}
			}

			if ( count( $suggestions ) >= 5 ) {
				break;
			}
		}

		return $suggestions;
	}
}

new NeoTrends_SEO_Internal_Links();
