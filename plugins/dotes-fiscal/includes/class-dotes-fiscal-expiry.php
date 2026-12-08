<?php
/**
 * Expiry alerts of the certificate: a notice in the dashboard and a daily
 * e-mail to the site administrator at 30, 15 and 7 days and on the day it
 * expires. Each alert goes once per certificate (keyed by its fingerprint).
 *
 * @package DotesFiscal
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Expiry alerts.
 */
class Dotes_Fiscal_Expiry {

	const HOOK       = 'dotes_fiscal_daily';
	const SENT       = 'dotes_fiscal_expiry_sent';
	const DISMISSED  = 'dotes_fiscal_dismissed';
	const THRESHOLDS = array( 30, 15, 7, 0 );

	/**
	 * Hooks.
	 */
	public static function init() {
		add_action( self::HOOK, array( __CLASS__, 'run' ) );
		add_action( 'admin_init', array( __CLASS__, 'schedule' ) );
		add_action( 'admin_notices', array( __CLASS__, 'notice' ) );
		add_action( 'admin_post_dotes_fiscal_dismiss_expiry', array( __CLASS__, 'dismiss' ) );
	}

	/**
	 * Schedules the daily check (once).
	 */
	public static function schedule() {
		if ( ! wp_next_scheduled( self::HOOK ) ) {
			wp_schedule_event( time() + HOUR_IN_SECONDS, 'daily', self::HOOK );
		}
	}

	/**
	 * Alert threshold reached for a number of days left (null when none).
	 *
	 * @param int  $days    Days left.
	 * @param bool $expired Whether it expired.
	 * @return int|null
	 */
	public static function threshold( $days, $expired = false ) {
		if ( $expired ) {
			return 0;
		}
		$reached = null;
		foreach ( self::THRESHOLDS as $threshold ) {
			if ( $days <= $threshold ) {
				$reached = $threshold;
			}
		}
		return $reached;
	}

	/**
	 * Daily check: sends the e-mail of the threshold reached, once.
	 *
	 * @return bool Whether an e-mail was sent.
	 */
	public static function run() {
		$status = Dotes_Fiscal_Certificate::status();
		if ( 'none' === $status['state'] || 'missing_file' === $status['state'] ) {
			return false;
		}
		$expired   = 'expired' === $status['state'];
		$threshold = self::threshold( (int) $status['days_left'], $expired );
		if ( null === $threshold ) {
			return false;
		}

		$fingerprint = (string) $status['fingerprint'];
		$sent        = get_option( self::SENT, array() );
		$sent        = is_array( $sent ) ? $sent : array();
		if ( isset( $sent[ $fingerprint ][ $threshold ] ) ) {
			return false;
		}

		// A certificate uploaded with 10 days left gets the 15-day alert, not the 30-day one too.
		foreach ( self::THRESHOLDS as $level ) {
			if ( $level >= $threshold ) {
				$sent[ $fingerprint ][ $level ] = time();
			}
		}
		// Keeps only the current certificate.
		$sent = array( $fingerprint => $sent[ $fingerprint ] );
		update_option( self::SENT, $sent, false );

		return self::send( $status, $expired );
	}

	/**
	 * Text of the alert.
	 *
	 * @param array $status  Status of the certificate.
	 * @param bool  $expired Whether it expired.
	 * @return string
	 */
	public static function message( $status, $expired ) {
		$date = wp_date( get_option( 'date_format' ), (int) $status['valid_to'] );
		$days = (int) $status['days_left'];
		if ( $expired ) {
			/* translators: %s: date. */
			return sprintf( __( 'The A1 digital certificate of the store expired on %s. Invoices (NF-e) cannot be issued with it.', 'dotes-fiscal' ), $date );
		}
		if ( 0 === $days ) {
			/* translators: %s: date. */
			return sprintf( __( 'The A1 digital certificate of the store expires today (%s).', 'dotes-fiscal' ), $date );
		}
		/* translators: 1: number of days, 2: date. */
		return sprintf( _n( 'The A1 digital certificate of the store expires in %1$d day, on %2$s.', 'The A1 digital certificate of the store expires in %1$d days, on %2$s.', $days, 'dotes-fiscal' ), $days, $date );
	}

	/**
	 * Sends the e-mail to the site administrator.
	 *
	 * @param array $status  Status of the certificate.
	 * @param bool  $expired Whether it expired.
	 * @return bool
	 */
	private static function send( $status, $expired ) {
		$site = wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES );
		/* translators: %s: site name. */
		$subject = sprintf( __( '[%s] The digital certificate of the store is expiring', 'dotes-fiscal' ), $site );
		if ( $expired ) {
			/* translators: %s: site name. */
			$subject = sprintf( __( '[%s] The digital certificate of the store expired', 'dotes-fiscal' ), $site );
		}

		$lines = array(
			self::message( $status, $expired ),
			'',
			/* translators: %s: certificate holder. */
			sprintf( __( 'Holder: %s', 'dotes-fiscal' ), $status['holder'] ),
			/* translators: %s: CNPJ. */
			sprintf( __( 'CNPJ: %s', 'dotes-fiscal' ), dotes_fiscal_format_cnpj( (string) $status['cnpj'] ) ),
			'',
			__( 'Renew it with your certificate authority and upload the new .pfx file in Dotes Fiscal > Certificate:', 'dotes-fiscal' ),
			dotes_fiscal_page_url( 'certificate' ),
			'',
			__( 'This message was sent by the Dotes Fiscal plugin of your store.', 'dotes-fiscal' ),
		);

		/**
		 * Filters who receives the expiry alerts (default: the site administration e-mail).
		 *
		 * @param string|string[] $to Recipients.
		 */
		$to = apply_filters( 'dotes_fiscal_expiry_recipients', get_option( 'admin_email' ) );

		return (bool) wp_mail( $to, $subject, implode( "\n", $lines ) );
	}

	/**
	 * Admin notice while the certificate is within 30 days of expiry or expired.
	 */
	public static function notice() {
		if ( ! current_user_can( dotes_fiscal_capability() ) ) {
			return;
		}
		$status = Dotes_Fiscal_Certificate::status();
		if ( 'none' === $status['state'] || 'missing_file' === $status['state'] ) {
			return;
		}
		$expired   = 'expired' === $status['state'];
		$threshold = self::threshold( (int) $status['days_left'], $expired );
		if ( null === $threshold ) {
			return;
		}
		$key       = $status['fingerprint'] . ':' . $threshold;
		$dismissed = (array) get_user_meta( get_current_user_id(), self::DISMISSED, true );
		if ( in_array( $key, $dismissed, true ) ) {
			return;
		}

		$dismiss = wp_nonce_url( admin_url( 'admin-post.php?action=dotes_fiscal_dismiss_expiry&key=' . rawurlencode( $key ) ), 'dotes_fiscal_dismiss_expiry' );
		printf(
			'<div class="notice %1$s"><p><strong>%2$s</strong> %3$s <a href="%4$s">%5$s</a> · <a href="%6$s">%7$s</a></p></div>',
			esc_attr( $expired || $threshold <= 7 ? 'notice-error' : 'notice-warning' ),
			esc_html__( 'Dotes Fiscal:', 'dotes-fiscal' ),
			esc_html( self::message( $status, $expired ) ),
			esc_url( dotes_fiscal_page_url( 'certificate' ) ),
			esc_html__( 'Upload the renewed certificate', 'dotes-fiscal' ),
			esc_url( $dismiss ),
			esc_html__( 'Dismiss', 'dotes-fiscal' )
		);
	}

	/**
	 * Dismisses the notice of one threshold for the current user.
	 */
	public static function dismiss() {
		if ( ! current_user_can( dotes_fiscal_capability() ) ) {
			wp_die( esc_html__( 'You are not allowed to do this.', 'dotes-fiscal' ), 403 );
		}
		check_admin_referer( 'dotes_fiscal_dismiss_expiry' );
		$key = isset( $_GET['key'] ) ? sanitize_text_field( wp_unslash( $_GET['key'] ) ) : '';
		if ( preg_match( '/^[0-9a-f]{64}:\d{1,2}$/', $key ) ) {
			$dismissed   = array_filter( (array) get_user_meta( get_current_user_id(), self::DISMISSED, true ) );
			$dismissed[] = $key;
			update_user_meta( get_current_user_id(), self::DISMISSED, array_values( array_unique( array_slice( $dismissed, -20 ) ) ) );
		}
		wp_safe_redirect( wp_get_referer() ? wp_get_referer() : admin_url() );
		exit;
	}
}
