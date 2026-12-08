<?php
/**
 * SEO columns.
 *
 * @package RankProSEO
 */

namespace RankProSEO\Admin;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Adds post-list SEO columns.
 */
final class Columns {
	/**
	 * Register columns.
	 *
	 * @param array<string,string> $columns Columns.
	 * @return array<string,string>
	 */
	public static function columns( array $columns ): array {
		$columns['rank_pro_seo_score']   = __( 'SEO Score', 'rank-pro-seo' );
		$columns['rank_pro_seo_keyword'] = __( 'Focus Keyword', 'rank-pro-seo' );
		$columns['rank_pro_seo_index']   = __( 'Index Status', 'rank-pro-seo' );
		return $columns;
	}

	/**
	 * Render column.
	 *
	 * @param string $column  Column.
	 * @param int    $post_id Post ID.
	 * @return void
	 */
	public static function render( string $column, int $post_id ): void {
		if ( 'rank_pro_seo_score' === $column ) {
			$score = (int) get_post_meta( $post_id, '_rank_pro_seo_score', true );
			echo esc_html( $score ? $score . '/100' : '-' );
		}
		if ( 'rank_pro_seo_keyword' === $column ) {
			$keywords = (array) get_post_meta( $post_id, '_rank_pro_seo_keywords', true );
			echo esc_html( $keywords[0] ?? '-' );
		}
		if ( 'rank_pro_seo_index' === $column ) {
			$robots = (array) get_post_meta( $post_id, '_rank_pro_seo_robots', true );
			echo esc_html( in_array( 'noindex', $robots, true ) ? __( 'Noindex', 'rank-pro-seo' ) : __( 'Index', 'rank-pro-seo' ) );
		}
	}
}
