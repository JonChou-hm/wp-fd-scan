<?php
/**
 * Help from owldraft.com: three things the site owner can ask for, none on
 * by default. Nothing here calls owldraft.com until they click or tick it.
 *
 *   Deliverability check  A button next to the test email. The test goes to
 *                         check@owldraft.com instead of the owner's inbox,
 *                         and the result (what SPF, DKIM and DMARC said when
 *                         it arrived) is read back by a one-off token.
 *   Watch subscriber      first-subscriber@owldraft.com on the list, like any
 *                         reader. Ticked = the subscriber is there and active;
 *                         there is no other setting, so deleting it on the
 *                         Subscribers screen unticks it too.
 *   Send reports          After each newsletter, one short POST: site address,
 *                         plugin version, the sender's domain, how many it went
 *                         to, and Resend's error when it failed. No reader
 *                         addresses, no post content.
 *
 * The other end is the owldraft-newsletter-watch Worker, on
 * api.owldraft.com/newsletter/. The readme's External services lists all three.
 *
 * @package Owldraft_Newsletter
 */

defined( 'ABSPATH' ) || exit;

final class Owldraft_Newsletter_Watch {

	const API = 'https://api.owldraft.com/newsletter/v1';

	const CHECK_TO = 'check@owldraft.com';

	const SUBSCRIBER = 'first-subscriber@owldraft.com';

	/** {reports: bool}. The watch subscriber is the list itself, not a setting. */
	const OPTION = 'owldraft_newsletter_watch';

	/** Per user: the running deliverability check, {token, from, time, result}. */
	const CHECK = 'owldraft_newsletter_check_';

	/** A check that has not arrived after this long has failed. */
	const CHECK_WAIT = 5 * MINUTE_IN_SECONDS;

	public function __construct() {
		add_action( 'owldraft_newsletter_sent', array( __CLASS__, 'report' ), 10, 2 );
		add_action( 'wp_ajax_owldraft_newsletter_check', array( __CLASS__, 'ajax_check' ) );
	}

	/* ---------------------------------------------------------------------
	 * The watch subscriber.
	 * ------------------------------------------------------------------ */

	/** @return bool first-subscriber@owldraft.com is on the list and active. */
	public static function is_watching() {
		$row = Owldraft_Newsletter_Subscribers::get_by_email( self::SUBSCRIBER );

		return $row && 'active' === $row->status;
	}

	/**
	 * Tick: add it, or bring it back to active (the owner's yes overrides an
	 * unsubscribe at Resend). Untick: delete it, here and at Resend.
	 *
	 * @return true|WP_Error
	 */
	public static function set_watching( $on ) {
		$row = Owldraft_Newsletter_Subscribers::get_by_email( self::SUBSCRIBER );

		if ( ! $on ) {
			return ! $row || Owldraft_Newsletter_Subscribers::delete( $row->id ) ? true : new WP_Error( 'owldraft_newsletter_db', __( 'The subscriber could not be removed.', 'owldraft-newsletter' ) );
		}

		if ( ! $row ) {
			$id = Owldraft_Newsletter_Subscribers::add( self::SUBSCRIBER, 'active', 'owldraft', 'Owldraft' );

			return is_wp_error( $id ) ? $id : true;
		}

		if ( 'active' !== $row->status ) {
			Owldraft_Newsletter_Sync::consent( self::SUBSCRIBER );
			Owldraft_Newsletter_Subscribers::set_status( $row->id, 'active' );
		}

		return true;
	}

	/* ---------------------------------------------------------------------
	 * Send reports.
	 * ------------------------------------------------------------------ */

	/** @return bool */
	public static function reports_on() {
		$stored = get_option( self::OPTION, array() );

		return is_array( $stored ) && ! empty( $stored['reports'] );
	}

	public static function set_reports( $on ) {
		update_option( self::OPTION, array( 'reports' => (bool) $on ), true );
	}

	/**
	 * After every newsletter, if the owner said yes. Fire and forget: a slow
	 * owldraft.com never slows down publishing.
	 *
	 * @param WP_Post $post
	 * @param array   $record Owldraft_Newsletter_Send's record.
	 */
	public static function report( $post, $record ) {
		if ( ! self::reports_on() || ! is_array( $record ) ) {
			return;
		}

		wp_remote_post(
			self::API . '/sent',
			array(
				'timeout'  => 5,
				'blocking' => false,
				'headers'  => array( 'Content-Type' => 'application/json' ),
				'body'     => wp_json_encode(
					array(
						'site'      => home_url( '/' ),
						'version'   => OWLDRAFT_NEWSLETTER_VERSION,
						'domain'    => Owldraft_Newsletter_Addresses::domain_of( Owldraft_Newsletter_Addresses::get( 'nl' ) ),
						'status'    => 'sent' === $record['status'] ? 'sent' : 'failed',
						'count'     => isset( $record['count'] ) ? (int) $record['count'] : 0,
						'watched'   => self::is_watching(),
						'error'     => isset( $record['error'] ) ? (string) $record['error'] : '',
						'broadcast' => isset( $record['broadcast'] ) ? (string) $record['broadcast'] : '',
					)
				),
			)
		);
	}

	/* ---------------------------------------------------------------------
	 * Deliverability check.
	 * ------------------------------------------------------------------ */

	/**
	 * Send the test email to check@owldraft.com, named by a fresh token.
	 *
	 * @param string $from The sender address.
	 * @return true|WP_Error
	 */
	public static function start_check( $from ) {
		$token = bin2hex( random_bytes( 16 ) );
		$site  = wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES );
		/* translators: %s: site name. */
		$subject = sprintf( __( 'Deliverability check from %s', 'owldraft-newsletter' ), $site );
		$line    = __( 'This email checks that inboxes trust mail from this site: SPF, DKIM and DMARC. It was sent by Owldraft Newsletter to owldraft.com, which reads the result back to the site.', 'owldraft-newsletter' );

		$id = Owldraft_Newsletter_Resend::send_email(
			array(
				'from'    => $from,
				'to'      => self::CHECK_TO,
				'subject' => $subject,
				'html'    => '<p>' . esc_html( $line ) . '</p><p>' . esc_html( home_url( '/' ) ) . '</p>',
				'text'    => $line . "\n\n" . home_url( '/' ),
				'headers' => array( 'X-Owldraft-Check' => $token ),
			)
		);

		if ( is_wp_error( $id ) ) {
			return $id;
		}

		set_transient(
			self::CHECK . get_current_user_id(),
			array(
				'token'  => $token,
				'from'   => $from,
				'time'   => time(),
				'result' => null,
			),
			DAY_IN_SECONDS
		);

		return true;
	}

	/**
	 * The current user's last check. Asks owldraft.com while it is waiting;
	 * once the email has arrived the answer is kept and never asked again.
	 *
	 * @return array|null {from, time, state: waiting|arrived|lost, result}, null when there is none.
	 */
	public static function check() {
		$key   = self::CHECK . get_current_user_id();
		$check = get_transient( $key );

		if ( ! is_array( $check ) || empty( $check['token'] ) ) {
			return null;
		}

		if ( null === $check['result'] ) {
			$response = wp_remote_get( self::API . '/check/' . $check['token'], array( 'timeout' => 5 ) );
			$data     = is_wp_error( $response ) ? null : json_decode( (string) wp_remote_retrieve_body( $response ), true );

			if ( is_array( $data ) && ! empty( $data['received'] ) ) {
				$check['result'] = array_map( 'strval', array_intersect_key( $data, array_flip( array( 'at', 'from', 'spf', 'dkim', 'dmarc', 'policy' ) ) ) );
				set_transient( $key, $check, DAY_IN_SECONDS );
			}
		}

		if ( null !== $check['result'] ) {
			$check['state'] = 'arrived';
		} else {
			$check['state'] = time() - (int) $check['time'] > self::CHECK_WAIT ? 'lost' : 'waiting';
		}

		return $check;
	}

	/** The Setup screen polls this while a check is waiting. */
	public static function ajax_check() {
		check_ajax_referer( 'owldraft_newsletter_check' );

		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( null, 403 );
		}

		$check = self::check();

		wp_send_json_success( array( 'state' => $check ? $check['state'] : '' ) );
	}

	/**
	 * What each result means, and what to do about it.
	 *
	 * @param array $result spf, dkim, dmarc, policy.
	 * @return array<string,array{label:string,ok:bool,value:string,help:string}>
	 */
	public static function explain( array $result ) {
		$spf    = isset( $result['spf'] ) ? $result['spf'] : '';
		$dkim   = isset( $result['dkim'] ) ? $result['dkim'] : '';
		$dmarc  = isset( $result['dmarc'] ) ? $result['dmarc'] : '';
		$policy = isset( $result['policy'] ) ? $result['policy'] : '';

		return array(
			'spf'   => array(
				'label' => 'SPF',
				'ok'    => 'pass' === $spf,
				'value' => '' === $spf ? 'none' : $spf,
				'help'  => 'pass' === $spf
					? __( 'Resend is allowed to send for your domain.', 'owldraft-newsletter' )
					: __( 'The SPF (TXT) record on your sending domain is missing or wrong. Compare it with the DNS records in step 2.', 'owldraft-newsletter' ),
			),
			'dkim'  => array(
				'label' => 'DKIM',
				'ok'    => 'pass' === $dkim,
				'value' => '' === $dkim ? 'none' : $dkim,
				'help'  => 'pass' === $dkim
					? __( 'The email is signed by your own domain.', 'owldraft-newsletter' )
					: __( 'No valid signature from your domain. The resend._domainkey record in step 2 is missing or wrong.', 'owldraft-newsletter' ),
			),
			'dmarc' => array(
				'label' => 'DMARC',
				'ok'    => 'pass' === $dmarc,
				/* translators: %s: DMARC policy, e.g. none, quarantine, reject. */
				'value' => 'pass' === $dmarc && '' !== $policy ? sprintf( __( 'pass, p=%s', 'owldraft-newsletter' ), $policy ) : ( '' === $dmarc ? 'none' : $dmarc ),
				'help'  => 'pass' === $dmarc
					? __( 'Inboxes can tell your mail really comes from you.', 'owldraft-newsletter' )
					: ( 'fail' === $dmarc
						? __( 'SPF or DKIM passed, but not for the domain in your From address. Send from the domain you verified in step 2.', 'owldraft-newsletter' )
						: __( 'No DMARC record. Add the one recommended under your domain in step 2: Gmail and Yahoo trust a domain more with one.', 'owldraft-newsletter' ) ),
			),
		);
	}
}
