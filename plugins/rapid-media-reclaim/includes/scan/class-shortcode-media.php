<?php
/**
 * Bounded typed media slots in legacy Divi and WPBakery shortcodes.
 *
 * @package SafeMediaCleaner
 */

namespace SafeMediaCleaner\Scan;

defined( 'ABSPATH' ) || exit;

/** Reading unknown media slots never grants permission to rewrite them. */
final class Shortcode_Media {
	const VERSION = 1;
	const SLOTS   = array(
		'et_pb_image'           => array( 'src' => 'url' ),
		'et_pb_fullwidth_image' => array( 'src' => 'url' ),
		'et_pb_gallery'         => array( 'gallery_ids' => 'ids' ),
		'et_pb_section'         => array( 'background_image' => 'url' ),
		'et_pb_row'             => array( 'background_image' => 'url' ),
		'et_pb_column'          => array( 'background_image' => 'url' ),
		'vc_single_image'       => array( 'image' => 'linked' ),
		'vc_gallery'            => array( 'images' => 'linked' ),
		'vc_images_carousel'    => array( 'images' => 'ids' ),
	);

	/**
	 * Parse quoted attributes without normalizing source bytes.
	 *
	 * @param string $content Stored content.
	 * @return array Tokens and completeness issues.
	 */
	public static function parse( string $content ): array {
		$out = array(
			'tokens' => array(),
			'issues' => array(),
		);
		if ( strlen( $content ) > 524288 ) {
			$out['issues'][] = 'shortcode_input_limit';
			return $out;
		}
		$ok       = preg_match_all( '~\[(\[?)(/?)(et_pb_[a-z0-9_]+|vc_[a-z0-9_]+)\b((?:"[^"]*"|\x27[^\x27]*\x27|[^\]"\x27])*)\](\]?)~i', $content, $matches, PREG_SET_ORDER | PREG_OFFSET_CAPTURE );
		$expected = preg_match_all( '~\[\[?/?(?:et_pb_|vc_)[a-z0-9_]+\b~i', $content );
		if ( false === $ok || false === $expected || $expected !== $ok || $ok > 500 ) {
			$out['issues'][] = 'shortcode_parse_incomplete';
			return $out;
		}
		foreach ( $matches as $match ) {
			if ( '' !== $match[1][0] && '' !== $match[5][0] ) {
				// Escaped shortcodes are editorial text, not executable controls.
				continue;
			}
			if ( '' !== $match[1][0] || '' !== $match[5][0] ) {
				$out['issues'][] = 'shortcode_ambiguous_escape';
				continue;
			}
			$body = rtrim( $match[4][0] );
			if ( '/' === substr( $body, -1 ) ) {
				$body = substr( $body, 0, -1 );
			}
			if ( strlen( $match[0][0] ) > 32768 || false !== strpos( $body, ']' ) ) {
				$out['issues'][] = 'shortcode_attribute_limit';
				continue;
			}
			$token = array(
				'tag'        => strtolower( $match[3][0] ),
				'attributes' => array(),
			);
			if ( '' !== $match[2][0] ) {
				if ( '' !== trim( $body ) ) {
					$out['issues'][] = 'shortcode_closing_attributes';
				}
				continue;
			}
			$cursor = 0;
			$parsed = preg_match_all( '~([a-z_][a-z0-9_:-]*)\s*=\s*(["\x27])(.*?)\2~is', $body, $attrs, PREG_SET_ORDER | PREG_OFFSET_CAPTURE );
			if ( false === $parsed || $parsed > 200 ) {
				$out['issues'][] = 'shortcode_attribute_limit';
				continue;
			}
			foreach ( $attrs as $attr ) {
				$key = strtolower( $attr[1][0] );
				if ( '' !== trim( substr( $body, $cursor, $attr[0][1] - $cursor ) ) || isset( $token['attributes'][ $key ] ) ) {
					$out['issues'][] = 'shortcode_ambiguous_attributes';
				}
				$token['attributes'][ $key ] = array(
					'value'  => $attr[3][0],
					'offset' => $match[4][1] + $attr[3][1],
					'quote'  => $attr[2][0],
				);
				$cursor                      = $attr[0][1] + strlen( $attr[0][0] );
			}
			if ( '' !== trim( substr( $body, $cursor ) ) ) {
				$out['issues'][] = 'shortcode_ambiguous_attributes';
			}
			$out['tokens'][] = $token;
		}
		$out['issues'] = array_values( array_unique( $out['issues'] ) );
		return $out;
	}

	/**
	 * Decode only the bounded canonical WPBakery 9 linked-image map.
	 *
	 * @param string $value Backtick-escaped JSON map.
	 * @return array Image IDs to link objects represented as arrays.
	 * @throws \RuntimeException Unsupported or ambiguous map.
	 */
	public static function linked( string $value ): array {
		$json = strtr(
			$value,
			array(
				'`{`' => '[',
				'`}`' => ']',
				'``'  => '"',
			)
		);
		$data = json_decode( $json, true, 8 );
		if ( '{' !== substr( $value, 0, 1 ) || ! is_array( $data ) || ! $data || count( $data ) > 500 ) {
			throw new \RuntimeException( 'shortcode_linked_map_unreadable' );
		}
		foreach ( $data as $id => $link ) {
			if ( ! preg_match( '/^[1-9][0-9]{0,9}$/D', (string) $id ) || ! is_array( $link ) || array_diff( array_keys( $link ), array( 'url', 'title', 'target', 'rel' ) ) ) {
				throw new \RuntimeException( 'shortcode_linked_map_unreadable' );
			}
			foreach ( $link as $field ) {
				if ( ! is_string( $field ) ) {
					throw new \RuntimeException( 'shortcode_linked_map_unreadable' );
				}
			}
		}
		if ( self::encode( $data ) !== $value ) {
			// Duplicate keys, lossy encodings and noncanonical bytes are not writable.
			throw new \RuntimeException( 'shortcode_linked_map_noncanonical' );
		}
		return $data;
	}

	/**
	 * Encode a validated linked-image map, preserving its order and link strings.
	 *
	 * @param array $data Validated map.
	 * @return string WPBakery attribute encoding.
	 */
	private static function encode( array $data ): string {
		foreach ( $data as &$link ) {
			$link = (object) $link;
		}
		unset( $link );
		return strtr(
			(string) wp_json_encode( (object) $data, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE ),
			array(
				'"' => '``',
				'[' => '`{`',
				']' => '`}`',
			)
		);
	}

	/**
	 * Typed evidence, including WPBakery 9 map keys rather than linked-page IDs.
	 *
	 * @param string $content Stored content.
	 * @return array Strong media evidence and explicit unread-source issues.
	 */
	public static function read( string $content ): array {
		$parsed = self::parse( $content );
		$out    = array(
			'refs'   => array(),
			'issues' => $parsed['issues'],
		);
		foreach ( $parsed['tokens'] as $token ) {
			foreach ( $token['attributes'] as $name => $attr ) {
				if ( ! in_array( $name, array( 'image', 'image_id', 'images', 'gallery_ids', 'background_image', 'src' ), true ) || '' === $attr['value'] ) {
					continue;
				}
				$values = preg_match( '~^(?:https?://|//|/)~i', $attr['value'] ) ? array( $attr['value'] ) : preg_split( '/\s*,\s*/', $attr['value'] );
				if ( 'linked' === ( self::SLOTS[ $token['tag'] ][ $name ] ?? '' ) && '{' === substr( $attr['value'], 0, 1 ) ) {
					try {
						$data   = self::linked( $attr['value'] );
						$values = array_map( 'strval', array_keys( $data ) );
						foreach ( $data as $link ) {
							if ( ! empty( $link['url'] ) && preg_match( '~^(?:https?://|//|/)[^\s<>]+$~iD', $link['url'] ) ) {
								if ( count( $out['refs'] ) < 1000 ) {
									$out['refs'][] = array(
										'value'      => $link['url'],
										'strength'   => 'strong',
										'match_type' => 'url',
										'context'    => 'Divi / WPBakery · ' . $token['tag'] . '.' . $name . '.link.url',
									);
								} else {
									$out['issues'][] = 'shortcode_reference_limit'; }
							}
						}
					} catch ( \RuntimeException $error ) {
						$out['issues'][] = $error->getMessage();
						continue;
					}
				}
				foreach ( $values as $value ) {
					$value = trim( $value );
					$id    = preg_match( '/^[1-9][0-9]{0,9}$/D', $value );
					$url   = preg_match( '~^(?:https?://|//|/|[0-9]{4}/[0-9]{2}/)[^\s<>]+$~iD', $value );
					if ( count( $out['refs'] ) >= 1000 ) {
						$out['issues'][] = 'shortcode_reference_limit';
						break 3;
					}
					if ( $id || $url ) {
						$out['refs'][] = array(
							'value'      => $id ? (int) $value : $value,
							'strength'   => 'strong',
							'match_type' => $id ? 'id' : 'url',
							'context'    => 'Divi / WPBakery · ' . $token['tag'] . '.' . $name,
						);
					} elseif ( '' !== $value && '0' !== $value ) {
						$out['issues'][] = 'shortcode_media_unreadable';
					}
				}
			}
		}
		$out['issues'] = array_values( array_unique( $out['issues'] ) );
		return $out;
	}

	/**
	 * Rewrite only supported image controls; preserve every other source byte.
	 *
	 * @param string $content Approved source.
	 * @param array  $ids Duplicate to canonical attachment IDs.
	 * @param array  $urls Verified exact URL map.
	 * @return string Rewritten content.
	 * @throws \RuntimeException Unsupported source, ambiguity or key collision.
	 */
	public static function rewrite( string $content, array $ids, array $urls ): string {
		$parsed = self::parse( $content );
		if ( $parsed['issues'] || self::read( $content )['issues'] ) {
			throw new \RuntimeException( 'shortcode_source_incomplete' );
		}
		$edits = array();
		foreach ( $parsed['tokens'] as $token ) {
			foreach ( array( 'global_module', 'global_parent', 'global_module_id', 'saved_template', 'library_id' ) as $global ) {
				if ( ! empty( $token['attributes'][ $global ]['value'] ) ) {
					throw new \RuntimeException( 'shortcode_global_source' );
				}
			}
			foreach ( $token['attributes'] as $name => $attr ) {
				$type   = self::SLOTS[ $token['tag'] ][ $name ] ?? '';
				$before = $attr['value'];
				$after  = $before;
				if ( 'url' === $type ) {
					$after = $urls[ $before ] ?? $before;
				} elseif ( 'linked' === $type && '{' === substr( $before, 0, 1 ) ) {
					$data    = self::linked( $before );
					$changed = array();
					foreach ( $data as $id => $link ) {
						$new_id = $ids[ $id ] ?? $id;
						if ( isset( $changed[ $new_id ] ) ) {
							throw new \RuntimeException( 'shortcode_gallery_key_collision' );
						}
						if ( isset( $link['url'], $urls[ $link['url'] ] ) ) {
							$link['url'] = $urls[ $link['url'] ];
						}
						$changed[ $new_id ] = $link;
					}
					$after = self::encode( $changed );
				} elseif ( in_array( $type, array( 'ids', 'linked' ), true ) && preg_match( '/^\s*[1-9][0-9]{0,9}(?:\s*,\s*[1-9][0-9]{0,9})*\s*$/D', $before ) ) {
					$after = preg_replace_callback(
						'/[0-9]+/',
						static function ( $parts ) use ( $ids ) {
							return (string) ( $ids[ (int) $parts[0] ] ?? $parts[0] );
						},
						$before
					);
				}
				if ( $before !== $after ) {
					if ( in_array( $token['tag'], array( 'vc_single_image', 'vc_gallery' ), true ) && ! in_array( $token['attributes']['source']['value'] ?? '', array( '', 'media_library' ), true ) ) {
						throw new \RuntimeException( 'shortcode_dynamic_image_source' );
					}
					if ( false !== strpos( $after, $attr['quote'] ) || false !== strpos( $after, ']' ) ) {
						throw new \RuntimeException( 'shortcode_value_unrepresentable' );
					}
					$edits[ $attr['offset'] ] = array( strlen( $before ), $after );
				}
			}
		}
		krsort( $edits, SORT_NUMERIC );
		foreach ( $edits as $offset => $edit ) {
			$content = substr_replace( $content, $edit[1], $offset, $edit[0] );
		}
		$remaining = self::read( $content );
		if ( $remaining['issues'] ) {
			throw new \RuntimeException( 'shortcode_verification_incomplete' );
		}
		foreach ( $remaining['refs'] as $ref ) {
			if ( ( 'id' === $ref['match_type'] && isset( $ids[ $ref['value'] ] ) ) || ( 'url' === $ref['match_type'] && isset( $urls[ $ref['value'] ] ) ) ) {
				throw new \RuntimeException( 'shortcode_unsupported_reference' );
			}
		}
		foreach ( $urls as $old => $new ) {
			if ( '' !== $old && false !== strpos( $content, $old ) ) {
				throw new \RuntimeException( 'shortcode_unsupported_reference' );
			}
		}
		return $content;
	}
}
