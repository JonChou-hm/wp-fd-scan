<?php
/**
 * Normalized WordPress post data for publishers.
 *
 * @package IaraNativeAISocialMediaAutoPoster
 */

namespace IaraNativeAISocialMediaAutoPoster\Content;

use RuntimeException;
use WP_Post;
use WP_Post_Type;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class PostContext {
	/** @var int */ public $post_id;
	/** @var string */ public $title;
	/** @var string */ public $excerpt;
	/** @var string */ public $content;
	/** @var string */ public $paragraph;
	/** @var string */ public $url;
	/** @var string */ public $domain;
	/** @var string */ public $image_url;
	/** @var string */ public $image_alt;
	/** @var string */ public $site_name;
	/** @var array */ public $categories;
	/** @var array */ public $tags;
	/** @var string */ public $social_image_url;

	/**
	 * @param array $data Context data.
	 */
	private function __construct( $data ) {
		foreach ( $data as $key => $value ) {
			$this->{$key} = $value;
		}
		$this->social_image_url = $this->image_url;
	}

	/**
	 * Create from a published post ID.
	 *
	 * @param int $post_id Post ID.
	 * @return self
	 * @throws RuntimeException When post is not publishable.
	 */
	public static function from_post_id( $post_id ) {
		$post = get_post( $post_id );
		if ( ! $post instanceof WP_Post || 'publish' !== $post->post_status ) {
			throw new RuntimeException( __( 'The post is no longer published.', 'iara-native-ai-social-media-auto-poster' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Exception text is data; escape only when rendering in HTML.
		}

		$plain_content = self::plain_text( $post->post_content );
		$excerpt       = has_excerpt( $post ) ? self::plain_text( $post->post_excerpt ) : self::auto_excerpt( $plain_content );
		$paragraph     = self::first_paragraph( $post->post_content, $plain_content );
		$permalink     = (string) get_permalink( $post );
		$host          = wp_parse_url( $permalink, PHP_URL_HOST );
		$thumbnail_id  = get_post_thumbnail_id( $post );

		return new self(
			array(
				'post_id'       => (int) $post_id,
				'title'         => wp_strip_all_tags( get_the_title( $post ) ),
				'excerpt'       => $excerpt,
				'content'       => $plain_content,
				'paragraph'     => $paragraph,
				'url'           => $permalink,
				'domain'        => is_string( $host ) ? preg_replace( '/^www\./i', '', $host ) : '',
				'image_url'     => (string) get_the_post_thumbnail_url( $post, 'full' ),
				'image_alt'     => $thumbnail_id ? wp_strip_all_tags( (string) get_post_meta( $thumbnail_id, '_wp_attachment_image_alt', true ) ) : '',
				'site_name'     => wp_strip_all_tags( (string) get_bloginfo( 'name' ) ),
				'categories'    => self::term_names( $post_id, 'category' ),
				'tags'          => self::term_names( $post_id, 'post_tag' ),
			)
		);
	}

	/**
	 * Convert post content to clean plain text while preserving paragraph breaks.
	 *
	 * @param string $content Raw post content.
	 * @return string
	 */
	private static function plain_text( $content ) {
		$content = strip_shortcodes( (string) $content );
		$content = preg_replace( '/<\/(p|div|h[1-6]|li|blockquote)>/i', "$0\n\n", $content );
		$content = wp_strip_all_tags( $content );
		$content = html_entity_decode( $content, ENT_QUOTES, get_bloginfo( 'charset' ) ?: 'UTF-8' );
		$content = preg_replace( "/[ \t]+\n/", "\n", $content );
		$content = preg_replace( "/\n{3,}/", "\n\n", $content );
		return trim( is_string( $content ) ? $content : '' );
	}

	/**
	 * Build a concise automatic excerpt without a dangling ellipsis or broken word.
	 * Prefer complete sentences within roughly the WordPress default excerpt length.
	 *
	 * @param string $plain Plain-text post content.
	 * @return string
	 */
	private static function auto_excerpt( $plain ) {
		$plain = trim( preg_replace( '/\s+/u', ' ', (string) $plain ) );
		if ( '' === $plain ) {
			return '';
		}
		$sentences = preg_split( '/(?<=[.!?])\s+/u', $plain, -1, PREG_SPLIT_NO_EMPTY );
		$result    = '';
		foreach ( (array) $sentences as $sentence ) {
			$candidate = '' === $result ? trim( $sentence ) : $result . ' ' . trim( $sentence );
			if ( str_word_count( wp_strip_all_tags( remove_accents( $candidate ) ) ) > 55 ) {
				break;
			}
			$result = $candidate;
		}
		if ( '' !== $result ) {
			return $result;
		}
		return trim( wp_trim_words( $plain, 55, '' ) );
	}

	/**
	 * Get the first meaningful paragraph.
	 *
	 * @param string $raw   Raw content.
	 * @param string $plain Plain content.
	 * @return string
	 */
	private static function first_paragraph( $raw, $plain ) {
		if ( preg_match( '/<p\b[^>]*>(.*?)<\/p>/is', (string) $raw, $match ) ) {
			$paragraph = self::plain_text( $match[1] );
			if ( '' !== $paragraph ) {
				return $paragraph;
			}
		}
		$parts = preg_split( '/\n\s*\n/', $plain );
		return ! empty( $parts[0] ) ? trim( (string) $parts[0] ) : wp_trim_words( $plain, 45, '…' );
	}

	/** @param int $post_id Post ID. @param string $taxonomy Taxonomy. @return array */
	private static function term_names( $post_id, $taxonomy ) {
		if ( ! taxonomy_exists( $taxonomy ) ) {
			return array();
		}
		$terms = wp_get_post_terms( $post_id, $taxonomy, array( 'fields' => 'names' ) );
		if ( is_wp_error( $terms ) ) {
			return array();
		}
		return array_values( array_unique( array_map( 'sanitize_text_field', $terms ) ) );
	}

	/**
	 * Whether a post type is suitable for auto publishing.
	 *
	 * @param string $post_type Post type.
	 * @return bool
	 */
	public static function is_eligible_post_type( $post_type ) {
		if ( in_array( $post_type, array( 'attachment', 'revision', 'nav_menu_item' ), true ) ) {
			return false;
		}
		$object = get_post_type_object( $post_type );
		return $object instanceof WP_Post_Type && $object->public;
	}
}
