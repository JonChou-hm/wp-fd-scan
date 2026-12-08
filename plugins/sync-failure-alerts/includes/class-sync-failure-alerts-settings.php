<?php
/**
 * Plugin settings with strict sanitisation.
 *
 * @package SyncFailureAlerts
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Sync_Failure_Alerts_Settings {

	const OPTION = 'sync_failure_alerts_settings';

	public static function defaults() {
		return array(
			'alert_emails'   => (string) get_option( 'admin_email', '' ),
			'grace_minutes'  => 15,
			'daily_summary'  => 1,
			'extra_form_ids' => array(),
		);
	}

	public static function get() {
		$saved = get_option( self::OPTION, array() );
		return self::sanitize( is_array( $saved ) ? array_merge( self::defaults(), $saved ) : self::defaults() );
	}

	/**
	 * @param array $input Raw input.
	 * @return array
	 */
	public static function sanitize( $input ) {
		$input = is_array( $input ) ? $input : array();
		$out   = self::defaults();

		$emails = array();
		$raw    = isset( $input['alert_emails'] ) ? (string) $input['alert_emails'] : '';
		foreach ( preg_split( '/[\s,;]+/', $raw ) as $candidate ) {
			$candidate = sanitize_email( $candidate );
			if ( $candidate && is_email( $candidate ) && ! in_array( $candidate, $emails, true ) ) {
				$emails[] = $candidate;
			}
			if ( count( $emails ) >= 5 ) {
				break;
			}
		}
		$out['alert_emails'] = implode( ', ', $emails );

		$grace                = isset( $input['grace_minutes'] ) ? absint( $input['grace_minutes'] ) : 15;
		$out['grace_minutes'] = min( 1440, max( 5, $grace ) );

		$out['daily_summary'] = empty( $input['daily_summary'] ) ? 0 : 1;

		$ids = isset( $input['extra_form_ids'] ) ? $input['extra_form_ids'] : array();
		if ( is_string( $ids ) ) {
			$ids = preg_split( '/[\s,;]+/', $ids );
		}
		$clean = array();
		foreach ( (array) $ids as $id ) {
			$id = absint( $id );
			if ( $id > 0 && ! in_array( $id, $clean, true ) ) {
				$clean[] = $id;
			}
		}
		sort( $clean );
		$out['extra_form_ids'] = array_slice( $clean, 0, 100 );

		return $out;
	}

	public static function recipients() {
		$settings = self::get();
		return '' === $settings['alert_emails'] ? array() : explode( ', ', $settings['alert_emails'] );
	}
}
