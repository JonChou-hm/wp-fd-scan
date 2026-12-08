<?php
/**
 * The weekly email: what SEO Audit & Fix found, changed and measured.
 *
 * The numbers come from the backend (GET /plugin/report/weekly); the email is
 * built and sent here, with wp_mail, so it comes from the customer's own site
 * and needs no mail provider on our side. Bing numbers are added locally,
 * because the Bing key never leaves this site.
 *
 * @package StudioMeta_SEO_Audit_Fix
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class SMSEO_Report {

	const HOOK = 'smseo_weekly_report';

	public static function init() {
		add_action( self::HOOK, array( __CLASS__, 'send_scheduled' ) );
		add_action( 'admin_init', array( __CLASS__, 'maybe_preview' ) );
		add_action( 'init', array( __CLASS__, 'schedule' ) );
	}

	public static function enabled() {
		return (bool) get_option( 'smseo_weekly_report', 1 );
	}

	/** Where it goes: the configured address, else the site admin email. */
	public static function recipient() {
		$to = sanitize_email( (string) get_option( 'smseo_report_email', '' ) );
		return $to ? $to : get_option( 'admin_email' );
	}

	/** Mondays at 08:00 site time. */
	public static function schedule() {
		if ( ! self::enabled() ) {
			wp_clear_scheduled_hook( self::HOOK );
			return;
		}
		if ( wp_next_scheduled( self::HOOK ) ) {
			return;
		}
		$next = new DateTime( 'next monday 08:00', wp_timezone() );
		wp_schedule_event( $next->getTimestamp(), 'weekly', self::HOOK );
	}

	public static function send_scheduled() {
		if ( self::enabled() && SMSEO_License::is_connected() ) {
			self::send( self::recipient() );
		}
	}

	/** @return array{ok:bool,message:string} */
	public static function send( $to ) {
		$built = self::build();
		if ( ! $built['ok'] ) {
			return array( 'ok' => false, 'message' => $built['message'] );
		}
		$sent = wp_mail( $to, $built['subject'], $built['html'], array( 'Content-Type: text/html; charset=UTF-8' ) );
		if ( $sent ) {
			update_option( 'smseo_report_last_sent', time(), false );
		}
		return array(
			'ok'      => (bool) $sent,
			'message' => $sent ? '' : __( 'WordPress could not send the email. Check that this site can send mail (many hosts need an SMTP plugin).', 'studiometa-seo-audit-fix' ),
		);
	}

	/** Admins can open the email in the browser: ?page=smseo&smseo_report_preview=1 */
	public static function maybe_preview() {
		if ( empty( $_GET['smseo_report_preview'] ) || ! current_user_can( 'manage_options' ) ) { // phpcs:ignore WordPress.Security.NonceVerification
			return;
		}
		// &sample=1 fills every section with example numbers, to check the design.
		$built = self::build( empty( $_GET['sample'] ) ? null : self::sample_data() ); // phpcs:ignore WordPress.Security.NonceVerification
		// Without this the browser showed last visit's numbers on reload.
		nocache_headers();
		header( 'Content-Type: text/html; charset=utf-8' );
		echo $built['ok'] ? $built['html'] : esc_html( $built['message'] ); // phpcs:ignore WordPress.Security.EscapeOutput -- built from escaped parts.
		exit;
	}

	/** @return array{ok:bool,subject?:string,html?:string,message?:string} */
	public static function build( $d = null ) {
		if ( null === $d ) {
			$r = SMSEO_Plugin::get_instance()->api->get( '/plugin/report/weekly' );
			if ( ! $r['ok'] ) {
				return array( 'ok' => false, 'message' => $r['message'] );
			}
			$d = $r['data'];
		}
		$site = wp_parse_url( home_url(), PHP_URL_HOST );

		$score = isset( $d['score']['now'] ) ? (int) $d['score']['now'] : null;
		$prev  = isset( $d['score']['week_ago'] ) ? (int) $d['score']['week_ago'] : null;

		$subject = $score !== null
			/* translators: 1: site host, 2: score, 3: change */
			? trim( sprintf( __( 'SEO Audit & Fix weekly: %1$s scores %2$d %3$s', 'studiometa-seo-audit-fix' ), $site, $score, self::delta_text( $score, $prev ) ) )
			/* translators: %s: site host */
			: sprintf( __( 'SEO Audit & Fix weekly: %s', 'studiometa-seo-audit-fix' ), $site );

		$fixes_url = admin_url( 'admin.php?page=smseo&tab=fixes' );
		$from      = wp_date( 'M j', strtotime( $d['period']['from'] ) );
		$to        = wp_date( 'M j, Y', strtotime( $d['period']['to'] ) );
		$blocks    = array();

		// ── 1. Waiting for you: the Tasks list, the part that needs a person ──
		// From the same list as the Tasks tab, so the email and the screen
		// name the same work. The fixes count below is the fallback when the
		// list cannot be read.
		$tasks = isset( $d['tasks'] ) ? (array) $d['tasks'] : self::waiting_tasks();
		if ( $tasks ) {
			$rows = '';
			foreach ( array_slice( $tasks, 0, 6 ) as $task ) {
				$owner = ! empty( $task['ready'] )
					? __( 'Waiting for your OK', 'studiometa-seo-audit-fix' )
					: ( 'outside' === $task['owner'] ? __( 'Outside the site', 'studiometa-seo-audit-fix' ) : __( 'You do it', 'studiometa-seo-audit-fix' ) );
				$rows .= self::row( '&#9679;', ! empty( $task['ready'] ) ? self::C_ACCENT : '#d97706', (string) $task['title'], $owner . ( ! empty( $task['count_label'] ) ? ' · ' . $task['count_label'] : '' ) );
			}
			$blocks[] = '<tr><td style="padding:0 0 16px">'
				. '<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="background:#fffbeb;border:2px solid #f59e0b;border-radius:12px">'
				. '<tr><td style="padding:18px 20px">'
				. '<div style="font-size:12px;font-weight:700;letter-spacing:.06em;text-transform:uppercase;color:#b45309;margin-bottom:10px">' . esc_html__( 'Waiting for you', 'studiometa-seo-audit-fix' ) . '</div>'
				. '<table role="presentation" width="100%" cellpadding="0" cellspacing="0">' . $rows . '</table>'
				. self::button( admin_url( 'admin.php?page=smseo&tab=tasks' ), __( 'See all tasks', 'studiometa-seo-audit-fix' ), '#d97706' )
				. '</td></tr></table></td></tr>';
		}

		// ── 1b. What the autopilot did this week ────────────────────────
		$ap = $d['autopilot'] ?? null;
		if ( $ap ) {
			$lines = SMSEO_Autopilot::describe_run( (array) ( $ap['actions'] ?? array() ), (array) ( $ap['skipped'] ?? array() ) );
			if ( $lines ) {
				$body = '';
				foreach ( $lines as $line ) {
					$body .= '<p style="margin:0 0 6px;font-size:14px;color:#0f172a">' . esc_html( $line ) . '</p>';
				}
				$blocks[] = self::card( __( 'This week the plugin', 'studiometa-seo-audit-fix' ), $body );
			}
		}

		$waiting = (int) ( $d['waiting']['drafts'] ?? 0 );
		$regress = (int) ( $d['waiting']['regressions'] ?? 0 );
		if ( ! $tasks && ( $waiting || $regress ) ) {
			$lines = '';
			if ( $regress ) {
				$lines .= self::callout_line(
					self::C_BAD,
					$regress,
					_n( 'change may have hurt traffic', 'changes may have hurt traffic', $regress, 'studiometa-seo-audit-fix' )
				);
			}
			if ( $waiting ) {
				$lines .= self::callout_line(
					self::C_ACCENT,
					$waiting,
					_n( 'suggested fix is waiting for you', 'suggested fixes are waiting for you', $waiting, 'studiometa-seo-audit-fix' )
				);
			}
			$blocks[] = '<tr><td style="padding:0 0 16px">'
				. '<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="background:#fffbeb;border:2px solid #f59e0b;border-radius:12px">'
				. '<tr><td style="padding:18px 20px">'
				. '<div style="font-size:12px;font-weight:700;letter-spacing:.06em;text-transform:uppercase;color:#b45309;margin-bottom:10px">' . esc_html__( 'Needs your decision', 'studiometa-seo-audit-fix' ) . '</div>'
				. $lines
				. self::button( $fixes_url, __( 'Review and approve', 'studiometa-seo-audit-fix' ), '#d97706' )
				. '</td></tr></table></td></tr>';
		}

		// ── 2. Headline numbers ─────────────────────────────────────────
		$s     = $d['search'] ?? array();
		$tiles = array();
		if ( null !== $score ) {
			$tiles[] = self::tile( __( 'SEO score', 'studiometa-seo-audit-fix' ), $score, $prev, '/100' );
		}
		if ( ! empty( $s['connected'] ) ) {
			$tiles[] = self::tile( __( 'Google clicks', 'studiometa-seo-audit-fix' ), (int) $s['clicks'], (int) $s['clicks_prev'] );
			$tiles[] = self::tile( __( 'Impressions', 'studiometa-seo-audit-fix' ), (int) $s['impressions'], (int) $s['impressions_prev'] );
		}
		if ( $tiles ) {
			$cells = '';
			foreach ( $tiles as $i => $tile ) {
				$cells .= '<td width="' . floor( 100 / count( $tiles ) ) . '%" valign="top" style="padding:0 ' . ( $i < count( $tiles ) - 1 ? '8px' : '0' ) . ' 0 0">' . $tile . '</td>';
			}
			$blocks[] = '<tr><td style="padding:0 0 16px"><table role="presentation" width="100%" cellpadding="0" cellspacing="0"><tr>' . $cells . '</tr></table></td></tr>';
		}

		// ── 3. Search traffic: chart + top pages ────────────────────────
		if ( ! empty( $s['connected'] ) ) {
			$body = '';
			if ( ! empty( $s['daily'] ) ) {
				$body .= self::bar_chart( (array) $s['daily'] );
			}
			$bing = class_exists( 'SMSEO_Bing' ) ? SMSEO_Bing::stats() : null;
			if ( $bing ) {
				/* translators: 1: clicks, 2: impressions */
				$body .= '<p style="margin:12px 0 0;font-size:13px;color:#475569">' . self::pill( 'Bing', '#0ea5e9' ) . ' ' . esc_html( sprintf( __( 'last 28 days: %1$s clicks · %2$s impressions', 'studiometa-seo-audit-fix' ), number_format_i18n( $bing['clicks'] ), number_format_i18n( $bing['impressions'] ) ) ) . '</p>';
			}
			if ( ! empty( $s['top_pages'] ) ) {
				$body .= '<div style="font-size:13px;font-weight:700;margin:18px 0 8px;color:#0f172a">' . esc_html__( 'Top pages this week', 'studiometa-seo-audit-fix' ) . '</div>' . self::top_pages( (array) $s['top_pages'] );
			}
			/* translators: %s: date */
			$body  .= '<p style="margin:12px 0 0;color:#94a3b8;font-size:11px">' . esc_html( sprintf( __( 'Google data through %s — Search Console reports with a 2–3 day delay.', 'studiometa-seo-audit-fix' ), self::day( $s['through'], 'M j' ) ) ) . '</p>';
			$blocks[] = self::card( __( 'Search traffic', 'studiometa-seo-audit-fix' ), $body );
		}

		// ── 4. What changed on the site ─────────────────────────────────
		$applied = (array) ( $d['changes']['applied'] ?? array() );
		$rolled  = (int) ( $d['changes']['rolled_back'] ?? 0 );
		if ( $applied || $rolled ) {
			$rows = '';
			foreach ( $applied as $c ) {
				$rows .= self::row(
					'&#10003;',
					self::C_GOOD,
					self::path( $c['url'] ),
					self::field_label( $c['field'] ) . ( 'auto_apply' === $c['applied_by'] ? ' · ' . __( 'automatic', 'studiometa-seo-audit-fix' ) : '' )
				);
			}
			if ( $rolled ) {
				/* translators: %d: count */
				$rows .= self::row( '&#8634;', '#64748b', sprintf( _n( '%d change undone', '%d changes undone', $rolled, 'studiometa-seo-audit-fix' ), $rolled ), '' );
			}
			/* translators: %d: count */
			$title    = sprintf( _n( '%d change made to your site', '%d changes made to your site', count( $applied ), 'studiometa-seo-audit-fix' ), count( $applied ) );
			$blocks[] = self::card( $title, '<table role="presentation" width="100%" cellpadding="0" cellspacing="0">' . $rows . '</table>' );
		}

		// ── 5. Did earlier changes work? ────────────────────────────────
		$measured = (array) ( $d['measured'] ?? array() );
		if ( $measured ) {
			$rows = '';
			foreach ( $measured as $m ) {
				$map   = array(
					'improved'  => array( __( 'Helped', 'studiometa-seo-audit-fix' ), self::C_GOOD ),
					'regressed' => array( __( 'Hurt', 'studiometa-seo-audit-fix' ), self::C_BAD ),
					'flat'      => array( __( 'No clear effect', 'studiometa-seo-audit-fix' ), '#64748b' ),
				);
				$v     = $map[ $m['outcome'] ] ?? array( $m['outcome'], '#64748b' );
				// Shown and position, as the change is judged; clicks only for
				// a change measured before that (no impressions stored).
				if ( ! empty( $m['impressions_before'] ) || ! empty( $m['impressions_after'] ) ) {
					$detail = sprintf(
						/* translators: 1: field, 2: times shown before, 3: after, 4: position before, 5: after */
						__( '%1$s · shown %2$s → %3$s times · position %4$s → %5$s', 'studiometa-seo-audit-fix' ),
						self::field_label( $m['field'] ),
						number_format_i18n( (int) $m['impressions_before'] ),
						number_format_i18n( (int) $m['impressions_after'] ),
						isset( $m['position_before'] ) ? number_format_i18n( (float) $m['position_before'], 1 ) : '–',
						isset( $m['position_after'] ) ? number_format_i18n( (float) $m['position_after'], 1 ) : '–'
					);
				} else {
					/* translators: 1: field, 2: clicks before, 3: clicks after */
					$detail = sprintf( __( '%1$s · clicks %2$d → %3$d', 'studiometa-seo-audit-fix' ), self::field_label( $m['field'] ), (int) $m['clicks_before'], (int) $m['clicks_after'] );
				}
				$rows  .= '<tr><td width="1%" style="padding:8px 0;border-bottom:1px solid #f1f5f9;white-space:nowrap">' . self::pill( $v[0], $v[1] ) . '</td>'
					. '<td style="padding:8px 0 8px 10px;border-bottom:1px solid #f1f5f9;font-size:14px"><strong>' . esc_html( self::path( $m['url'] ) ) . '</strong><br><span style="color:#64748b;font-size:12px">' . esc_html( $detail ) . '</span></td></tr>';
			}
			$blocks[] = self::card( __( 'Did earlier changes work?', 'studiometa-seo-audit-fix' ), '<p style="margin:0 0 8px;font-size:12px;color:#64748b">' . esc_html__( 'Three weeks of Search Console data after each change, compared with the three weeks before: how often the page was shown, against the rest of the site, and its position on the same searches.', 'studiometa-seo-audit-fix' ) . '</p><table role="presentation" width="100%" cellpadding="0" cellspacing="0">' . $rows . '</table>' );
		}

		// ── 6. Losing traffic ───────────────────────────────────────────
		$decaying = (array) ( $d['decaying'] ?? array() );
		if ( $decaying ) {
			$rows = '';
			foreach ( $decaying as $p ) {
				/* translators: %d: percent */
				$rows .= self::row( '&#9660;', self::C_BAD, self::path( $p['url'] ), sprintf( __( 'clicks down %d%%', 'studiometa-seo-audit-fix' ), (int) round( $p['drop_pct'] ) ) );
			}
			$blocks[] = self::card(
				__( 'Pages losing search traffic', 'studiometa-seo-audit-fix' ),
				'<table role="presentation" width="100%" cellpadding="0" cellspacing="0">' . $rows . '</table><p style="margin:10px 0 0;font-size:13px;color:#475569">' . esc_html__( 'Refreshed versions are waiting in your fixes.', 'studiometa-seo-audit-fix' ) . '</p>'
			);
		}

		// ── 7. Site health ──────────────────────────────────────────────
		$i    = $d['issues'] ?? array();
		$body = '<table role="presentation" width="100%" cellpadding="0" cellspacing="0"><tr>'
			. self::mini_stat( (int) ( $i['open'] ?? 0 ), __( 'open issues', 'studiometa-seo-audit-fix' ), '#0f172a' )
			. self::mini_stat( (int) ( $i['found'] ?? 0 ), __( 'new this week', 'studiometa-seo-audit-fix' ), self::C_BAD )
			. self::mini_stat( (int) ( $i['resolved'] ?? 0 ), __( 'resolved', 'studiometa-seo-audit-fix' ), self::C_GOOD )
			. '</tr></table>';
		$ai = $d['ai_visibility'] ?? array();
		if ( isset( $ai['citation_rate'] ) && null !== $ai['citation_rate'] ) {
			$pct   = (int) round( $ai['citation_rate'] * 100 );
			/* translators: %d: percent */
			$body .= '<p style="margin:14px 0 6px;font-size:13px;color:#475569">' . esc_html( sprintf( __( 'Cited by AI answer engines (ChatGPT, Perplexity, Gemini) in %d%% of tracked questions', 'studiometa-seo-audit-fix' ), $pct ) ) . '</p>' . self::progress( $pct, self::C_ACCENT );
		}
		$blocks[] = self::card( __( 'Site health', 'studiometa-seo-audit-fix' ), $body );

		// Without dir the whole report lines up on the left for a Persian reader.
		$locale = get_locale();
		$dir    = SMSEO_I18n::is_rtl_locale( $locale ) ? 'rtl' : 'ltr';
		$html   = '<!doctype html><html lang="' . esc_attr( str_replace( '_', '-', $locale ) ) . '" dir="' . $dir . '"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"></head>'
			. '<body dir="' . $dir . '" style="margin:0;padding:0;background:#eef2f7;font-family:-apple-system,Segoe UI,Tahoma,Roboto,Helvetica,Arial,sans-serif;color:#0f172a">'
			. '<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="background:#eef2f7"><tr><td align="center" style="padding:24px 12px">'
			. '<table role="presentation" width="600" cellpadding="0" cellspacing="0" style="max-width:600px;width:100%;margin:0 auto">'
			// Header band.
			. '<tr><td style="background:#4f46e5;background-image:linear-gradient(135deg,#4f46e5,#7c3aed);border-radius:14px;padding:26px 24px;color:#ffffff">'
			. '<div style="font-size:12px;letter-spacing:.08em;text-transform:uppercase;opacity:.85">' . esc_html__( 'Weekly SEO report', 'studiometa-seo-audit-fix' ) . '</div>'
			. '<div style="font-size:24px;font-weight:800;margin-top:6px">' . esc_html( $site ) . '</div>'
			. '<div style="font-size:13px;opacity:.85;margin-top:4px">' . esc_html( $from . ' – ' . $to ) . '</div>'
			. '</td></tr>'
			. '<tr><td style="height:16px;line-height:16px">&nbsp;</td></tr>'
			. implode( '', $blocks )
			. '<tr><td align="center" style="padding:8px 0 0;color:#94a3b8;font-size:11px">' . esc_html__( 'Sent by SEO Audit & Fix from your own site. Turn it off in SEO Audit & Fix › Settings.', 'studiometa-seo-audit-fix' ) . '</td></tr>'
			. '</table></td></tr></table></body></html>';

		return array( 'ok' => true, 'subject' => $subject, 'html' => $html );
	}

	// ── Pieces (email-safe: tables and inline styles only) ─────────────

	const C_GOOD   = '#059669';
	const C_BAD    = '#dc2626';
	const C_ACCENT = '#4f46e5';

	private static function card( $title, $body_html ) {
		return '<tr><td style="padding:0 0 16px"><table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="background:#ffffff;border-radius:12px">'
			. '<tr><td style="padding:18px 20px">'
			. '<div style="font-size:16px;font-weight:700;margin:0 0 12px">' . esc_html( $title ) . '</div>'
			. $body_html . '</td></tr></table></td></tr>';
	}

	/** A big number with a coloured change against last week. */
	private static function tile( $label, $now, $prev, $suffix = '' ) {
		$delta = '';
		if ( null !== $prev ) {
			$diff  = (int) $now - (int) $prev;
			$color = $diff > 0 ? self::C_GOOD : ( $diff < 0 ? self::C_BAD : '#64748b' );
			$arrow = $diff > 0 ? '&#9650;' : ( $diff < 0 ? '&#9660;' : '&#8212;' );
			$delta = '<div style="margin-top:6px;font-size:12px;font-weight:700;color:' . $color . '">' . $arrow . ' ' . esc_html( ( $diff > 0 ? '+' : '' ) . number_format_i18n( $diff ) ) . ' <span style="font-weight:400;color:#94a3b8">' . esc_html__( 'vs last week', 'studiometa-seo-audit-fix' ) . '</span></div>';
		}
		return '<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="background:#ffffff;border-radius:12px"><tr><td style="padding:16px">'
			. '<div style="font-size:12px;color:#64748b;text-transform:uppercase;letter-spacing:.04em">' . esc_html( $label ) . '</div>'
			. '<div style="font-size:30px;font-weight:800;line-height:1.1;margin-top:6px;color:#0f172a">' . esc_html( number_format_i18n( $now ) ) . '<span style="font-size:14px;color:#94a3b8;font-weight:600">' . esc_html( $suffix ) . '</span></div>'
			. $delta . '</td></tr></table>';
	}

	/** Daily impressions as columns, the week just ended in the accent colour. */
	private static function bar_chart( array $daily ) {
		$max = 1;
		foreach ( $daily as $day ) {
			$max = max( $max, (int) $day['impressions'] );
		}
		$height = 90;
		$cells  = '';
		$labels = '';
		$n      = count( $daily );
		foreach ( array_values( $daily ) as $i => $day ) {
			$h      = max( 2, (int) round( (int) $day['impressions'] / $max * $height ) );
			$recent = $i >= $n - 7;
			$color  = $recent ? self::C_ACCENT : '#c7d2fe';
			$title  = esc_attr( $day['date'] . ': ' . (int) $day['impressions'] . ' impressions, ' . (int) $day['clicks'] . ' clicks' );
			$cells .= '<td valign="bottom" align="center" style="padding:0 2px;height:' . $height . 'px" title="' . $title . '">'
				. '<div style="height:' . $h . 'px;background:' . $color . ';border-radius:3px 3px 0 0;font-size:1px;line-height:1px">&nbsp;</div></td>';
			$labels .= '<td align="center" style="font-size:9px;color:#94a3b8;padding-top:4px">' . ( 0 === $i % 2 ? esc_html( self::day( $day['date'], 'j' ) ) : '' ) . '</td>';
		}
		return '<div style="font-size:12px;color:#64748b;margin-bottom:8px">'
			. '<span style="display:inline-block;width:10px;height:10px;background:' . self::C_ACCENT . ';border-radius:2px"></span> ' . esc_html__( 'This week', 'studiometa-seo-audit-fix' )
			. ' &nbsp; <span style="display:inline-block;width:10px;height:10px;background:#c7d2fe;border-radius:2px"></span> ' . esc_html__( 'Week before', 'studiometa-seo-audit-fix' )
			. ' &nbsp;·&nbsp; ' . esc_html__( 'daily Google impressions', 'studiometa-seo-audit-fix' ) . '</div>'
			. '<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="table-layout:fixed"><tr>' . $cells . '</tr><tr>' . $labels . '</tr></table>';
	}

	/** Top pages with a bar proportional to impressions. */
	private static function top_pages( array $pages ) {
		$max = 1;
		foreach ( $pages as $p ) {
			$max = max( $max, (int) $p['impressions'] );
		}
		$rows = '';
		foreach ( $pages as $p ) {
			$pct   = (int) round( (int) $p['impressions'] / $max * 100 );
			$rows .= '<tr><td style="padding:5px 0;font-size:13px">' . esc_html( self::path( $p['url'] ) )
				. '<div style="margin-top:4px">' . self::progress( $pct, '#a5b4fc' ) . '</div></td>'
				. '<td align="right" valign="top" style="padding:5px 0 5px 10px;font-size:12px;color:#475569;white-space:nowrap">'
				. '<strong style="color:#0f172a">' . esc_html( number_format_i18n( (int) $p['clicks'] ) ) . '</strong> ' . esc_html__( 'clicks', 'studiometa-seo-audit-fix' )
				. '<br>' . esc_html( number_format_i18n( (int) $p['impressions'] ) ) . ' ' . esc_html__( 'views', 'studiometa-seo-audit-fix' ) . '</td></tr>';
		}
		return '<table role="presentation" width="100%" cellpadding="0" cellspacing="0">' . $rows . '</table>';
	}

	private static function progress( $pct, $color ) {
		$pct = max( 0, min( 100, (int) $pct ) );
		return '<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="background:#eef2f7;border-radius:4px"><tr>'
			. ( $pct > 0 ? '<td width="' . $pct . '%" style="background:' . $color . ';height:6px;border-radius:4px;font-size:1px;line-height:1px">&nbsp;</td>' : '' )
			. ( $pct < 100 ? '<td style="height:6px;font-size:1px;line-height:1px">&nbsp;</td>' : '' )
			. '</tr></table>';
	}

	private static function callout_line( $color, $count, $text ) {
		return '<div style="margin:0 0 8px;font-size:15px;color:#0f172a"><span style="display:inline-block;min-width:34px;font-size:26px;font-weight:800;color:' . $color . '">' . esc_html( number_format_i18n( $count ) ) . '</span> ' . esc_html( $text ) . '</div>';
	}

	private static function row( $icon, $color, $title, $detail ) {
		return '<tr><td width="28" valign="top" style="padding:7px 0;color:' . $color . ';font-size:15px;font-weight:700">' . $icon . '</td>'
			. '<td style="padding:7px 0;border-bottom:1px solid #f1f5f9;font-size:14px"><strong>' . esc_html( $title ) . '</strong>'
			. ( '' !== $detail ? '<span style="color:#64748b"> · ' . esc_html( $detail ) . '</span>' : '' ) . '</td></tr>';
	}

	private static function mini_stat( $n, $label, $color ) {
		return '<td align="center" style="padding:6px"><div style="font-size:24px;font-weight:800;color:' . $color . '">' . esc_html( number_format_i18n( $n ) ) . '</div><div style="font-size:12px;color:#64748b">' . esc_html( $label ) . '</div></td>';
	}

	private static function pill( $text, $color ) {
		return '<span style="display:inline-block;padding:2px 9px;border-radius:999px;background:' . $color . ';color:#ffffff;font-size:11px;font-weight:700;white-space:nowrap">' . esc_html( $text ) . '</span>';
	}

	private static function button( $url, $label, $color = '#4f46e5' ) {
		return '<table role="presentation" cellpadding="0" cellspacing="0" style="margin-top:12px"><tr><td style="background:' . $color . ';border-radius:8px">'
			. '<a href="' . esc_url( $url ) . '" style="display:inline-block;padding:11px 20px;color:#ffffff;font-weight:700;font-size:14px;text-decoration:none">' . esc_html( $label ) . ' &rarr;</a></td></tr></table>';
	}


	/**
	 * Format a Y-m-d date as that calendar day. strtotime() read it as UTC
	 * midnight and wp_date() then showed the day before in any timezone west
	 * of UTC ("through Sep 27" for data through Sep 28).
	 */
	/** Example numbers for every section, for the design preview only. */
	/** Open tasks that need a person: waiting for an OK, yours, or outside the site. */
	private static function waiting_tasks() {
		if ( ! class_exists( 'SMSEO_Tasks' ) ) {
			return array();
		}
		$list = SMSEO_Tasks::fetch();
		if ( is_wp_error( $list ) ) {
			return array();
		}
		return array_values(
			array_filter(
				(array) $list['tasks'],
				static function ( $t ) {
					return 'open' === $t['status'] && ( ! empty( $t['ready'] ) || 'plugin' !== $t['owner'] );
				}
			)
		);
	}

	private static function sample_data() {
		$daily = array();
		for ( $i = 13; $i >= 0; $i-- ) {
			$daily[] = array( 'date' => gmdate( 'Y-m-d', time() - ( $i + 2 ) * DAY_IN_SECONDS ), 'clicks' => 20 + ( 13 - $i ) * 2, 'impressions' => 400 + ( 13 - $i ) * 35 + ( $i % 3 ) * 40 );
		}
		return array(
			'period'        => array( 'from' => gmdate( 'c', time() - 7 * DAY_IN_SECONDS ), 'to' => gmdate( 'c' ) ),
			'score'         => array( 'now' => 84, 'week_ago' => 79 ),
			'issues'        => array( 'open' => 42, 'found' => 6, 'resolved' => 11 ),
			'changes'       => array( 'applied' => array( array( 'url' => home_url( '/pricing/' ), 'field' => 'meta_description', 'applied_by' => 'user' ), array( 'url' => home_url( '/blog/' ), 'field' => 'title', 'applied_by' => 'auto_apply' ) ), 'rolled_back' => 1 ),
			'measured'      => array( array( 'url' => home_url( '/contact/' ), 'field' => 'meta_description', 'outcome' => 'improved', 'clicks_before' => 31, 'clicks_after' => 47, 'impressions_before' => 820, 'impressions_after' => 1040, 'position_before' => 14.2, 'position_after' => 9.8 ), array( 'url' => home_url( '/docs/' ), 'field' => 'intro', 'outcome' => 'regressed', 'clicks_before' => 40, 'clicks_after' => 22, 'impressions_before' => 900, 'impressions_after' => 510, 'position_before' => 8.1, 'position_after' => 12.6 ) ),
			'tasks'         => array(
				array( 'owner' => 'plugin', 'ready' => true, 'status' => 'open', 'title' => __( 'Fixes written, waiting for your OK', 'studiometa-seo-audit-fix' ), 'count_label' => '7' ),
				array( 'owner' => 'you', 'ready' => false, 'status' => 'open', 'title' => __( 'Articles without a named author', 'studiometa-seo-audit-fix' ), 'count_label' => '23' ),
				array( 'owner' => 'outside', 'ready' => false, 'status' => 'open', 'title' => 'AI answers cite wordpress.org instead of you', 'count_label' => '133' ),
			),
			'autopilot'     => array( 'actions' => array( array( 'kind' => 'ai_recheck', 'started' => true, 'searches' => 6 ), array( 'kind' => 'improve', 'started' => true, 'searches' => 1 ) ), 'skipped' => array() ),
			'waiting'       => array( 'drafts' => 7, 'regressions' => 1 ),
			'search'        => array( 'connected' => true, 'clicks' => 310, 'clicks_prev' => 262, 'impressions' => 6120, 'impressions_prev' => 5480, 'through' => $daily[13]['date'], 'daily' => $daily, 'top_pages' => array( array( 'url' => home_url( '/' ), 'clicks' => 120, 'impressions' => 2100 ), array( 'url' => home_url( '/pricing/' ), 'clicks' => 64, 'impressions' => 1300 ), array( 'url' => home_url( '/blog/' ), 'clicks' => 22, 'impressions' => 760 ) ) ),
			'decaying'      => array( array( 'url' => home_url( '/old-guide/' ), 'drop_pct' => 46 ) ),
			'ai_visibility' => array( 'citation_rate' => 0.18, 'prev_citation_rate' => 0.12 ),
		);
	}

	private static function day( $ymd, $format ) {
		$dt = date_create_immutable( (string) $ymd . ' 12:00:00', wp_timezone() );
		return $dt ? wp_date( $format, $dt->getTimestamp() ) : (string) $ymd;
	}

	private static function delta_text( $now, $prev ) {
		if ( null === $prev ) {
			return '';
		}
		$diff = (int) $now - (int) $prev;
		if ( 0 === $diff ) {
			return __( '(no change)', 'studiometa-seo-audit-fix' );
		}
		/* translators: %s: signed number */
		return sprintf( __( '(%s vs last week)', 'studiometa-seo-audit-fix' ), ( $diff > 0 ? '+' : '' ) . number_format_i18n( $diff ) );
	}

	private static function path( $url ) {
		$path = (string) wp_parse_url( $url, PHP_URL_PATH );
		return ( '' === $path || '/' === $path ) ? __( 'Homepage', 'studiometa-seo-audit-fix' ) : $path;
	}

	/** What a change touched, in words. Also used by the dashboard's Recent changes. */
	public static function field_label( $field ) {
		$labels = array(
			'title'            => __( 'title', 'studiometa-seo-audit-fix' ),
			'meta_description' => __( 'search description', 'studiometa-seo-audit-fix' ),
			'h1'               => __( 'main heading', 'studiometa-seo-audit-fix' ),
			'h1_demote'        => __( 'extra main heading', 'studiometa-seo-audit-fix' ),
			'intro'            => __( 'opening paragraph', 'studiometa-seo-audit-fix' ),
			'internal_links'   => __( 'internal link', 'studiometa-seo-audit-fix' ),
			'outbound_link'    => __( 'source link', 'studiometa-seo-audit-fix' ),
			'term_description' => __( 'category description', 'studiometa-seo-audit-fix' ),
			'alt_text'         => __( 'image description', 'studiometa-seo-audit-fix' ),
			'new_page'         => __( 'new page', 'studiometa-seo-audit-fix' ),
			'section'          => __( 'new section', 'studiometa-seo-audit-fix' ),
		);
		return isset( $labels[ $field ] ) ? $labels[ $field ] : $field;
	}
}
