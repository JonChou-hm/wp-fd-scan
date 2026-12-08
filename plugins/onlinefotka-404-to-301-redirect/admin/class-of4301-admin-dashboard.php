<?php
defined( 'ABSPATH' ) || exit;

class OF4301_Admin_Dashboard {

	public static function render(): void {
		$stats = OF4301_Logger::get_stats();
		include OF4301_PATH . 'admin/views/dashboard.php';
	}

	public static function render_widget(): void {
		$stats = OF4301_Logger::get_stats();
		echo '<div class="of4301-widget">';
		printf(
			'<div class="of4301-widget-row"><span>%s</span><strong>%s</strong></div>',
			esc_html__( 'Total 404 errors', 'onlinefotka-404-to-301-redirect' ),
			number_format_i18n( $stats['total'] )
		);
		printf(
			'<div class="of4301-widget-row"><span>%s</span><strong>%s</strong></div>',
			esc_html__( 'Today', 'onlinefotka-404-to-301-redirect' ),
			number_format_i18n( $stats['today'] )
		);
		printf(
			'<div class="of4301-widget-row"><span>%s</span><strong>%s</strong></div>',
			esc_html__( 'Last 7 days', 'onlinefotka-404-to-301-redirect' ),
			number_format_i18n( $stats['this_week'] )
		);
		echo '<p style="margin-top:12px;"><a href="' . esc_url( admin_url( 'admin.php?page=of4301' ) ) . '">' . esc_html__( 'View full dashboard →', 'onlinefotka-404-to-301-redirect' ) . '</a></p>';
		echo '</div>';
	}
}
