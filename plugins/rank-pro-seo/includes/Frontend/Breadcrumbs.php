<?php
/**
 * Breadcrumbs.
 *
 * @package RankProSEO
 */

namespace RankProSEO\Frontend;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Breadcrumb renderer.
 */
final class Breadcrumbs {
	/**
	 * Get items.
	 *
	 * @return array<int,array<string,string>>
	 */
	public static function items(): array {
		$items = array(
			array( 'name' => __( 'Home', 'rank-pro-seo' ), 'url' => home_url( '/' ) ),
		);

		if ( is_singular() ) {
			$post = get_post();
			if ( $post instanceof \WP_Post ) {
				$items[] = array( 'name' => get_the_title( $post ), 'url' => get_permalink( $post ) );
			}
		} elseif ( is_archive() ) {
			$items[] = array( 'name' => wp_strip_all_tags( get_the_archive_title() ), 'url' => '' );
		}

		return apply_filters( 'rank_pro_seo_breadcrumbs', $items );
	}

	/**
	 * Render HTML.
	 *
	 * @return string
	 */
	public static function render(): string {
		$html = '<nav class="rank-pro-seo-breadcrumbs" aria-label="' . esc_attr__( 'Breadcrumbs', 'rank-pro-seo' ) . '">';
		foreach ( self::items() as $index => $item ) {
			if ( $index > 0 ) {
				$html .= ' <span aria-hidden="true">/</span> ';
			}
			$html .= empty( $item['url'] ) ? esc_html( $item['name'] ) : '<a href="' . esc_url( $item['url'] ) . '">' . esc_html( $item['name'] ) . '</a>';
		}
		$html .= '</nav>';
		return $html;
	}

	/**
	 * Breadcrumb schema.
	 *
	 * @return array<string,mixed>
	 */
	public static function schema(): array {
		$list = array();
		foreach ( self::items() as $index => $item ) {
			$list[] = array(
				'@type'    => 'ListItem',
				'position' => $index + 1,
				'name'     => $item['name'],
				'item'     => $item['url'] ?: home_url( add_query_arg( array(), $GLOBALS['wp']->request ?? '' ) ),
			);
		}
		return array(
			'@type'           => 'BreadcrumbList',
			'itemListElement' => $list,
		);
	}
}
