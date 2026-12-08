<?php
/**
 * Text of posts for the check, learned site terms, and the fix (replacement outside markup).
 *
 * @package Clearyvo_Spell_Checker
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! class_exists( 'CVSPL_Text', false ) ) {
	/**
	 * Text helpers.
	 */
	class CVSPL_Text {

		/** Elements whose content is never checked or changed. */
		const SKIP_TAGS = 'script|style|code|pre|kbd|samp|var|svg|math|textarea';

		/**
		 * Plain text of a post: title, excerpt and content without markup, shortcodes, code and URLs.
		 *
		 * @param WP_Post $post Post.
		 * @return string
		 */
		public static function of_post( $post ) {
			$parts = array( (string) $post->post_title, (string) $post->post_excerpt, self::plain( (string) $post->post_content ) );
			/**
			 * Text of a post for the spell check (the Pro add-on adds the SEO title and description, and the ALT text and caption of images).
			 *
			 * @param string[] $parts Parts.
			 * @param WP_Post  $post  Post.
			 */
			$parts = (array) apply_filters( 'cvspl_post_text', $parts, $post );
			$text  = trim( implode( "\n\n", array_filter( array_map( 'strval', $parts ), 'strlen' ) ) );
			// 0.4.0: pages and sentences in another language than the dictionary are left out (and counted).
			return class_exists( 'CVSPL_Lang', false ) ? CVSPL_Lang::filter( $text, $post ) : $text;
		}

		/**
		 * Content without markup.
		 *
		 * @param string $html Content.
		 * @return string
		 */
		public static function plain( $html ) {
			$html = preg_replace( '#<!--.*?-->#s', ' ', $html );
			$html = preg_replace( '#<(' . self::SKIP_TAGS . ')\b[^>]*>.*?</\1\s*>#is', "\n", $html );
			$html = preg_replace( '#\[/?[a-zA-Z0-9_-]+(?:\s[^\[\]]*)?/?\]#', ' ', $html );   // shortcode tags only; enclosed text is checked
			$html = preg_replace( '#<(?:br|/p|/div|/li|/h[1-6]|/td|/th|/blockquote|/figcaption)\b[^>]*>#i', "\n", $html );
			$text = wp_strip_all_tags( $html, false );
			return html_entity_decode( $text, ENT_QUOTES | ENT_HTML5, 'UTF-8' );
		}

		/**
		 * Names the site uses on purpose: site name and tagline, terms of public taxonomies, authors. Not misspellings.
		 *
		 * @return string[]
		 */
		public static function learned() {
			$src = array( get_bloginfo( 'name' ), get_bloginfo( 'description' ) );
			if ( class_exists( 'CVSPL_Lang', false ) ) {
				$src = array_merge( $src, CVSPL_Lang::names() );   // 0.4.0: product and company names, installed plugins and themes
			}
			$tax = get_taxonomies( array( 'public' => true ), 'names' );
			if ( $tax ) {
				$names = get_terms(
					array(
						'taxonomy'   => array_values( $tax ),
						'hide_empty' => false,
						'fields'     => 'names',
						'number'     => 3000,
					)
				);
				if ( is_array( $names ) ) {
					$src = array_merge( $src, $names );
				}
			}
			$users = get_users(
				array(
					'fields'              => array( 'display_name' ),
					'number'              => 500,
					'has_published_posts' => true,
				)
			);
			foreach ( $users as $u ) {
				$src[] = $u->display_name;
			}
			$out = array();
			foreach ( $src as $s ) {
				if ( preg_match_all( '/[\p{L}\p{M}]+(?:[\'’][\p{L}\p{M}]+)*/u', html_entity_decode( (string) $s, ENT_QUOTES, 'UTF-8' ), $m ) ) {
					foreach ( $m[0] as $w ) {
						$out[ $w ] = true;
					}
				}
			}
			return array_keys( $out );
		}

		/**
		 * Regex of one whole word (not part of a longer word).
		 *
		 * @param string $word Word.
		 * @return string
		 */
		private static function word_re( $word ) {
			return '(?<![\p{L}\p{M}\p{N}_])(?<![\p{L}][\'’])' . preg_quote( $word, '/' ) . '(?![\p{L}\p{M}\p{N}_]|[\'’][\p{L}])';
		}

		/**
		 * Replaces a word in plain text.
		 *
		 * @param string $text Text.
		 * @param string $from Word.
		 * @param string $to   Replacement.
		 * @param int    $n    Replacements made (added).
		 * @return string
		 */
		public static function replace_text( $text, $from, $to, &$n ) {
			$out = preg_replace_callback(
				'/' . self::word_re( $from ) . '/iu',
				function ( $m ) use ( $to, &$n ) {
					++$n;
					return self::same_case( $m[0], $to );
				},
				$text
			);
			return null === $out ? $text : $out;
		}

		/**
		 * The replacement in the case of the replaced word: RECIEVE → RECEIVE, Recieve → Receive, recieve → receive.
		 * A replacement with capitals inside (WordPress) is kept as typed.
		 *
		 * @param string $found Word found in the text.
		 * @param string $to    Replacement as typed.
		 * @return string
		 */
		public static function same_case( $found, $to ) {
			$mb    = function_exists( 'mb_strtoupper' );
			$upper = $mb ? mb_strtoupper( $found, 'UTF-8' ) : strtoupper( $found );
			$lower = $mb ? mb_strtolower( $found, 'UTF-8' ) : strtolower( $found );
			$first = $mb ? mb_substr( $found, 0, 1, 'UTF-8' ) : substr( $found, 0, 1 );
			$rest  = $mb ? mb_substr( $to, 1, null, 'UTF-8' ) : substr( $to, 1 );
			$tf    = $mb ? mb_substr( $to, 0, 1, 'UTF-8' ) : substr( $to, 0, 1 );
			$plain = ( $mb ? mb_strtolower( $rest, 'UTF-8' ) : strtolower( $rest ) ) === $rest;   // no capitals inside
			if ( $found === $upper && $found !== $lower && strlen( $found ) > 1 && $plain ) {
				return $mb ? mb_strtoupper( $to, 'UTF-8' ) : strtoupper( $to );
			}
			if ( ! $plain ) {
				return $to;
			}
			$first_up = ( $mb ? mb_strtoupper( $first, 'UTF-8' ) : strtoupper( $first ) ) === $first && ( $mb ? mb_strtolower( $first, 'UTF-8' ) : strtolower( $first ) ) !== $first;
			return ( $first_up ? ( $mb ? mb_strtoupper( $tf, 'UTF-8' ) : strtoupper( $tf ) ) : ( $mb ? mb_strtolower( $tf, 'UTF-8' ) : strtolower( $tf ) ) ) . $rest;
		}

		/**
		 * Replaces a word in content outside tags, comments, shortcode brackets, entities and code.
		 *
		 * @param string $html Content.
		 * @param string $from Word.
		 * @param string $to   Replacement.
		 * @param int    $n    Replacements made (added).
		 * @return string
		 */
		public static function replace_html( $html, $from, $to, &$n ) {
			$re  = '/(<!--.*?-->|<(?:' . self::SKIP_TAGS . ')\b[^>]*>.*?<\/(?:' . self::SKIP_TAGS . ')\s*>|<[^>]*>|\[[^\[\]]*\]|&[a-zA-Z0-9#]+;|(?:https?:\/\/|www\.)[^\s<]+|[^\s@<>]+@[^\s@<>]+\.[^\s@<>]+)|' . self::word_re( $from ) . '/isu';
			$out = preg_replace_callback(
				$re,
				function ( $m ) use ( $to, &$n ) {
					if ( isset( $m[1] ) && '' !== $m[1] ) {
						return $m[0];
					}
					++$n;
					return self::same_case( $m[0], $to );
				},
				$html
			);
			return null === $out ? $html : $out;
		}

		/**
		 * 0.2.2: places a fix of the word would change in a post (title, excerpt, content), without changing it (dry run).
		 *
		 * @param int    $post_id Post.
		 * @param string $from    Misspelled word.
		 * @return int
		 */
		public static function count_in_post( $post_id, $from ) {
			$post = get_post( $post_id );
			if ( ! $post ) {
				return 0;
			}
			$n = 0;
			self::replace_text( $post->post_title, $from, $from, $n );
			self::replace_text( $post->post_excerpt, $from, $from, $n );
			$c = self::replace_html( $post->post_content, $from, $from, $n );
			if ( class_exists( 'CVSPL_Divi', false ) ) {
				CVSPL_Divi::replace( $c, $from, $from, $n );   // 0.3.1: Divi module text
			}
			return $n;
		}

		/**
		 * Fixes a word in a post (title, excerpt, content). WordPress keeps the previous version as a revision.
		 *
		 * @param int    $post_id Post.
		 * @param string $from    Misspelled word.
		 * @param string $to      Replacement.
		 * @return int|WP_Error Replacements made.
		 */
		public static function fix_post( $post_id, $from, $to ) {
			$post = get_post( $post_id );
			if ( ! $post ) {
				return new WP_Error( 'cvspl_gone', __( 'The page no longer exists.', 'clearyvo-spell-checker' ) );
			}
			$n       = 0;
			$title   = self::replace_text( $post->post_title, $from, $to, $n );
			$excerpt = self::replace_text( $post->post_excerpt, $from, $to, $n );
			$content = self::replace_html( $post->post_content, $from, $to, $n );
			if ( class_exists( 'CVSPL_Divi', false ) ) {
				$content = CVSPL_Divi::replace( $content, $from, $to, $n );   // 0.3.1: Divi 4 shortcode texts, Divi 5 block texts
			}
			/**
			 * Words replaced in other places of the post (the Pro add-on: SEO title and description, image ALT text).
			 *
			 * @param int     $n    Replacements so far.
			 * @param WP_Post $post Post.
			 * @param string  $from Word.
			 * @param string  $to   Replacement.
			 */
			$n = (int) apply_filters( 'cvspl_fix_more', $n, $post, $from, $to );
			if ( 0 === $n ) {
				return new WP_Error( 'cvspl_not_found', __( 'The word is not in the page any more, or it is in a place the fix does not change (code, a link address, a block setting). Edit the page to fix it.', 'clearyvo-spell-checker' ) );
			}
			if ( $title === $post->post_title && $excerpt === $post->post_excerpt && $content === $post->post_content ) {
				return $n;   // 0.3.0: changed only outside the post fields (Elementor data, or the Pro add-on's places).
			}
			if ( class_exists( 'WPSiteChecker_Family_Activity', false ) && method_exists( 'WPSiteChecker_Family_Activity', 'change_post' ) ) {
				// 0.2.2: logged under Recent changes on the Clearyvo Site health page, with Undo (title, excerpt and text).
				$r = WPSiteChecker_Family_Activity::change_post( 'spell', $post->ID, array( 'post_title' => $title, 'post_excerpt' => $excerpt, 'post_content' => $content ), sprintf( '"%s" → "%s" on "%s" (%d×)', $from, $to, get_the_title( $post ), $n ), 'fix' );
				return is_wp_error( $r ) ? $r : $n;
			}
			$r = wp_update_post(
				wp_slash(
					array(
						'ID'           => $post->ID,
						'post_title'   => $title,
						'post_excerpt' => $excerpt,
						'post_content' => $content,
					)
				),
				true
			);
			return is_wp_error( $r ) ? $r : $n;
		}
	}
}
