<?php
/**
 * Plain-text alert and summary emails. Never includes form field values.
 *
 * @package SyncFailureAlerts
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Sync_Failure_Alerts_Notifier {

	const SUMMARY_LAST_OPTION = 'sync_failure_alerts_summary_last';

	public static function problem_label( $state ) {
		$labels = array(
			'failed'     => __( 'Forminator reported that sending to HubSpot FAILED', 'sync-failure-alerts' ),
			'no_record'  => __( 'No HubSpot result was recorded for this entry', 'sync-failure-alerts' ),
			'unreadable' => __( 'A HubSpot result exists but could not be read', 'sync-failure-alerts' ),
		);
		return isset( $labels[ $state ] ) ? $labels[ $state ] : $state;
	}

	/**
	 * The name the site owner gave the form. Real Forminator keeps it in the form's
	 * `forminator_form_meta` settings (`formName`); the post title is only a slug
	 * such as "website-enquiry", so it is used only as a fallback.
	 *
	 * @param int $form_id Forminator form ID.
	 * @return string
	 */
	public static function form_name( $form_id ) {
		$form_id = (int) $form_id;
		$meta    = get_post_meta( $form_id, 'forminator_form_meta', true );
		$name    = is_array( $meta ) && isset( $meta['settings']['formName'] ) && is_string( $meta['settings']['formName'] ) ? wp_strip_all_tags( $meta['settings']['formName'] ) : '';
		if ( '' === $name ) {
			$name = wp_strip_all_tags( (string) get_the_title( $form_id ) );
		}
		/* translators: %d: form ID. */
		return '' !== $name ? $name : sprintf( __( 'Form #%d', 'sync-failure-alerts' ), $form_id );
	}

	public static function entries_url( $form_id ) {
		return admin_url( 'admin.php?page=forminator-entries&form_type=forminator_forms&form_id=' . (int) $form_id );
	}

	private static function footer() {
		return "\n--\n" . __( 'What this means: Sync Failure Alerts reads the result Forminator recorded for each saved entry. A "sent" result is Forminator\'s own report; it does not confirm that HubSpot notified anyone or that someone followed up.', 'sync-failure-alerts' )
			. "\n" . sprintf(
				/* translators: %s: settings page URL. */
				__( 'Settings: %s', 'sync-failure-alerts' ),
				admin_url( 'options-general.php?page=sync-failure-alerts' )
			) . "\n";
	}

	/**
	 * @param array $problems   Store rows.
	 * @param array $recipients Email addresses.
	 * @return bool wp_mail result.
	 */
	public static function send_alert( array $problems, array $recipients ) {
		$site    = wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES );
		$count   = count( $problems );
		$subject = sprintf(
			/* translators: 1: site name, 2: number of enquiries. */
			_n( '[%1$s] %2$d enquiry may not have reached HubSpot', '[%1$s] %2$d enquiries may not have reached HubSpot', $count, 'sync-failure-alerts' ),
			$site,
			$count
		);

		$lines   = array();
		$lines[] = __( 'These website enquiries were saved by Forminator, but there is no successful HubSpot result for them. Please check them and contact the people if needed.', 'sync-failure-alerts' );
		$lines[] = '';
		foreach ( array_slice( $problems, 0, 50 ) as $row ) {
			$lines[] = sprintf(
				/* translators: 1: entry ID, 2: form name. */
				__( 'Entry #%1$d - %2$s', 'sync-failure-alerts' ),
				(int) $row['entry_id'],
				self::form_name( $row['form_id'] )
			);
			$lines[] = '  ' . self::problem_label( $row['state'] );
			if ( '' !== (string) $row['detail'] ) {
				$lines[] = '  ' . __( 'Reported error:', 'sync-failure-alerts' ) . ' ' . $row['detail'];
			}
			$lines[] = '  ' . __( 'First seen:', 'sync-failure-alerts' ) . ' ' . wp_date( 'Y-m-d H:i', strtotime( $row['first_seen'] . ' UTC' ) );
			$lines[] = '  ' . self::entries_url( $row['form_id'] );
			$lines[] = '';
		}
		if ( $count > 50 ) {
			/* translators: %d: number of additional entries. */
			$lines[] = sprintf( __( '...and %d more. See the Sync Failure Alerts page in WordPress.', 'sync-failure-alerts' ), $count - 50 );
		}

		return (bool) wp_mail( $recipients, $subject, implode( "\n", $lines ) . self::footer() );
	}

	/**
	 * Daily summary. Sent at most once per 20 hours.
	 *
	 * @param int|null $now Unix time.
	 * @return bool|null Null when skipped.
	 */
	public static function send_summary( $now = null ) {
		$now      = null === $now ? time() : (int) $now;
		$settings = Sync_Failure_Alerts_Settings::get();
		if ( ! $settings['daily_summary'] ) {
			return null;
		}
		$last = (int) get_option( self::SUMMARY_LAST_OPTION, 0 );
		if ( $last && $now - $last < 20 * HOUR_IN_SECONDS ) {
			return null;
		}
		$recipients = Sync_Failure_Alerts_Settings::recipients();
		if ( ! $recipients ) {
			return false;
		}

		$c       = Sync_Failure_Alerts_Store::counts_since( $now - DAY_IN_SECONDS );
		$problem = $c['failed'] + $c['no_record'] + $c['unreadable'];
		$total   = array_sum( $c );
		$site    = wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES );
		$health  = Sync_Failure_Alerts_Scanner::health();

		if ( 0 === $total ) {
			$headline = __( 'No new form entries were saved in the last 24 hours.', 'sync-failure-alerts' );
		} elseif ( $problem ) {
			/* translators: %d: number of problem enquiries. */
			$headline = sprintf( _n( 'ATTENTION: %d enquiry has no successful HubSpot result.', 'ATTENTION: %d enquiries have no successful HubSpot result.', $problem, 'sync-failure-alerts' ), $problem );
		} else {
			$headline = __( 'Every monitored enquiry has a successful HubSpot result from Forminator.', 'sync-failure-alerts' );
		}

		/* translators: 1: site name, 2: headline. */
		$subject = sprintf( __( '[%1$s] Daily enquiry report: %2$s', 'sync-failure-alerts' ), $site, $problem ? __( 'needs attention', 'sync-failure-alerts' ) : __( 'no problems found', 'sync-failure-alerts' ) );

		$lines = array(
			$headline,
			'',
			__( 'Last 24 hours:', 'sync-failure-alerts' ),
			'  ' . __( 'Sent to HubSpot (reported by Forminator):', 'sync-failure-alerts' ) . ' ' . $c['sent'],
			'  ' . __( 'Failed:', 'sync-failure-alerts' ) . ' ' . $c['failed'],
			'  ' . __( 'No HubSpot result recorded:', 'sync-failure-alerts' ) . ' ' . $c['no_record'],
			'  ' . __( 'Result could not be read:', 'sync-failure-alerts' ) . ' ' . $c['unreadable'],
			'  ' . __( 'Still waiting:', 'sync-failure-alerts' ) . ' ' . $c['pending'],
			'  ' . __( 'Forms not using HubSpot:', 'sync-failure-alerts' ) . ' ' . $c['not_monitored'],
			'',
		);
		if ( 0 === $total ) {
			$lines[] = __( 'A quiet day can be normal. It can also mean the form is broken before it saves anything; this plugin cannot tell which. If this is unusual for your site, submit a test enquiry.', 'sync-failure-alerts' );
			$lines[] = '';
		}
		if ( ! empty( $health['last_run'] ) ) {
			$lines[] = __( 'Last check:', 'sync-failure-alerts' ) . ' ' . wp_date( 'Y-m-d H:i', (int) $health['last_run'] ) . ( 'ok' === $health['status'] ? '' : ' - ' . $health['message'] );
		}

		$sent = (bool) wp_mail( $recipients, $subject, implode( "\n", $lines ) . self::footer() );
		if ( $sent ) {
			update_option( self::SUMMARY_LAST_OPTION, $now, false );
		}
		return $sent;
	}

	public static function send_test( array $recipients ) {
		$site = wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES );
		/* translators: %s: site name. */
		$subject = sprintf( __( '[%s] Sync Failure Alerts test email', 'sync-failure-alerts' ), $site );
		return (bool) wp_mail( $recipients, $subject, __( 'This test confirms WordPress could hand a Sync Failure Alerts alert to your mail system. If you are reading it, alerts can reach this inbox.', 'sync-failure-alerts' ) . self::footer() );
	}
}
