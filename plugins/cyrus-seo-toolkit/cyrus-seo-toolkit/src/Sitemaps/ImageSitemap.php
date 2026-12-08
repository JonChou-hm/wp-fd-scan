<?php
/**
 * Adds the image:image sitemap extension.
 *
 * @package Seooptimierung\Toolkit
 */

declare(strict_types=1);

namespace Seooptimierung\Toolkit\Sitemaps;

use Seooptimierung\Toolkit\Support\ContentRenderer;
use Seooptimierung\Toolkit\Support\Paths;
use Seooptimierung\Toolkit\Support\Url;
use WP_Post;

/**
 * Resolves image:image entries for a post's featured image and any images
 * embedded in its content.
 */
final class ImageSitemap {

	/**
	 * Resolves the image URLs to list for a post's sitemap entry.
	 *
	 * @param int $post_id Post ID.
	 * @return string[]
	 */
	public function images_for( int $post_id ): array {
		$images = array();

		if ( has_post_thumbnail( $post_id ) ) {
			$src = wp_get_attachment_image_src( (int) get_post_thumbnail_id( $post_id ), 'full' );
			if ( is_array( $src ) ) {
				$images[] = (string) $src[0];
			}
		}

		// Sitemap pages are cached (see Sitemaps\Router), so rendering the
		// content this way runs at most once per post per cache window,
		// not on every request. Builder-made pages (Divi, WPBakery, etc.)
		// store shortcodes/block markup in post_content rather than
		// literal <img> tags — reading raw post_content would miss them.
		$post = get_post( $post_id );
		if ( $post instanceof WP_Post && '' !== $post->post_content ) {
			$permalink = (string) get_permalink( $post_id );
			foreach ( self::extract_image_urls( ContentRenderer::render( $post ) ) as $found ) {
				// The sitemap protocol requires absolute URLs: a path written as
				// "/assets/a.webp" or "img/a.webp" in the markup is resolved
				// against the page it appears on.
				$images[] = Url::absolute( $found, '' !== $permalink ? $permalink : home_url( '/' ) );
			}
		}

		$images = array_values( array_unique( array_filter( $images ) ) );

		// A theme or plugin may rewrite such a path only while it prints the
		// page, so the literal value in the stored content points at a file
		// that doesn't exist on this server. Listing it would hand search
		// engines an image URL that answers 404 — leave those out.
		$images = array_values( array_filter( $images, array( $this, 'is_listable' ) ) );

		/**
		 * Filters the image URLs listed for a post in the image sitemap.
		 *
		 * @param string[] $images  Absolute image URLs.
		 * @param int      $post_id Post ID.
		 */
		// phpcs:ignore WordPress.NamingConventions.ValidHookName.UseUnderscores -- namespaced public extension point, documented for third-party developers.
		return array_values( array_unique( array_filter( array_map( 'strval', (array) apply_filters( 'seooptimierung/sitemap/images', $images, $post_id ) ) ) ) );
	}

	/**
	 * Whether an image URL may be listed. Images on other hosts are
	 * taken as-is; an image on this site must exist as a file in one of the
	 * folders WordPress serves files from (uploads, theme, plugin assets all do).
	 *
	 * @param string $url Absolute image URL.
	 */
	private function is_listable( string $url ): bool {
		$host = strtolower( (string) wp_parse_url( $url, PHP_URL_HOST ) );
		if ( '' === $host || strtolower( (string) wp_parse_url( home_url( '/' ), PHP_URL_HOST ) ) !== $host ) {
			return true;
		}

		// The file has to exist in one of the folders WordPress serves files from (uploads, content, plugins, themes, the site folder).
		return '' !== Paths::file_for_url( $url );
	}

	/**
	 * Extracts the image URL of every <img> tag in a block of HTML: its
	 * src, or — when the src is only a lazy-loading placeholder (a data:
	 * URI or empty) — the real URL from data-src / data-lazy-src /
	 * data-original. Pure string logic, independent of WordPress, for
	 * easy unit testing. URLs are returned as written (possibly
	 * relative); resolve them with Support\Url::absolute().
	 *
	 * @param string $html HTML content to scan.
	 * @return string[]
	 */
	public static function extract_image_urls( string $html ): array {
		if ( ! preg_match_all( '/<img\b[^>]*>/i', $html, $tags ) ) {
			return array();
		}

		$urls = array();

		foreach ( $tags[0] as $tag ) {
			$candidate = '';
			foreach ( array( 'src', 'data-src', 'data-lazy-src', 'data-original' ) as $attr ) {
				if ( preg_match( '/(?<![\w-])' . preg_quote( $attr, '/' ) . '\s*=\s*(?:"([^"]*)"|\'([^\']*)\')/i', $tag, $m ) ) {
					$value = '' !== $m[1] ? $m[1] : ( $m[2] ?? '' );
					if ( '' !== trim( $value ) && 0 !== stripos( trim( $value ), 'data:' ) ) {
						$candidate = $value;
						break;
					}
				}
			}

			if ( '' !== $candidate ) {
				$urls[] = $candidate;
			}
		}

		return $urls;
	}
}
