<?php
/**
 * Built-in dynamic tags.
 *
 * @package Hosturia\Builder
 */

declare(strict_types=1);

namespace Hosturia\Builder\Dynamic\Tags;

use Hosturia\Builder\Contracts\DynamicTagInterface as Tag;
use Hosturia\Builder\Dynamic\DynamicTag;
use Hosturia\Builder\Dynamic\DynamicTagRegistry;

defined( 'ABSPATH' ) || exit;

/**
 * Site, post, archive, author, current user, search and custom field tags.
 *
 * Every tag reads the current WordPress query (the page being viewed, or the
 * editor's preview target). Privacy rules:
 * - author tags give public profile fields only (never e-mail);
 * - the current user tag gives the display name, and only to that user;
 * - custom fields: protected keys (starting with "_") are refused unless
 *   allowed with the hosturia_builder/dynamic/meta_allowlist filter.
 */
final class TagLibrary {

	/**
	 * Register the tag hook.
	 */
	public function register(): void {
		add_action( 'hosturia_builder/dynamic_tags/register', array( $this, 'add_tags' ) );
	}

	/**
	 * Add every tag.
	 *
	 * @param DynamicTagRegistry $tags Registry.
	 */
	public function add_tags( DynamicTagRegistry $tags ): void {
		foreach ( array_merge( $this->site(), $this->post(), $this->archive(), $this->author(), $this->other() ) as $tag ) {
			$tags->add( $tag );
		}
	}

	/**
	 * Site tags.
	 *
	 * @return DynamicTag[]
	 */
	private function site(): array {
		return array(
			new DynamicTag( 'site_title', 'site', __( 'Site title', 'hosturia-builder' ), Tag::TYPE_TEXT, static fn(): string => (string) get_bloginfo( 'name' ) ),
			new DynamicTag( 'site_tagline', 'site', __( 'Site tagline', 'hosturia-builder' ), Tag::TYPE_TEXT, static fn(): string => (string) get_bloginfo( 'description' ) ),
			new DynamicTag( 'site_url', 'site', __( 'Site address', 'hosturia-builder' ), Tag::TYPE_URL, static fn(): string => home_url( '/' ) ),
			new DynamicTag( 'site_logo', 'site', __( 'Site logo', 'hosturia-builder' ), Tag::TYPE_IMAGE, static fn(): array => self::image( (int) get_theme_mod( 'custom_logo' ), 'full' ) ),
		);
	}

	/**
	 * Post tags (the current post: the single page, or the post in a loop).
	 *
	 * @return DynamicTag[]
	 */
	private function post(): array {
		$date_options = array(
			array(
				'id'      => 'which',
				'label'   => __( 'Date', 'hosturia-builder' ),
				'type'    => 'select',
				'options' => array(
					'published' => __( 'Published', 'hosturia-builder' ),
					'modified'  => __( 'Last updated', 'hosturia-builder' ),
				),
				'default' => 'published',
			),
			array(
				'id'      => 'format',
				'label'   => __( 'Date format (empty: site format)', 'hosturia-builder' ),
				'type'    => 'text',
				'default' => '',
			),
		);

		return array(
			new DynamicTag( 'post_title', 'post', __( 'Post title', 'hosturia-builder' ), Tag::TYPE_TEXT, static fn(): string => self::post_id() ? get_the_title( self::post_id() ) : '' ),
			new DynamicTag(
				'post_excerpt',
				'post',
				__( 'Post excerpt', 'hosturia-builder' ),
				Tag::TYPE_TEXT,
				static fn( array $o ): string => self::post_id() && ! post_password_required( self::post_id() ) ? self::words( get_the_excerpt( self::post_id() ), (int) $o['length'] ) : '',
				array(
					array(
						'id'      => 'length',
						'label'   => __( 'Maximum words (0: all)', 'hosturia-builder' ),
						'type'    => 'text',
						'default' => '0',
					),
				)
			),
			new DynamicTag( 'post_date', 'post', __( 'Post date', 'hosturia-builder' ), Tag::TYPE_TEXT, static fn( array $o ): string => self::date( $o ), $date_options ),
			new DynamicTag( 'post_url', 'post', __( 'Post link', 'hosturia-builder' ), Tag::TYPE_URL, static fn(): string => self::post_id() ? (string) get_permalink( self::post_id() ) : '' ),
			new DynamicTag( 'post_featured_image', 'post', __( 'Featured image', 'hosturia-builder' ), Tag::TYPE_IMAGE, static fn(): array => self::post_id() ? self::image( (int) get_post_thumbnail_id( self::post_id() ), 'large' ) : array() ),
			new DynamicTag(
				'post_terms',
				'post',
				__( 'Post categories or terms', 'hosturia-builder' ),
				Tag::TYPE_TEXT,
				static fn( array $o ): string => self::terms( $o ),
				array(
					array(
						'id'      => 'taxonomy',
						'label'   => __( 'Taxonomy', 'hosturia-builder' ),
						'type'    => 'select',
						'options' => self::taxonomies(),
						'default' => 'category',
					),
					array(
						'id'      => 'separator',
						'label'   => __( 'Separator', 'hosturia-builder' ),
						'type'    => 'text',
						'default' => ', ',
					),
				)
			),
			new DynamicTag( 'post_comments', 'post', __( 'Number of comments', 'hosturia-builder' ), Tag::TYPE_NUMBER, static fn(): string => self::post_id() ? (string) get_comments_number( self::post_id() ) : '' ),
			new DynamicTag( 'post_id', 'post', __( 'Post ID', 'hosturia-builder' ), Tag::TYPE_NUMBER, static fn(): string => self::post_id() ? (string) self::post_id() : '' ),
		);
	}

	/**
	 * Archive tags.
	 *
	 * @return DynamicTag[]
	 */
	private function archive(): array {
		return array(
			new DynamicTag(
				'archive_title',
				'archive',
				__( 'Archive title', 'hosturia-builder' ),
				Tag::TYPE_TEXT,
				static fn( array $o ): string => self::archive_title( 'yes' === $o['prefix'] ),
				array(
					array(
						'id'      => 'prefix',
						'label'   => __( 'Show "Category:" and similar prefixes', 'hosturia-builder' ),
						'type'    => 'select',
						'options' => array(
							'no'  => __( 'No', 'hosturia-builder' ),
							'yes' => __( 'Yes', 'hosturia-builder' ),
						),
						'default' => 'no',
					),
				)
			),
			new DynamicTag( 'archive_description', 'archive', __( 'Archive description', 'hosturia-builder' ), Tag::TYPE_HTML, static fn(): string => (string) get_the_archive_description() ),
		);
	}

	/**
	 * Author tags: the author of the archive, or of the current post.
	 *
	 * @return DynamicTag[]
	 */
	private function author(): array {
		return array(
			new DynamicTag( 'author_name', 'author', __( 'Author name', 'hosturia-builder' ), Tag::TYPE_TEXT, static fn(): string => self::author_id() ? (string) get_the_author_meta( 'display_name', self::author_id() ) : '' ),
			new DynamicTag( 'author_bio', 'author', __( 'Author biography', 'hosturia-builder' ), Tag::TYPE_TEXT, static fn(): string => self::author_id() ? (string) get_the_author_meta( 'description', self::author_id() ) : '' ),
			new DynamicTag( 'author_url', 'author', __( 'Author posts link', 'hosturia-builder' ), Tag::TYPE_URL, static fn(): string => self::author_id() ? get_author_posts_url( self::author_id() ) : '' ),
			new DynamicTag(
				'author_avatar',
				'author',
				__( 'Author picture', 'hosturia-builder' ),
				Tag::TYPE_IMAGE,
				static function (): array {
					$url = self::author_id() ? (string) get_avatar_url( self::author_id(), array( 'size' => 256 ) ) : '';
					return '' === $url ? array() : array(
						'id'     => 0,
						'url'    => $url,
						'alt'    => (string) get_the_author_meta( 'display_name', self::author_id() ),
						'width'  => 256,
						'height' => 256,
					);
				}
			),
		);
	}

	/**
	 * Current user, search and custom field tags.
	 *
	 * @return DynamicTag[]
	 */
	private function other(): array {
		return array(
			new DynamicTag( 'user_name', 'user', __( 'Visitor name (logged in)', 'hosturia-builder' ), Tag::TYPE_TEXT, static fn(): string => is_user_logged_in() ? (string) wp_get_current_user()->display_name : '' ),
			new DynamicTag( 'search_query', 'search', __( 'Search words', 'hosturia-builder' ), Tag::TYPE_TEXT, static fn(): string => (string) get_search_query( false ) ),
			new DynamicTag(
				'search_count',
				'search',
				__( 'Number of results', 'hosturia-builder' ),
				Tag::TYPE_NUMBER,
				static function (): string {
					global $wp_query;
					return $wp_query instanceof \WP_Query ? (string) (int) $wp_query->found_posts : '';
				}
			),
			new DynamicTag(
				'post_meta',
				'fields',
				__( 'Custom field', 'hosturia-builder' ),
				Tag::TYPE_TEXT,
				static fn( array $o ): string => self::meta( (string) $o['key'] ),
				array(
					array(
						'id'      => 'key',
						'label'   => __( 'Field name (meta key)', 'hosturia-builder' ),
						'type'    => 'text',
						'default' => '',
					),
				)
			),
		);
	}

	/**
	 * The current post id, or 0.
	 */
	private static function post_id(): int {
		$post = get_post();

		return $post instanceof \WP_Post ? $post->ID : 0;
	}

	/**
	 * The author in context: the archive's author, else the post's author.
	 */
	private static function author_id(): int {
		if ( is_author() ) {
			return (int) get_queried_object_id();
		}

		return self::post_id() ? (int) get_post_field( 'post_author', self::post_id() ) : 0;
	}

	/**
	 * Image value of an attachment, or an empty array.
	 *
	 * @param int    $id   Attachment id.
	 * @param string $size Image size.
	 * @return array<string, mixed>
	 */
	private static function image( int $id, string $size ): array {
		$src = $id > 0 ? wp_get_attachment_image_src( $id, $size ) : false;
		if ( ! is_array( $src ) ) {
			return array();
		}

		return array(
			'id'     => $id,
			'url'    => (string) $src[0],
			'alt'    => (string) get_post_meta( $id, '_wp_attachment_image_alt', true ),
			'width'  => (int) $src[1],
			'height' => (int) $src[2],
		);
	}

	/**
	 * Text cut to a number of words (0 keeps everything).
	 *
	 * @param string $text  Text.
	 * @param int    $words Word limit.
	 */
	private static function words( string $text, int $words ): string {
		return $words > 0 ? wp_trim_words( $text, $words ) : $text;
	}

	/**
	 * Published or modified date of the current post.
	 *
	 * @param array<string, string> $options Options (which, format).
	 */
	private static function date( array $options ): string {
		if ( ! self::post_id() ) {
			return '';
		}
		$format = sanitize_text_field( $options['format'] ?? '' );

		return 'modified' === ( $options['which'] ?? '' )
			? (string) get_the_modified_date( $format, self::post_id() )
			: (string) get_the_date( $format, self::post_id() );
	}

	/**
	 * Term names of the current post.
	 *
	 * @param array<string, string> $options Options (taxonomy, separator).
	 */
	private static function terms( array $options ): string {
		$taxonomy = sanitize_key( $options['taxonomy'] ?? 'category' );
		if ( ! self::post_id() || ! taxonomy_exists( $taxonomy ) ) {
			return '';
		}
		$terms = get_the_terms( self::post_id(), $taxonomy );

		return is_array( $terms ) ? implode( (string) ( $options['separator'] ?? ', ' ), wp_list_pluck( $terms, 'name' ) ) : '';
	}

	/**
	 * Public taxonomies for the terms tag.
	 *
	 * @return array<string, string>
	 */
	private static function taxonomies(): array {
		$list = array();
		foreach ( get_taxonomies( array( 'public' => true ), 'objects' ) as $taxonomy ) {
			$list[ $taxonomy->name ] = (string) $taxonomy->labels->singular_name;
		}

		return $list;
	}

	/**
	 * Archive title, with or without WordPress's "Category:" style prefix.
	 *
	 * @param bool $prefix Keep the prefix.
	 */
	private static function archive_title( bool $prefix ): string {
		if ( $prefix ) {
			return wp_strip_all_tags( get_the_archive_title() );
		}

		add_filter( 'get_the_archive_title_prefix', '__return_empty_string' );
		$title = wp_strip_all_tags( get_the_archive_title() );
		remove_filter( 'get_the_archive_title_prefix', '__return_empty_string' );

		return $title;
	}

	/**
	 * A custom field of the current post (text only, never protected fields
	 * unless allowed).
	 *
	 * @param string $key Meta key.
	 */
	private static function meta( string $key ): string {
		$key = (string) preg_replace( '/[^A-Za-z0-9_\-]/', '', $key );
		// Password-protected posts keep their fields private, like their content.
		if ( '' === $key || ! self::post_id() || post_password_required( self::post_id() ) ) {
			return '';
		}

		/**
		 * Protected custom field keys that dynamic tags may read.
		 *
		 * @param string[] $keys Allowed keys (default none).
		 */
		$allowed = (array) apply_filters( 'hosturia_builder/dynamic/meta_allowlist', array() );
		if ( is_protected_meta( $key, 'post' ) && ! in_array( $key, $allowed, true ) ) {
			return '';
		}

		$value = get_post_meta( self::post_id(), $key, true );

		return is_scalar( $value ) ? (string) $value : '';
	}
}
