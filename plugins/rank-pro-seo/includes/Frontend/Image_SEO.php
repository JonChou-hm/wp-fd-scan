<?php
/**
 * Frontend Image SEO optimizer.
 *
 * @package RankProSEO
 */

namespace RankProSEO\Frontend;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Injects dynamic alt and title attributes on frontend content images.
 */
final class Image_SEO {
	/**
	 * Hook into frontend filters.
	 *
	 * @return void
	 */
	public static function hooks(): void {
		if ( ! rank_pro_seo_is_module_enabled( 'image-seo' ) ) {
			return;
		}

		add_filter( 'the_content', array( self::class, 'filter_content_images' ), 20 );
		add_filter( 'post_thumbnail_html', array( self::class, 'filter_thumbnail_image' ), 20, 5 );
	}

	/**
	 * Filter images in post content.
	 *
	 * @param string $content HTML content.
	 * @return string
	 */
	public static function filter_content_images( string $content ): string {
		if ( empty( $content ) || ! is_singular() || is_feed() ) {
			return $content;
		}

		$post = get_post();
		if ( ! $post instanceof \WP_Post ) {
			return $content;
		}

		$auto_alt       = (bool) rank_pro_seo_get_option( 'image_seo_auto_alt', 1 );
		$alt_template   = (string) rank_pro_seo_get_option( 'image_seo_alt_template', '%title% - %sitename%' );
		$auto_title     = (bool) rank_pro_seo_get_option( 'image_seo_auto_title', 1 );
		$title_template = (string) rank_pro_seo_get_option( 'image_seo_title_template', '%title%' );

		if ( ! $auto_alt && ! $auto_title ) {
			return $content;
		}

		return (string) preg_replace_callback(
			'/<img([^>]+)>/i',
			static function ( array $matches ) use ( $post, $auto_alt, $alt_template, $auto_title, $title_template ): string {
				$img_tag = $matches[0];
				$attrs   = $matches[1];

				// Extract src for filename fallback.
				$filename = '';
				if ( preg_match( '/src=["\']([^"\']+)["\']/i', $attrs, $src_match ) ) {
					$filename = pathinfo( wp_parse_url( $src_match[1], PHP_URL_PATH ) ?: '', PATHINFO_FILENAME );
					$filename = trim( str_replace( array( '-', '_' ), ' ', $filename ) );
				}

				$vars = array(
					'%filename%' => $filename,
				);

				// Process ALT attribute if missing or empty.
				if ( $auto_alt ) {
					$has_alt = preg_match( '/alt=["\'](.*?)["\']/i', $attrs, $alt_match );
					if ( ! $has_alt || '' === trim( $alt_match[1] ) ) {
						$alt_text = rank_pro_seo_replace_vars( $alt_template, $post );
						$alt_text = esc_attr( trim( strtr( $alt_text, $vars ) ) );
						if ( $has_alt ) {
							$attrs = preg_replace( '/alt=["\'].*?["\']/i', 'alt="' . $alt_text . '"', $attrs );
						} else {
							$attrs .= ' alt="' . $alt_text . '"';
						}
					}
				}

				// Process Title attribute if missing or empty.
				if ( $auto_title ) {
					$has_title = preg_match( '/title=["\'](.*?)["\']/i', $attrs, $title_match );
					if ( ! $has_title || '' === trim( $title_match[1] ) ) {
						$title_text = rank_pro_seo_replace_vars( $title_template, $post );
						$title_text = esc_attr( trim( strtr( $title_text, $vars ) ) );
						if ( $has_title ) {
							$attrs = preg_replace( '/title=["\'].*?["\']/i', 'title="' . $title_text . '"', $attrs );
						} else {
							$attrs .= ' title="' . $title_text . '"';
						}
					}
				}

				return '<img' . $attrs . '>';
			},
			$content
		);
	}

	/**
	 * Filter featured image thumbnail.
	 *
	 * @param string       $html              The post thumbnail HTML.
	 * @param int          $post_id           The post ID.
	 * @param int          $post_thumbnail_id The post thumbnail ID.
	 * @param string|array $size              The post thumbnail size.
	 * @param string|array $attr              Query string of attributes.
	 * @return string
	 */
	public static function filter_thumbnail_image( string $html, int $post_id, $post_thumbnail_id, $size, $attr ): string {
		if ( empty( $html ) || ! (bool) rank_pro_seo_get_option( 'image_seo_auto_alt', 1 ) ) {
			return $html;
		}

		$post = get_post( $post_id );
		if ( ! $post instanceof \WP_Post ) {
			return $html;
		}

		if ( preg_match( '/alt=["\']\s*["\']/i', $html ) || ! preg_match( '/alt=/i', $html ) ) {
			$alt_template = (string) rank_pro_seo_get_option( 'image_seo_alt_template', '%title% - %sitename%' );
			$alt_text     = esc_attr( rank_pro_seo_replace_vars( $alt_template, $post ) );
			if ( preg_match( '/alt=["\'].*?["\']/i', $html ) ) {
				$html = preg_replace( '/alt=["\'].*?["\']/i', 'alt="' . $alt_text . '"', $html );
			} else {
				$html = preg_replace( '/<img/i', '<img alt="' . $alt_text . '"', $html );
			}
		}

		return $html;
	}
}
