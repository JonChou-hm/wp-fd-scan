<?php
/**
 * Output-time filters for content written by apply-fix endpoints.
 *
 * Handles:
 *   - Image alt overrides (improve_alt) via wp_get_attachment_image_attributes
 *   - HTML breadcrumb display (add_breadcrumb) via shortcode + optional auto-display
 *     (auto-display is OPT-IN per WP.org guidelines on not surprising users)
 *
 * @package Amplest_Autopilot
 * @since 1.4.0
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Content filters handler.
 */
class Amplest_Content_Filters {

	/**
	 * Register all output-time filters.
	 */
	public function __construct() {
		if ( is_admin() ) {
			return;
		}

		// improve_alt: override <img alt=""> at attachment image rendering time.
		add_filter( 'wp_get_attachment_image_attributes', array( $this, 'override_attachment_alt' ), 10, 2 );

		// Also catch images already rendered into post_content (block editor blocks etc.).
		add_filter( 'the_content', array( $this, 'override_content_image_alt' ), 99 );

		// add_breadcrumb: shortcode for explicit user placement (always available).
		add_shortcode( 'amplest_breadcrumb', array( $this, 'render_breadcrumb_shortcode' ) );
	}

	/**
	 * いま表示しているページに適用した alt の上書き。
	 *
	 * 個別ページは投稿メタ、トップ（ブログ一覧）・アーカイブは
	 * Amplest_Page_Overrides に入っている。
	 *
	 * @return array
	 */
	private function current_overrides() {
		if ( is_singular() ) {
			$post_id = get_queried_object_id();
			$value   = $post_id ? get_post_meta( $post_id, '_amplest_alt_overrides', true ) : '';
		} else {
			$value = class_exists( 'Amplest_Page_Overrides' )
				? Amplest_Page_Overrides::current( '_amplest_alt_overrides' )
				: '';
		}
		return is_array( $value ) ? $value : array();
	}

	/**
	 * Filter callback for wp_get_attachment_image_attributes.
	 *
	 * If the current post has an _amplest_alt_overrides entry matching this
	 * attachment, override its alt text without touching the attachment's
	 * own metadata (so rollback is just deleting the post meta).
	 *
	 * @param array        $attr       Image attributes.
	 * @param WP_Post|null $attachment Attachment post object.
	 * @return array
	 */
	public function override_attachment_alt( $attr, $attachment ) {
		if ( ! $attachment ) {
			return $attr;
		}

		$overrides = $this->current_overrides();
		if ( ! is_array( $overrides ) || empty( $overrides ) ) {
			return $attr;
		}

		foreach ( $overrides as $entry ) {
			if ( ! is_array( $entry ) || empty( $entry['alt'] ) ) {
				continue;
			}
			if ( isset( $entry['attachment_id'] ) && (int) $entry['attachment_id'] === (int) $attachment->ID ) {
				$attr['alt'] = $entry['alt'];
				return $attr;
			}
			if ( ! empty( $entry['image_url'] ) && isset( $attr['src'] ) && $entry['image_url'] === $attr['src'] ) {
				$attr['alt'] = $entry['alt'];
				return $attr;
			}
		}

		return $attr;
	}

	/**
	 * Filter callback for the_content: rewrite <img alt=""> for URL-keyed overrides.
	 *
	 * Some images in post_content are not rendered via wp_get_attachment_image()
	 * (e.g. external images, hand-written HTML). For those we match by image_url
	 * in the override map.
	 *
	 * @param string $content Post content.
	 * @return string
	 */
	public function override_content_image_alt( $content ) {
		if ( empty( $content ) || strpos( $content, '<img' ) === false ) {
			return $content;
		}

		$overrides = $this->current_overrides();
		if ( ! is_array( $overrides ) || empty( $overrides ) ) {
			return $content;
		}

		// Build URL → alt map (skip attachment_id-based entries; those are handled by override_attachment_alt).
		$url_map = array();
		foreach ( $overrides as $entry ) {
			if ( ! is_array( $entry ) || empty( $entry['alt'] ) || empty( $entry['image_url'] ) ) {
				continue;
			}
			$url_map[ $entry['image_url'] ] = $entry['alt'];
		}
		if ( empty( $url_map ) ) {
			return $content;
		}

		// Lightweight regex-based rewriter. Avoids full DOM parsing for performance.
		$content = preg_replace_callback(
			'/<img\b([^>]*?)\bsrc=("|\')([^"\']+)("|\')([^>]*)>/i',
			function( $m ) use ( $url_map ) {
				$src = $m[3];
				if ( ! isset( $url_map[ $src ] ) ) {
					return $m[0];
				}
				$new_alt = $url_map[ $src ];
				$tag = $m[0];
				// Replace existing alt="..." if present, else inject before the closing >.
				if ( preg_match( '/\balt=("|\')([^"\']*)("|\')/i', $tag ) ) {
					$tag = preg_replace( '/\balt=("|\')([^"\']*)("|\')/i', 'alt="' . esc_attr( $new_alt ) . '"', $tag );
				} else {
					$tag = preg_replace( '/<img\b/i', '<img alt="' . esc_attr( $new_alt ) . '"', $tag );
				}
				return $tag;
			},
			$content
		);

		return $content;
	}

	/**
	 * Shortcode handler for [amplest_breadcrumb].
	 *
	 * Renders an HTML breadcrumb trail for the current singular page,
	 * mirroring the BreadcrumbList JSON-LD already output by class-structured-data.php.
	 *
	 * Only renders if either:
	 *   - The current post has _amplest_breadcrumb_enabled=1 (set by apply-fix), OR
	 *   - The site-wide setting `amplest_enable_html_breadcrumb` is on, OR
	 *   - The shortcode is invoked explicitly (always renders when invoked).
	 *
	 * Since this is a shortcode, the third condition is the natural state when
	 * the user adds [amplest_breadcrumb] to a page or template — no auto-injection.
	 *
	 * @param array $atts Shortcode attributes (unused).
	 * @return string HTML output.
	 */
	public function render_breadcrumb_shortcode( $atts = array() ) {
		if ( ! is_singular() ) {
			return '';
		}

		$items = $this->build_breadcrumb_items();
		if ( empty( $items ) ) {
			return '';
		}

		$html = '<nav class="amplest-breadcrumb" aria-label="' . esc_attr__( 'Breadcrumb', 'amplest-autopilot' ) . '"><ol>';
		$total = count( $items );
		foreach ( $items as $i => $item ) {
			$is_last = ( $i === $total - 1 );
			$html .= '<li>';
			if ( ! $is_last && ! empty( $item['url'] ) ) {
				$html .= '<a href="' . esc_url( $item['url'] ) . '">' . esc_html( $item['name'] ) . '</a>';
			} else {
				$html .= '<span aria-current="page">' . esc_html( $item['name'] ) . '</span>';
			}
			$html .= '</li>';
		}
		$html .= '</ol></nav>';

		return $html;
	}

	/**
	 * Build breadcrumb items array (Home → ancestors / category → current).
	 *
	 * @return array Array of [ 'name' => string, 'url' => string|null ].
	 */
	private function build_breadcrumb_items() {
		$items = array(
			array(
				'name' => get_bloginfo( 'name' ),
				'url'  => home_url( '/' ),
			),
		);

		if ( is_singular( 'post' ) ) {
			$categories = get_the_category();
			if ( ! empty( $categories ) ) {
				$category = $categories[0];
				$items[]  = array(
					'name' => $category->name,
					'url'  => get_category_link( $category->term_id ),
				);
			}
			$items[] = array(
				'name' => get_the_title(),
				'url'  => null,
			);
		} elseif ( is_page() ) {
			global $post;
			$ancestors = array_reverse( get_post_ancestors( $post ) );
			foreach ( $ancestors as $ancestor_id ) {
				$items[] = array(
					'name' => get_the_title( $ancestor_id ),
					'url'  => get_permalink( $ancestor_id ),
				);
			}
			$items[] = array(
				'name' => get_the_title(),
				'url'  => null,
			);
		}

		return $items;
	}
}
