<?php
/**
 * Default Featured Image behavior.
 *
 * @package WordTenance\AllInOneUtilities
 */

namespace WordTenance\AllInOneUtilities\Modules\FeaturedImage;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Injects the configured fallback image as `_thumbnail_id` (in the object
 * cache only, never persisted to postmeta) for supported post types that
 * have no real featured image, and marks the resulting markup so themes
 * can style it distinctly if desired.
 */
final class Feature {

	/**
	 * Hook everything.
	 *
	 * @return void
	 */
	public function register(): void {
		add_filter( 'get_post_metadata', array( $this, 'inject_thumbnail_id' ), 10, 3 );
		add_filter( 'post_thumbnail_html', array( $this, 'render_thumbnail_html' ), 20, 5 );
	}

	/**
	 * The configured fallback attachment id.
	 *
	 * @return int
	 */
	private function image_id(): int {
		return absint( aiou_get_setting( 'media', 'default_featured_image', 'image_id', 0 ) );
	}

	/**
	 * The post types the fallback applies to.
	 *
	 * @return string[]
	 */
	private function supported_post_types(): array {
		$types = aiou_get_setting( 'media', 'default_featured_image', 'post_types', array() );
		return is_array( $types ) ? $types : array();
	}

	/**
	 * Fill in `_thumbnail_id` from the object cache when a supported post
	 * has none, so `has_post_thumbnail()` / `get_post_thumbnail_id()` see
	 * the fallback without ever writing it to the database.
	 *
	 * @param mixed  $value     Short-circuit value (must stay null/unused to not affect other meta reads).
	 * @param int    $object_id Object ID.
	 * @param string $meta_key  Meta key being requested.
	 * @return mixed
	 */
	public function inject_thumbnail_id( $value, int $object_id, string $meta_key ) {

		if ( is_admin() && ( ! defined( 'DOING_AJAX' ) || ! DOING_AJAX ) ) {
			return $value;
		}

		if ( '' !== $meta_key && '_thumbnail_id' !== $meta_key ) {
			return $value;
		}

		$image_id = $this->image_id();

		if ( ! $image_id ) {
			return $value;
		}

		$post_type = get_post_type( $object_id );

		if ( false === $post_type || ! in_array( $post_type, $this->supported_post_types(), true ) ) {
			return $value;
		}

		$cache = wp_cache_get( $object_id, 'post_meta' );

		if ( ! $cache ) {
			$cache = update_meta_cache( 'post', array( $object_id ) );
			$cache = $cache[ $object_id ] ?? array();
		}

		if ( ! empty( $cache['_thumbnail_id'][0] ) ) {
			return $value;
		}

		/**
		 * Filters the fallback attachment id used for a given post.
		 *
		 * @since 2.0.0
		 */
		$cache['_thumbnail_id'][0] = (string) apply_filters( 'aiou_featured_image_fallback_id', $image_id, $object_id );
		wp_cache_set( $object_id, $cache, 'post_meta' );

		return $value;
	}

	/**
	 * Render the fallback image's HTML with a distinguishing CSS class.
	 *
	 * @param string       $html              Existing HTML (already generated for the fallback thumbnail id).
	 * @param int          $post_id           Post ID.
	 * @param int          $post_thumbnail_id Thumbnail attachment ID being rendered.
	 * @param string|int[] $size              Requested image size.
	 * @param string|array $attr              Query string or array of attributes.
	 * @return string
	 */
	public function render_thumbnail_html( string $html, int $post_id, int $post_thumbnail_id, $size, $attr ): string {

		$image_id = $this->image_id();

		if ( ! $image_id || $image_id !== $post_thumbnail_id ) {
			return $html;
		}

		if ( is_string( $attr ) ) {
			wp_parse_str( $attr, $attr );
		}

		$attr          = (array) $attr;
		$attr['class'] = trim( ( $attr['class'] ?? '' ) . ' aiou-default-featured-image' );

		$html = wp_get_attachment_image( $image_id, $size, false, $attr );

		/**
		 * Filters the fallback featured image HTML.
		 *
		 * @since 2.0.0
		 */
		return apply_filters( 'aiou_featured_image_html', $html, $post_id, $image_id, $size, $attr );
	}
}
