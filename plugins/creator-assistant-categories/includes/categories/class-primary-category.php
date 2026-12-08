<?php
/**
 * The primary category of a post.
 *
 * @package CreatorAssistantCategories
 */

declare( strict_types=1 );

namespace CreatorAssistantCategories\Categories;

use CreatorAssistantCategories\Config;
use CreatorAssistantHub\Plugin;
use Throwable;
use WP_Term;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Stores and reads the primary category of a post, the topic category the
 * plugin chose for it, and makes the site use it.
 *
 * Design decisions (agreed with the user): there is one source of truth to
 * read. With Yoast SEO active the primary category is Yoast's, written through its own
 * API so the editor, the breadcrumbs and the structured data agree; Yoast has
 * no filter to replace it. Without Yoast the plugin keeps its own post meta.
 * The theme uses it in three ways: the link of the post (post_link_category),
 * the order of the categories on the site (get_the_categories) and an API for
 * theme developers (creator_assistant_categories_get_primary() and the REST
 * field primary_category). Other SEO plugins are out of scope.
 */
final class Primary_Category {

	public const REST_FIELD = 'primary_category';

	/**
	 * Registers the hooks.
	 *
	 * @return void
	 */
	public static function init(): void {
		add_filter( 'post_link_category', array( self::class, 'filter_post_link_category' ), 10, 3 );
		add_filter( 'get_the_categories', array( self::class, 'put_primary_first' ), 10, 2 );
		add_action( 'rest_api_init', array( self::class, 'register_rest_field' ) );
	}

	/**
	 * Whether Yoast SEO is the source of the primary category.
	 *
	 * @return bool
	 */
	public static function uses_yoast(): bool {
		return class_exists( 'WPSEO_Primary_Term' ) && function_exists( 'YoastSEO' );
	}

	/**
	 * The primary category of a post.
	 *
	 * @param int $post_id Post ID.
	 *
	 * @return int Term ID, 0 when the post has none or it is no longer one of its categories.
	 */
	public static function get( int $post_id ): int {
		if ( $post_id <= 0 ) {
			return 0;
		}

		if ( self::uses_yoast() ) {
			$term_id = (int) ( new \WPSEO_Primary_Term( 'category', $post_id ) )->get_primary_term();
		} else {
			$term_id = (int) get_post_meta( $post_id, Config::PRIMARY_META, true );
		}

		if ( $term_id <= 0 ) {
			return 0;
		}

		$terms = get_the_terms( $post_id, 'category' );

		return is_array( $terms ) && in_array( $term_id, array_map( 'intval', wp_list_pluck( $terms, 'term_id' ) ), true ) ? $term_id : 0;
	}

	/**
	 * Makes a category the primary one of a post.
	 *
	 * Never throws: the application of the categories must not stop halfway
	 * because Yoast's index could not be updated.
	 *
	 * @param int $post_id Post ID.
	 * @param int $term_id Term ID, one of the post's categories.
	 *
	 * @return void
	 */
	public static function set( int $post_id, int $term_id ): void {
		// Written also with Yoast active, though never read then: when Yoast is
		// deactivated the primary category is not lost.
		update_post_meta( $post_id, Config::PRIMARY_META, $term_id );

		if ( ! self::uses_yoast() ) {
			return;
		}

		try {
			( new \WPSEO_Primary_Term( 'category', $post_id ) )->set_primary_term( $term_id );

			// Yoast rebuilds its index by itself on save_post only, and the
			// plugin sets the primary category in cron and in the application.
			\YoastSEO()->classes->get( \Yoast\WP\SEO\Builders\Primary_Term_Builder::class )->build( $post_id );
		} catch ( Throwable $e ) {
			Plugin::log( '[creator-assistant-categories] Primary_Category::set: ' . $e->getMessage() );
		}
	}

	/**
	 * The primary category as a term, for themes. Needs no Yoast.
	 *
	 * @param mixed $post Post ID or object. Default the current post.
	 *
	 * @return WP_Term|null
	 */
	public static function get_term( $post = null ): ?WP_Term {
		$post = get_post( is_scalar( $post ) || is_object( $post ) ? $post : null );

		if ( null === $post ) {
			return null;
		}

		$term = get_term( self::get( $post->ID ), 'category' );

		return $term instanceof WP_Term ? $term : null;
	}

	/**
	 * Uses the primary category in the link of a post when the permalink has
	 * %category%: WordPress takes the category with the lowest ID. Handles
	 * post_link_category. With Yoast active its own filter does this.
	 *
	 * @param mixed $category   The category WordPress chose.
	 * @param mixed $categories All the categories of the post (unused).
	 * @param mixed $post       The post.
	 *
	 * @return mixed
	 */
	public static function filter_post_link_category( $category, $categories = null, $post = null ) {
		unset( $categories );

		if ( self::uses_yoast() || ! is_object( $category ) ) {
			return $category;
		}

		$post = get_post( is_scalar( $post ) || is_object( $post ) ? $post : null );

		if ( null === $post ) {
			return $category;
		}

		$primary = self::get( $post->ID );

		if ( $primary > 0 && (int) ( $category->term_id ?? 0 ) !== $primary ) {
			$term = get_term( $primary, 'category' );

			if ( $term instanceof WP_Term ) {
				return $term;
			}
		}

		return $category;
	}

	/**
	 * Puts the primary category first in the categories of a post on the site.
	 * Handles get_the_categories. Nothing is removed, and the administration
	 * keeps WordPress's order.
	 *
	 * @param mixed $categories The categories of the post.
	 * @param mixed $post_id    The post ID, or false for the current post.
	 *
	 * @return mixed
	 */
	public static function put_primary_first( $categories, $post_id = false ) {
		if ( is_admin() || ! is_array( $categories ) || count( $categories ) < 2 ) {
			return $categories;
		}

		$post = get_post( is_numeric( $post_id ) ? (int) $post_id : null );

		if ( null === $post ) {
			return $categories;
		}

		$primary = self::get( $post->ID );

		foreach ( $categories as $index => $category ) {
			if ( is_object( $category ) && (int) ( $category->term_id ?? 0 ) === $primary && $primary > 0 ) {
				unset( $categories[ $index ] );

				return array_merge( array( $category ), array_values( $categories ) );
			}
		}

		return $categories;
	}

	/**
	 * Adds the primary_category field (a term ID, or null) to the REST
	 * representation of the posts the plugin categorizes. Handles
	 * rest_api_init.
	 *
	 * @return void
	 */
	public static function register_rest_field(): void {
		$types = Config::category_post_types();

		if ( array() === $types ) {
			return;
		}

		register_rest_field(
			$types,
			self::REST_FIELD,
			array(
				'get_callback' => static function ( $post ): ?int {
					$term_id = self::get( is_array( $post ) ? (int) ( $post['id'] ?? 0 ) : 0 );

					return $term_id > 0 ? $term_id : null;
				},
				'schema'       => array(
					'description' => __( 'The ID of the primary category of the post, or null.', 'creator-assistant-categories' ),
					'type'        => array( 'integer', 'null' ),
					'context'     => array( 'view', 'edit' ),
					'readonly'    => true,
				),
			)
		);
	}
}
