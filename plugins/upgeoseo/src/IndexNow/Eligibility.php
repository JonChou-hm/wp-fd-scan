<?php
/**
 * What may be submitted to IndexNow.
 *
 * @package UPGeoSEO
 */

namespace UPGeoSEO\IndexNow;

use UPGeoSEO\Settings;
use WP_Post;

defined( 'ABSPATH' ) || exit;

/**
 * The opt-in, the site's visibility, the enabled post types and every per-post exclusion.
 */
final class Eligibility {

	/**
	 * Whether IndexNow may send anything at all: the site owner turned it on, and the site does not ask search
	 * engines to stay away ("Discourage search engines from indexing this site").
	 */
	public static function enabled(): bool {
		return Settings::get()['indexnow_enabled'] && '1' === (string) get_option( 'blog_public', '1' );
	}

	/**
	 * Public post types that are submitted: the ones chosen in the settings, or every public type but attachments.
	 *
	 * @return string[]
	 */
	public static function post_types(): array {
		$public = array_values( array_diff( get_post_types( array( 'public' => true ) ), array( 'attachment' ) ) );
		$chosen = Settings::get()['post_types'];
		return $chosen ? array_values( array_intersect( $public, $chosen ) ) : $public;
	}

	/**
	 * Whether a post should be submitted for its own sake: published, no password, an enabled post type and not
	 * marked noindex by an SEO plugin. The filter upgeoseo_indexnow_should_submit_post has the final say.
	 *
	 * @param WP_Post $post The post.
	 */
	public static function post_is_indexable( WP_Post $post ): bool {
		$indexable = 'publish' === $post->post_status
			&& '' === $post->post_password
			&& in_array( $post->post_type, self::post_types(), true )
			&& ! self::seo_noindex( $post );
		return (bool) apply_filters( 'upgeoseo_indexnow_should_submit_post', $indexable, $post );
	}

	/**
	 * Whether Yoast SEO, Rank Math, SEOPress or All in One SEO marks the post noindex.
	 *
	 * @param WP_Post $post The post.
	 */
	public static function seo_noindex( WP_Post $post ): bool {
		if ( '1' === (string) get_post_meta( $post->ID, '_yoast_wpseo_meta-robots-noindex', true ) ) {
			return true;
		}
		$rank_math = get_post_meta( $post->ID, 'rank_math_robots', true );
		if ( is_array( $rank_math ) && in_array( 'noindex', $rank_math, true ) ) {
			return true;
		}
		if ( 'yes' === get_post_meta( $post->ID, '_seopress_robots_index', true ) ) {
			return true;
		}
		return self::aioseo_noindex( $post );
	}

	/**
	 * All in One SEO keeps its robots settings in its own table; ask its API when the plugin is active.
	 *
	 * @param WP_Post $post The post.
	 */
	private static function aioseo_noindex( WP_Post $post ): bool {
		if ( ! function_exists( 'aioseo' ) ) {
			return false;
		}
		try {
			$meta = aioseo()->meta->metaData->getMetaData( $post );
			return is_object( $meta ) && empty( $meta->robots_default ) && ! empty( $meta->robots_noindex );
		} catch ( \Throwable $e ) {
			return false;
		}
	}
}
