<?php
/**
 * DadsFam AI for email — the weekly letter.
 *
 * Off until switched on. Every Monday morning: whether email worked this
 * week, what failed and why, what the Brain fixed by itself, what is
 * waiting for you, and what your site sends. Sent by the site itself,
 * through its own mail settings, to the address you choose.
 *
 * @package DadsFam_SMTP
 * @since   2.2.0
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Builds and sends the weekly letter.
 */
final class DFSMTP_Brain_Letter {

	/**
	 * Send the letter.
	 *
	 * @param string $to Recipient (defaults to the setting, then the admin email).
	 * @return bool Sent.
	 */
	public static function send( string $to = '' ): bool {
		$s  = DFSMTP_Brain::settings();
		$to = sanitize_email( '' !== $to ? $to : (string) $s['letter_to'] );
		if ( ! is_email( $to ) ) {
			$to = (string) get_option( 'admin_email' );
		}
		if ( ! is_email( $to ) ) {
			return false;
		}
		$site = wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES );
		/* translators: %s: site name. */
		$subject = sprintf( __( 'Your email this week — %s', 'dadsfam-email-smtp' ), $site );

		DFSMTP_Mailer::instance()->tag_next( 'letter' );
		return (bool) wp_mail( $to, $subject, self::build(), array( 'Content-Type: text/html; charset=UTF-8' ) );
	}

	/**
	 * The letter's HTML.
	 *
	 * @return string
	 */
	public static function build(): string {
		DFSMTP_Brain_Pulse::snapshot( true );
		$status = DFSMTP_Brain::status();
		$pulse  = DFSMTP_Brain_Pulse::snapshot();
		$t      = (array) ( $pulse['totals'] ?? array() );
		$site   = get_bloginfo( 'name' );
		$colour = array(
			'good' => '#059669',
			'warn' => '#d97706',
			'bad'  => '#dc2626',
		);
		$accent = $colour[ $status['state'] ] ?? '#2563eb';

		$h  = '<!DOCTYPE html><html><head><meta charset="UTF-8"><meta name="viewport" content="width=device-width,initial-scale=1"></head>';
		$h .= '<body style="margin:0;padding:0;background:#eef2f7;font-family:-apple-system,BlinkMacSystemFont,\'Segoe UI\',Roboto,Helvetica,Arial,sans-serif;color:#0f172a;">';
		$h .= '<table width="100%" cellpadding="0" cellspacing="0" style="background:#eef2f7;padding:28px 12px;"><tr><td align="center">';
		$h .= '<table width="600" cellpadding="0" cellspacing="0" style="max-width:600px;width:100%;background:#ffffff;border-radius:16px;overflow:hidden;box-shadow:0 10px 30px rgba(15,23,42,.08);">';

		// Header: the site's name, the answer, the score.
		$h .= '<tr><td style="background:#0f172a;background-image:linear-gradient(135deg,#0f172a,#1e293b 55%,#312e81);padding:28px 32px;">';
		$h .= '<div style="font-size:12px;letter-spacing:.08em;text-transform:uppercase;color:#a5b4fc;font-weight:700;">' . esc_html__( 'Your email this week', 'dadsfam-email-smtp' ) . ' · ' . esc_html( $site ) . '</div>';
		$h .= '<div style="font-size:22px;line-height:1.3;font-weight:800;color:#ffffff;margin-top:10px;">' . esc_html( $status['headline'] ) . '</div>';
		if ( '' !== $status['sub'] ) {
			$h .= '<div style="font-size:14px;line-height:1.55;color:#cbd5e1;margin-top:8px;">' . esc_html( $status['sub'] ) . '</div>';
		}
		$h .= '<div style="margin-top:16px;display:inline-block;padding:6px 14px;border-radius:999px;background:' . esc_attr( $accent ) . ';color:#fff;font-weight:800;font-size:13px;">';
		/* translators: %d: score out of 100. */
		$h .= esc_html( sprintf( __( 'Email health %d / 100', 'dadsfam-email-smtp' ), (int) $status['score'] ) ) . '</div>';
		$h .= '</td></tr>';

		// Numbers.
		$h    .= '<tr><td style="padding:24px 32px 6px;"><table width="100%" cellpadding="0" cellspacing="0"><tr>';
		$tiles = array(
			array( number_format_i18n( (int) ( $t['sent_7d'] ?? 0 ) ), __( 'delivered', 'dadsfam-email-smtp' ), '#2563eb' ),
			array( number_format_i18n( (int) ( $t['failed_7d'] ?? 0 ) ), __( 'failed', 'dadsfam-email-smtp' ), (int) ( $t['failed_7d'] ?? 0 ) > 0 ? '#dc2626' : '#059669' ),
			array( DFSMTP_Brain_Pulse::rate_text( $t ), __( 'success', 'dadsfam-email-smtp' ), '#4f46e5' ),
		);
		if ( (int) ( $t['bounced_7d'] ?? 0 ) > 0 ) {
			// Read from the mailbox when "Bounces after sending" is on (2.3.0).
			$tiles[] = array( number_format_i18n( (int) $t['bounced_7d'] ), __( 'bounced', 'dadsfam-email-smtp' ), '#be123c' );
		}
		$opens = self::opens();
		if ( $opens > 0 ) {
			// Only when open tracking (PRO) is counting: zero would mislead.
			$tiles[] = array( number_format_i18n( $opens ), __( 'opened', 'dadsfam-email-smtp' ), '#0891b2' );
		}
		foreach ( $tiles as $tile ) {
			$h .= '<td align="center" style="padding:6px;"><div style="background:#f8fafc;border:1px solid #e2e8f0;border-radius:12px;padding:14px 6px;">';
			$h .= '<div style="font-size:26px;font-weight:800;color:' . esc_attr( $tile[2] ) . ';">' . esc_html( $tile[0] ) . '</div>';
			$h .= '<div style="font-size:11px;font-weight:700;letter-spacing:.06em;text-transform:uppercase;color:#64748b;margin-top:4px;">' . esc_html( $tile[1] ) . '</div></div></td>';
		}
		$h .= '</tr></table></td></tr>';

		// What needs you.
		$find = DFSMTP_Brain::findings();
		if ( ! empty( $find ) ) {
			$h .= self::section( __( 'Needs you', 'dadsfam-email-smtp' ) );
			foreach ( array_slice( $find, 0, 4 ) as $f ) {
				$h .= self::item( $f['title'], $f['text'], '#dc2626' );
			}
		}

		// What failed and why.
		$why = self::failure_reasons();
		if ( ! empty( $why ) ) {
			$h .= self::section( __( 'Why emails failed', 'dadsfam-email-smtp' ) );
			foreach ( $why as $w ) {
				/* translators: %d: number of emails. */
				$h .= self::item( $w['title'], sprintf( _n( '%d email.', '%d emails.', $w['count'], 'dadsfam-email-smtp' ), $w['count'] ) . ' ' . $w['what'], '#d97706' );
			}
		}

		// What it did by itself: fixes on Autopilot, and what it noticed or worked out.
		$did = array_filter( DFSMTP_Brain::diary(), static fn( $e ) => (int) $e['at'] > time() - WEEK_IN_SECONDS && in_array( $e['by'], array( 'autopilot', 'ai' ), true ) );
		if ( ! empty( $did ) ) {
			$h .= self::section( __( 'What I did by myself', 'dadsfam-email-smtp' ) );
			foreach ( array_slice( array_reverse( $did ), 0, 5 ) as $e ) {
				$h .= self::item( (string) $e['title'], (string) $e['message'] . ( ! empty( $e['undone'] ) ? ' ' . __( '(Since undone.)', 'dadsfam-email-smtp' ) : '' ), '#059669' );
			}
		}

		// What the site sends.
		$streams = array_slice( (array) ( $pulse['streams'] ?? array() ), 0, 6 );
		if ( ! empty( $streams ) ) {
			$h .= self::section( __( 'What your site sent', 'dadsfam-email-smtp' ) );
			$h .= '<tr><td style="padding:0 32px 6px;"><table width="100%" cellpadding="0" cellspacing="0" style="font-size:14px;">';
			foreach ( $streams as $st ) {
				if ( (int) $st['n7'] <= 0 ) {
					continue;
				}
				$h .= '<tr><td style="padding:7px 0;border-bottom:1px solid #f1f5f9;">' . esc_html( $st['label'] ) . '</td>';
				$h .= '<td align="right" style="padding:7px 0;border-bottom:1px solid #f1f5f9;font-weight:700;">' . esc_html( number_format_i18n( (int) $st['n7'] ) );
				if ( (int) $st['failed7'] > 0 ) {
					/* translators: %d: failed. */
					$h .= ' <span style="color:#dc2626;font-weight:600;">' . esc_html( sprintf( __( '(%d failed)', 'dadsfam-email-smtp' ), (int) $st['failed7'] ) ) . '</span>';
				}
				$h .= '</td></tr>';
			}
			$h .= '</table></td></tr>';
		}

		// Footer.
		$h .= '<tr><td style="padding:22px 32px 28px;">';
		$h .= '<a href="' . esc_url( admin_url( 'admin.php?page=dfsmtp-brain' ) ) . '" style="display:inline-block;background:#4f46e5;background-image:linear-gradient(135deg,#2563eb,#7c3aed);color:#ffffff;text-decoration:none;font-weight:800;font-size:14px;padding:12px 20px;border-radius:10px;">' . esc_html__( 'Open DadsFam AI', 'dadsfam-email-smtp' ) . '</a>';
		$h .= '<div style="font-size:12px;color:#94a3b8;margin-top:16px;line-height:1.5;">' . esc_html__( 'Sent by your own website, from its own email log. Nothing about your email is sent anywhere else. Switch this letter off on the DadsFam AI screen.', 'dadsfam-email-smtp' ) . '</div>';
		$h .= '</td></tr></table></td></tr></table></body></html>';
		return $h;
	}

	/**
	 * Emails opened this week (counted only when open tracking is on).
	 *
	 * @return int
	 */
	private static function opens(): int {
		global $wpdb;
		$table = esc_sql( $wpdb->prefix . 'dfsmtp_log' );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- this plugin's own log table.
		return (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$table} WHERE open_count > 0 AND sent_at >= DATE_SUB( NOW(), INTERVAL 7 DAY )" );
	}

	/**
	 * The most common reasons emails failed this week.
	 *
	 * @return array[] title, what, count.
	 */
	public static function failure_reasons(): array {
		global $wpdb;
		$table = esc_sql( $wpdb->prefix . 'dfsmtp_log' );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- this plugin's own log table.
		$rows = $wpdb->get_results( "SELECT error_msg, to_email FROM {$table} WHERE status = 'failed' AND sent_at >= DATE_SUB( NOW(), INTERVAL 7 DAY ) ORDER BY id DESC LIMIT 300" );
		$by   = array();
		foreach ( (array) $rows as $row ) {
			$r = DFSMTP_Brain_Errors::read( (string) $row->error_msg, array( 'to' => (string) $row->to_email ) );
			if ( ! isset( $by[ $r['id'] ] ) ) {
				$by[ $r['id'] ] = array(
					'id'    => $r['id'],
					'title' => $r['title'],
					'what'  => $r['what'],
					'steps' => $r['steps'],
					'count' => 0,
				);
			}
			++$by[ $r['id'] ]['count'];
		}
		usort( $by, static fn( $a, $b ) => $b['count'] <=> $a['count'] );
		return array_slice( array_values( $by ), 0, 4 );
	}

	/**
	 * A section heading row.
	 *
	 * @param string $title Title.
	 * @return string
	 */
	private static function section( string $title ): string {
		return '<tr><td style="padding:20px 32px 8px;font-size:12px;letter-spacing:.08em;text-transform:uppercase;font-weight:800;color:#475569;">' . esc_html( $title ) . '</td></tr>';
	}

	/**
	 * One item row with a coloured edge.
	 *
	 * @param string $title  Title.
	 * @param string $text   Text.
	 * @param string $colour Edge colour.
	 * @return string
	 */
	private static function item( string $title, string $text, string $colour ): string {
		return '<tr><td style="padding:4px 32px;"><div style="border-left:4px solid ' . esc_attr( $colour ) . ';background:#f8fafc;border-radius:8px;padding:10px 14px;">'
			. '<div style="font-weight:800;font-size:14px;">' . esc_html( $title ) . '</div>'
			. '<div style="font-size:13px;line-height:1.55;color:#475569;margin-top:3px;">' . esc_html( $text ) . '</div></div></td></tr>';
	}
}
