<?php
/**
 * Neutralizes dangerous constructs in block CSS before it is written to a stylesheet.
 *
 * Applied to every generated section (desktop/tab/mobile from blockMeta/commonStyles and the
 * user's customCss). Ordinary CSS — selectors, media queries, variables, https/relative/data:image
 * URLs, `content:"<"` (escaped) — is preserved; only these are neutralized:
 *  - `<` (prevents `</style>` breakouts when CSS is printed inline) → CSS escape `\3c `
 *  - `@import` rules
 *  - `expression(…)`, `behavior:`, `-moz-binding:` (legacy script execution)
 *  - `url()` with a scheme other than http(s) or data:image/* (e.g. javascript:, vbscript:)
 *
 * @package EssentialBlocks
 */

namespace EssentialBlocks\Utils;

defined( 'ABSPATH' ) || exit;

class CSSSanitizer {

	/**
	 * @param mixed $css CSS text.
	 * @return string
	 */
	public static function sanitize( $css ) {
		if ( ! is_string( $css ) || '' === $css ) {
			return '';
		}
		if ( false === strpos( $css, '<' ) && false === strpos( $css, '\\' ) && false === strpos( $css, '/*' ) && ! preg_match( '/@import|@charset|expression|behavior|binding|url\s*\(/i', $css ) ) {
			return $css; // Fast path: nothing to inspect (the common case).
		}

		// Escapes that spell identifier characters (e.g. "@\69mport", "java\script") could hide the
		// constructs below. Work on the decoded text only when the escapes hide one; otherwise keep the
		// original, so legitimate escaped selectors (".sm\:hidden", ".\31 0col") are left intact.
		$decoded = self::decode_escapes( $css );
		if ( $decoded !== $css && self::has_blocked_construct( $decoded ) ) {
			$css = $decoded;
		}

		// An unterminated comment would swallow every rule that follows (other blocks' CSS).
		if ( substr_count( $css, '/*' ) > substr_count( $css, '*/' ) ) {
			$css = substr( $css, 0, strrpos( $css, '/*' ) );
		}

		$css = str_replace( '<', '\\3c ', $css );
		$css = preg_replace( '/@import\b[^;{}]*;?/i', '', $css );
		$css = preg_replace( '/@charset\b[^;{}]*;?/i', '', $css );
		$css = preg_replace( '/\bexpression\s*\(/i', 'eb-blocked(', $css );
		$css = preg_replace( '/(^|[;{\s])(behavior|-moz-binding)\s*:[^;}]*;?/i', '$1', $css );
		$css = preg_replace_callback( '/url\s*\(\s*([^)]*)\)/i', array( __CLASS__, 'filter_url' ), $css );

		return $css;
	}

	/**
	 * wp_insert_post_data: custom CSS is site-wide CSS, so only users who may
	 * add unfiltered HTML can add or change a block's customCss. For other
	 * users, new custom CSS is removed and changed custom CSS goes back to
	 * the saved version; CSS already saved by someone else is kept.
	 *
	 * @param array $data    Slashed post data.
	 * @param array $postarr Raw post data.
	 * @return array
	 */
	public static function guard_custom_css( $data, $postarr ) {
		if ( current_user_can( 'unfiltered_html' ) || empty( $data['post_content'] ) ) {
			return $data;
		}
		$content = wp_unslash( $data['post_content'] );
		if ( false === strpos( $content, '<!-- wp:essential-blocks/' ) ) {
			return $data;
		}

		$saved   = array();
		$post_id = ! empty( $postarr['ID'] ) ? (int) $postarr['ID'] : 0;
		$post    = $post_id ? get_post( $post_id ) : null;
		if ( $post && 'revision' === $post->post_type && $post->post_parent ) {
			$post = get_post( $post->post_parent );
		}
		if ( $post ) {
			self::collect_custom_css( parse_blocks( $post->post_content ), $saved );
		}

		$changed = false;
		$blocks  = self::strip_new_custom_css( parse_blocks( $content ), $saved, $changed );
		$blocks  = self::strip_leaky_block_styles( $blocks, $changed );
		if ( $changed ) {
			$data['post_content'] = wp_slash( serialize_blocks( $blocks ) );
		}
		return $data;
	}

	/**
	 * @param array $blocks Parsed blocks.
	 * @param array $saved  blockId => customCss (by reference).
	 */
	private static function collect_custom_css( $blocks, &$saved ) {
		foreach ( $blocks as $block ) {
			if ( ! empty( $block['attrs']['blockId'] ) && isset( $block['attrs']['customCss'] ) ) {
				$saved[ (string) $block['attrs']['blockId'] ] = $block['attrs']['customCss'];
			}
			if ( ! empty( $block['innerBlocks'] ) ) {
				self::collect_custom_css( $block['innerBlocks'], $saved );
			}
		}
	}

	/**
	 * @param array $blocks  Parsed blocks.
	 * @param array $saved   blockId => customCss already saved.
	 * @param bool  $changed Set to true when something was removed.
	 * @return array
	 */
	private static function strip_new_custom_css( $blocks, $saved, &$changed ) {
		foreach ( $blocks as $i => $block ) {
			$is_eb = isset( $block['blockName'] ) && 0 === strpos( (string) $block['blockName'], 'essential-blocks/' );
			if ( $is_eb && isset( $block['attrs']['customCss'] ) && '' !== $block['attrs']['customCss'] ) {
				$id = isset( $block['attrs']['blockId'] ) ? (string) $block['attrs']['blockId'] : '';
				if ( '' === $id || ! array_key_exists( $id, $saved ) ) {
					unset( $blocks[ $i ]['attrs']['customCss'] );
					$changed = true;
				} elseif ( $saved[ $id ] !== $block['attrs']['customCss'] ) {
					// Keep the CSS someone allowed to add it saved before.
					$blocks[ $i ]['attrs']['customCss'] = $saved[ $id ];
					$changed = true;
				}
			}
			if ( ! empty( $block['innerBlocks'] ) ) {
				$blocks[ $i ]['innerBlocks'] = self::strip_new_custom_css( $block['innerBlocks'], $saved, $changed );
			}
		}
		return $blocks;
	}

	/**
	 * Generated block CSS (blockMeta / commonStyles) stays editable, but rules
	 * that pair a partial attribute match ([attr^=], [attr$=], [attr*=]) with a
	 * resource load (url(), image-set()) are removed: that combination reads
	 * attribute values (e.g. input values, tokens) out of the page.
	 *
	 * @param array $blocks  Parsed blocks.
	 * @param bool  $changed Set to true when something was removed.
	 * @return array
	 */
	private static function strip_leaky_block_styles( $blocks, &$changed ) {
		foreach ( $blocks as $i => $block ) {
			$is_eb = isset( $block['blockName'] ) && 0 === strpos( (string) $block['blockName'], 'essential-blocks/' );
			if ( $is_eb ) {
				foreach ( array( 'blockMeta', 'commonStyles' ) as $attr ) {
					if ( empty( $block['attrs'][ $attr ] ) ) {
						continue;
					}
					$value = $block['attrs'][ $attr ];
					if ( is_string( $value ) ) {
						$clean = self::remove_leaky_rules( $value );
					} elseif ( is_array( $value ) ) {
						$clean = array_map( function ( $css ) {
							return is_string( $css ) ? self::remove_leaky_rules( $css ) : $css;
						}, $value );
					} else {
						continue;
					}
					if ( $clean !== $value ) {
						$blocks[ $i ]['attrs'][ $attr ] = $clean;
						$changed                         = true;
					}
				}
			}
			if ( ! empty( $block['innerBlocks'] ) ) {
				$blocks[ $i ]['innerBlocks'] = self::strip_leaky_block_styles( $block['innerBlocks'], $changed );
			}
		}
		return $blocks;
	}

	/**
	 * Remove rules whose selector has a partial attribute match and whose
	 * declarations load a resource.
	 *
	 * @param string $css CSS text.
	 * @return string
	 */
	public static function remove_leaky_rules( $css ) {
		if ( false === strpos( $css, '[' ) ) {
			return $css;
		}
		return preg_replace_callback(
			'/([^{}]*)\{([^{}]*)\}/',
			static function ( $m ) {
				$selector     = $m[1];
				$declarations = strtolower( self::decode_escapes( $m[2] ) );
				$partial      = (bool) preg_match( '/\[[^\]]*[\^$*]=/', $selector );
				$loads        = (bool) preg_match( '/(url|image-set|-webkit-image-set|image|cross-fade|src)\s*\(/', $declarations );
				if ( $partial && $loads ) {
					// Only the innermost rule matches, so an enclosing @media stays.
					return '';
				}
				return $m[0];
			},
			$css
		);
	}

	/**
	 * Decode CSS escapes of identifier characters.
	 *
	 * @param string $css CSS text.
	 * @return string
	 */
	private static function decode_escapes( $css ) {
		$css = preg_replace_callback(
			'/\\\\([0-9a-fA-F]{1,6})\s?/',
			static function ( $m ) {
				$cp = hexdec( $m[1] );
				$id = ( $cp >= 0x30 && $cp <= 0x39 ) || ( $cp >= 0x41 && $cp <= 0x5A ) || ( $cp >= 0x61 && $cp <= 0x7A ) || in_array( $cp, array( 0x40, 0x3A, 0x28, 0x2D, 0x5F ), true );
				return $id ? chr( $cp ) : $m[0];
			},
			$css
		);
		return preg_replace( '/\\\\([g-zG-Z@:(_-])/', '$1', $css );
	}

	/**
	 * Whether the CSS contains a construct sanitize() neutralizes.
	 *
	 * @param string $css CSS text.
	 * @return bool
	 */
	private static function has_blocked_construct( $css ) {
		if ( preg_match( '/@import\b|@charset\b|\bexpression\s*\(|(^|[;{\s])(behavior|-moz-binding)\s*:/i', $css ) ) {
			return true;
		}
		if ( preg_match_all( '/url\s*\(\s*([^)]*)\)/i', $css, $urls, PREG_SET_ORDER ) ) {
			foreach ( $urls as $m ) {
				if ( 'url("")' === self::filter_url( $m ) && 'url("")' !== $m[0] ) {
					return true;
				}
			}
		}
		return false;
	}

	/**
	 * @param array $m Regex match.
	 * @return string
	 */
	private static function filter_url( $m ) {
		$raw = trim( $m[1] );
		$val = trim( $raw, " \t\n\r\"'" );
		// Normalize CSS escapes/whitespace that could hide a scheme (e.g. java\script:).
		$probe = strtolower( preg_replace( '/[\\\\\s]+/', '', $val ) );
		if ( preg_match( '/^([a-z][a-z0-9+.\-]*):/', $probe, $scheme ) ) {
			$ok = in_array( $scheme[1], array( 'http', 'https' ), true )
				|| 0 === strpos( $probe, 'data:image/' )
				|| (bool) preg_match( '#^data:(font/|application/(x-)?font-|application/vnd\.ms-fontobject)#', $probe );
			if ( ! $ok ) {
				return 'url("")';
			}
		}
		return $m[0];
	}
}
