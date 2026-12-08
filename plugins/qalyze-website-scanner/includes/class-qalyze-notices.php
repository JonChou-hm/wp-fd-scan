<?php
/**
 * Site-wide admin notice for newly-found CRITICAL/MAJOR issues.
 *
 * The dashboard widget and settings page already show the full issues list, but only
 * to admins who actually visit those screens. This surfaces a notice on every
 * wp-admin page instead, so a new critical problem doesn't go unnoticed for weeks.
 *
 * @package Qalyze_Scanner
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Qalyze_Notices {

	const SEVERE = array( 'CRITICAL', 'MAJOR' );

	/**
	 * Registers hooks.
	 *
	 * @return void
	 */
	public static function init() {
		add_action( 'admin_init', array( __CLASS__, 'maybe_check_for_new_issues' ) );
		add_action( 'admin_notices', array( __CLASS__, 'render_notice' ) );
	}

	/**
	 * Opportunistically checks for newly-found severe issues, at most once an hour,
	 * so this doesn't add a remote request to every single wp-admin page load.
	 *
	 * @return void
	 */
	public static function maybe_check_for_new_issues() {
		if ( ! current_user_can( 'manage_options' ) || wp_doing_ajax() || wp_doing_cron() ) {
			return;
		}

		$scan_id = get_option( 'qalyze_scan_id', '' );
		if ( empty( $scan_id ) ) {
			return;
		}

		if ( get_transient( 'qalyze_issue_check_lock' ) ) {
			return;
		}
		set_transient( 'qalyze_issue_check_lock', true, HOUR_IN_SECONDS );

		$scan = Qalyze_Api::get_scan( $scan_id );
		if ( is_wp_error( $scan ) || ! isset( $scan['status'] ) || 'COMPLETED' !== $scan['status'] ) {
			return;
		}

		$issues = isset( $scan['issues'] ) && is_array( $scan['issues'] ) ? $scan['issues'] : array();
		self::diff_and_flag( $scan_id, $issues );

		// This throttled poll is also the only opportunistic checkpoint for admins who
		// never open the dashboard widget or settings page — Qalyze_Digest is itself
		// idempotent per scan ID, so calling it here alongside the widget/settings page
		// is safe and doesn't double-send.
		Qalyze_Digest::maybe_send( $scan_id, $scan );
	}

	/**
	 * Compares this scan's CRITICAL/MAJOR checkIds against the last-seen set, and
	 * records how many are new. A no-op if this exact scan was already diffed.
	 *
	 * @param string $scan_id Completed scan's ID.
	 * @param array  $issues  Issue arrays (checkId/severity/title/...).
	 * @return void
	 */
	private static function diff_and_flag( $scan_id, $issues ) {
		if ( get_option( 'qalyze_issues_scan_id', '' ) === $scan_id ) {
			return; // Already diffed this scan.
		}

		$severe_ids = array();
		foreach ( $issues as $issue ) {
			if ( isset( $issue['severity'], $issue['checkId'] ) && in_array( $issue['severity'], self::SEVERE, true ) ) {
				$severe_ids[] = $issue['checkId'];
			}
		}

		$known    = get_option( 'qalyze_known_severe_issues', array() );
		$new_ones = array_diff( $severe_ids, is_array( $known ) ? $known : array() );

		if ( ! empty( $new_ones ) ) {
			update_option( 'qalyze_new_issue_count', count( $new_ones ) );
		}

		update_option( 'qalyze_known_severe_issues', $severe_ids );
		update_option( 'qalyze_issues_scan_id', $scan_id );
	}

	/**
	 * Clears the "new issues" flag — called when the admin visits the settings page,
	 * which already shows the full issues list, so the site-wide nudge is no longer
	 * needed until the next new issue appears.
	 *
	 * @return void
	 */
	public static function clear_flag() {
		if ( (int) get_option( 'qalyze_new_issue_count', 0 ) > 0 ) {
			update_option( 'qalyze_new_issue_count', 0 );
		}
	}

	/**
	 * Renders the admin notice when there are unseen new severe issues.
	 *
	 * @return void
	 */
	public static function render_notice() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}

		$count = (int) get_option( 'qalyze_new_issue_count', 0 );
		if ( $count <= 0 ) {
			return;
		}

		// The settings page already shows full detail (and is what clears this flag) —
		// no need to also show the banner there.
		$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
		if ( $screen && 'settings_page_qalyze-scanner' === $screen->id ) {
			return;
		}

		printf(
			'<div class="notice notice-warning"><p>%s <a href="%s">%s</a></p></div>',
			esc_html(
				sprintf(
					/* translators: %d: number of newly found critical/important issues */
					_n(
						'Qalyze found %d new critical or important issue on your site.',
						'Qalyze found %d new critical or important issues on your site.',
						$count,
						'qalyze-website-scanner'
					),
					$count
				)
			),
			esc_url( admin_url( 'admin.php?page=qalyze-scanner' ) ),
			esc_html__( 'View details', 'qalyze-website-scanner' )
		);
	}
}
