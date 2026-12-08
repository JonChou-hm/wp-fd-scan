<?php
/**
 * Typed core media comments and complete editorial URL references.
 *
 * @package SafeMediaCleaner
 */

namespace SafeMediaCleaner;

defined( 'ABSPATH' ) || exit;

/** No recursive interpretation of arbitrary block settings as media IDs. */
final class Core_Content_Writer {
	/** Root attributes documented by the corresponding core block schemas. */
	const IDS = array(
		'image'      => 'id',
		'gallery'    => 'ids',
		'audio'      => 'id',
		'video'      => 'id',
		'file'       => 'id',
		'cover'      => 'id',
		'media-text' => 'mediaId',
	);

	/**
	 * Rewrite bounded content while retaining opaque comments and executable text.
	 *
	 * @param string $value Original source.
	 * @param array  $ids Selected ID map.
	 * @param array  $urls Byte-verified whole URL map.
	 * @return string New source, or unchanged source for unsupported slots.
	 * @throws \RuntimeException Invalid or excessive content.
	 */
	public static function rewrite( string $value, array $ids, array $urls ): string {
		if ( strlen( $value ) > 65536 ) {
			throw new \RuntimeException( 'core_content_budget' ); }
		// Quoted > characters stay inside tags. Raw-text islands and comments are
		// opaque: a URL in JavaScript, custom JSON or an example is not an HTML slot.
		$pattern = '~\[\[?gallery\b(?:[^\]\"\x27]|\"[^\"]*\"|\x27[^\x27]*\x27)*\]\]?|<!--.*?(?:-->|$)|<(?:script|style|textarea|pre|code)\b[^>]*>.*?</(?:script|style|textarea|pre|code)\s*>|<[a-z][a-z0-9:-]*(?:[^"\x27<>]|"[^"]*"|\x27[^\x27]*\x27)*>|https?://[^\s<>"\x27`\\\\]+~is';
		$result  = preg_replace_callback(
			$pattern,
			static function ( $token_match ) use ( $ids, $urls ) {
				$token = $token_match[0];
				if ( '[' === $token[0] ) {
					return self::gallery( $token, $ids ); }
				if ( 0 === strpos( $token, '<!--' ) ) {
					return Core_Block_Writer::rewrite( $token, $ids, $urls ); }
				if ( preg_match( '~^<(script|style|textarea|pre|code)\b~i', $token, $raw ) ) {
					if ( ! preg_match( '~</' . $raw[1] . '\s*>$~i', $token ) ) {
						throw new \RuntimeException( 'core_opaque_markup_unclosed' ); }
					return $token; }
				if ( '<' === $token[0] ) {
					return self::tag( $token, $ids, $urls ); }
				return $urls[ $token ] ?? $token;
			},
			$value
		);
		if ( null === $result ) {
			throw new \RuntimeException( 'core_content_parse_failed' ); }
		return $result;
	}

	/**
	 * Preserve the scalar storage type of a known media ID.
	 *
	 * @param mixed $value Stored ID.
	 * @param array $ids ID map.
	 * @return mixed Mapped ID.
	 * @throws \RuntimeException Unexpected media ID shape.
	 */
	private static function id( $value, array $ids ) {
		if ( ! is_int( $value ) && ! ( is_string( $value ) && ctype_digit( $value ) ) ) {
			throw new \RuntimeException( 'core_media_id_invalid' ); }
		return isset( $ids[ (int) $value ] ) ? ( is_int( $value ) ? $ids[ $value ] : (string) $ids[ (int) $value ] ) : $value;
	}

	/**
	 * Rewrite quoted HTML media attributes without touching text or other attributes.
	 *
	 * @param string $tag Original opening tag.
	 * @param array  $ids ID map.
	 * @param array  $urls URL map.
	 * @return string Updated tag.
	 * @throws \RuntimeException Failed bounded regular expression.
	 */
	private static function tag( string $tag, array $ids, array $urls ): string {
		preg_match( '~^<([a-z0-9:-]+)~i', $tag, $name );
		if ( in_array( strtolower( $name[1] ), array( 'script', 'style', 'textarea', 'pre', 'code' ), true ) ) {
			throw new \RuntimeException( 'core_opaque_markup_unclosed' ); }
		$image = 'img' === strtolower( $name[1] );
		if ( $image ) {
			Core_Media_Identity::image( $tag, $ids, $urls ); }
		$result = preg_replace_callback(
			'~(\s)([a-z_:][a-z0-9_:.-]*)(\s*=\s*)(["\x27])(.*?)\4~is',
			static function ( $attr ) use ( $image, $ids, $urls ) {
				$key   = strtolower( $attr[2] );
				$value = $attr[5];
				$after = $value;
				if ( $image && 'class' === $key ) {
					$after = preg_replace_callback(
						'/(?<!\S)wp-image-(\d+)(?!\S)/',
						static function ( $m ) use ( $ids ) {
							return 'wp-image-' . ( $ids[ (int) $m[1] ] ?? $m[1] );
						},
						$value
					);
				} elseif ( in_array( $key, array( 'src', 'href', 'poster', 'data-src', 'data-lazy-src', 'data-original', 'data-full-url' ), true ) ) {
					$decoded = html_entity_decode( $value, ENT_QUOTES | ENT_HTML5, 'UTF-8' );
					if ( isset( $urls[ $decoded ] ) ) {
						$after = htmlspecialchars( $urls[ $decoded ], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8' ); }
				} elseif ( in_array( $key, array( 'srcset', 'data-srcset' ), true ) ) {
					$after = preg_replace_callback(
						'~(^|,)(\s*)([^\s,]+)(\s+(?:\d+w|\d+(?:\.\d+)?x))?(?=\s*(?:,|$))~',
						static function ( $m ) use ( $urls ) {
							$url = html_entity_decode( $m[3], ENT_QUOTES | ENT_HTML5, 'UTF-8' );
							return $m[1] . $m[2] . ( isset( $urls[ $url ] ) ? htmlspecialchars( $urls[ $url ], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8' ) : $m[3] ) . ( $m[4] ?? '' );
						},
						$value
					);
				} elseif ( $image && in_array( $key, array( 'data-id', 'data-attachment-id' ), true ) && ctype_digit( $value ) ) {
					$after = (string) self::id( $value, $ids );
				}
				if ( null === $after ) {
					throw new \RuntimeException( 'core_content_parse_failed' ); }
				return $after === $value ? $attr[0] : $attr[1] . $attr[2] . $attr[3] . $attr[4] . $after . $attr[4];
			},
			$tag
		);
		if ( null === $result ) {
			throw new \RuntimeException( 'core_content_parse_failed' ); }
		return $result;
	}

	/**
	 * Rewrite only an explicit quoted core gallery ID list, preserving its bytes.
	 *
	 * @param string $token Shortcode token.
	 * @param array  $ids Selected ID map.
	 * @return string Updated shortcode.
	 * @throws \RuntimeException Ambiguous gallery attributes or IDs.
	 */
	private static function gallery( string $token, array $ids ): string {
		if ( '[[' === substr( $token, 0, 2 ) ) {
			return $token; }
		preg_match( '~^\[gallery(.*)\]$~isD', $token, $body_match );
		$body = rtrim( rtrim( $body_match[1] ), '/' );
		if ( false === preg_match_all( '~\s+[a-z_][a-z0-9_-]*\s*=\s*(["\x27]).*?\1~is', $body, $attributes, PREG_OFFSET_CAPTURE ) ) {
			throw new \RuntimeException( 'core_gallery_attribute_ambiguous' ); }
		$cursor = 0;
		foreach ( $attributes[0] as $attribute ) {
			if ( '' !== trim( substr( $body, $cursor, $attribute[1] - $cursor ) ) ) {
				throw new \RuntimeException( 'core_gallery_attribute_ambiguous' ); }
			$cursor = $attribute[1] + strlen( $attribute[0] );
		}
		if ( '' !== trim( substr( $body, $cursor ) ) ) {
			throw new \RuntimeException( 'core_gallery_attribute_ambiguous' ); }
		$seen   = array();
		$result = preg_replace_callback(
			'~(\s)([a-z_][a-z0-9_-]*)(\s*=\s*)(["\x27])(.*?)\4~is',
			static function ( $attr ) use ( $ids, &$seen ) {
				$key = strtolower( $attr[2] );
				if ( isset( $seen[ $key ] ) ) {
					throw new \RuntimeException( 'core_gallery_attribute_ambiguous' ); }
				$seen[ $key ] = true;
				if ( 'ids' !== $key ) {
					return $attr[0]; }
				if ( ! preg_match( '/^\s*\d+(?:\s*,\s*\d+)*\s*$/D', $attr[5] ) || substr_count( $attr[5], ',' ) > 999 ) {
					throw new \RuntimeException( 'core_gallery_ids_invalid' ); }
				$value = preg_replace_callback(
					'/\d+/',
					static function ( $m ) use ( $ids ) {
						return (string) self::id( $m[0], $ids );
					},
					$attr[5]
				);
				return $attr[1] . $attr[2] . $attr[3] . $attr[4] . $value . $attr[4];
			},
			$token
		);
		if ( null === $result ) {
			throw new \RuntimeException( 'core_content_parse_failed' ); }
		return $result;
	}
}
