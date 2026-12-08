<?php
/**
 * The weekly email (spec §11 "weekly email"): once a week, a fresh check of the home page and a
 * short summary to the site's admin email. Off until the admin turns it on; needs an API key.
 *
 * @package GetReport
 */

defined( 'ABSPATH' ) || exit;

/**
 * Weekly check and email.
 */
class GetReport_Cron {

	const WEEKLY = 'getreport_weekly_check';
	const MAIL   = 'getreport_weekly_mail';
	const DAILY  = 'getreport_daily';

	/** Hooks the events. */
	public static function register() {
		add_action( self::WEEKLY, array( __CLASS__, 'run_check' ) );
		add_action( self::MAIL, array( __CLASS__, 'send_mail' ) );
		add_action( self::DAILY, array( __CLASS__, 'daily' ) );
		if ( ! wp_next_scheduled( self::DAILY ) ) {
			self::schedule_daily();
		}
	}

	/** Schedules the daily maintenance (roll-up, retention, optional IP list refresh). */
	public static function schedule_daily() {
		if ( ! wp_next_scheduled( self::DAILY ) ) {
			wp_schedule_event( strtotime( 'tomorrow 03:17' ), 'daily', self::DAILY );
		}
	}

	/** Daily maintenance. */
	public static function daily() {
		GetReport_Bots::maintain();
		GetReport_Referrals::maintain();
		if ( GetReport_Plugin::setting( 'ip_refresh' ) ) {
			GetReport_Registry::refresh_ip_ranges();
		}
	}

	/**
	 * Turns the weekly email on or off.
	 *
	 * @param bool $on On.
	 */
	public static function set( $on ) {
		update_option( 'getreport_weekly', $on ? 1 : 0, false );
		if ( $on && ! wp_next_scheduled( self::WEEKLY ) ) {
			wp_schedule_event( time() + HOUR_IN_SECONDS, 'weekly', self::WEEKLY );
		}
		if ( ! $on ) {
			wp_clear_scheduled_hook( self::WEEKLY );
			wp_clear_scheduled_hook( self::MAIL );
		}
	}

	/** Removes the events (deactivation). */
	public static function unschedule() {
		wp_clear_scheduled_hook( self::WEEKLY );
		wp_clear_scheduled_hook( self::MAIL );
		wp_clear_scheduled_hook( self::DAILY );
		wp_clear_scheduled_hook( GetReport_Audit::HOOK );
	}

	/** Starts the check; the email goes out 10 minutes later, when it has finished. */
	public static function run_check() {
		if ( ! GetReport_Plugin::connected() || ! get_option( 'getreport_weekly' ) ) {
			return;
		}
		$id = GetReport_Api::start_check( home_url( '/' ) );
		if ( ! is_wp_error( $id ) ) {
			wp_schedule_single_event( time() + 10 * MINUTE_IN_SECONDS, self::MAIL, array( $id ) );
		}
	}

	/**
	 * The email body for a finished report.
	 *
	 * @param array  $report Report view.
	 * @param string $link Report link.
	 */
	public static function mail_body( $report, $link ) {
		$s     = $report['scores'] ?? array();
		$lines = array(
			/* translators: 1: grade, 2: overall score. */
			sprintf( __( 'Grade %1$s, overall %2$s out of 100.', 'getreport' ), $s['grade'] ?? '-', $s['overall'] ?? '-' ),
			'',
		);
		foreach ( GetReport_Admin::module_labels() as $key => $label ) {
			$lines[] = sprintf( '%s: %s', $label, isset( $s[ $key ] ) ? $s[ $key ] : '-' );
		}
		$lines[] = '';
		/* translators: %s: link to the full report. */
		$lines[] = sprintf( __( 'Every finding with its fix: %s', 'getreport' ), $link );
		$lines[] = '';
		$lines[] = __( 'Turn this email off in getReport → Website report.', 'getreport' );
		return implode( "\n", $lines );
	}

	/**
	 * Sends the summary of a finished weekly report.
	 *
	 * @param string $report_id Report id.
	 */
	public static function send_mail( $report_id ) {
		$report = GetReport_Api::report( $report_id );
		if ( is_wp_error( $report ) || ! in_array( $report['status'] ?? '', array( 'done', 'partial' ), true ) ) {
			return;
		}
		wp_mail(
			get_option( 'admin_email' ),
			/* translators: %s: site name. */
			sprintf( __( 'Your weekly getReport checkup: %s', 'getreport' ), wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES ) ),
			self::mail_body( $report, GetReport_Api::report_link( $report_id ) )
		);
	}
}
