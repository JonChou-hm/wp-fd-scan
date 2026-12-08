<?php
/**
 * Frontend coordinator.
 *
 * @package RankProSEO
 */

namespace RankProSEO\Frontend;

use RankProSEO\Admin\IndexNow;
use RankProSEO\Integrations\WooCommerce;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Registers frontend SEO behavior.
 */
final class Frontend {
	/**
	 * Hook frontend services.
	 *
	 * @return void
	 */
	public function hooks(): void {
		add_action( 'template_redirect', array( Redirects::class, 'maybe_redirect' ), 0 );
		add_action( 'template_redirect', array( Sitemap::class, 'maybe_render' ), 1 );
		add_action( 'template_redirect', array( LLMS::class, 'maybe_render' ), 1 );
		add_action( 'template_redirect', array( LLMS::class, 'maybe_render_indexnow_key' ), 1 );
		add_action( 'template_redirect', array( Monitor_404::class, 'log' ), 99 );
		add_action( 'wp_enqueue_scripts', array( Meta::class, 'enqueue_scripts' ) );
		add_action( 'wp_head', array( Meta::class, 'output' ), 1 );
		add_action( 'wp_head', array( Schema::class, 'output' ), 20 );
		add_filter( 'pre_get_document_title', array( Meta::class, 'document_title' ), 20 );
		add_filter( 'robots_txt', array( Robots::class, 'filter' ), 10, 2 );
		add_filter( 'the_content_feed', array( RSS::class, 'content' ) );
		add_filter( 'the_excerpt_rss', array( RSS::class, 'excerpt' ) );
		add_shortcode( 'rank_pro_seo_sitemap', array( Sitemap::class, 'html_shortcode' ) );
		add_action( 'save_post', array( $this, 'submit_changed_post' ), 30, 3 );
		WooCommerce::hooks();
		Image_SEO::hooks();
	}

	/**
	 * Submit changed public URLs to IndexNow.
	 *
	 * @param int      $post_id Post ID.
	 * @param \WP_Post $post    Post.
	 * @param bool     $update  Update flag.
	 * @return void
	 */
	public function submit_changed_post( int $post_id, \WP_Post $post, bool $update ): void {
		if ( ! $update || 'publish' !== $post->post_status || wp_is_post_revision( $post_id ) || ! rank_pro_seo_is_module_enabled( 'indexing' ) || ! rank_pro_seo_get_option( 'indexnow_auto_submit', 0 ) ) {
			return;
		}
		IndexNow::submit_url( get_permalink( $post_id ) );
	}
}
