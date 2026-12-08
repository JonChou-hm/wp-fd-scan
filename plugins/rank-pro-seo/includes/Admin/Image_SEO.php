<?php
/**
 * Image SEO admin controller.
 *
 * @package RankProSEO
 */

namespace RankProSEO\Admin;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Handles image SEO settings and reports.
 */
final class Image_SEO {
	/**
	 * Save Image SEO settings.
	 *
	 * @return void
	 */
	public static function handle_save(): void {
		if ( empty( $_POST['rank_pro_seo_action'] ) || 'image_seo' !== $_POST['rank_pro_seo_action'] ) {
			return;
		}

		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You do not have permission to manage image SEO settings.', 'rank-pro-seo' ) );
		}

		check_admin_referer( 'rank_pro_seo_save_settings' );

		rank_pro_seo_update_option( 'image_seo_auto_alt', empty( $_POST['image_seo_auto_alt'] ) ? 0 : 1 );
		rank_pro_seo_update_option( 'image_seo_alt_template', sanitize_text_field( wp_unslash( $_POST['image_seo_alt_template'] ?? '%title% - %sitename%' ) ) );
		rank_pro_seo_update_option( 'image_seo_auto_title', empty( $_POST['image_seo_auto_title'] ) ? 0 : 1 );
		rank_pro_seo_update_option( 'image_seo_title_template', sanitize_text_field( wp_unslash( $_POST['image_seo_title_template'] ?? '%title%' ) ) );

		wp_safe_redirect( add_query_arg( 'rank_pro_seo_saved', '1', wp_get_referer() ?: admin_url( 'admin.php?page=rank-pro-seo-image-seo' ) ) );
		exit;
	}
}
