<?php
/**
 * Opt-in email summary sent after each completed scan, so the site admin doesn't
 * have to remember to check wp-admin at all. Uses WordPress's own wp_mail() — no
 * new backend endpoint needed, since all the data is already in hand wherever a
 * completed scan is fetched.
 *
 * @package Qalyze_Scanner
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Qalyze_Digest {

	const SEVERE = array( 'CRITICAL', 'MAJOR' );

	/**
	 * Sends the digest email for a completed scan, if enabled and not already sent
	 * for this scan ID. Cheap to call from anywhere a completed scan is already in
	 * hand (widget, settings page, the notices poll) — it does no network requests
	 * of its own, and is a no-op after the first successful send per scan.
	 *
	 * @param string $scan_id Completed scan's ID.
	 * @param array  $scan    Scan data as returned by Qalyze_Api::get_scan().
	 * @return void
	 */
	public static function maybe_send( $scan_id, $scan ) {
		if ( ! get_option( 'qalyze_email_digest_enabled', false ) ) {
			return;
		}
		if ( ! isset( $scan['status'] ) || 'COMPLETED' !== $scan['status'] ) {
			return;
		}
		if ( get_option( 'qalyze_digest_sent_scan_id', '' ) === $scan_id ) {
			return; // Already sent for this scan.
		}

		$to = get_option( 'admin_email' );
		if ( empty( $to ) ) {
			return;
		}

		wp_mail( $to, self::subject( $scan ), self::body( $scan ) );

		// Marked as sent either way — a transient mail-server failure shouldn't
		// cause a retry storm on every subsequent admin_init poll.
		update_option( 'qalyze_digest_sent_scan_id', $scan_id );
	}

	/**
	 * Builds the email subject.
	 *
	 * @param array $scan Scan data.
	 * @return string
	 */
	private static function subject( $scan ) {
		$host  = wp_parse_url( home_url(), PHP_URL_HOST );
		$score = isset( $scan['overallScore'] ) ? (int) $scan['overallScore'] : 0;
		return sprintf(
			/* translators: 1: hostname, 2: score out of 100 */
			__( 'Your %1$s Qalyze scan: %2$d/100', 'qalyze-website-scanner' ),
			$host,
			$score
		);
	}

	/**
	 * Builds the plain-text email body.
	 *
	 * @param array $scan Scan data.
	 * @return string
	 */
	private static function body( $scan ) {
		$host       = wp_parse_url( home_url(), PHP_URL_HOST );
		$score      = isset( $scan['overallScore'] ) ? (int) $scan['overallScore'] : 0;
		$issues     = isset( $scan['issues'] ) && is_array( $scan['issues'] ) ? $scan['issues'] : array();
		$categories = isset( $scan['categoryScores'] ) && is_array( $scan['categoryScores'] ) ? $scan['categoryScores'] : array();
		$report_url = isset( $scan['reportUrl'] ) ? $scan['reportUrl'] : '';

		$lines   = array();
		$lines[] = sprintf(
			/* translators: %s: hostname */
			__( 'Qalyze just finished scanning %s.', 'qalyze-website-scanner' ),
			$host
		);
		$lines[] = '';
		$lines[] = sprintf(
			/* translators: %d: score out of 100 */
			__( 'Overall score: %d/100', 'qalyze-website-scanner' ),
			$score
		);

		if ( ! empty( $categories ) ) {
			$lines[] = '';
			$lines[] = __( 'Category breakdown:', 'qalyze-website-scanner' );
			foreach ( $categories as $key => $cat_score ) {
				$lines[] = '- ' . Qalyze_Render::category_label( $key ) . ': ' . (int) round( (float) $cat_score ) . '/100';
			}
		}

		$severe = array();
		foreach ( $issues as $issue ) {
			if ( isset( $issue['severity'] ) && in_array( $issue['severity'], self::SEVERE, true ) ) {
				$severe[] = $issue;
			}
		}

		$lines[] = '';
		if ( ! empty( $severe ) ) {
			$lines[] = __( 'Top issues found:', 'qalyze-website-scanner' );
			foreach ( array_slice( $severe, 0, 10 ) as $issue ) {
				$lines[] = '- [' . $issue['severity'] . '] ' . ( isset( $issue['title'] ) ? $issue['title'] : '' );
			}
		} else {
			$lines[] = __( 'No critical or important issues were found. Nice work!', 'qalyze-website-scanner' );
		}

		if ( $report_url ) {
			$lines[] = '';
			$lines[] = __( 'View the full report:', 'qalyze-website-scanner' ) . ' ' . $report_url;
		}

		$lines[] = '';
		$lines[] = sprintf(
			/* translators: %s: URL to the plugin's settings page */
			__( "You're receiving this because email summaries are enabled at %s. Uncheck the option there to stop.", 'qalyze-website-scanner' ),
			admin_url( 'admin.php?page=qalyze-scanner' )
		);

		return implode( "\n", $lines );
	}
}
