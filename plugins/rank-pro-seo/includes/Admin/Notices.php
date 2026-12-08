<?php
/**
 * Admin notices.
 *
 * @package RankProSEO
 */

namespace RankProSEO\Admin;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Notices and conflict detection.
 */
final class Notices {
	/**
	 * Warn about other SEO plugins.
	 *
	 * @return void
	 */
	public static function conflict_notice(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}

		if ( get_option( 'rank_pro_seo_needs_wizard' ) ) {
			echo '<div class="notice notice-info"><p><strong>Rank Pro SEO:</strong> ' . esc_html__( 'Complete the setup wizard or skip it when you are ready.', 'rank-pro-seo' ) . ' <a href="' . esc_url( admin_url( 'admin.php?page=rank-pro-seo-wizard' ) ) . '">' . esc_html__( 'Open setup wizard', 'rank-pro-seo' ) . '</a></p></div>';
		}

		include_once ABSPATH . 'wp-admin/includes/plugin.php';
		$plugins = array(
			'wordpress-seo/wp-seo.php'                 => 'Yoast SEO',
			'seo-by-rank-math/rank-math.php'           => 'Rank Math',
			'all-in-one-seo-pack/all_in_one_seo_pack.php' => 'All in One SEO',
			'wp-seopress/seopress.php'                 => 'SEOPress',
		);

		foreach ( $plugins as $file => $name ) {
			if ( is_plugin_active( $file ) ) {
				/* translators: 1: Variable */
				echo '<div class="notice notice-warning"><p><strong>Rank Pro SEO:</strong> ' . esc_html( sprintf( __( '%s is active. Running multiple SEO plugins can create duplicate metadata.', 'rank-pro-seo' ), $name ) ) . '</p></div>';
				break;
			}
		}
	}
}
