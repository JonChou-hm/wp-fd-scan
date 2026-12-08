<?php
/**
 * Tracks the previous completed scan's score so the widget and settings page can
 * show a trend delta ("+3 since last scan") next to the current score.
 *
 * @package Qalyze_Scanner
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Qalyze_Score_History {

	/**
	 * Records the given scan's score if it's a scan we haven't tracked yet, shifting
	 * the previously-tracked score into "previous" first. Safe to call every time a
	 * completed scan is rendered — it only updates state the first time a given
	 * scan ID is seen.
	 *
	 * @param string $scan_id Completed scan's ID.
	 * @param int    $score   That scan's overall score.
	 * @return int|null The previous distinct scan's score, or null if there isn't one yet.
	 */
	public static function track( $scan_id, $score ) {
		$tracked_scan_id = get_option( 'qalyze_score_scan_id', '' );

		if ( $tracked_scan_id !== $scan_id ) {
			$prior_last_score = get_option( 'qalyze_last_score', '' );
			if ( '' !== $prior_last_score ) {
				update_option( 'qalyze_prev_score', (int) $prior_last_score );
			}
			update_option( 'qalyze_score_scan_id', $scan_id );
			update_option( 'qalyze_last_score', (int) $score );
		}

		$prev = get_option( 'qalyze_prev_score', '' );
		return '' === $prev ? null : (int) $prev;
	}
}
