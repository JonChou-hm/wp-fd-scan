<?php
/**
 * DadsFam AI for email — the guard: holding a flood.
 *
 * A contact form found by spammers, or a plugin stuck in a loop, can send
 * hundreds of emails an hour. Providers suspend accounts that do that, and
 * then nothing gets through: not the receipts, not the password resets.
 *
 * When you allow it (Autopilot, "Holding a flood of emails from one form"),
 * the guard looks at each email as it goes. If one kind of email is coming
 * far faster than this site has ever sent it, it holds that kind — only
 * that kind — and lets everything else through. Held emails are kept in
 * the log, not sent; you look at them and send them all, or delete them,
 * with one tap. The hold ends by itself once that kind of email is back to
 * its usual pace. Order emails, anything from WooCommerce, password resets
 * and emails with attachments are never held, and nothing is held while
 * the log is off (a held email lives only in the log) or while DadsFam AI
 * is paused.
 *
 * In "Ask me first" mode nothing is held by itself; a flood shows up in
 * "Needs you" with a button to hold it.
 *
 * Direct $wpdb reads and writes of this plugin's own log table.
 * phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery
 * phpcs:disable WordPress.DB.DirectDatabaseQuery.NoCaching
 * phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared
 *
 * @package DadsFam_SMTP
 * @since   2.3.0
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Holds a flood of one kind of email.
 */
final class DFSMTP_Brain_Guard {

	/** Minutes looked back when deciding. */
	const WINDOW_MINUTES = 10;

	/** Emails in that time below which nothing is a flood. */
	const AT_LEAST = 20;

	/** A hold lasts at least this long before it can end by itself. */
	const SETTLE = 30 * MINUTE_IN_SECONDS;

	/** Sending the held emails stops after this long; the rest wait for the next tap. */
	const SEND_FOR = 20;

	/**
	 * Whether an email of this kind may never be held: order emails and
	 * anything else from WooCommerce (its plain-text emails are not told
	 * apart by kind), password resets, and this plugin's own.
	 *
	 * @param string $kind Kind.
	 * @return bool
	 */
	public static function protected_kind( string $kind ): bool {
		return 0 === strpos( $kind, 'wc:' ) || in_array( $kind, array( 'plugin:woocommerce', 'wp:password_reset', 'test', 'alert', 'brain', 'letter' ), true );
	}

	/**
	 * The holds, by kind.
	 *
	 * @return array<string,array> Each: at, by, count, usual, peak, ended, ended_by, how.
	 */
	public static function holds(): array {
		return (array) ( DFSMTP_Brain::state()['holds'] ?? array() );
	}

	/**
	 * Whether a kind is being held right now.
	 *
	 * @param string $kind Kind.
	 * @return bool
	 */
	public static function active( string $kind ): bool {
		$h = self::holds()[ $kind ] ?? null;
		return is_array( $h ) && empty( $h['ended'] );
	}

	/**
	 * Whether a held email can be kept: it lives only in the email log, so
	 * with the log switched off nothing is held.
	 *
	 * @return bool
	 */
	public static function can_keep(): bool {
		$s = get_option( 'dfsmtp_settings', array() );
		return is_array( $s ) && ! empty( $s['log_enabled'] );
	}

	/**
	 * Whether this email should be held. Called for every email, just
	 * before it is sent. With holding off this costs nothing; with it on,
	 * one small count of the last ten minutes.
	 *
	 * @param string $kind Kind of the email.
	 * @return bool
	 */
	public static function should_hold( string $kind ): bool {
		$kind = '' !== $kind ? $kind : 'other';
		if ( DFSMTP_Brain::disabled() || self::protected_kind( $kind ) ) {
			return false;
		}
		$b = DFSMTP_Brain::settings();
		if ( 'off' === $b['mode'] || ! self::can_keep() ) {
			return false; // Paused means nothing is held; without the log a held email would be lost.
		}
		$h = self::holds()[ $kind ] ?? null;
		if ( is_array( $h ) && empty( $h['ended'] ) ) {
			// Autopilot's own hold lasts only while holding is switched on.
			// (Switching to "Ask me first" keeps it: you decide what happens to it.)
			if ( 'autopilot' === ( $h['by'] ?? '' ) && ! DFSMTP_Brain::trusted( 'hold' ) ) {
				self::stop( $kind, 'you', 'settings', self::settings_text( $kind ) );
				return false;
			}
			if ( self::flood_over( $kind, $h ) ) {
				self::stop( $kind, 'autopilot', 'calm', self::calm_text( $kind ) );
				return false;
			}
			return true;
		}
		// You sent the held ones less than an hour ago: you said they are real.
		if ( is_array( $h ) && 'released' === ( $h['how'] ?? '' ) && time() - (int) $h['ended'] < HOUR_IN_SECONDS ) {
			return false;
		}
		if ( 'autopilot' !== $b['mode'] || ! DFSMTP_Brain::trusted( 'hold' ) ) {
			return false;
		}
		$n = self::recent( $kind );
		if ( $n < self::AT_LEAST ) {
			return false;
		}
		// Never a flood without first having learned what is usual here.
		$usual = self::usual( $kind );
		if ( null === $usual || ! self::is_flood( $n, $usual['per_10min'], $usual['peak_hour'] ) ) {
			return false;
		}
		self::start( $kind, 'autopilot', $n, $usual );
		return true;
	}

	/**
	 * Whether this many in ten minutes is a flood: far more than usual
	 * for the time, and more than twice the busiest hour this kind of email
	 * has ever had on this site (so a weekly newsletter it has sent before is
	 * not mistaken for one).
	 *
	 * @param int   $n         Emails in the last ten minutes.
	 * @param float $per_10min Usual number in ten minutes.
	 * @param int   $peak_hour Most ever in one hour (last four weeks).
	 * @return bool
	 */
	public static function is_flood( int $n, float $per_10min, int $peak_hour ): bool {
		return $n >= self::AT_LEAST && $n >= 4 * $per_10min + 15 && $n * 6 >= 2 * $peak_hour + 30;
	}

	/**
	 * Emails of a kind that came in the last few minutes: sent, failed or
	 * held (a held email came in too).
	 *
	 * @param string $kind    Kind.
	 * @param int    $minutes Minutes back.
	 * @return int
	 */
	private static function recent( string $kind, int $minutes = self::WINDOW_MINUTES ): int {
		global $wpdb;
		$table = esc_sql( $wpdb->prefix . 'dfsmtp_log' );
		if ( ! in_array( 'kind', DFSMTP_Brain_Pulse::columns( $table ), true ) ) {
			return 0;
		}
		return (int) $wpdb->get_var(
			$wpdb->prepare(
				"SELECT COUNT(*) FROM {$table} WHERE sent_at >= DATE_SUB( NOW(), INTERVAL %d MINUTE ) AND kind = %s AND status IN ('sent','failed','held')",
				$minutes,
				$kind
			)
		);
	}

	/**
	 * What is usual for a kind, from the picture already learned (never
	 * recomputed here: this runs while an email is being sent). Nothing
	 * until the site's rhythm has been learned, so nothing is called a
	 * flood on a site it does not know yet.
	 *
	 * @param string $kind Kind.
	 * @return array{per_10min:float,peak_hour:int}|null
	 */
	private static function usual( string $kind ): ?array {
		$snap = get_option( DFSMTP_Brain_Pulse::OPT, array() );
		if ( ! is_array( $snap ) || empty( $snap['learned'] ) ) {
			return null;
		}
		foreach ( (array) ( $snap['streams'] ?? array() ) as $st ) {
			if ( ( $st['key'] ?? '' ) === $kind ) {
				return array(
					'per_10min' => (float) ( $st['per_day'] ?? 0 ) / 144,
					'peak_hour' => (int) ( $st['peak'] ?? 0 ),
				);
			}
		}
		return array(
			'per_10min' => 0.0,
			'peak_hour' => 0,
		);
	}

	/**
	 * Whether the flood a hold was started for is over: the hold has had
	 * time to settle, and in the last hour this kind of email came no faster
	 * than it usually does (held ones counted: they came too).
	 *
	 * @param string $kind Kind.
	 * @param array  $h    The hold.
	 * @return bool
	 */
	private static function flood_over( string $kind, array $h ): bool {
		if ( time() - (int) ( $h['at'] ?? 0 ) < self::SETTLE ) {
			return false;
		}
		$per_hour = 6 * (float) ( $h['usual'] ?? 0 );
		$calm     = (int) max( 4, ceil( 2 * $per_hour ) + 2, (int) ( $h['peak'] ?? 0 ) );
		// Held emails deleted from the log still came: the hold remembers them.
		return self::recent( $kind, 60 ) + self::gone_last_hour( $h ) <= $calm;
	}

	/**
	 * Held emails deleted in the last hour, as the hold remembers them (in
	 * ten-minute buckets, by when they came).
	 *
	 * @param array $h The hold.
	 * @return int
	 */
	private static function gone_last_hour( array $h ): int {
		$from = (int) floor( ( time() - HOUR_IN_SECONDS ) / 600 );
		$n    = 0;
		foreach ( (array) ( $h['gone'] ?? array() ) as $bucket => $count ) {
			if ( (int) $bucket >= $from ) {
				$n += (int) $count;
			}
		}
		return $n;
	}

	/**
	 * Start holding a kind of email.
	 *
	 * @param string           $kind  Kind.
	 * @param string           $by    Who: autopilot, you.
	 * @param int              $n     Emails in the last ten minutes.
	 * @param array|float|null $usual What is usual: per_10min and peak_hour, or per_10min alone.
	 */
	public static function start( string $kind, string $by, int $n = 0, array|float|null $usual = null ): void {
		if ( ! is_array( $usual ) ) {
			$usual = null === $usual ? ( self::usual( $kind ) ?? array() ) : array( 'per_10min' => (float) $usual );
		}
		$per            = (float) ( $usual['per_10min'] ?? 0 );
		$holds          = self::holds();
		$holds[ $kind ] = array(
			'at'    => time(),
			'by'    => $by,
			'count' => $n,
			'usual' => round( $per, 2 ),
			'peak'  => (int) ( $usual['peak_hour'] ?? 0 ),
			'ended' => 0,
		);
		DFSMTP_Brain::save_state( array( 'holds' => $holds ) );
		DFSMTP_Brain::write_diary(
			array(
				'by'      => $by,
				'op'      => 'note',
				'kind'    => 'hold',
				/* translators: %s: kind of email. */
				'title'   => sprintf( __( 'Holding %s', 'dadsfam-email-smtp' ), DFSMTP_Brain_Pulse::phrase( $kind ) ),
				'message' => 'autopilot' === $by
					/* translators: 1: emails in ten minutes, 2: how many usually come ("about 3 a day"). */
					? sprintf( __( '%1$s came in ten minutes; usually it is %2$s. They are kept in the log, not sent, until you look at them. Everything else is still going out.', 'dadsfam-email-smtp' ), number_format_i18n( $n ), self::usual_text( $per ) )
					: __( 'They are kept in the log, not sent, until you look at them. Everything else is still going out.', 'dadsfam-email-smtp' ),
			)
		);
		DFSMTP_Brain::learn( 'hold', 'applied' );
		// Tell the owner by email, after this request: never from inside a send.
		wp_schedule_single_event( time() + 30, DFSMTP_Brain::HOOK_TICK, array( 'hold' ) );
	}

	/**
	 * How many usually come, in words.
	 *
	 * @param float $per_10min Usual number in ten minutes.
	 * @return string
	 */
	private static function usual_text( float $per_10min ): string {
		$per_day = $per_10min * 144;
		if ( $per_day < 1 ) {
			return __( 'fewer than one a day', 'dadsfam-email-smtp' );
		}
		if ( $per_10min >= 1 ) {
			/* translators: %s: number. */
			return sprintf( __( 'about %s in ten minutes', 'dadsfam-email-smtp' ), number_format_i18n( $per_10min, 0 ) );
		}
		/* translators: %s: per day. */
		return sprintf( __( 'about %s a day', 'dadsfam-email-smtp' ), number_format_i18n( $per_day, 0 ) );
	}

	/**
	 * Stop holding a kind (held emails stay held until sent or deleted).
	 *
	 * @param string $kind Kind.
	 * @param string $by   Who.
	 * @param string $how  Why it ended: released, calm, settings, paused.
	 * @param string $why  Note for the diary.
	 */
	public static function stop( string $kind, string $by = 'you', string $how = 'released', string $why = '' ): void {
		$holds = self::holds();
		if ( ! isset( $holds[ $kind ] ) ) {
			return;
		}
		$holds[ $kind ]['ended']    = time();
		$holds[ $kind ]['ended_by'] = $by;
		$holds[ $kind ]['how']      = $how;
		DFSMTP_Brain::save_state( array( 'holds' => $holds ) );
		if ( '' !== $why ) {
			DFSMTP_Brain::write_diary(
				array(
					'by'      => $by,
					'op'      => 'note',
					'kind'    => 'hold',
					/* translators: %s: kind of email. */
					'title'   => sprintf( __( 'Stopped holding %s', 'dadsfam-email-smtp' ), DFSMTP_Brain_Pulse::phrase( $kind ) ),
					'message' => $why,
				)
			);
		}
	}

	/**
	 * After DadsFam AI's settings change: paused, every hold ends; with
	 * holding switched off, Autopilot's own holds end. Switching to "Ask me
	 * first" keeps a hold: you decide what happens to it. What was held stays
	 * for you either way.
	 */
	public static function settings_changed(): void {
		$b = DFSMTP_Brain::settings();
		foreach ( self::holds() as $kind => $h ) {
			if ( ! empty( $h['ended'] ) ) {
				continue;
			}
			if ( 'off' === $b['mode'] ) {
				self::stop( (string) $kind, 'you', 'paused', self::settings_text( (string) $kind ) );
			} elseif ( 'autopilot' === ( $h['by'] ?? '' ) && ! DFSMTP_Brain::trusted( 'hold' ) ) {
				self::stop( (string) $kind, 'you', 'settings', self::settings_text( (string) $kind ) );
			}
		}
	}

	/**
	 * Diary note for a hold ended by a change of settings.
	 *
	 * @param string $kind Kind.
	 * @return string
	 */
	private static function settings_text( string $kind ): string {
		$n = (int) ( self::held_counts()[ $kind ] ?? 0 );
		return $n > 0
			/* translators: %s: number of emails. */
			? sprintf( _n( 'Holding is switched off now, so these emails go out again. The %s held is still waiting for you to look at.', 'Holding is switched off now, so these emails go out again. The %s held are still waiting for you to look at.', $n, 'dadsfam-email-smtp' ), number_format_i18n( $n ) )
			: __( 'Holding is switched off now, so these emails go out again.', 'dadsfam-email-smtp' );
	}

	/**
	 * Diary note for a flood that is over.
	 *
	 * @param string $kind Kind.
	 * @return string
	 */
	private static function calm_text( string $kind ): string {
		$n = (int) ( self::held_counts()[ $kind ] ?? 0 );
		return $n > 0
			/* translators: %s: number of emails. */
			? sprintf( _n( 'They are back to their usual pace, so the flood is over and these emails go out again. The %s held is still waiting for you to look at.', 'They are back to their usual pace, so the flood is over and these emails go out again. The %s held are still waiting for you to look at.', $n, 'dadsfam-email-smtp' ), number_format_i18n( $n ) )
			: __( 'They are back to their usual pace, so the flood is over and these emails go out again.', 'dadsfam-email-smtp' );
	}

	/**
	 * Emails held, by kind (that are still waiting).
	 *
	 * @return array<string,int>
	 */
	public static function held_counts(): array {
		global $wpdb;
		$table = esc_sql( $wpdb->prefix . 'dfsmtp_log' );
		if ( ! in_array( 'kind', DFSMTP_Brain_Pulse::columns( $table ), true ) ) {
			return array();
		}
		$rows = $wpdb->get_results( "SELECT kind, COUNT(*) AS n FROM {$table} WHERE status = 'held' GROUP BY kind" );
		$out  = array();
		foreach ( is_array( $rows ) ? $rows : array() as $r ) {
			$out[ '' !== (string) $r->kind ? (string) $r->kind : 'other' ] = (int) $r->n;
		}
		return $out;
	}

	/**
	 * Send the held emails of a kind (the person has looked: they are real),
	 * and stop holding it. Each is sent once, and the result is written on
	 * its own log entry: sent, it says released; failed, it says failed (and
	 * is offered like any failed email), never a second copy.
	 *
	 * @param string $kind Kind.
	 * @param string $by   Who.
	 * @param int    $max  At most this many now.
	 * @return array{sent:int,failed:int,left:int}
	 */
	public static function release( string $kind, string $by = 'you', int $max = 100 ): array {
		$holds = self::holds();
		if ( isset( $holds[ $kind ] ) ) {
			if ( empty( $holds[ $kind ]['ended'] ) ) {
				self::stop( $kind, $by, 'released' );
			} else {
				// Ended already: sending them now still says "these are real".
				$holds[ $kind ]['ended'] = time();
				$holds[ $kind ]['how']   = 'released';
				DFSMTP_Brain::save_state( array( 'holds' => $holds ) );
			}
		}
		global $wpdb;
		$table = esc_sql( $wpdb->prefix . 'dfsmtp_log' );
		$ids   = array_map( 'intval', (array) $wpdb->get_col( $wpdb->prepare( "SELECT id FROM {$table} WHERE status = 'held' AND kind = %s ORDER BY id ASC LIMIT %d", $kind, max( 1, $max ) ) ) );
		$sent  = 0;
		$fail  = 0;
		$until = microtime( true ) + self::SEND_FOR;
		foreach ( $ids as $id ) {
			$res = DFSMTP_Mailer::instance()->resend_logged( $id );
			if ( ! empty( $res['ok'] ) ) {
				++$sent;
			} else {
				++$fail;
				if ( $fail >= 3 && 0 === $sent ) {
					break;
				}
			}
			if ( microtime( true ) > $until ) {
				break; // The rest wait for the next tap.
			}
		}
		$left = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$table} WHERE status = 'held' AND kind = %s", $kind ) );
		if ( $sent + $fail > 0 ) {
			DFSMTP_Brain::write_diary(
				array(
					'by'      => $by,
					'op'      => 'note',
					'kind'    => 'hold',
					/* translators: %s: kind of email. */
					'title'   => sprintf( __( 'Sent the held %s', 'dadsfam-email-smtp' ), DFSMTP_Brain_Pulse::phrase( $kind ) ),
					/* translators: 1: emails sent, 2: emails tried. */
					'message' => sprintf( __( '%1$s of %2$s went out.', 'dadsfam-email-smtp' ), number_format_i18n( $sent ), number_format_i18n( $sent + $fail ) ),
				)
			);
		}
		self::tidy();
		DFSMTP_Brain_Pulse::forget();
		return array(
			'sent'   => $sent,
			'failed' => $fail,
			'left'   => $left,
		);
	}

	/**
	 * Delete the held emails of a kind (they were the flood). A hold that is
	 * on stays on: deleting the spam is not saying "let the rest through".
	 * It ends by itself once the flood is over, as always.
	 *
	 * @param string $kind Kind.
	 * @param string $by   Who.
	 * @return int Emails deleted.
	 */
	public static function discard( string $kind, string $by = 'you' ): int {
		global $wpdb;
		$table = esc_sql( $wpdb->prefix . 'dfsmtp_log' );
		// What came in the last hour is remembered on the hold before it goes,
		// so a flood still coming is not mistaken for one that is over.
		$holds = self::holds();
		if ( isset( $holds[ $kind ] ) && empty( $holds[ $kind ]['ended'] ) ) {
			$from = (int) floor( ( time() - HOUR_IN_SECONDS ) / 600 );
			$gone = array();
			foreach ( (array) ( $holds[ $kind ]['gone'] ?? array() ) as $bucket => $count ) {
				if ( (int) $bucket >= $from ) {
					$gone[ (int) $bucket ] = (int) $count;
				}
			}
			$times = (array) $wpdb->get_col( $wpdb->prepare( "SELECT sent_at FROM {$table} WHERE sent_at >= DATE_SUB( NOW(), INTERVAL 60 MINUTE ) AND status = 'held' AND kind = %s", $kind ) );
			foreach ( $times as $at ) {
				$bucket          = (int) floor( DFSMTP_Brain::db_time( (string) $at ) / 600 );
				$gone[ $bucket ] = ( $gone[ $bucket ] ?? 0 ) + 1;
			}
			$holds[ $kind ]['gone'] = $gone;
			DFSMTP_Brain::save_state( array( 'holds' => $holds ) );
		}
		$n = $wpdb->query( $wpdb->prepare( "DELETE FROM {$table} WHERE status = 'held' AND kind = %s", $kind ) );
		$n = is_numeric( $n ) ? (int) $n : 0;
		DFSMTP_Brain::write_diary(
			array(
				'by'      => $by,
				'op'      => 'note',
				'kind'    => 'hold',
				/* translators: %s: kind of email. */
				'title'   => sprintf( __( 'Deleted the held %s', 'dadsfam-email-smtp' ), DFSMTP_Brain_Pulse::phrase( $kind ) ),
				'message' => self::active( $kind )
					/* translators: %s: number of emails. */
					? sprintf( _n( '%s email was deleted without being sent. New ones are still held until the flood is over.', '%s emails were deleted without being sent. New ones are still held until the flood is over.', $n, 'dadsfam-email-smtp' ), number_format_i18n( $n ) )
					/* translators: %s: number of emails. */
					: sprintf( _n( '%s email was deleted without being sent.', '%s emails were deleted without being sent.', $n, 'dadsfam-email-smtp' ), number_format_i18n( $n ) ),
			)
		);
		self::tidy();
		DFSMTP_Brain_Pulse::forget();
		return $n;
	}

	/**
	 * The hourly look: a hold whose flood is over ends by itself (what it
	 * held stays for you), and holds with nothing left are forgotten.
	 * Runs even while DadsFam AI is paused.
	 */
	public static function tick(): void {
		$holds = self::holds();
		if ( empty( $holds ) ) {
			return;
		}
		if ( 'off' === DFSMTP_Brain::settings()['mode'] || DFSMTP_Brain::disabled() ) {
			self::settings_changed();
		}
		foreach ( self::holds() as $kind => $h ) {
			if ( empty( $h['ended'] ) && self::flood_over( (string) $kind, $h ) ) {
				self::stop( (string) $kind, 'autopilot', 'calm', self::calm_text( (string) $kind ) );
			}
		}
		self::tidy();
	}

	/**
	 * Forget ended holds with nothing left held, after the hour in which
	 * sending them means "these are real". A hold with emails still held is
	 * kept, so they stay in "Needs you" until they are sent or deleted.
	 */
	private static function tidy(): void {
		$holds  = self::holds();
		$counts = self::held_counts();
		foreach ( $holds as $kind => $h ) {
			if ( empty( $h['ended'] ) ) {
				continue;
			}
			$age = time() - (int) $h['ended'];
			if ( empty( $counts[ $kind ] ) && $age >= HOUR_IN_SECONDS ) {
				unset( $holds[ $kind ] );
			}
		}
		DFSMTP_Brain::save_state( array( 'holds' => $holds ) );
	}

	/**
	 * The owner's email about a new hold (sent from the scheduled check,
	 * never from inside the send that started it).
	 */
	public static function tell_owner(): void {
		$told  = (array) ( DFSMTP_Brain::state()['hold_told'] ?? array() );
		$holds = self::holds();
		$new   = array();
		foreach ( $holds as $kind => $h ) {
			if ( empty( $h['ended'] ) && (int) ( $told[ $kind ] ?? 0 ) < (int) $h['at'] ) {
				$new[]         = $kind;
				$told[ $kind ] = time();
			}
		}
		if ( empty( $new ) ) {
			return;
		}
		DFSMTP_Brain::save_state( array( 'hold_told' => $told ) );
		$b    = DFSMTP_Brain::settings();
		$to   = '' !== $b['letter_to'] ? $b['letter_to'] : (string) get_option( 'admin_email' );
		$site = wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES );
		$what = implode( ', ', array_map( static fn( $k ) => DFSMTP_Brain_Pulse::phrase( (string) $k ), $new ) );
		/* translators: %s: kinds of email. */
		$body = sprintf( __( 'A flood of emails started on your site, so I am holding %s: they are kept, not sent. Everything else is still going out.', 'dadsfam-email-smtp' ), $what )
			. "\n\n" . __( 'If they are real, send them all with one tap. If they are spam, delete them:', 'dadsfam-email-smtp' )
			. "\n" . admin_url( 'admin.php?page=dfsmtp-brain' );
		DFSMTP_Mailer::instance()->tag_next( 'alert' );
		/* translators: %s: site name. */
		wp_mail( $to, sprintf( __( '[%s] Holding a flood of emails', 'dadsfam-email-smtp' ), $site ), $body );
	}
}
