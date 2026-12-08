<?php
/**
 * Email notification channel.
 *
 * @link       https://clicks.com.pk/clicks-site-monitoring-audit-logs
 * @since      1.0.0
 * @package    Clicks_Site_Monitoring_And_Audit_Logs\Modules\Alerts\Channels
 */

// If this file is called directly, abort.
if ( ! defined( 'WPINC' ) ) {
	die;
}

require_once CLSM_PLUGIN_DIR . 'includes/modules/alerts/channels/class-clsm-channel-base.php';

/**
 * Class CLSM_Channel_Email
 *
 * Handles formatting and sending alert notifications via wp_mail.
 */
class CLSM_Channel_Email extends CLSM_Channel_Base {

	/**
	 * Send alert.
	 *
	 * @param string $event_type
	 * @param string $message
	 * @param array  $meta
	 * @return bool
	 */
	public function send( $event_type, $message, $meta = array() ) {
		$emails_str = CLSM_Settings::get( 'email_addresses' );
		if ( empty( $emails_str ) ) {
			return false;
		}

		$to = array_map( 'trim', explode( ',', $emails_str ) );
		$site_name = get_bloginfo( 'name' );
		$site_url  = home_url();

		// Formatting event type for subject
		$event_display = ucwords( str_replace( array( '_', '-' ), ' ', $event_type ) );
		$subject = sprintf( '[Clicks Site Monitoring and Audit Logs Alert] %1$s on %2$s', $event_display, $site_name );

		// Format HTML Body
		$headers = array( 'Content-Type: text/html; charset=UTF-8' );

		$body  = '<html><body style="font-family: sans-serif; line-height: 1.6; color: #333;">';
		$body .= '<div style="max-width: 600px; margin: 0 auto; border: 1px solid #ddd; border-radius: 8px; overflow: hidden; box-shadow: 0 4px 6px rgba(0,0,0,0.05);">';
		$body .= '<div style="background-color: #3b5998; padding: 20px; color: #fff; text-align: center; font-size: 20px; font-weight: bold;">Clicks Site Monitoring and Audit Logs Alert</div>';
		$body .= '<div style="padding: 20px;">';
		$body .= sprintf( '<p style="font-size: 16px; font-weight: bold; margin-top: 0;">%s</p>', esc_html( $message ) );
		$body .= '<hr style="border: 0; border-top: 1px solid #eee; margin: 20px 0;"/>';
		$body .= '<table style="width: 100%; border-collapse: collapse; font-size: 14px;">';
		$body .= sprintf( '<tr><td style="padding: 5px 0; font-weight: bold; width: 120px;">%s</td><td>%s</td></tr>', esc_html__( 'Site Name:', 'clicks-site-monitoring-audit-logs' ), esc_html( $site_name ) );
		$body .= sprintf( '<tr><td style="padding: 5px 0; font-weight: bold;">%s</td><td><a href="%s">%s</a></td></tr>', esc_html__( 'Site URL:', 'clicks-site-monitoring-audit-logs' ), esc_url( $site_url ), esc_url( $site_url ) );
		$body .= sprintf( '<tr><td style="padding: 5px 0; font-weight: bold;">%s</td><td>%s</td></tr>', esc_html__( 'Event Type:', 'clicks-site-monitoring-audit-logs' ), esc_html( $event_type ) );
		$body .= sprintf( '<tr><td style="padding: 5px 0; font-weight: bold;">%s</td><td>%s</td></tr>', esc_html__( 'Timestamp:', 'clicks-site-monitoring-audit-logs' ), esc_html( current_time( 'mysql' ) ) );

		if ( ! empty( $meta ) ) {
			foreach ( $meta as $key => $value ) {
				if ( is_scalar( $value ) ) {
					$body .= sprintf( '<tr><td style="padding: 5px 0; font-weight: bold;">%s:</td><td>%s</td></tr>', esc_html( ucwords( str_replace( array( '_', '-' ), ' ', $key ) ) ), esc_html( $value ) );
				}
			}
		}

		$body .= '</table>';
		$body .= '</div>';
		$body .= '<div style="background-color: #f9f9f9; padding: 15px; text-align: center; font-size: 12px; color: #888; border-top: 1px solid #eee;">';
		/* translators: %s: Site Name */
		$body .= sprintf( __( 'This email was generated automatically by the Clicks Site Monitoring and Audit Logs plugin installed on %s.', 'clicks-site-monitoring-audit-logs' ), esc_html( $site_name ) );
		$body .= '</div></div></body></html>';

		$status = wp_mail( $to, $subject, $body, $headers );

		$payload = array(
			'to'      => $to,
			'subject' => $subject,
		);

		if ( $status ) {
			$this->log_delivery( 'email', $event_type, $payload, 'sent' );
			return true;
		} else {
			$this->log_delivery( 'email', $event_type, $payload, 'failed', __( 'wp_mail failed to send.', 'clicks-site-monitoring-audit-logs' ) );
			return false;
		}
	}
}




