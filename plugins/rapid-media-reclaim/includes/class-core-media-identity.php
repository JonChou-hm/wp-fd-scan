<?php
/**
 * Refuse conflicting image identity and URL pairs before editing content.
 *
 * @package SafeMediaCleaner
 */

namespace SafeMediaCleaner;

defined( 'ABSPATH' ) || exit;

/** URL aliases without an explicit byte-verified mapping remain unsupported. */
final class Core_Media_Identity {
	/**
	 * Check all identities in one image control, not a mixed gallery as a whole.
	 *
	 * @param array $values Original media IDs.
	 * @param array $locations Original media URLs.
	 * @param array $ids Selected map.
	 * @param array $urls Verified URL map.
	 * @throws \RuntimeException An image ID and its URL identify different media.
	 */
	public static function verify( array $values, array $locations, array $ids, array $urls ): void {
		$selected = array_intersect( array_map( 'intval', $values ), array_keys( $ids ) ) || array_intersect( $locations, array_keys( $urls ) );
		if ( ! $selected ) {
			return; }
		foreach ( $values as $id ) {
			if ( ! isset( $ids[ (int) $id ] ) && ! in_array( (int) $id, array_values( $ids ), true ) ) {
				throw new \RuntimeException( 'core_media_identity_conflict' ); }
		}
		foreach ( $locations as $url ) {
			if ( preg_match( '~^(?:https?:)?//~i', $url ) && ! isset( $urls[ $url ] ) && ! in_array( $url, $urls, true ) ) {
				throw new \RuntimeException( 'core_media_identity_conflict' ); }
		}
	}

	/**
	 * Collect quoted image identity attributes before any URL or class changes.
	 *
	 * @param string $tag Image HTML.
	 * @param array  $ids Selected map.
	 * @param array  $urls Verified URL map.
	 * @throws \RuntimeException Repeated attributes or conflicting identities.
	 */
	public static function image( string $tag, array $ids, array $urls ): void {
		if ( false === preg_match_all( '~\s([a-z_:][a-z0-9_:.-]*)\s*=\s*(["\x27])(.*?)\2~is', $tag, $attributes, PREG_SET_ORDER ) ) {
			throw new \RuntimeException( 'core_html_attribute_ambiguous' ); }
		$seen      = array();
		$values    = array();
		$locations = array();
		foreach ( $attributes as $attr ) {
			$key = strtolower( $attr[1] );
			if ( isset( $seen[ $key ] ) ) {
				throw new \RuntimeException( 'core_html_attribute_ambiguous' ); }
			$seen[ $key ] = true;
			$value        = html_entity_decode( $attr[3], ENT_QUOTES | ENT_HTML5, 'UTF-8' );
			if ( 'class' === $key ) {
				preg_match_all( '/(?<!\S)wp-image-(\d+)(?!\S)/', $value, $classes );
				$values = array_merge( $values, $classes[1] );
			} elseif ( in_array( $key, array( 'data-id', 'data-attachment-id' ), true ) && ctype_digit( $value ) ) {
				$values[] = $value;
			} elseif ( in_array( $key, array( 'src', 'data-src', 'data-original', 'data-lazy-src', 'data-full-url' ), true ) ) {
				$locations[] = $value;
			} elseif ( in_array( $key, array( 'srcset', 'data-srcset' ), true ) ) {
				foreach ( explode( ',', $value ) as $candidate ) {
					$parts       = preg_split( '/\s+/', trim( $candidate ) );
					$locations[] = $parts[0];
				}
			}
		}
		self::verify( $values, $locations, $ids, $urls );
	}
}
