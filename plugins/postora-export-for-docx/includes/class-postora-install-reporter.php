<?php
/**
 * Automatic install registration and weekly heartbeat for the Postora Install Hub.
 *
 * Sends only the site URL, plugin version, WordPress version, PHP version,
 * site locale and event type. It does not send posts, exports, usernames,
 * email addresses or other website content.
 *
 * @package Postora_Export_For_DOCX
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class Postora_Install_Reporter {

	const ENDPOINT   = 'https://shopifywpplugins.online/wp-json/pih/v1/ping';
	const PRODUCT    = 'postora-export-for-docx';
	const STATE      = 'postora_usage_state';
	const CRON_HOOK  = 'postora_weekly_install_heartbeat';
	const CRON_SCHEDULE = 'postora_weekly';

	/** Register hooks used for version checks and weekly status updates. */
	public static function init() {
		add_filter( 'cron_schedules', array( __CLASS__, 'add_weekly_schedule' ) );
		add_action( self::CRON_HOOK, array( __CLASS__, 'send_weekly_heartbeat' ) );
		add_action( 'init', array( __CLASS__, 'ensure_weekly_schedule' ), 1 );
		add_action( 'init', array( __CLASS__, 'maybe_report_update' ), 2 );
	}

	/** Add a true seven-day WP-Cron recurrence. */
	public static function add_weekly_schedule( $schedules ) {
		if ( ! isset( $schedules[ self::CRON_SCHEDULE ] ) ) {
			$schedules[ self::CRON_SCHEDULE ] = array(
				'interval' => WEEK_IN_SECONDS,
				'display'  => __( 'Every 7 days (Postora Install Hub)', 'postora-export-for-docx' ),
			);
		}
		return $schedules;
	}

	/** Schedule the heartbeat if it is missing (also repairs a cleared cron event). */
	public static function ensure_weekly_schedule() {
		if ( ! wp_next_scheduled( self::CRON_HOOK ) ) {
			wp_schedule_event( time() + WEEK_IN_SECONDS, self::CRON_SCHEDULE, self::CRON_HOOK );
		}
	}

	/** Register immediately when an administrator activates the plugin. */
	public static function on_activate() {
		delete_transient( 'postora_usage_backoff' );
		self::ensure_weekly_schedule();

		$state    = get_option( self::STATE, array() );
		$state    = is_array( $state ) ? $state : array();
		$previous = isset( $state['version'] ) ? (string) $state['version'] : '';
		$event    = '' === $previous ? 'install' : ( POSTORA_DOCX_VERSION !== $previous ? 'update' : 'activate' );

		self::report_and_store( $event, $previous );
	}

	/** Report a new plugin version on the first request after an update. */
	public static function maybe_report_update() {
		if ( wp_installing() ) {
			return;
		}

		$state    = get_option( self::STATE, array() );
		$state    = is_array( $state ) ? $state : array();
		$reported = isset( $state['version'] ) ? (string) $state['version'] : '';

		if ( POSTORA_DOCX_VERSION !== $reported ) {
			self::report_and_store( '' === $reported ? 'install' : 'update', $reported );
			return;
		}

		// Retry a failed first registration/update after the backoff expires.
		$last = get_option( 'postora_usage_last_result', array() );
		if ( ( ! is_array( $last ) || empty( $last['success'] ) ) && false === get_transient( 'postora_usage_backoff' ) ) {
			self::report_and_store( empty( $state['version'] ) ? 'install' : 'activate', $reported );
		}
	}

	/** WP-Cron callback: refresh the active installation's last-seen timestamp. */
	public static function send_weekly_heartbeat() {
		self::report_and_store( 'heartbeat' );
	}

	private static function report_and_store( $event, $previous = '' ) {
		if ( false !== get_transient( 'postora_usage_backoff' ) ) {
			return false;
		}

		if ( self::send( $event, $previous, 5 ) ) {
			$state = get_option( self::STATE, array() );
			$state = is_array( $state ) ? $state : array();
			$state['version']      = POSTORA_DOCX_VERSION;
			$state['sent_at']      = time();
			$state['last_event']   = sanitize_key( $event );
			$state['deactivated']  = 0;
			update_option( self::STATE, $state, false );
			delete_transient( 'postora_usage_backoff' );
			return true;
		}

		set_transient( 'postora_usage_backoff', 1, 6 * HOUR_IN_SECONDS );
		return false;
	}

	/** Send one registration/status event to the central Hub. */
	private static function send( $event, $previous = '', $timeout = 5 ) {
		global $wp_version;

		$response = wp_remote_post(
			self::ENDPOINT,
			array(
				'timeout'     => $timeout,
				'redirection' => 2,
				'headers'     => array( 'Accept' => 'application/json' ),
				'body'        => array(
					'product'          => self::PRODUCT,
					'event'            => sanitize_key( $event ),
					'site_url'         => home_url( '/' ),
					'version'          => POSTORA_DOCX_VERSION,
					'previous_version' => $previous,
					'wp_version'       => isset( $wp_version ) ? $wp_version : get_bloginfo( 'version' ),
					'php_version'      => PHP_VERSION,
					'locale'           => get_locale(),
				),
			)
		);

		if ( is_wp_error( $response ) ) {
			update_option(
				'postora_usage_last_result',
				array(
					'success' => 0,
					'message' => sanitize_text_field( $response->get_error_message() ),
					'time'    => time(),
				),
				false
			);
			return false;
		}

		$code    = (int) wp_remote_retrieve_response_code( $response );
		$body    = json_decode( wp_remote_retrieve_body( $response ), true );
		$message = is_array( $body ) && ! empty( $body['message'] )
			? sanitize_text_field( $body['message'] )
			: ( $code >= 200 && $code < 300 ? 'Registration accepted.' : 'The registration server returned an error.' );

		update_option(
			'postora_usage_last_result',
			array(
				'success' => ( $code >= 200 && $code < 300 ) ? 1 : 0,
				'code'    => $code,
				'message' => $message,
				'time'    => time(),
			),
			false
		);

		return $code >= 200 && $code < 300;
	}

	/** Mark the installation inactive and stop its weekly heartbeat. */
	public static function on_deactivate() {
		wp_clear_scheduled_hook( self::CRON_HOOK );

		$state = get_option( self::STATE, array() );
		$state = is_array( $state ) ? $state : array();
		$state['deactivated'] = 1;
		update_option( self::STATE, $state, false );

		delete_transient( 'postora_usage_backoff' );
		self::send( 'deactivate', isset( $state['version'] ) ? (string) $state['version'] : '', 3 );
	}
}
