<?php
/**
 * llms.txt generator.
 *
 * @package RankProSEO
 */

namespace RankProSEO\Frontend;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Optional llms.txt endpoint.
 */
final class LLMS {
	/**
	 * Render llms.txt when enabled.
	 *
	 * @return void
	 */
	public static function maybe_render(): void {
		if ( ! get_query_var( 'rank_pro_seo_llms' ) || ! rank_pro_seo_is_module_enabled( 'indexing' ) ) {
			return;
		}

		header( 'Content-Type: text/plain; charset=' . get_bloginfo( 'charset' ) );
		echo '# ' . esc_html( get_bloginfo( 'name' ) ) . "\n\n";
		echo '> ' . esc_html( get_bloginfo( 'description' ) ) . "\n\n";
		echo "- Website: " . esc_url( home_url( '/' ) ) . "\n";
		echo "- Sitemap: " . esc_url( Sitemap::index_url() ) . "\n";
		exit;
	}

	/**
	 * Render IndexNow key verification file.
	 *
	 * @return void
	 */
	public static function maybe_render_indexnow_key(): void {
		if ( ! get_query_var( 'rank_pro_seo_indexnow_key' ) ) {
			return;
		}

		header( 'Content-Type: text/plain; charset=' . get_bloginfo( 'charset' ) );
		echo esc_html( (string) rank_pro_seo_get_option( 'indexnow_key', '' ) );
		exit;
	}
}
