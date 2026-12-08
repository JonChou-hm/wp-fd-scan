<?php
/**
 * System status.
 *
 * @package RankProSEO
 */

namespace RankProSEO\Admin;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Shows support-safe system information.
 */
final class System_Status {
	/**
	 * Render screen.
	 *
	 * @return void
	 */
	public static function render(): void {
		global $wpdb;
		$theme = wp_get_theme();
		$data  = array(
			__( 'WordPress Version', 'rank-pro-seo' ) => get_bloginfo( 'version' ),
			__( 'PHP Version', 'rank-pro-seo' )       => PHP_VERSION,
			__( 'Database Version', 'rank-pro-seo' )  => $wpdb->db_version(),
			__( 'Memory Limit', 'rank-pro-seo' )      => WP_MEMORY_LIMIT,
			__( 'Active Theme', 'rank-pro-seo' )      => $theme->get( 'Name' ) . ' ' . $theme->get( 'Version' ),
			__( 'Permalinks', 'rank-pro-seo' )        => get_option( 'permalink_structure' ) ? __( 'Enabled', 'rank-pro-seo' ) : __( 'Plain', 'rank-pro-seo' ),
			__( 'Rank Pro SEO Sitemap', 'rank-pro-seo' ) => \RankProSEO\Frontend\Sitemap::index_url(),
			__( 'Sitemap Module', 'rank-pro-seo' )    => rank_pro_seo_is_module_enabled( 'sitemap' ) ? __( 'Enabled', 'rank-pro-seo' ) : __( 'Disabled', 'rank-pro-seo' ),
			__( 'REST API', 'rank-pro-seo' )          => rest_url(),
			__( 'Cron', 'rank-pro-seo' )              => defined( 'DISABLE_WP_CRON' ) && DISABLE_WP_CRON ? __( 'Disabled', 'rank-pro-seo' ) : __( 'Enabled', 'rank-pro-seo' ),
		);

		echo '<div class="rank-pro-seo-panel"><textarea class="widefat" rows="12" readonly>';
		foreach ( $data as $label => $value ) {
			echo esc_textarea( $label . ': ' . $value . "\n" );
		}
		echo '</textarea></div>';
	}
}
