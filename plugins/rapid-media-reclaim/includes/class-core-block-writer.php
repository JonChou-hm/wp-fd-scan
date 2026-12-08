<?php
/**
 * Typed root attributes of core media block comments.
 *
 * @package SafeMediaCleaner
 */

namespace SafeMediaCleaner;

defined( 'ABSPATH' ) || exit;

/** Nested custom settings and arbitrary IDs never become writable media slots. */
final class Core_Block_Writer {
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
	 * Rewrite only direct, typed fields in a core media block comment.
	 *
	 * @param string $comment Original comment.
	 * @param array  $ids ID map.
	 * @param array  $urls URL map.
	 * @return string Comment with supported fields changed.
	 * @throws \RuntimeException Malformed/dynamic media attributes.
	 */
	public static function rewrite( string $comment, array $ids, array $urls ): string {
		if ( ! preg_match( '~^<!--\s+wp:(?:core/)?([a-z-]+)\b~', $comment, $prefix ) || ! isset( self::IDS[ $prefix[1] ] ) ) {
			return $comment; }
		if ( preg_match( '~^<!--\s+wp:(?:core/)?[a-z-]+\s*/?\s*-->$~D', $comment ) ) {
			return $comment; }
		if ( ! preg_match( '~^<!--\s+wp:(?:core/)?([a-z-]+)\s+(\{.*\})(\s*/?\s*)-->$~sD', $comment, $match ) ) {
			throw new \RuntimeException( 'core_block_attributes_unreadable' ); }
		$data = json_decode( $match[2], false, 24 );
		if ( ! $data instanceof \stdClass || JSON_ERROR_NONE !== json_last_error() || serialize( $data ) !== serialize( json_decode( $match[2], false, 24, JSON_BIGINT_AS_STRING ) ) ) { // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.serialize_serialize -- Comparing inert JSON values preserves large-number types; no unserialization.
			throw new \RuntimeException( 'core_block_attributes_unreadable' ); }
		self::unique_keys( $match[2] );
		$before   = wp_json_encode( $data, JSON_PRESERVE_ZERO_FRACTION );
		$key      = self::IDS[ $match[1] ];
		$location = 'media-text' === $match[1] ? 'mediaUrl' : ( in_array( $match[1], array( 'audio', 'video' ), true ) ? 'src' : 'url' );
		if ( 'gallery' !== $match[1] ) {
			Core_Media_Identity::verify( isset( $data->$key ) && is_scalar( $data->$key ) ? array( $data->$key ) : array(), isset( $data->$location ) && is_string( $data->$location ) ? array( $data->$location ) : array(), $ids, $urls );
		}
		if ( isset( $data->$key ) ) {
			if ( 'ids' === $key ) {
				if ( ! is_array( $data->$key ) || count( $data->$key ) > 1000 ) {
					throw new \RuntimeException( 'core_gallery_ids_invalid' ); }
				$data->$key = array_map(
					static function ( $id ) use ( $ids ) {
						return self::id( $id, $ids );
					},
					$data->$key
				);
			} else {
				$data->$key = self::id( $data->$key, $ids ); }
		}
		$slots = 'gallery' === $match[1] ? array() : ( 'media-text' === $match[1] ? array( 'mediaUrl', 'mediaLink', 'href' ) : array( 'url', 'src', 'href' ) );
		foreach ( $slots as $slot ) {
			if ( isset( $data->$slot ) && is_string( $data->$slot ) && isset( $urls[ $data->$slot ] ) ) {
				$data->$slot = $urls[ $data->$slot ]; }
		}
		$encoded = wp_json_encode( $data, JSON_PRESERVE_ZERO_FRACTION );
		if ( $before === $encoded ) {
			return $comment; }
		if ( ! empty( $data->metadata->bindings ) || ! empty( $data->{'useFeaturedImage'} ) ) {
			throw new \RuntimeException( 'core_dynamic_media_unsupported' ); }
		$json = wp_json_encode( $data, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_PRESERVE_ZERO_FRACTION );
		// Match core's comment-safe serialization for ampersands and delimiters.
		$json = str_replace( array( '--', '<', '>', '&', '\\"' ), array( '\u002d\u002d', '\u003c', '\u003e', '\u0026', '\u0022' ), $json );
		return str_replace( $match[2], $json, $comment );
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
	 * Refuse duplicate root keys before JSON normalization can discard bytes.
	 *
	 * @param string $json Valid object JSON.
	 * @throws \RuntimeException Ambiguous root attributes.
	 */
	private static function unique_keys( string $json ): void {
		$ok = preg_match_all( '~"(?:[^"\\\\]|\\\\.)*"|[{}\[\]:,]~s', $json, $tokens );
		if ( false === $ok || $ok > 20000 ) {
			throw new \RuntimeException( 'core_block_attributes_unreadable' ); }
		$depth  = 0;
		$expect = true;
		$seen   = array();
		foreach ( $tokens[0] as $token ) {
			if ( '{' === $token || '[' === $token ) {
				++$depth;
			} elseif ( '}' === $token || ']' === $token ) {
				--$depth;
			} elseif ( 1 === $depth && ',' === $token ) {
				$expect = true;
			} elseif ( 1 === $depth && ':' === $token ) {
				$expect = false;
			} elseif ( 1 === $depth && $expect && '"' === $token[0] ) {
				$key = json_decode( $token );
				if ( isset( $seen[ $key ] ) ) {
					throw new \RuntimeException( 'core_block_duplicate_attribute' ); }
				$seen[ $key ] = true;
			}
		}
	}
}
