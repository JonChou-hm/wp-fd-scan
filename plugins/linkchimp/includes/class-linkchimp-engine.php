<?php
/**
 * Core Auto Link Engine for LinkChimp
 *
 * @package           LinkChimp
 * @subpackage        LinkChimp/includes
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class LinkChimp_Engine {

	/**
	 * Constructor.
	 */
	public function __construct() {
		add_filter( 'the_content', array( $this, 'auto_link_content' ), 99 );
	}

	/**
	 * Process and auto link keywords in post content safely.
	 *
	 * @param string $content Post content.
	 * @return string Modified content with links.
	 */
	public function auto_link_content( $content ) {
		// Only run on single post/pages, main query, inside the loop, and not in admin/feed/REST
		if ( ! is_singular() || ! in_the_loop() || ! is_main_query() || is_feed() || empty( $content ) ) {
			return $content;
		}

		$keywords = $this->get_cached_keywords();
		if ( empty( $keywords ) ) {
			return $content;
		}

		// Current post URL to prevent self-linking
		$current_url = untrailingslashit( get_permalink() );

		// Dynamic Global Options
		$max_links      = (int) get_option( 'linkchimp_max_links_per_post', 3 );
		$global_new_tab = (int) get_option( 'linkchimp_open_new_tab', 1 );
		$global_rel     = get_option( 'linkchimp_default_rel', 'dofollow' );

		// 1. Temporarily mask protected HTML elements (links, headings, code blocks, etc.)
		$placeholders = array();
		$content      = $this->mask_protected_tags( $content, $placeholders );

		$links_added = 0;

		foreach ( $keywords as $row ) {
			if ( $links_added >= $max_links ) {
				break;
			}

			$keyword    = trim( $row['keyword'] );
			$target_url = trim( $row['target_url'] );

			if ( empty( $keyword ) || empty( $target_url ) ) {
				continue;
			}

			// Prevent Self-Linking (Link to the current page itself)
			if ( untrailingslashit( $target_url ) === $current_url ) {
				continue;
			}

			$rel     = ! empty( $row['rel_type'] ) ? $row['rel_type'] : $global_rel;
			$new_tab = isset( $row['open_new_tab'] ) ? (int) $row['open_new_tab'] : $global_new_tab;

			$target_attr = $new_tab ? ' target="_blank"' : '';
			$rel_attr    = ( 'dofollow' !== $rel && ! empty( $rel ) ) ? ' rel="' . esc_attr( $rel ) . '"' : '';

			// Build Link HTML
			$link_html = sprintf(
				'<a href="%1$s"%2$s%3$s class="linkchimp-auto-link">$0</a>',
				esc_url( $target_url ),
				$target_attr,
				$rel_attr
			);

			// Unicode-safe word boundary regex (Supports English, Bengali & others)
			$quoted_keyword = preg_quote( $keyword, '/' );
			$pattern        = '/(?<![\p{L}\p{N}_])' . $quoted_keyword . '(?![\p{L}\p{N}_])/iu';

			$count       = 0;
			$new_content = preg_replace( $pattern, $link_html, $content, 1, $count );

			if ( $count > 0 && null !== $new_content ) {
				$content = $new_content;
				$links_added++;
			}
		}

		// 2. Restore masked protected HTML elements
		$content = $this->unmask_protected_tags( $content, $placeholders );

		return $content;
	}

	/**
	 * Mask sensitive HTML tags to prevent replacing text inside them.
	 *
	 * @param string $content Content string.
	 * @param array  $placeholders Reference array to store original tags.
	 * @return string Content with placeholders.
	 */
	protected function mask_protected_tags( $content, &$placeholders ) {
		// Protect Links, Headings, Code, Pre, Style, Script, and all other HTML tags
		$patterns = array(
			'/<a\b[^>]*>.*?<\/a>/is',
			'/<h[1-6]\b[^>]*>.*?<\/h[1-6]>/is',
			'/<(pre|code|script|style)\b[^>]*>.*?<\/\1>/is',
			'/<[^>]+>/s', // Other HTML tags & attributes
		);

		foreach ( $patterns as $pattern ) {
			$content = preg_replace_callback( $pattern, function( $matches ) use ( &$placeholders ) {
				$placeholder_key                  = '###LINKCHIMP_MASK_' . count( $placeholders ) . '###';
				$placeholders[ $placeholder_key ] = $matches[0];
				return $placeholder_key;
			}, $content );
		}

		return $content;
	}

	/**
	 * Restore original HTML tags from placeholders.
	 *
	 * @param string $content Content with placeholders.
	 * @param array  $placeholders Array of stored tags.
	 * @return string Restored content.
	 */
	protected function unmask_protected_tags( $content, $placeholders ) {
		if ( empty( $placeholders ) ) {
			return $content;
		}

		return strtr( $content, $placeholders );
	}

	/**
	 * Get keywords with Transient Caching for blazing-fast performance.
	 *
	 * @return array
	 */
	protected function get_cached_keywords() {
		$cache_key = 'linkchimp_keywords_cache';
		$keywords  = get_transient( $cache_key );

		if ( false === $keywords ) {
			$keywords = LinkChimp_DB::get_all_keywords();
			if ( is_array( $keywords ) ) {
				set_transient( $cache_key, $keywords, 12 * HOUR_IN_SECONDS );
			}
		}

		return is_array( $keywords ) ? $keywords : array();
	}
}

new LinkChimp_Engine();