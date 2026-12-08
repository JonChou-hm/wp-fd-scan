<?php
/**
 * RSS SEO enhancements.
 *
 * @package RankProSEO
 */

namespace RankProSEO\Frontend;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Adds optional RSS attribution and source links.
 */
final class RSS {
	/**
	 * Filter feed content.
	 *
	 * @param string $content Feed content.
	 * @return string
	 */
	public static function content( string $content ): string {
		return self::decorate( $content );
	}

	/**
	 * Filter RSS excerpt.
	 *
	 * @param string $content Feed excerpt.
	 * @return string
	 */
	public static function excerpt( string $content ): string {
		return self::decorate( $content );
	}

	/**
	 * Decorate feed output.
	 *
	 * @param string $content Content.
	 * @return string
	 */
	private static function decorate( string $content ): string {
		$source = '<a href="' . esc_url( get_permalink() ) . '">' . esc_html( get_the_title() ) . '</a>';
		$before = str_replace( '%source_link%', $source, (string) rank_pro_seo_get_option( 'rss_before', '' ) );
		$after  = str_replace( '%source_link%', $source, (string) rank_pro_seo_get_option( 'rss_after', '' ) );

		if ( rank_pro_seo_get_option( 'rss_canonical', 1 ) ) {
			$after .= '<p><a href="' . esc_url( get_permalink() ) . '">' . esc_html__( 'Canonical source', 'rank-pro-seo' ) . '</a></p>';
		}

		return wp_kses_post( wpautop( $before ) . $content . wpautop( $after ) );
	}
}
