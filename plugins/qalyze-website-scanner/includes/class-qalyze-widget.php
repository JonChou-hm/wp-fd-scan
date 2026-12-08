<?php
/**
 * WordPress admin dashboard widget.
 *
 * @package Qalyze_Scanner
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Renders the "Qalyze Website Score" dashboard widget: last scan's overall and
 * per-category scores, a preview of issues found (full list if premium, a locked
 * teaser count if free), a "Fix it for me" call to action, and a manual rescan link.
 */
class Qalyze_Widget {

	/**
	 * Registers the dashboard widget.
	 *
	 * @return void
	 */
	public static function init() {
		add_action( 'wp_dashboard_setup', array( __CLASS__, 'register_widget' ) );
	}

	/**
	 * Adds the widget for users who can manage options.
	 *
	 * @return void
	 */
	public static function register_widget() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		wp_add_dashboard_widget(
			'qalyze_scanner_widget',
			sprintf(
				/* translators: %s: "Qalyze" or, when white-labeled, the agency's own name */
				__( '%s Website Score', 'qalyze-website-scanner' ),
				Qalyze_Branding::display_name()
			),
			array( __CLASS__, 'render_widget' )
		);
	}

	/**
	 * Outputs the widget body.
	 *
	 * @return void
	 */
	public static function render_widget() {
		// Stylesheet is enqueued earlier via admin_enqueue_scripts(), see Qalyze_Admin::enqueue_assets().
		echo '<div class="qalyze-ui qz-widget">';

		$scan_id = get_option( 'qalyze_scan_id', '' );

		if ( empty( $scan_id ) ) {
			echo '<p>' . ( get_option( 'qalyze_auto_scan_enabled', false )
				? esc_html__( 'No scan yet. The first automatic scan runs within 24 hours, or trigger one now.', 'qalyze-website-scanner' )
				: esc_html__( 'No scan yet, and automatic scanning is off. Trigger one now, or turn it on in Settings.', 'qalyze-website-scanner' ) ) . '</p>';
			self::render_scan_now_link();
			echo '</div>';
			return;
		}

		$scan = Qalyze_Api::get_scan( $scan_id );

		if ( is_wp_error( $scan ) ) {
			echo '<p>' . esc_html__( 'Could not reach Qalyze right now. Please try again later.', 'qalyze-website-scanner' ) . '</p>';
			self::render_scan_now_link();
			echo '</div>';
			return;
		}

		if ( 'COMPLETED' !== $scan['status'] ) {
			Qalyze_Render::scan_pending();
			echo '</div>';
			return;
		}

		Qalyze_Digest::maybe_send( $scan_id, $scan );

		$score            = isset( $scan['overallScore'] ) ? (int) $scan['overallScore'] : 0;
		$issues           = isset( $scan['issues'] ) && is_array( $scan['issues'] ) ? $scan['issues'] : array();
		$locked           = isset( $scan['lockedCount'] ) ? (int) $scan['lockedCount'] : 0;
		$report_url       = isset( $scan['reportUrl'] ) ? $scan['reportUrl'] : '';
		$category_scores  = isset( $scan['categoryScores'] ) && is_array( $scan['categoryScores'] ) ? $scan['categoryScores'] : array();
		$host             = wp_parse_url( home_url(), PHP_URL_HOST );
		$delta            = Qalyze_Score_History::track( $scan_id, $score );

		Qalyze_Render::score_header( $score, $host, 64, $delta );
		Qalyze_Render::category_grid( $category_scores );
		Qalyze_Render::issues_list( $issues, 6 );
		Qalyze_Render::upgrade_cta( $locked );

		if ( ! empty( $issues ) ) {
			Qalyze_Render::fix_it_cta( home_url(), $score, $issues );
		}

		echo '<div class="qz-actions">';
		if ( $report_url ) {
			echo '<a class="qz-btn qz-btn-outline" href="' . esc_url( $report_url ) . '" target="_blank" rel="noopener noreferrer">' . esc_html__( 'View full report', 'qalyze-website-scanner' ) . '</a>';
		}
		self::render_scan_now_link();
		echo '</div>';

		echo '</div>';
	}

	/**
	 * Outputs the "Scan now" button, shared by every widget state.
	 *
	 * @return void
	 */
	private static function render_scan_now_link() {
		Qalyze_Render::scan_now_button();
	}
}
