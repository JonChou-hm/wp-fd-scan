<?php
/**
 * Scheduled work.
 *
 * WP-Cron is not a real scheduler — it fires on page loads, so a site with no
 * traffic never runs it. Everything here is written to tolerate that: nothing
 * is time-critical, every task is idempotent, and the audit schedule is a
 * request to the backend rather than work performed locally.
 *
 * @package StudioMeta_SEO_Audit_Fix
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class SMSEO_Cron {

	const HOOK_AUDIT  = 'smseo_scheduled_audit';
	/** Name kept from earlier releases, so their scheduled event is reused. */
	const HOOK_HOURLY = 'smseo_process_pending';

	public static function register() {
		add_filter( 'cron_schedules', array( __CLASS__, 'add_schedules' ) );
		add_action( self::HOOK_AUDIT, array( __CLASS__, 'run_scheduled_audit' ) );
		add_action( self::HOOK_HOURLY, array( __CLASS__, 'run_hourly' ) );
		add_action( SMSEO_License::HOOK_WARM, array( 'SMSEO_License', 'warm_cache' ) );
	}

	public static function add_schedules( $schedules ) {
		if ( ! isset( $schedules['weekly'] ) ) {
			$schedules['weekly'] = array(
				'interval' => WEEK_IN_SECONDS,
				'display'  => __( 'Once weekly', 'studiometa-seo-audit-fix' ),
			);
		}
		if ( ! isset( $schedules['monthly'] ) ) {
			$schedules['monthly'] = array(
				'interval' => 30 * DAY_IN_SECONDS,
				'display'  => __( 'Once monthly', 'studiometa-seo-audit-fix' ),
			);
		}
		return $schedules;
	}

	public static function schedule() {
		$frequency = get_option( 'smseo_schedule', 'weekly' );

		if ( 'off' !== $frequency && ! wp_next_scheduled( self::HOOK_AUDIT ) ) {
			// Offset by a few hours so every install on a shared host does not
			// start its audit at the same instant after a plugin update.
			wp_schedule_event( time() + wp_rand( HOUR_IN_SECONDS, 6 * HOUR_IN_SECONDS ), $frequency, self::HOOK_AUDIT );
		}

		if ( ! wp_next_scheduled( self::HOOK_HOURLY ) ) {
			wp_schedule_event( time() + 300, 'hourly', self::HOOK_HOURLY );
		}
	}

	public static function unschedule() {
		wp_clear_scheduled_hook( self::HOOK_AUDIT );
		wp_clear_scheduled_hook( self::HOOK_HOURLY );
		wp_clear_scheduled_hook( SMSEO_License::HOOK_WARM );
		wp_unschedule_hook( SMSEO_Lifecycle::HOOK );
	}

	/** Re-schedule after a settings change. */
	public static function reschedule() {
		wp_clear_scheduled_hook( self::HOOK_AUDIT );
		self::schedule();
	}

	public static function run_scheduled_audit() {
		if ( ! SMSEO_License::is_connected() ) {
			return;
		}

		$plugin = SMSEO_Plugin::get_instance();

		// Locales are sent first: a site that added a language since the last
		// run would otherwise be audited against a stale locale set, and the
		// parity report would claim pages are missing that exist.
		$plugin->api->put( '/plugin/i18n/locales', array( 'locales' => SMSEO_I18n::site_locales() ) );

		$result = $plugin->api->post(
			'/plugin/audit/start',
			array( 'trigger' => 'scheduled' ),
			array( 'timeout' => 20 )
		);

		if ( $result['ok'] && ! empty( $result['data']['job_id'] ) ) {
			update_option( 'smseo_last_job_id', sanitize_text_field( $result['data']['job_id'] ) );
			update_option( 'smseo_last_scheduled_run', time() );
		}
	}

	/**
	 * Hourly maintenance.
	 *
	 * Maps audited pages to their posts and refreshes the cached llms.txt.
	 * Nothing here changes a post, a page or a setting: every change to the
	 * site is made by a person, with a click, under their own account.
	 */
	public static function run_hourly() {
		if ( ! SMSEO_License::is_connected() ) {
			return;
		}

		$plugin = SMSEO_Plugin::get_instance();

		// A scheduled audit has no browser to map its pages afterwards, and a
		// manual one may have lost its browser (the tab closed mid-audit). The
		// newer of the two is the one to map; mapping covers every page.
		$job_id = (string) get_option( 'smseo_manual_job_id', '' );
		if ( '' === $job_id || get_option( 'smseo_mapped_job' ) === $job_id ) {
			$job_id = (string) get_option( 'smseo_last_job_id', '' );
		}
		if ( '' !== $job_id && get_option( 'smseo_mapped_job' ) !== $job_id ) {
			$status = $plugin->api->get( '/plugin/audit/status', array( 'job_id' => $job_id ) );
			if ( ! empty( $status['ok'] ) && ! empty( $status['data'] ) ) {
				SMSEO_Rest::map_after_audit( $job_id, $status['data'] );
			}
		} elseif ( '' === $job_id && '' === (string) get_option( 'smseo_mapped_job', '' ) ) {
			// Installs from before smseo_manual_job_id: an audit ran by hand and
			// was never mapped. Once.
			$done = SMSEO_Rest::resolve_post_ids();
			if ( ! is_wp_error( $done ) && ! ( $done instanceof WP_REST_Response && $done->get_status() >= 400 ) ) {
				update_option( 'smseo_mapped_job', 'initial', false );
			}
		}

		// Refresh at most once a day; the page list does not change hourly.
		$updated = (int) get_option( 'smseo_llms_txt_updated', 0 );
		if ( get_option( 'smseo_llms_txt_enabled', 0 ) && ( time() - $updated ) > DAY_IN_SECONDS ) {
			SMSEO_Schema::refresh_llms_txt( $plugin->api );
		}
	}
}
