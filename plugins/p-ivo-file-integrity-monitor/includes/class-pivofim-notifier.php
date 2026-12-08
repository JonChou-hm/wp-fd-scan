<?php
defined( 'ABSPATH' ) || exit;

/**
 * Composes and sends one batched HTML email per notification window. No
 * hooks of its own — Pivofim_Scanner calls maybe_send() after every scan batch;
 * the cooldown decides whether that call actually results in an email.
 */
class Pivofim_Notifier {

	const LAST_SENT_OPTION = 'pivofim_last_notification_at';
	const MAX_ROWS_IN_EMAIL = 200;

	/**
	 * Called after every scan batch. Batches all unnotified events into a
	 * single email; if a cooldown is active the events stay unnotified and
	 * simply accumulate until the next call after cooldown expires, so
	 * nothing is lost, only delayed and grouped together.
	 *
	 * $end_of_cycle (pass true only for the batch that finishes a scan
	 * cycle): if the cooldown currently blocking a send was started by an
	 * email THIS SAME cycle already sent (an earlier batch's findings), it's
	 * safe to flush whatever's left rather than strand it until the next
	 * scan — up to 24h away on a daily interval, with nothing else that
	 * would ever flush it sooner. A cooldown that predates this cycle
	 * (genuine cross-cycle throttling, e.g. a short scan interval during an
	 * ongoing incident) is never overridden — only our own cycle's
	 * self-inflicted block is.
	 */
	public static function maybe_send( $end_of_cycle = false ) {
		// A cheap COUNT(*)/MAX(id) pair, never a full row fetch -- a large
		// unresolved backlog (e.g. every file of a newly installed plugin
		// landing as one batch of 'added' events) must not force loading
		// thousands of full event rows just to check whether there's
		// anything to send at all.
		$summary = Pivofim_Database::get_unnotified_summary();
		$total   = $summary ? (int) $summary->total : 0;

		if ( 0 === $total ) {
			return;
		}

		if ( self::in_cooldown() && ! ( $end_of_cycle && self::cooldown_is_from_this_cycle() ) ) {
			return;
		}

		self::send_batch( $total, (int) $summary->max_id );
	}

	private static function in_cooldown() {
		$last = (int) get_option( self::LAST_SENT_OPTION, 0 );

		if ( 0 === $last ) {
			return false;
		}

		return ( time() - $last ) < self::get_cooldown_seconds();
	}

	private static function cooldown_is_from_this_cycle() {
		$last_sent     = (int) get_option( self::LAST_SENT_OPTION, 0 );
		$cycle_started = (int) get_option( Pivofim_Cron::LAST_SCAN_STARTED_OPTION, 0 );

		return $last_sent > 0 && $cycle_started > 0 && $last_sent >= $cycle_started;
	}

	private static function get_cooldown_seconds() {
		$settings = get_option( 'pivofim_settings', array() );
		$seconds  = isset( $settings['notification_cooldown'] ) ? (int) $settings['notification_cooldown'] : 15 * MINUTE_IN_SECONDS;

		return $seconds > 0 ? $seconds : 15 * MINUTE_IN_SECONDS;
	}

	/**
	 * $total is the TRUE unresolved count (from get_unnotified_summary()),
	 * not necessarily the number of rows actually fetched below --
	 * build_subject()/build_body() must report the real total even though
	 * only up to MAX_ROWS_IN_EMAIL rows are ever loaded or shown in detail.
	 */
	private static function send_batch( $total, $max_id ) {
		$recipients = self::get_recipients();

		if ( empty( $recipients ) ) {
			return;
		}

		$display_events = Pivofim_Database::get_unnotified_events( self::MAX_ROWS_IN_EMAIL );

		$sent = wp_mail(
			$recipients,
			self::build_subject( $total ),
			self::build_body( $display_events, $total ),
			array( 'Content-Type: text/html; charset=UTF-8' )
		);

		if ( $sent ) {
			// Bulk UPDATE keyed off the snapshot id, not the (at most
			// MAX_ROWS_IN_EMAIL) $display_events rows -- every unresolved
			// event as of the get_unnotified_summary() snapshot must be
			// marked notified, including the ones this email only
			// mentioned in the "X more changes" summary rather than
			// listing individually.
			Pivofim_Database::mark_events_notified_up_to( $max_id );
			update_option( self::LAST_SENT_OPTION, time() );
		}
	}

	/**
	 * An empty list here is a deliberate "notifications off" configuration
	 * (see Pivofim_Email_Policy::sanitize()), not a misconfiguration to paper
	 * over -- returning it as-is lets maybe_send()'s existing empty-recipient
	 * guard in send_batch() below silently no-op instead of surprising an
	 * admin who explicitly opted out with an email they didn't ask for.
	 */
	private static function get_recipients() {
		$settings = get_option( 'pivofim_settings', array() );
		$emails   = isset( $settings['notification_emails'] ) && is_array( $settings['notification_emails'] )
			? $settings['notification_emails']
			: array();

		return array_values( array_filter( array_map( 'sanitize_email', $emails ), 'is_email' ) );
	}

	private static function build_subject( $total ) {
		return sprintf(
			/* translators: 1: number of changed files, 2: site name */
			_n( '[P-ivo File Integrity Monitor] %1$d suspicious file change on %2$s', '[P-ivo File Integrity Monitor] %1$d suspicious file changes on %2$s', $total, 'p-ivo-file-integrity-monitor' ),
			$total,
			wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES )
		);
	}

	/**
	 * Inline-styled, table-based layout throughout — email clients (Outlook
	 * desktop especially) don't reliably support external/linked CSS,
	 * flexbox, or ::before content, so the Notarized Ledger treatment here
	 * is a hand-adapted subset of admin.css: same palette and mono/serif
	 * pairing, glyphs written as literal characters instead of CSS content,
	 * and the stamp badge left unrotated (transforms are as unreliable as
	 * everything else non-table in mail clients).
	 */
	private static function build_body( array $display_events, $total ) {
		// $display_events already comes from Pivofim_Database::get_unnotified_events()
		// capped at MAX_ROWS_IN_EMAIL -- no further slicing needed here, but
		// $total (the true unresolved count) can still exceed count($display_events)
		// by however many rows only get mentioned in the summary line below.
		$rows       = '';
		$font_body  = "font-family:'Segoe UI',Helvetica,Arial,sans-serif;";
		$font_mono  = "font-family:Consolas,'Courier New',monospace;";
		$row_border = 'border-bottom:1px solid #D6DBE2;';
		$pad_x      = 16; // side padding (px) of the card's content; the same value everywhere keeps the edges aligned

		// One block of three single-cell rows per change, stacked, instead of a five-column table:
		// a phone has no room for five columns, and nothing here sets a minimum width. Only the
		// path (and the hash, which has spaces to break at) may wrap.
		foreach ( $display_events as $i => $event ) {
			$zebra = 0 === $i % 2 ? '#FFFFFF' : '#F0F2F5';
			$bg    = 'background:' . $zebra . ';';

			$rows .= '<tr style="' . $bg . '"><td style="padding:10px 12px 3px;' . $font_mono . 'font-size:12.5px;line-height:1.4;color:#15191F;word-break:break-all;overflow-wrap:break-word;">' . esc_html( $event->file_path ) . '</td></tr>'
				. '<tr style="' . $bg . '"><td style="padding:0 12px 3px;' . $font_body . 'font-size:13px;line-height:1.5;color:#3B4450;">'
				. '<span style="white-space:nowrap;">' . esc_html( self::change_type_label( $event->change_type ) ) . '</span>'
				. ' <span style="color:#55697C;">&middot;&nbsp;' . esc_html( self::source_label( $event->detection_source ) ) . '</span>'
				. ' <span style="' . $font_mono . 'font-size:12px;color:#55697C;white-space:nowrap;">&middot;&nbsp;' . esc_html( $event->detected_at ) . '</span>'
				. '</td></tr>'
				. '<tr style="' . $bg . '"><td style="padding:0 12px 10px;' . $row_border . $font_mono . 'font-size:11px;line-height:1.4;color:#55697C;">' . esc_html( self::short_hash( $event->old_hash ) . ' -&gt; ' . self::short_hash( $event->new_hash ) ) . '</td></tr>';
		}

		if ( $total > self::MAX_ROWS_IN_EMAIL ) {
			$rows .= '<tr><td style="padding:10px 12px;' . $font_body . 'font-size:12.5px;color:#55697C;">' . sprintf(
				/* translators: %d: number of additional changes not shown in the email */
				esc_html( _n( '... and %d more change, see the full log.', '... and %d more changes, see the full log.', $total - self::MAX_ROWS_IN_EMAIL, 'p-ivo-file-integrity-monitor' ) ),
				$total - self::MAX_ROWS_IN_EMAIL
			) . '</td></tr>';
		}

		$log_url = admin_url( 'admin.php?page=' . PIVOFIM_ADMIN_SLUG );

		$header = '<tr><td style="background:#1B3350;padding:22px ' . $pad_x . 'px;">'
			. '<span style="font-family:Georgia,\'Times New Roman\',serif;font-weight:700;font-size:20px;color:#EEF3F8;">' . esc_html__( 'P-ivo File Integrity Monitor', 'p-ivo-file-integrity-monitor' ) . '</span>'
			. '</td></tr>';

		$stamp = '<tr><td style="padding:20px ' . $pad_x . 'px 0;">'
			. '<span style="display:inline-block;' . $font_mono . 'font-weight:700;font-size:11px;letter-spacing:1px;text-transform:uppercase;color:#AE3B32;background:#F3E1DE;border:2px solid #AE3B32;border-radius:2px;padding:5px 12px;">'
			. sprintf(
				/* translators: %d: number of unresolved changes */
				esc_html( _n( '%d unresolved change', '%d unresolved changes', $total, 'p-ivo-file-integrity-monitor' ) ),
				$total
			)
			. '</span></td></tr>';

		$intro = '<tr><td style="padding:16px ' . $pad_x . 'px 8px;' . $font_body . 'font-size:14px;color:#15191F;">'
			. esc_html__( 'P-ivo File Integrity Monitor detected the following file changes that were NOT made through a WP admin update:', 'p-ivo-file-integrity-monitor' )
			. '</td></tr>';

		$table = '<tr><td style="padding:8px ' . $pad_x . 'px 24px;">'
			. '<table cellpadding="0" cellspacing="0" border="0" width="100%" style="border-collapse:collapse;border:1px solid #D6DBE2;">'
			. '<tbody>' . $rows . '</tbody></table>'
			. '</td></tr>';

		$footer = '<tr><td style="padding:0 ' . $pad_x . 'px 26px;' . $font_body . 'font-size:13px;">'
			. '<a href="' . esc_url( $log_url ) . '" style="color:#1B3350;font-weight:600;">' . esc_html__( 'Open P-ivo File Integrity Monitor log for details', 'p-ivo-file-integrity-monitor' ) . '</a>'
			. '</td></tr>';

		return '<table cellpadding="0" cellspacing="0" border="0" width="100%" style="background:#F0F2F5;">'
			. '<tr><td align="center" style="padding:16px;">'
			. '<table cellpadding="0" cellspacing="0" border="0" width="600" style="width:100%;max-width:600px;background:#FFFFFF;border:1px solid #D6DBE2;border-radius:3px;overflow:hidden;">'
			. $header . $stamp . $intro . $table . $footer
			. '</table>'
			. '</td></tr>'
			. '</table>';
	}

	private static function change_type_label( $change_type ) {
		$glyphs = array(
			'added'    => "\xe2\x96\xb2",
			'modified' => "\xe2\x97\x86",
			'deleted'  => "\xe2\x96\xbc",
		);

		$labels = array(
			'added'    => __( 'Added', 'p-ivo-file-integrity-monitor' ),
			'modified' => __( 'Modified', 'p-ivo-file-integrity-monitor' ),
			'deleted'  => __( 'Deleted', 'p-ivo-file-integrity-monitor' ),
		);

		$label = isset( $labels[ $change_type ] ) ? $labels[ $change_type ] : $change_type;
		$glyph = isset( $glyphs[ $change_type ] ) ? $glyphs[ $change_type ] . ' ' : '';

		return $glyph . $label;
	}

	/**
	 * Public (not private like the other label helpers here) -- the
	 * Dashboard's Source column reuses this same mapping, so email and
	 * Dashboard never show two different labels for the same source.
	 */
	public static function source_label( $detection_source ) {
		$labels = array(
			'baseline' => __( 'Internal baseline', 'p-ivo-file-integrity-monitor' ),
		);

		$label = isset( $labels[ $detection_source ] ) ? $labels[ $detection_source ] : $detection_source;

		/**
		 * Filters the human-readable label of an event's detection source.
		 *
		 * @param string $label            Label to show.
		 * @param string $detection_source Stored source key, e.g. 'baseline'.
		 */
		return apply_filters( 'pivofim_source_label', $label, $detection_source );
	}

	private static function short_hash( $hash ) {
		if ( '' === $hash ) {
			return '-';
		}

		return substr( $hash, 0, 12 ) . '...';
	}
}
