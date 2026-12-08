<?php
/**
 * Spell Checker 0.3.1: the text of Divi pages.
 *
 * Divi 4 keeps headings, button labels, names and similar short texts in shortcode attributes
 * ([et_pb_button button_text="…"]), which a plain text view of the content leaves out. Divi 5 keeps all module text
 * in the attributes of its blocks (<!-- wp:divi/text {"content":{"innerContent":{"desktop":{"value":"…"}}}} /-->),
 * inside HTML comments. Both are read for the check, and a fix changes the word there too.
 *
 * @package CVSPL
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! class_exists( 'CVSPL_Divi', false ) ) {

	final class CVSPL_Divi {

		/** Divi 4 shortcode attributes that hold visible text. */
		const ATTRS = array( 'title', 'subtitle', 'heading', 'subhead', 'header', 'button_text', 'button_one_text', 'button_two_text', 'name', 'position', 'company_name', 'job_title', 'alt', 'title_text', 'caption', 'label', 'price', 'currency_frequency', 'tab_title', 'more_text', 'placeholder', 'field_title', 'success_message', 'submit_button_text', 'description' );

		/** Divi 5 keys under innerContent.desktop.value that hold visible text when the value is an object (button, image). */
		const D5_KEYS = array( 'text', 'linkText', 'alt', 'title' );

		public static function init() {
			add_filter( 'cvspl_post_text', array( __CLASS__, 'text' ), 6, 2 );
		}

		/** @return bool */
		public static function is_divi( $content ) {
			return false !== strpos( (string) $content, '[et_pb_' ) || false !== strpos( (string) $content, '<!-- wp:divi/' );
		}

		/**
		 * Divi text for the check, added to the other parts of the post.
		 *
		 * @param string[] $parts Parts.
		 * @param WP_Post  $post  Post.
		 * @return string[]
		 */
		public static function text( $parts, $post ) {
			if ( ! ( $post instanceof WP_Post ) || ! self::is_divi( $post->post_content ) ) {
				return $parts;
			}
			$out = array();
			foreach ( self::d4_values( (string) $post->post_content ) as $v ) {
				$out[] = CVSPL_Text::plain( $v );
			}
			if ( false !== strpos( $post->post_content, '<!-- wp:divi/' ) ) {
				self::d5_walk( parse_blocks( $post->post_content ), $out );
			}
			$out = array_filter( array_map( 'trim', $out ), 'strlen' );
			if ( $out ) {
				$parts[] = implode( "\n\n", $out );
			}
			return $parts;
		}

		/* ------------------------------------------------------------------ Divi 4 */

		private static function attr_re() {
			return '/(\s(?:' . implode( '|', array_map( 'preg_quote', self::ATTRS ) ) . ')=")([^"]*)(")/';
		}

		/** Divi encodes " [ ] in attribute values as %22 %91 %93. */
		private static function d4_decode( $v ) {
			return str_replace( array( '%22', '%91', '%93' ), array( '"', '[', ']' ), $v );
		}

		/**
		 * Text attribute values of the Divi 4 shortcodes in a content.
		 *
		 * @param string $content Content.
		 * @return string[]
		 */
		public static function d4_values( $content ) {
			$out = array();
			if ( ! preg_match_all( '/\[et_pb_[a-z0-9_]+\s[^\]]*\]/', $content, $tags ) ) {
				return $out;
			}
			foreach ( $tags[0] as $tag ) {
				if ( preg_match_all( self::attr_re(), $tag, $m ) ) {
					foreach ( $m[2] as $v ) {
						if ( '' !== trim( $v ) && ! preg_match( '#^(?:https?:|/|\#|on|off|[0-9.]+(?:px|%|em)?)$#i', $v ) ) {
							$out[] = self::d4_decode( $v );
						}
					}
				}
			}
			return $out;
		}

		/**
		 * Replace a word in the text attributes of Divi 4 shortcodes and in the text of Divi 5 blocks.
		 *
		 * @param string $content Content.
		 * @param string $from    Word.
		 * @param string $to      Replacement.
		 * @param int    $n       Replacements (in/out).
		 * @return string
		 */
		public static function replace( $content, $from, $to, &$n ) {
			if ( ! self::is_divi( $content ) ) {
				return $content;
			}
			$re      = self::attr_re();
			$content = (string) preg_replace_callback(
				'/\[et_pb_[a-z0-9_]+\s[^\]]*\]/',
				function ( $tag ) use ( $re, $from, $to, &$n ) {
					return (string) preg_replace_callback(
						$re,
						function ( $a ) use ( $from, $to, &$n ) {
							// Decoded for the word boundaries (%22word%22), encoded again as Divi stores it.
							$v = CVSPL_Text::replace_text( self::d4_decode( $a[2] ), $from, $to, $n );
							return $a[1] . str_replace( array( '"', '[', ']' ), array( '%22', '%91', '%93' ), $v ) . $a[3];
						},
						$tag[0]
					);
				},
				$content
			);
			if ( false !== strpos( $content, '<!-- wp:divi/' ) ) {
				$content = self::d5_replace( $content, $from, $to, $n );
			}
			return $content;
		}

		/* ------------------------------------------------------------------ Divi 5 */

		private static function d5_strings( $attrs, array &$out ) {
			foreach ( (array) $attrs as $k => $v ) {
				if ( 'innerContent' === $k && is_array( $v ) && isset( $v['desktop']['value'] ) ) {
					$val = $v['desktop']['value'];
					if ( is_string( $val ) ) {
						$out[] = CVSPL_Text::plain( $val );
					} elseif ( is_array( $val ) ) {
						foreach ( self::D5_KEYS as $key ) {
							if ( isset( $val[ $key ] ) && is_string( $val[ $key ] ) ) {
								$out[] = CVSPL_Text::plain( $val[ $key ] );
							}
						}
					}
				} elseif ( is_array( $v ) ) {
					self::d5_strings( $v, $out );
				}
			}
		}

		private static function d5_walk( array $blocks, array &$out ) {
			foreach ( $blocks as $b ) {
				if ( isset( $b['blockName'] ) && is_string( $b['blockName'] ) && 0 === strpos( $b['blockName'], 'divi/' ) ) {
					self::d5_strings( $b['attrs'], $out );
				}
				if ( ! empty( $b['innerBlocks'] ) ) {
					self::d5_walk( $b['innerBlocks'], $out );
				}
			}
		}

		private static function d5_attrs_replace( $attrs, $from, $to, &$n ) {
			foreach ( $attrs as $k => $v ) {
				if ( 'innerContent' === $k && is_array( $v ) && isset( $v['desktop']['value'] ) ) {
					$val = $v['desktop']['value'];
					if ( is_string( $val ) ) {
						$attrs[ $k ]['desktop']['value'] = CVSPL_Text::replace_html( $val, $from, $to, $n );
					} elseif ( is_array( $val ) ) {
						foreach ( self::D5_KEYS as $key ) {
							if ( isset( $val[ $key ] ) && is_string( $val[ $key ] ) ) {
								$attrs[ $k ]['desktop']['value'][ $key ] = CVSPL_Text::replace_html( $val[ $key ], $from, $to, $n );
							}
						}
					}
				} elseif ( is_array( $v ) ) {
					$attrs[ $k ] = self::d5_attrs_replace( $v, $from, $to, $n );
				}
			}
			return $attrs;
		}

		/**
		 * Replace the word in the attributes of Divi 5 blocks: only the comment of a block that changes is written again,
		 * the rest of the content stays byte for byte.
		 */
		private static function d5_replace( $content, $from, $to, &$n ) {
			return (string) preg_replace_callback(
				'#<!-- wp:(divi/[a-z0-9-]+) (\{.*?\}) (/?)-->#s',
				function ( $m ) use ( $from, $to, &$n ) {
					$attrs = json_decode( $m[2], true );
					if ( ! is_array( $attrs ) ) {
						return $m[0];
					}
					$before = $n;
					$attrs  = self::d5_attrs_replace( $attrs, $from, $to, $n );
					if ( $n === $before ) {
						return $m[0];
					}
					return '<!-- wp:' . $m[1] . ' ' . serialize_block_attributes( $attrs ) . ' ' . $m[3] . '-->';
				},
				$content
			);
		}
	}
}
