<?php
/**
 * Static resolution of Elementor dynamic tags that produce URLs.
 *
 * @package Linkastra
 */

namespace Linkastra\BrokenLinkScanner\Content;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Resolves `[elementor-tag id="…" name="…" settings="…"]` values without
 * running Elementor. Only tags whose URL can be derived from stored data are
 * resolved; anything that depends on the page being rendered (current
 * archive, request parameters, loops) returns null and is counted as
 * unresolved rather than guessed.
 *
 * Tag text format verified against Elementor 3.35 core
 * (Dynamic_Tags\Manager::tag_text_to_tag_data). URL tags themselves ship with
 * Elementor Pro; their names and settings follow Pro's documented behaviour.
 */
final class ElementorDynamicTags {

	/**
	 * Parse tag text into [ name, settings ] pairs (a value may hold several tags).
	 *
	 * @param string $text Dynamic value.
	 * @return array<int, array{name:string, settings:array}>
	 */
	public static function parse( $text ) {
		$tags = array();

		if ( ! is_string( $text ) || false === strpos( $text, '[elementor-tag' ) ) {
			return $tags;
		}

		if ( ! preg_match_all( '/\[elementor-tag[ \t\r\n]+[^\]]*?name="([^"]*)"[^\]]*?settings="([^"]*)"[^\]]*\]/', $text, $matches, PREG_SET_ORDER ) ) {
			return $tags;
		}

		foreach ( $matches as $m ) {
			$settings = json_decode( urldecode( $m[2] ), true );
			$tags[]   = array(
				'name'     => sanitize_key( $m[1] ),
				'settings' => is_array( $settings ) ? $settings : array(),
			);
		}

		return $tags;
	}

	/**
	 * Resolve one tag to a URL, or null if it cannot be known without rendering.
	 *
	 * @param string $name     Tag name.
	 * @param array  $settings Tag settings.
	 * @param int    $post_id  Post the tag belongs to (0 for site-wide templates).
	 * @return string|null
	 */
	public static function resolve( $name, array $settings, $post_id ) {
		$post_id = (int) $post_id;
		$url     = null;

		switch ( $name ) {
			case 'site-url':
				$url = home_url( '/' );
				break;

			case 'post-url':
				$url = $post_id ? get_permalink( $post_id ) : null;
				break;

			case 'internal-url':
				$url = self::internal_url( $settings );
				break;

			case 'author-url':
				$url = self::author_url( $settings, $post_id );
				break;

			case 'acf-url':
			case 'acf-link':
				$url = self::acf_url( $settings, $post_id );
				break;
		}//end switch

		/**
		 * Filters the URL resolved for an Elementor dynamic tag (null = unresolved).
		 *
		 * @param string|false|null $url Resolved URL (false/null = unresolved).
		 * @param string      $name     Tag name.
		 * @param array       $settings Tag settings.
		 * @param int         $post_id  Post ID (0 for site-wide templates).
		 */
		$url = apply_filters( 'linkastra_bls_elementor_dynamic_tag_url', $url, $name, $settings, $post_id );

		return is_string( $url ) && '' !== $url ? $url : null;
	}

	/**
	 * "Internal URL" tag: a chosen post, term, attachment or author.
	 *
	 * @param array $s Settings.
	 * @return string|null
	 */
	private static function internal_url( array $s ) {
		$type = isset( $s['type'] ) ? (string) $s['type'] : 'post';

		if ( 'post' === $type && ! empty( $s['post_id'] ) ) {
			$url = get_permalink( (int) $s['post_id'] );
		} elseif ( 'taxonomy' === $type && ! empty( $s['taxonomy_id'] ) ) {
			$url = get_term_link( (int) $s['taxonomy_id'] );
		} elseif ( 'attachment' === $type && ! empty( $s['attachment_id'] ) ) {
			$url = wp_get_attachment_url( (int) $s['attachment_id'] );
		} elseif ( 'author' === $type && ! empty( $s['author_id'] ) ) {
			$url = get_author_posts_url( (int) $s['author_id'] );
		} else {
			return null;
		}

		return is_string( $url ) ? $url : null;
	}

	/**
	 * "Author URL" tag: the post author's archive or website.
	 *
	 * @param array $s       Settings.
	 * @param int   $post_id Post ID.
	 * @return string|null
	 */
	private static function author_url( array $s, $post_id ) {
		$author = $post_id ? (int) get_post_field( 'post_author', $post_id ) : 0;

		if ( ! $author ) {
			return null;
		}

		if ( isset( $s['url'] ) && 'website' === $s['url'] ) {
			$site = get_the_author_meta( 'user_url', $author );
			return is_string( $site ) && '' !== $site ? $site : null;
		}

		return get_author_posts_url( $author );
	}

	/**
	 * ACF URL / Link / Page Link / File field value read from post meta.
	 *
	 * Settings key format: "field_abc123:field_name".
	 *
	 * @param array $s       Settings.
	 * @param int   $post_id Post ID.
	 * @return string|null
	 */
	private static function acf_url( array $s, $post_id ) {
		if ( ! $post_id || empty( $s['key'] ) || ! is_string( $s['key'] ) ) {
			return null;
		}

		$parts = explode( ':', $s['key'], 2 );
		$field = isset( $parts[1] ) ? sanitize_key( $parts[1] ) : '';

		if ( '' === $field ) {
			return null;
		}

		$value = get_post_meta( $post_id, $field, true );

		if ( is_array( $value ) && isset( $value['url'] ) ) {
			// Link field.
			$value = $value['url'];
		}

		if ( is_numeric( $value ) ) {
			// Page Link / File fields returning an ID.
			$id    = (int) $value;
			$value = 'attachment' === get_post_type( $id ) ? wp_get_attachment_url( $id ) : get_permalink( $id );
		}

		return is_string( $value ) && '' !== $value ? $value : null;
	}
}
