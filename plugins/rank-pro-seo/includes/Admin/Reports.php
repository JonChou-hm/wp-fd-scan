<?php
/**
 * SEO reports.
 *
 * @package RankProSEO
 */

namespace RankProSEO\Admin;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Content-driven image and link reports.
 */
final class Reports {
	/**
	 * Render image SEO report.
	 *
	 * @return void
	 */
	public static function image_seo(): void {
		$posts = self::recent_posts();
		echo '<div class="rank-pro-seo-panel"><table class="widefat striped"><thead><tr><th>' . esc_html__( 'Page', 'rank-pro-seo' ) . '</th><th>' . esc_html__( 'Images', 'rank-pro-seo' ) . '</th><th>' . esc_html__( 'Missing ALT', 'rank-pro-seo' ) . '</th><th>' . esc_html__( 'Action', 'rank-pro-seo' ) . '</th></tr></thead><tbody>';
		foreach ( $posts as $post ) {
			$total = preg_match_all( '/<img\b[^>]*>/i', $post->post_content, $images );
			$miss  = 0;
			foreach ( $images[0] ?? array() as $image ) {
				if ( ! preg_match( '/\salt=(["\'])[^"\']+\1/i', $image ) ) {
					$miss++;
				}
			}
			if ( $total > 0 ) {
				echo '<tr><td>' . esc_html( get_the_title( $post ) ) . '</td><td>' . esc_html( (string) $total ) . '</td><td>' . esc_html( (string) $miss ) . '</td><td><a class="button" href="' . esc_url( get_edit_post_link( $post->ID ) ) . '">' . esc_html__( 'Edit Images', 'rank-pro-seo' ) . '</a></td></tr>';
			}
		}
		echo '</tbody></table></div>';
	}

	/**
	 * Render link report.
	 *
	 * @return void
	 */
	public static function links(): void {
		$posts = self::recent_posts();
		echo '<div class="rank-pro-seo-panel"><table class="widefat striped"><thead><tr><th>' . esc_html__( 'Page', 'rank-pro-seo' ) . '</th><th>' . esc_html__( 'Internal Links', 'rank-pro-seo' ) . '</th><th>' . esc_html__( 'External Links', 'rank-pro-seo' ) . '</th><th>' . esc_html__( 'Status', 'rank-pro-seo' ) . '</th></tr></thead><tbody>';
		foreach ( $posts as $post ) {
			preg_match_all( '/<a\s[^>]*href=(["\'])(.*?)\1/i', $post->post_content, $matches );
			$internal = 0;
			$external = 0;
			foreach ( $matches[2] ?? array() as $url ) {
				if ( 0 === strpos( $url, home_url() ) || 0 === strpos( $url, '/' ) ) {
					$internal++;
				} else {
					$external++;
				}
			}
			$status = 0 === $internal ? __( 'Possible orphan or low-link page', 'rank-pro-seo' ) : __( 'Has internal links', 'rank-pro-seo' );
			echo '<tr><td><a href="' . esc_url( get_edit_post_link( $post->ID ) ) . '">' . esc_html( get_the_title( $post ) ) . '</a></td><td>' . esc_html( (string) $internal ) . '</td><td>' . esc_html( (string) $external ) . '</td><td>' . esc_html( $status ) . '</td></tr>';
		}
		echo '</tbody></table></div>';
	}

	/**
	 * Recent public posts.
	 *
	 * @return array<int,\WP_Post>
	 */
	private static function recent_posts(): array {
		return get_posts(
			array(
				'post_type'   => get_post_types( array( 'public' => true ), 'names' ),
				'post_status' => 'publish',
				'numberposts' => 100,
			)
		);
	}
}
