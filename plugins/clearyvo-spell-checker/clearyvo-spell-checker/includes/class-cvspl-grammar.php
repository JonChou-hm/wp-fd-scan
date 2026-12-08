<?php
/**
 * Spell Checker 0.3.0: local grammar and punctuation rules, broken shortcodes, and the text of Elementor pages.
 *
 * Runs on the server during the check (no external service): repeated words ("the the"), a space before a comma or
 * full stop, a missing space after a comma or full stop, a sentence that starts with a small letter, and shortcodes
 * whose plugin is no longer active (they show up as [shortcode] text on the page).
 *
 * @package CVSPL
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! class_exists( 'CVSPL_Grammar', false ) ) {

	final class CVSPL_Grammar {

		const OPTION = 'cvspl_grammar';   // post id => list of [ rule, text, context ].

		/** Text keys of Elementor widgets that hold visible text. */
		const ELEMENTOR_KEYS = array( 'title', 'editor', 'text', 'description', 'description_text', 'title_text', 'tab_title', 'tab_content', 'item_description', 'testimonial_content', 'testimonial_name', 'testimonial_job', 'caption', 'heading', 'sub_heading', 'button_text', 'alert_title', 'alert_description', 'blockquote_content', 'inner_text', 'prefix', 'suffix', 'before_text', 'after_text', 'highlighted_text', 'rotating_text', 'link_text', 'price', 'period', 'ribbon_title', 'list_title', 'content' );

		public static function init() {
			add_filter( 'cvspl_post_text', array( __CLASS__, 'elementor_text' ), 5, 2 );
			add_filter( 'cvspl_fix_more', array( __CLASS__, 'elementor_fix' ), 5, 4 );
			add_action( 'wp_ajax_cvspl_grammar_fix', array( __CLASS__, 'ajax_fix' ) );
		}

		public static function rules() {
			return array(
				'repeat'    => __( 'Repeated word', 'clearyvo-spell-checker' ),
				'space_pre' => __( 'Space before punctuation', 'clearyvo-spell-checker' ),
				'space_aft' => __( 'Missing space after punctuation', 'clearyvo-spell-checker' ),
				'capital'   => __( 'Sentence starts with a small letter', 'clearyvo-spell-checker' ),
				'shortcode' => __( 'Broken shortcode', 'clearyvo-spell-checker' ),
			);
		}

		public static function clear() {
			delete_option( self::OPTION );
		}

		public static function all() {
			$a = get_option( self::OPTION, array() );
			return is_array( $a ) ? $a : array();
		}

		public static function count() {
			$n = 0;
			foreach ( self::all() as $list ) {
				$n += count( (array) $list );
			}
			return $n;
		}

		/** Called for every post of the check. */
		public static function check_post( $post ) {
			$issues = array_merge( self::text_issues( CVSPL_Text::of_post( $post ) ), self::shortcodes( (string) $post->post_content ) );
			$all    = self::all();
			if ( $issues ) {
				$all[ (int) $post->ID ] = array_slice( $issues, 0, 50 );
			} else {
				unset( $all[ (int) $post->ID ] );
			}
			update_option( self::OPTION, $all, false );
		}

		private static function ctx( $text, $pos, $len ) {
			$start = max( 0, $pos - 40 );
			$s     = substr( $text, $start, $len + 80 );
			if ( function_exists( 'mb_convert_encoding' ) ) {
				$s = mb_convert_encoding( $s, 'UTF-8', 'UTF-8' );   // a cut in the middle of a character
			}
			return trim( preg_replace( '/\s+/u', ' ', ( $start ? '…' : '' ) . $s . '…' ) );
		}

		/**
		 * Issues in plain text.
		 *
		 * @param string $text Text.
		 * @return array[] [ rule, found text, context ]
		 */
		public static function text_issues( $text ) {
			$out  = array();
			$lang = substr( (string) CVSPL_Store::settings()['lang'], 0, 2 );
			// URLs, e-mail addresses, numbers with dots (1.5, 2026.12.06) and file names are not sentences.
			// 0.4.2: replaced by a sign, not a space ("visit clearyvo.com, contact" is no "visit , contact"), and a whole
			// host name (assistant.clearyvo.com), so no ". for" is left behind.
			$text = preg_replace( '#(?:https?://|www\.)[^\s,;)]*[^\s,;.)]|[^\s@(]+@[^\s@]+\.[^\s@,;.)]+|\b(?:[\w-]+\.)+(?:php|html?|js|css|jpe?g|png|gif|webp|pdf|zip|com|net|org|hu|de|io|co|uk|eu|dev|app|ai|at|sk|cz|nl)\b#iu', '§', (string) $text );
			// 0.4.2: on one line only (a heading "Acceptable use" and a paragraph "Use the service" are no repeat).
			if ( preg_match_all( '/(?<![\p{L}\p{N}])(\p{L}{2,})[ \t\x{00A0}]+(\1)(?![\p{L}\p{N}])/iu', $text, $m, PREG_OFFSET_CAPTURE ) ) {
				foreach ( $m[0] as $i => $hit ) {
					$w = $m[1][ $i ][0];
					if ( in_array( strtolower( $w ), array( 'that', 'had', 'is', 'bye', 'ha', 'no', 'so', 'very', 'really', 'many', 'go', 'hip', 'knock', 'tut', 'oh', 'na', 'la' ), true ) ) {
						continue;   // Correct or common on purpose ("had had", "very very").
					}
					$out[] = array( 'repeat', $hit[0], self::ctx( $text, $hit[1], strlen( $hit[0] ) ) );
				}
			}
			if ( 'fr' !== $lang && preg_match_all( '/\p{L}( +)([,.;:!?])(?=\s|$)/u', $text, $m, PREG_OFFSET_CAPTURE ) ) {
				foreach ( $m[0] as $hit ) {
					$out[] = array( 'space_pre', trim( $hit[0] ), self::ctx( $text, $hit[1], strlen( $hit[0] ) ) );
				}
			}
			if ( preg_match_all( '/\p{Ll}{2}([,;])\p{L}{2}|\p{Ll}{2}([.!?])\p{Lu}\p{Ll}/u', $text, $m, PREG_OFFSET_CAPTURE ) ) {
				foreach ( $m[0] as $hit ) {
					$out[] = array( 'space_aft', $hit[0], self::ctx( $text, $hit[1], strlen( $hit[0] ) ) );
				}
			}
			if ( preg_match_all( '/(?<=[\p{Ll}\p{N})"”’]{2})([.!?])\s+(\p{Ll}\p{L}+)/u', $text, $m, PREG_OFFSET_CAPTURE ) ) {
				foreach ( $m[0] as $i => $hit ) {
					// Skip abbreviations: a short word or one with a dot before the full stop (e.g., approx., Dr.).
					$before = substr( $text, max( 0, $hit[1] - 8 ), 8 );
					if ( preg_match( '/(?:^|[\s(])(?:\p{L}{1,4}|\p{L}\.\p{L})$/u', $before ) || ! preg_match( '/[.!?]/', $m[1][ $i ][0] ) ) {
						continue;
					}
					$out[] = array( 'capital', $hit[0], self::ctx( $text, $hit[1], strlen( $hit[0] ) ) );
				}
			}
			return array_slice( $out, 0, 40 );
		}

		/**
		 * Shortcodes in the content that no active plugin handles (shown as [text] on the page).
		 *
		 * @param string $content Post content.
		 * @return array[]
		 */
		public static function shortcodes( $content ) {
			$out     = array();
			$content = preg_replace( '#<(code|pre|script|style)\b[^>]*>.*?</\1>#is', ' ', $content );
			if ( ! preg_match_all( '/\[([a-zA-Z][a-zA-Z0-9_-]{2,})((?:\s+[a-zA-Z0-9_-]+\s*=\s*(?:"[^"]*"|\'[^\']*\'|[^\s\]]+))*)\s*\/?\]/', (string) $content, $m, PREG_SET_ORDER ) ) {
				return $out;
			}
			$seen = array();
			foreach ( $m as $hit ) {
				$tag = $hit[1];
				if ( isset( $seen[ $tag ] ) || shortcode_exists( $tag ) ) {
					continue;
				}
				// A real shortcode has attributes, a closing tag, or a name with _ or - (plain [words] in prose are skipped).
				$closing = false !== strpos( (string) $content, '[/' . $tag . ']' );
				if ( '' === trim( $hit[2] ) && ! $closing && ! preg_match( '/[_-]/', $tag ) ) {
					continue;
				}
				$seen[ $tag ] = true;
				$out[]        = array( 'shortcode', '[' . $tag . ']', substr( $hit[0], 0, 120 ) );
				if ( count( $out ) >= 10 ) {
					break;
				}
			}
			return $out;
		}

		/* ---------------------------------------------------------------- Elementor */

		private static function elementor_strings( $data, array &$out ) {
			if ( ! is_array( $data ) ) {
				return;
			}
			foreach ( $data as $k => $v ) {
				if ( is_array( $v ) ) {
					self::elementor_strings( $v, $out );
				} elseif ( is_string( $v ) && is_string( $k ) && in_array( $k, self::ELEMENTOR_KEYS, true ) && '' !== trim( $v ) ) {
					$out[] = CVSPL_Text::plain( $v );
				}
			}
		}

		/** Text of a page built with Elementor (stored in _elementor_data, not in the content). */
		public static function elementor_text( $parts, $post ) {
			if ( ! ( $post instanceof WP_Post ) || 'builder' !== get_post_meta( $post->ID, '_elementor_edit_mode', true ) ) {
				return $parts;
			}
			$data = json_decode( (string) get_post_meta( $post->ID, '_elementor_data', true ), true );
			$out  = array();
			self::elementor_strings( $data, $out );
			if ( $out ) {
				// Elementor also writes a plain copy into the content: check only its own data, once.
				$parts    = array( (string) $post->post_title, (string) $post->post_excerpt );
				$parts[] = implode( "\n\n", $out );
			}
			return $parts;
		}

		private static function elementor_replace( &$data, $from, $to, &$n ) {
			if ( ! is_array( $data ) ) {
				return;
			}
			foreach ( $data as $k => &$v ) {
				if ( is_array( $v ) ) {
					self::elementor_replace( $v, $from, $to, $n );
				} elseif ( is_string( $v ) && is_string( $k ) && in_array( $k, self::ELEMENTOR_KEYS, true ) ) {
					$v = CVSPL_Text::replace_html( $v, $from, $to, $n );
				}
			}
			unset( $v );
		}

		/** A fix also changes the word in the Elementor data of the page. */
		public static function elementor_fix( $n, $post, $from, $to ) {
			if ( ! ( $post instanceof WP_Post ) || 'builder' !== get_post_meta( $post->ID, '_elementor_edit_mode', true ) ) {
				return $n;
			}
			$data = json_decode( (string) get_post_meta( $post->ID, '_elementor_data', true ), true );
			if ( ! is_array( $data ) ) {
				return $n;
			}
			$k = 0;
			self::elementor_replace( $data, $from, $to, $k );
			if ( $k > 0 ) {
				update_post_meta( $post->ID, '_elementor_data', wp_slash( wp_json_encode( $data ) ) );
				delete_post_meta( $post->ID, '_elementor_element_cache' );
				delete_post_meta( $post->ID, '_elementor_css' );
			}
			return $n + $k;
		}

		/* ------------------------------------------------------------- repeated words */

		/** Removes a repeated word ("the the" → "the") in a post. */
		public static function ajax_fix() {
			check_ajax_referer( 'cvspl_ajax', 'nonce' );
			$pid  = isset( $_POST['post'] ) ? absint( wp_unslash( $_POST['post'] ) ) : 0;
			$text = isset( $_POST['text'] ) ? sanitize_text_field( wp_unslash( $_POST['text'] ) ) : '';
			if ( ! $pid || ! current_user_can( 'edit_post', $pid ) || ! preg_match( '/^(\p{L}{2,})\s+(\1)$/iu', $text, $m ) ) {
				wp_send_json_error( array( 'message' => __( 'Not allowed.', 'clearyvo-spell-checker' ) ), 403 );
			}
			$post = get_post( $pid );
			$re   = '/(?<![\p{L}\p{N}])(' . preg_quote( $m[1], '/' ) . ')(\s+|(?:\s*<[^>]+>\s*)+)(' . preg_quote( $m[2], '/' ) . ')(?![\p{L}\p{N}])/u';
			$n    = 0;
			$new  = preg_replace_callback(
				$re,
				function ( $x ) use ( &$n ) {
					++$n;
					return $x[1] . ( false !== strpos( $x[2], '<' ) ? trim( $x[2] ) : '' );
				},
				(string) $post->post_content
			);
			if ( ! $n || null === $new ) {
				wp_send_json_error( array( 'message' => __( 'Not found in the text any more. Edit the page to fix it.', 'clearyvo-spell-checker' ) ) );
			}
			$r = wp_update_post(
				wp_slash(
					array(
						'ID'           => $pid,
						'post_content' => $new,
					)
				),
				true
			);
			if ( is_wp_error( $r ) ) {
				wp_send_json_error( array( 'message' => $r->get_error_message() ) );
			}
			$all = self::all();
			if ( isset( $all[ $pid ] ) ) {
				$all[ $pid ] = array_values(
					array_filter(
						$all[ $pid ],
						function ( $i ) use ( $text ) {
							return ! ( 'repeat' === $i[0] && strtolower( $i[1] ) === strtolower( $text ) );
						}
					)
				);
				update_option( self::OPTION, $all, false );
			}
			wp_send_json_success( array( 'fixed' => $n ) );
		}

		/** Results view: the grammar and shortcode list. */
		public static function render() {
			$all = self::all();
			WPSiteChecker_UI::heading( __( 'Grammar, punctuation and shortcodes', 'clearyvo-spell-checker' ) );
			if ( ! $all ) {
				echo '<p class="cvf-muted">' . esc_html__( 'No repeated words, punctuation spacing or broken shortcodes found in the last check.', 'clearyvo-spell-checker' ) . '</p>';
				return;
			}
			$rules = self::rules();
			echo '<table class="widefat striped" id="cvspl-grammar"><thead><tr><th>' . esc_html__( 'Page', 'clearyvo-spell-checker' ) . '</th><th>' . esc_html__( 'Issue', 'clearyvo-spell-checker' ) . '</th><th>' . esc_html__( 'Where', 'clearyvo-spell-checker' ) . '</th><th>' . esc_html__( 'Action', 'clearyvo-spell-checker' ) . '</th></tr></thead><tbody>';
			$shown = 0;
			foreach ( $all as $pid => $list ) {
				foreach ( (array) $list as $i ) {
					if ( ++$shown > 300 ) {
						break 2;
					}
					$edit = get_edit_post_link( (int) $pid );
					echo '<tr><td><a href="' . esc_url( (string) $edit ) . '">' . esc_html( get_the_title( (int) $pid ) ? get_the_title( (int) $pid ) : '#' . (int) $pid ) . '</a></td>';
					echo '<td><strong>' . esc_html( isset( $rules[ $i[0] ] ) ? $rules[ $i[0] ] : $i[0] ) . '</strong><br><code>' . esc_html( $i[1] ) . '</code></td>';
					echo '<td class="cvf-break">' . esc_html( $i[2] ) . '</td><td>';
					if ( 'repeat' === $i[0] ) {
						echo '<button type="button" class="button cvspl-gfix" data-post="' . (int) $pid . '" data-text="' . esc_attr( $i[1] ) . '">' . esc_html__( 'Remove the repeat', 'clearyvo-spell-checker' ) . '</button>';
					} elseif ( 'shortcode' === $i[0] ) {
						echo esc_html__( 'The plugin of this shortcode is not active: activate it, or remove the shortcode.', 'clearyvo-spell-checker' ) . ' <a href="' . esc_url( (string) $edit ) . '">' . esc_html__( 'Edit', 'clearyvo-spell-checker' ) . '</a>';
					} else {
						echo '<a href="' . esc_url( (string) $edit ) . '">' . esc_html__( 'Edit', 'clearyvo-spell-checker' ) . '</a>';
					}
					echo '</td></tr>';
				}
			}
			echo '</tbody></table>';
		}
	}
}
