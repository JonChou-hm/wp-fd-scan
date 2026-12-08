<?php
/**
 * The autopilot, in words: what it may spend, what it used, what it did.
 *
 * The service runs it (after each scheduled audit, inside the budget set in
 * Settings) and keeps the numbers. This class only reads them and says them
 * the same way on the Settings screen, the Dashboard and the weekly email.
 *
 * @package StudioMeta_SEO_Audit_Fix
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class SMSEO_Autopilot {

	/**
	 * The status from the service, or null when it cannot be read.
	 *
	 * @return array|null {settings, limits, used, last_run}
	 */
	public static function status() {
		$r = SMSEO_Plugin::get_instance()->api->get( '/plugin/autopilot' );
		return ! empty( $r['ok'] ) ? (array) $r['data'] : null;
	}

	/** One line: on or off, and how much of the budget is used. */
	public static function summary_line( $status ) {
		if ( ! $status ) {
			return '';
		}
		$s    = (array) ( $status['settings'] ?? array() );
		$used = (array) ( $status['used'] ?? array() );
		if ( empty( $s['enabled'] ) ) {
			return __( 'Autopilot is off. Turn it on in Settings to let the plugin do the weekly work on its own, inside a budget you set.', 'studiometa-seo-audit-fix' );
		}
		return sprintf(
			/* translators: 1: rewrites used, 2: rewrites allowed, 3: AI searches used, 4: AI searches allowed */
			__( 'Autopilot is on: %1$s of %2$s rewrites and %3$s of %4$s AI searches used this month.', 'studiometa-seo-audit-fix' ),
			number_format_i18n( (int) ( $used['rewrites'] ?? 0 ) ),
			number_format_i18n( (int) ( $s['rewrites'] ?? 0 ) ),
			number_format_i18n( (int) ( $used['searches'] ?? 0 ) ),
			number_format_i18n( (int) ( $s['searches'] ?? 0 ) )
		);
	}

	/**
	 * What one weekly run did and left out, one sentence each.
	 *
	 * @param array $actions [{kind, started, searches, code}]
	 * @param array $skipped [{kind, reason}]
	 * @return string[]
	 */
	public static function describe_run( array $actions, array $skipped ) {
		$lines = array();
		foreach ( $actions as $a ) {
			$a = (array) $a;
			if ( 'ai_recheck' === ( $a['kind'] ?? '' ) ) {
				$lines[] = ! empty( $a['started'] )
					/* translators: %s: number of questions */
					? sprintf( __( 'Asked your %s AI questions again.', 'studiometa-seo-audit-fix' ), number_format_i18n( (int) ( $a['searches'] ?? 0 ) ) )
					: __( 'Could not ask your AI questions again; it tries next week.', 'studiometa-seo-audit-fix' );
			}
			if ( 'improve' === ( $a['kind'] ?? '' ) ) {
				$lines[] = ! empty( $a['started'] )
					? __( 'Started an improvement run for the search you are closest to winning. What it writes waits for your review.', 'studiometa-seo-audit-fix' )
					: __( 'Could not start an improvement run; it tries next week.', 'studiometa-seo-audit-fix' );
			}
		}
		foreach ( $skipped as $k ) {
			$k = (array) $k;
			if ( 'budget' === ( $k['reason'] ?? '' ) ) {
				$lines[] = 'ai_recheck' === ( $k['kind'] ?? '' )
					? __( 'Did not ask your AI questions again: the budget left this month is too small.', 'studiometa-seo-audit-fix' )
					: __( 'Did not start an improvement run: the budget left this month is too small.', 'studiometa-seo-audit-fix' );
			}
		}
		return $lines;
	}
}
